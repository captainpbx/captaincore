/**
 * Portal events WebSocket - presence + queue snapshots. Not SIP WSS.
 *
 * One Redis subscriber per tenant (decode once, copy to sockets whose watch
 * set contains the extension). Fail closed on tenant_id / unwatched ids.
 */
import { createServer } from 'node:http';
import { WebSocketServer } from 'ws';
import IORedis from 'ioredis';

const redisUrl = process.env.REDIS_URL || 'redis://127.0.0.1:6379';
const bindHost = process.env.CAPTAIN_PORTAL_EVENTS_HOST || '127.0.0.1';
const bindPort = Number(process.env.CAPTAIN_PORTAL_EVENTS_PORT || 8091);
const maxBuffered = 262144;

const redis = new IORedis(redisUrl, { maxRetriesPerRequest: null, lazyConnect: true });
await redis.connect();

const httpServer = createServer((req, res) => {
  if (req.url === '/health') {
    res.writeHead(200, { 'Content-Type': 'text/plain' });
    res.end('ok\n');
    return;
  }
  res.writeHead(404);
  res.end();
});

const wss = new WebSocketServer({ server: httpServer, path: '/api/v1/portal/events/ws' });

/** @type {WeakMap<object, { tenantId: string, userId: string, appId?: string, watch: Set<string>, watchAllQueues: boolean, queueWatch: Set<string> }>} */
const sessions = new WeakMap();

/**
 * @type {Map<string, {
 *   sub: import('ioredis').default,
 *   sockets: Set<object>,
 *   queue: boolean,
 *   presenceCh: string,
 *   queueCh: string
 * }>}
 */
const tenants = new Map();

async function takeTicket(ticket) {
  const key = 'captain:portal:ticket:' + ticket;
  const raw = await redis.get(key);
  if (!raw) return null;
  await redis.del(key);
  try {
    const decoded = JSON.parse(raw);
    return decoded && typeof decoded === 'object' ? decoded : null;
  } catch {
    return null;
  }
}

async function loadSnapshots(tenantId, extensionIds) {
  if (extensionIds.length === 0) return [];
  const keys = extensionIds.map((id) => `captain:presence:${tenantId}:${id}`);
  const rows = await redis.mget(...keys);
  const out = [];
  for (const raw of rows) {
    if (!raw) continue;
    try {
      const snap = JSON.parse(raw);
      if (snap && snap.tenant_id === tenantId) out.push(snap);
    } catch {
      /* skip */
    }
  }
  return out;
}

/** Current queue live hashes so a mid-call desk open is not stuck on presence-only Talking. */
async function loadQueueSnapshots(tenantId, queueIds, watchAll) {
  if (!watchAll && queueIds.length === 0) return [];
  let keys = [];
  if (watchAll) {
    const match = `captain:queue:live:${tenantId}:*`;
    let cursor = '0';
    do {
      const [next, found] = await redis.scan(cursor, 'MATCH', match, 'COUNT', 64);
      cursor = String(next);
      keys.push(...found);
    } while (cursor !== '0');
  } else {
    keys = queueIds.map((id) => `captain:queue:live:${tenantId}:${id}`);
  }
  if (keys.length === 0) return [];
  const rows = await redis.mget(...keys);
  const out = [];
  for (const raw of rows) {
    if (!raw) continue;
    try {
      const snap = JSON.parse(raw);
      if (snap && snap.tenant_id === tenantId && snap.queue_id) out.push(snap);
    } catch {
      /* skip */
    }
  }
  return out;
}

function queueLiveFrame(tenantId, payload) {
  const qid = String(payload.queue_id || '');
  return {
    topic: 'queue.live',
    tenant_id: tenantId,
    queue_id: qid,
    waiting: Number(payload.waiting || 0),
    talking: Number(payload.talking || 0),
    offered_today: Number(payload.offered_today || 0),
    answered_today: Number(payload.answered_today || 0),
    abandoned_today: Number(payload.abandoned_today || 0),
    callers: Array.isArray(payload.callers) ? payload.callers : [],
    active: Array.isArray(payload.active) ? payload.active : [],
    offers:
      payload.offers && typeof payload.offers === 'object' && !Array.isArray(payload.offers)
        ? payload.offers
        : {},
    seq: Number(payload.seq || 0),
    updated_at: payload.updated_at ?? null,
  };
}

function send(ws, payload) {
  if (ws.readyState === 1 && ws.bufferedAmount <= maxBuffered) {
    ws.send(JSON.stringify(payload));
  }
}

function fanout(tenantId, ch, message) {
  const group = tenants.get(tenantId);
  if (!group) return;
  let payload;
  try {
    payload = JSON.parse(message);
  } catch {
    return;
  }
  if (!payload || payload.tenant_id !== tenantId) return;
  if (ch === group.queueCh) {
    const qid = String(payload.queue_id || '');
    if (!qid) return;
    const frame = queueLiveFrame(tenantId, payload);
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || (!sess.watchAllQueues && !sess.queueWatch.has(qid))) continue;
      send(ws, frame);
    }
    return;
  }
  if (ch !== group.presenceCh) return;
  const topic = String(payload.topic || 'presence.update');
  if (topic === 'connect.event') {
    // Captain Connect live event stream: only to sockets opened with that app's ticket.
    const apps = new Set((Array.isArray(payload.app_ids) ? payload.app_ids : []).map((id) => String(id)));
    const frame = { topic: 'connect.event', event: payload.event && typeof payload.event === 'object' ? payload.event : {} };
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || !sess.appId || !apps.has(sess.appId)) continue;
      send(ws, frame);
    }
    return;
  }
  if (topic === 'user.signal') {
    // Only to the listed users' sockets; the frame says what changed, the portal re-reads its state.
    const users = new Set((Array.isArray(payload.user_ids) ? payload.user_ids : []).map((id) => String(id)));
    const frame = {
      topic: 'user.signal',
      tenant_id: tenantId,
      signal: String(payload.signal || ''),
      data: payload.data && typeof payload.data === 'object' ? payload.data : {},
    };
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || !sess.userId || !users.has(sess.userId)) continue;
      send(ws, frame);
    }
    return;
  }
  const ext = String(payload.extension_id || '').toUpperCase();
  if (!ext) return;
  if (topic === 'presence.update') {
    const frame = {
      topic: 'presence.update',
      tenant_id: tenantId,
      extension_id: ext,
      number: payload.number ?? null,
      state: payload.state ?? 'available',
      talk: payload.talk ?? 'idle',
      custom_label: payload.custom_label ?? null,
      note: payload.note ?? null,
      source: payload.source ?? null,
    };
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || !sess.watch.has(ext)) continue;
      send(ws, frame);
    }
    return;
  }
  if (topic === 'extension.features') {
    const frame = {
      topic: 'extension.features',
      tenant_id: tenantId,
      extension_id: ext,
      number: payload.number ?? null,
      dnd: Boolean(payload.dnd),
      fwd_always: payload.fwd_always ?? '',
    };
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || !sess.watch.has(ext)) continue;
      send(ws, frame);
    }
    return;
  }
  if (topic === 'voicemail.deposited') {
    const frame = {
      topic: 'voicemail.deposited',
      tenant_id: tenantId,
      extension_id: ext,
      message_id: payload.message_id ?? null,
      caller_id: payload.caller_id ?? null,
      caller_name: payload.caller_name ?? null,
      duration_ms: payload.duration_ms ?? null,
    };
    for (const ws of group.sockets) {
      const sess = sessions.get(ws);
      if (!sess || !sess.watch.has(ext)) continue;
      send(ws, frame);
    }
  }
}

async function attach(tenantId, ws, wantQueue) {
  let group = tenants.get(tenantId);
  if (!group) {
    const sub = new IORedis(redisUrl, { maxRetriesPerRequest: null });
    const presenceCh = `captain:presence:${tenantId}`;
    const queueCh = `captain:queue:${tenantId}`;
    group = { sub, sockets: new Set(), queue: false, presenceCh, queueCh };
    sub.on('message', (ch, message) => fanout(tenantId, ch, message));
    await sub.subscribe(presenceCh);
    tenants.set(tenantId, group);
  }
  group.sockets.add(ws);
  if (wantQueue && !group.queue) {
    await group.sub.subscribe(group.queueCh);
    group.queue = true;
  }
}

function detach(tenantId, ws) {
  const group = tenants.get(tenantId);
  if (!group) return;
  group.sockets.delete(ws);
  if (group.sockets.size > 0) return;
  group.sub.quit().catch(() => {});
  tenants.delete(tenantId);
}

wss.on('connection', async (ws, req) => {
  try {
    const url = new URL(req.url || '/', 'http://127.0.0.1');
    const ticket = String(url.searchParams.get('ticket') || '');
    if (!ticket) {
      ws.close(4401, 'ticket required');
      return;
    }
    const auth = await takeTicket(ticket);
    if (!auth || !auth.tenant_id) {
      ws.close(4401, 'invalid ticket');
      return;
    }
    const tenantId = String(auth.tenant_id);
    const watch = new Set(
      (Array.isArray(auth.extension_ids) ? auth.extension_ids : [])
        .map((id) => String(id).toUpperCase())
        .filter(Boolean)
        .slice(0, 400),
    );
    const rawQueueIds = Array.isArray(auth.queue_ids) ? auth.queue_ids : [];
    const watchAllQueues = rawQueueIds.includes('*');
    const queueWatch = new Set(
      rawQueueIds.map((id) => String(id)).filter((id) => id && id !== '*').slice(0, 200),
    );
    const wantQueue = watchAllQueues || queueWatch.size > 0;
    const userId = String(auth.user_id || '');
    const appId = String(auth.app_id || '');
    sessions.set(ws, { tenantId, userId: appId ? '' : userId, appId, watch: appId ? new Set() : watch, watchAllQueues: false, queueWatch: appId ? new Set() : queueWatch });
    await attach(tenantId, ws, appId ? false : wantQueue);
    if (appId) {
      send(ws, { topic: 'connect.ready', app_id: appId });
      ws.on('message', (buf) => {
        let msg;
        try {
          msg = JSON.parse(String(buf));
        } catch {
          return;
        }
        if (msg?.topic === 'ping') send(ws, { topic: 'pong' });
      });
      ws.on('close', () => {
        detach(tenantId, ws);
        sessions.delete(ws);
      });
      return;
    }

    const snaps = await loadSnapshots(tenantId, [...watch]);
    send(ws, {
      topic: 'presence.snapshot',
      tenant_id: tenantId,
      items: snaps,
    });
    if (wantQueue) {
      const queueSnaps = await loadQueueSnapshots(tenantId, [...queueWatch], watchAllQueues);
      for (const snap of queueSnaps) {
        send(ws, queueLiveFrame(tenantId, snap));
      }
    }

    ws.on('message', (buf) => {
      let msg;
      try {
        msg = JSON.parse(String(buf));
      } catch {
        return;
      }
      if (msg?.topic === 'ping') {
        send(ws, { topic: 'pong' });
      }
    });

    ws.on('close', () => {
      detach(tenantId, ws);
      sessions.delete(ws);
    });
  } catch (err) {
    console.error('portal-events connection error', err);
    try {
      ws.close(1011, 'error');
    } catch {
      /* ignore */
    }
  }
});

httpServer.listen(bindPort, bindHost, () => {
  console.log(`portal-events listening on ${bindHost}:${bindPort}`);
});
