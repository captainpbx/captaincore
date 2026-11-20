/**
 * Media bridge: live call audio from the phone system (AudioSocket over TCP, 127.0.0.1 only) to an
 * app's WebSocket, in the standard JSON media-stream format:
 *   to the app:   connected, start, media (base64 μ-law 8 kHz), dtmf, mark, stop
 *   from the app: media, mark, clear (only when the app may talk)
 * The session (address, mode, signature headers) is prepared by PHP in Redis under
 * captain:shared:connect-media:<uuid>; status goes back on the captain:shared:connect-media-events list.
 */
import net from 'node:net';
import WebSocket from 'ws';
import IORedis from 'ioredis';

const redisUrl = process.env.REDIS_URL || 'redis://127.0.0.1:6379';
const host = process.env.CAPTAIN_MEDIA_BRIDGE_HOST || '127.0.0.1';
const port = Number(process.env.CAPTAIN_MEDIA_BRIDGE_PORT || 9093);
const PREFIX = 'captain:shared:';
const FRAME_MS = 20;
const MAX_QUEUE = 50 * 60 * 5; // five minutes of audio waiting to be played
const SILENCE = Buffer.alloc(320); // 20 ms of 8 kHz 16-bit silence

const redis = new IORedis(redisUrl, { maxRetriesPerRequest: null, lazyConnect: true });
await redis.connect();

// ---- μ-law (G.711) ----
const ULAW_TO_LIN = new Int16Array(256);
for (let i = 0; i < 256; i++) {
  const u = ~i & 0xff;
  let t = ((u & 0x0f) << 3) + 0x84;
  t <<= (u & 0x70) >> 4;
  ULAW_TO_LIN[i] = u & 0x80 ? 0x84 - t : t - 0x84;
}
function linToUlaw(sample) {
  const BIAS = 0x84;
  const CLIP = 32635;
  let sign = (sample >> 8) & 0x80;
  if (sign) sample = -sample;
  if (sample > CLIP) sample = CLIP;
  sample += BIAS;
  let exponent = 7;
  for (let mask = 0x4000; (sample & mask) === 0 && exponent > 0; mask >>= 1) exponent--;
  const mantissa = (sample >> (exponent + 3)) & 0x0f;
  return ~(sign | (exponent << 4) | mantissa) & 0xff;
}
function slinToUlaw(buf) {
  const out = Buffer.alloc(buf.length >> 1);
  for (let i = 0; i < out.length; i++) out[i] = linToUlaw(buf.readInt16LE(i * 2));
  return out;
}
function ulawToSlin(buf) {
  const out = Buffer.alloc(buf.length * 2);
  for (let i = 0; i < buf.length; i++) out.writeInt16LE(ULAW_TO_LIN[buf[i]], i * 2);
  return out;
}

// ---- AudioSocket frames ----
const T_HANGUP = 0x00;
const T_UUID = 0x01;
const T_DTMF = 0x03;
const T_AUDIO = 0x10;
const T_ERROR = 0xff;

function frame(type, payload = Buffer.alloc(0)) {
  const head = Buffer.alloc(3);
  head[0] = type;
  head.writeUInt16BE(payload.length, 1);
  return Buffer.concat([head, payload]);
}

function uuidOf(buf) {
  const h = buf.toString('hex');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

async function report(session, event, extra = {}) {
  try {
    await redis.rpush(PREFIX + 'connect-media-events', JSON.stringify({ tenant_id: session.tenant_id, session_id: session.id, event, ...extra }));
    await redis.expire(PREFIX + 'connect-media-events', 86400);
  } catch {
    /* PHP marks streams left open as ended later */
  }
}

function handle(sock) {
  let buf = Buffer.alloc(0);
  let session = null;
  let ws = null;
  let seq = 0;
  let chunk = 0;
  let startedAt = 0;
  let closed = false;
  let playQueue = []; // Buffer (slin 320 bytes) or { mark: name }
  let player = null;
  let stopPoll = null;
  let error = '';

  const toApp = (msg) => {
    if (ws && ws.readyState === WebSocket.OPEN && ws.bufferedAmount < 1 << 20) {
      ws.send(JSON.stringify({ ...msg, sequenceNumber: String(++seq), streamSid: session.stream_id }));
    }
  };

  const finish = (why = '') => {
    if (closed) return;
    closed = true;
    if (why && !error) error = why;
    clearInterval(player);
    clearInterval(stopPoll);
    if (ws && ws.readyState === WebSocket.OPEN) {
      toApp({ event: 'stop', stop: { callSid: session.call_id } });
      ws.close(1000, 'call ended');
    } else if (ws) {
      try { ws.terminate(); } catch { /* ignore */ }
    }
    try { sock.end(frame(T_HANGUP)); } catch { /* ignore */ }
    if (session) {
      const seconds = startedAt ? Math.round((Date.now() - startedAt) / 1000) : 0;
      report(session, 'stopped', { seconds, error });
    }
  };

  const openApp = () => {
    ws = new WebSocket(session.url, { headers: { 'User-Agent': 'CaptainPBX-Connect/1', ...(session.headers || {}) }, handshakeTimeout: 5000 });
    ws.on('open', () => {
      startedAt = Date.now();
      report(session, 'started');
      ws.send(JSON.stringify({ event: 'connected', protocol: 'Call', version: '1.0.0' }));
      toApp({
        event: 'start',
        start: {
          streamSid: session.stream_id,
          callSid: session.call_id,
          tracks: ['inbound'],
          mediaFormat: { encoding: 'audio/x-mulaw', sampleRate: 8000, channels: 1 },
          customParameters: { call_id: session.call_id, from: session.from, to: session.to, mode: session.mode, name: session.name },
        },
      });
      // Every 20 ms send the app's next audio, or silence: the phone system ends the socket after
      // 2 seconds without data, and a listen-only stream never has app audio.
      player = setInterval(() => {
        let item = playQueue.shift();
        while (item && item.mark !== undefined) {
          toApp({ event: 'mark', mark: { name: item.mark } });
          item = playQueue.shift();
        }
        sock.write(frame(T_AUDIO, item || SILENCE));
      }, FRAME_MS);
    });
    ws.on('message', (data) => {
      if (session.mode !== 'talk') return;
      let msg;
      try { msg = JSON.parse(String(data)); } catch { return; }
      if (msg?.event === 'media' && typeof msg.media?.payload === 'string') {
        const slin = ulawToSlin(Buffer.from(msg.media.payload, 'base64'));
        for (let i = 0; i < slin.length && playQueue.length < MAX_QUEUE; i += 320) {
          const part = slin.subarray(i, i + 320);
          playQueue.push(part.length === 320 ? part : Buffer.concat([part, Buffer.alloc(320 - part.length)]));
        }
      } else if (msg?.event === 'mark' && msg.mark?.name !== undefined) {
        playQueue.push({ mark: String(msg.mark.name) });
      } else if (msg?.event === 'clear') {
        const marks = playQueue.filter((i) => i.mark !== undefined);
        playQueue = [];
        for (const m of marks) toApp({ event: 'mark', mark: { name: m.mark } });
      }
    });
    ws.on('close', () => finish());
    ws.on('error', (e) => finish('app WebSocket: ' + String(e?.message || e).slice(0, 160)));
    stopPoll = setInterval(async () => {
      try {
        if (await redis.get(PREFIX + 'connect-media-stop:' + session.id)) finish('');
      } catch { /* ignore */ }
    }, 1000);
  };

  sock.on('data', async (data) => {
    buf = Buffer.concat([buf, data]);
    while (buf.length >= 3) {
      const type = buf[0];
      const len = buf.readUInt16BE(1);
      if (buf.length < 3 + len) break;
      const payload = buf.subarray(3, 3 + len);
      buf = buf.subarray(3 + len);
      if (type === T_UUID && !session) {
        const id = uuidOf(payload);
        sock.pause();
        let raw = null;
        try {
          raw = await redis.get(PREFIX + 'connect-media:' + id);
          if (raw) await redis.del(PREFIX + 'connect-media:' + id);
        } catch { /* handled below */ }
        let parsed = null;
        try { parsed = raw ? JSON.parse(raw) : null; } catch { parsed = null; }
        if (!parsed || !parsed.url) {
          sock.end(frame(T_HANGUP));
          return;
        }
        session = { ...parsed, id };
        openApp();
        sock.resume();
      } else if (type === T_AUDIO && session && startedAt) {
        toApp({ event: 'media', media: { track: 'inbound', chunk: String(++chunk), timestamp: String(Date.now() - startedAt), payload: slinToUlaw(payload).toString('base64') } });
      } else if (type === T_DTMF && session) {
        toApp({ event: 'dtmf', dtmf: { track: 'inbound_track', digit: payload.toString('ascii') } });
      } else if (type === T_HANGUP) {
        finish();
      } else if (type === T_ERROR) {
        finish('phone system error');
      }
    }
  });
  sock.on('close', () => finish());
  sock.on('error', () => finish());
}

const server = net.createServer(handle);
server.listen(port, host, () => console.log(`media-bridge listening on ${host}:${port}`));
