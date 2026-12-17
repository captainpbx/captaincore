/**
 * Voice agent bridge: its own service, so a fault here cannot touch presence or app audio streams.
 * This process takes calls from the phone system and hands each one to the worker with the fewest.
 * It also tells the phone system how a call ended. Listens on 127.0.0.1 only. The vendor key is
 * fetched per call over the signed loopback API and lives only in a worker's memory.
 */
import { fork } from 'node:child_process';
import http from 'node:http';
import net from 'node:net';
import os from 'node:os';
import { serverApi } from './agent-api.js';
import { frame } from './agent-call.js';
import { Reports } from './agent-reports.js';
import { Results } from './agent-results.js';

const host = '127.0.0.1';
const number = (name, fallback) => {
  const n = Number(process.env[name]);
  return Number.isInteger(n) && n > 0 ? n : fallback;
};
const port = number('CAPTAIN_AGENT_BRIDGE_PORT', 9094);
const resultPort = number('CAPTAIN_AGENT_RESULT_PORT', 9095);
// Half the cores stay free for the phone system, web server and database.
const workerCount = Math.min(32, number('CAPTAIN_AGENT_WORKERS', Math.max(1, Math.floor(os.cpus().length / 2))));
const maxCalls = number('CAPTAIN_AGENT_BRIDGE_MAX', workerCount * 40);
const perWorker = Math.ceil(maxCalls / workerCount);
if (!process.env.APP_SECRET) {
  console.error('APP_SECRET is not set');
  process.exit(1);
}

const results = new Results();
const server = serverApi(process.env.APP_SECRET, { port: number('CAPTAIN_API_PORT', 443) });
const reports = new Reports(process.env.CAPTAIN_AGENT_SPOOL || '/var/lib/captainpbx/agent-reports', (body) => server.end(body));
const workers = new Set();
let stopping = false;
let refused = 0;

function startWorker() {
  const w = { calls: 0, since: Date.now(), child: fork(new URL('./agent-worker.js', import.meta.url)) };
  workers.add(w);
  w.child.on('message', (m) => {
    if (m?.type === 'free') w.calls = Math.max(0, w.calls - 1);
    else if (m?.type === 'result') {
      results.set(m.session, m.line);
      if (w.child.connected) w.child.send({ type: 'kept', id: m.id }, () => {});
    }
  });
  w.child.on('error', (e) => console.error(`agent-bridge: worker: ${e.message}`));
  w.child.on('exit', (code, signal) => {
    workers.delete(w);
    if (stopping) return;
    console.error(`agent-bridge: worker ended (${signal || code}) with ${w.calls} calls, starting another`);
    setTimeout(() => { if (!stopping) startWorker(); }, Date.now() - w.since < 5000 ? 2000 : 0);
  });
}

/** No room: tell the phone system so, before any vendor is involved. */
function refuse(sock) {
  refused++;
  let buf = Buffer.alloc(0);
  const timer = setTimeout(() => sock.destroy(), 2000);
  sock.on('close', () => clearTimeout(timer));
  sock.on('data', (d) => {
    buf = Buffer.concat([buf, d]);
    if (buf.length < 19) return;
    sock.removeAllListeners('data');
    if (buf[0] === 0x01) {
      const session = buf.subarray(3, 19).toString('hex').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
      results.set(session, 'else:full:');
      reports.deliver({ session, outcome: 'else', reason: 'full', seconds: 0 });
    }
    sock.end(frame(0x00));
  });
  sock.resume();
}

const phones = net.createServer({ pauseOnConnect: true }, (sock) => {
  sock.on('error', () => {});
  const w = [...workers].filter((x) => x.child.connected && x.calls < perWorker).sort((a, b) => a.calls - b.calls)[0];
  const total = [...workers].reduce((n, x) => n + x.calls, 0);
  if (!w || total >= maxCalls) {
    refuse(sock);
    return;
  }
  w.calls++;
  w.child.send({ type: 'call' }, sock, (e) => {
    if (!e) return;
    w.calls = Math.max(0, w.calls - 1);
    sock.destroy();
  });
});

const answers = http.createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost');
  let body = '';
  if (req.method === 'GET' && url.pathname === '/result') body = results.get(url.searchParams.get('session') || '');
  else if (req.method === 'GET' && url.pathname === '/health') {
    body = JSON.stringify({ max: maxCalls, refused, workers: [...workers].map((w) => ({ pid: w.child.pid, calls: w.calls, up_seconds: Math.round((Date.now() - w.since) / 1000) })) });
  }
  res.writeHead(200, { 'Content-Type': 'text/plain', 'Cache-Control': 'no-store', Connection: 'close' });
  res.end(body);
});

for (const s of [phones, answers]) {
  s.on('error', (e) => {
    console.error(`agent-bridge: ${e.message}`);
    process.exit(1);
  });
}
for (let i = 0; i < workerCount; i++) startWorker();
reports.resume().then((n) => { if (n) console.log(`agent-bridge: sending ${n} kept call reports`); });
answers.listen(resultPort, host);
phones.listen(port, host, () => console.log(`agent-bridge listening on ${host}:${port}, ${workerCount} workers, ${maxCalls} calls`));

for (const signal of ['SIGTERM', 'SIGINT']) {
  process.on(signal, () => {
    if (stopping) return;
    stopping = true;
    phones.close();
    for (const w of workers) if (w.child.connected) w.child.send({ type: 'stop' }, () => {});
    // The phone system still asks for the last outcomes.
    const wait = setInterval(() => {
      if (workers.size > 0) return;
      clearInterval(wait);
      setTimeout(() => process.exit(0), 1000);
    }, 50);
    setTimeout(() => process.exit(0), 6000);
  });
}
