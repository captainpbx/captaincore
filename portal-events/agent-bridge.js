/**
 * Voice agent bridge: its own process, so a fault here cannot touch presence or app audio streams.
 * Listens on 127.0.0.1 only. The vendor key is fetched per call over the signed loopback API and
 * lives only in memory.
 */
import net from 'node:net';
import https from 'node:https';
import { createHmac } from 'node:crypto';
import { BRIDGE_VERSION, frame, handleCall } from './agent-call.js';

const host = '127.0.0.1';
const port = Number(process.env.CAPTAIN_AGENT_BRIDGE_PORT || 9094);
const maxCalls = Number(process.env.CAPTAIN_AGENT_BRIDGE_MAX || 40);
const secret = process.env.APP_SECRET || '';
const API = '/api/v1/captainai/internal/';
if (!secret) {
  console.error('APP_SECRET is not set');
  process.exit(1);
}

const agent = new https.Agent({ keepAlive: true, maxSockets: 20, rejectUnauthorized: false }); // loopback only

function get(name, query, data) {
  const payload = data ? JSON.stringify(data) : '';
  const path = `${API}${name}?${new URLSearchParams(query)}`;
  const time = Math.floor(Date.now() / 1000);
  const mac = createHmac('sha256', secret).update(`captainai-bridge:${time}:${path}\n${payload}`).digest('hex');
  return new Promise((resolve, reject) => {
    const req = https.request({ method: 'GET', host, port: 443, path, agent, timeout: 2000, headers: { 'X-Captain-Bridge': `${time}:${mac}`, Accept: 'application/json', ...(payload ? { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(payload) } : {}) } }, (res) => {
      let body = '';
      res.setEncoding('utf8');
      res.on('data', (d) => { if (body.length < 1 << 20) body += d; });
      res.on('end', () => {
        if (res.statusCode !== 200) {
          resolve(null);
          return;
        }
        try { resolve(JSON.parse(body)); } catch (e) { reject(e); }
      });
      res.on('error', reject);
    });
    req.on('timeout', () => req.destroy(new Error('timeout')));
    req.on('error', reject);
    req.end(payload || undefined);
  });
}

const api = {
  claim: (session) => get('claim', { session, v: String(BRIDGE_VERSION) }),
  end: (session, r) => get('end', { session }, { session, outcome: r.outcome, reason: r.reason, seconds: r.seconds, request_id: r.requestId, about: r.about, quality: r.quality }),
};

const calls = new Set();
const server = net.createServer((sock) => {
  sock.setNoDelay(true);
  if (calls.size >= maxCalls) {
    sock.on('error', () => {});
    sock.end(frame(0x00)); // the phone system takes the other path
    return;
  }
  const call = handleCall(sock, api, {
    vendorUrl: process.env.CAPTAIN_AGENT_VENDOR_URL || '',
    onEnd: () => calls.delete(call),
  });
  calls.add(call);
});
server.on('error', (e) => {
  console.error(`agent-bridge: ${e.message}`);
  process.exit(1);
});
server.listen(port, host, () => console.log(`agent-bridge listening on ${host}:${port}`));

let stopping = false;
for (const signal of ['SIGTERM', 'SIGINT']) {
  process.on(signal, () => {
    if (stopping) return;
    stopping = true;
    server.close();
    for (const call of calls) call.stop('bridge_stopping');
    const wait = setInterval(() => { if (calls.size === 0) process.exit(0); }, 50);
    setTimeout(() => { clearInterval(wait); process.exit(0); }, 4000);
  });
}
