/** Signed requests to this server's own API. Loopback only. */
import https from 'node:https';
import { createHmac } from 'node:crypto';
import { BRIDGE_VERSION } from './agent-call.js';

const API = '/api/v1/captainai/internal/';

export function serverApi(secret, { host = '127.0.0.1', port = 443, timeout = 2000 } = {}) {
  const agent = new https.Agent({ keepAlive: true, maxSockets: 20, rejectUnauthorized: false }); // loopback only
  const get = (name, query, data) => {
    const payload = data ? JSON.stringify(data) : '';
    const path = `${API}${name}?${new URLSearchParams(query)}`;
    const time = Math.floor(Date.now() / 1000);
    const mac = createHmac('sha256', secret).update(`captainai-bridge:${time}:${path}\n${payload}`).digest('hex');
    return new Promise((resolve, reject) => {
      const req = https.request({ method: 'GET', host, port, path, agent, timeout, headers: { 'X-Captain-Bridge': `${time}:${mac}`, Accept: 'application/json', ...(payload ? { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) } : {}) } }, (res) => {
        let body = '';
        res.setEncoding('utf8');
        res.on('data', (d) => { if (body.length < 4 << 20) body += d; });
        res.on('end', () => resolve({ status: res.statusCode, body }));
        res.on('error', reject);
      });
      req.on('timeout', () => req.destroy(new Error('timeout')));
      req.on('error', reject);
      req.end(payload || undefined);
    });
  };
  return {
    async claim(session) {
      const r = await get('claim', { session, v: String(BRIDGE_VERSION) });
      return r.status === 200 ? JSON.parse(r.body) : null;
    },
    /** Throws when the server did not take the report and it should be sent again. */
    async end(body) {
      const r = await get('end', { session: body.session }, body);
      if (r.status === 200) return true;
      if (r.status === 400 || r.status === 409) return false;
      throw new Error(`HTTP ${r.status}`);
    },
  };
}

export function reportBody(session, r) {
  return { session, outcome: r.outcome, reason: r.reason, seconds: r.seconds, request_id: r.requestId, about: r.about, quality: r.quality, used: r.used, events: r.events };
}
