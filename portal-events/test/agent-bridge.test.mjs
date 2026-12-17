// The whole service: main process, workers, result address, and reports that survive an outage.
import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { once } from 'node:events';
import fs from 'node:fs';
import https from 'node:https';
import net from 'node:net';
import os from 'node:os';
import path from 'node:path';
import { frame } from '../agent-call.js';
import { phoneLabel, resultLine, Results } from '../agent-results.js';

const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });
const until = async (fn, ms = 6000) => { for (const end = Date.now() + ms; Date.now() < end;) { const v = await fn(); if (v) return v; await sleep(50); } throw new Error('timed out'); };
const free = async () => { const s = net.createServer().listen(0, '127.0.0.1'); await once(s, 'listening'); const { port } = s.address(); s.close(); return port; };

test('outcomes are short, safe and forgotten again', async () => {
  assert.equal(phoneLabel({ caller_name: 'José, Goto(x)', topic: 'Desk:quote' }), 'Jose Gotox - Deskquote');
  assert.equal(resultLine({ outcome: '$(x)', reason: 'a:b', about: {} }), 'else:ab:');
  const r = new Results(50);
  r.set('a', 'finished:done:');
  assert.equal(r.get('a'), 'finished:done:');
  await sleep(80);
  assert.equal(r.get('a'), '');
});

test('workers share calls, a full bridge says so, and no report is lost', async (t) => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'bridge-'));
  execFileSync('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-keyout', `${dir}/k`, '-out', `${dir}/c`, '-days', '1', '-subj', '/CN=localhost'], { stdio: 'ignore' });
  let up = true;
  const saved = [];
  const api = https.createServer({ key: fs.readFileSync(`${dir}/k`), cert: fs.readFileSync(`${dir}/c`) }, (req, res) => {
    let b = '';
    req.on('data', (d) => { b += d; });
    req.on('end', () => {
      if (req.url.includes('/claim')) {
        // An unknown vendor ends the call at once, unless the session asks to wait.
        res.end(JSON.stringify({ driver: 'none', asks_bridge: true, max_seconds: 60, silence_seconds: 30, transfers: [], protection: {} }));
        return;
      }
      if (!up) { res.statusCode = 502; res.end(); return; }
      saved.push(JSON.parse(b));
      res.end('{"ok":true}');
    });
  }).listen(0, '127.0.0.1');
  await once(api, 'listening');
  const [port, resultPort] = [await free(), await free()];
  const env = { ...process.env, APP_SECRET: 's', CAPTAIN_API_PORT: api.address().port, CAPTAIN_AGENT_BRIDGE_PORT: port, CAPTAIN_AGENT_RESULT_PORT: resultPort, CAPTAIN_AGENT_WORKERS: 2, CAPTAIN_AGENT_BRIDGE_MAX: 2, CAPTAIN_AGENT_SPOOL: `${dir}/spool` };
  const run = () => spawn(process.execPath, [new URL('../agent-bridge.js', import.meta.url).pathname], { env, stdio: 'ignore' });
  let bridge = run();
  t.after(() => { bridge.kill('SIGKILL'); api.close(); api.closeAllConnections(); fs.rmSync(dir, { recursive: true, force: true }); });
  const get = async (p) => { try { return await (await fetch(`http://127.0.0.1:${resultPort}${p}`)).text(); } catch { return ''; } };
  const health = async () => JSON.parse(await get('/health') || '{}');
  const id = (n) => `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;
  const phone = async (n) => {
    const s = net.connect(port, '127.0.0.1');
    s.on('error', () => {});
    s.resume();
    await once(s, 'connect');
    if (n) s.write(frame(0x01, Buffer.from(id(n).replaceAll('-', ''), 'hex')));
    return s;
  };
  await until(async () => (await health()).workers?.length === 2);

  // Two calls that have not named themselves yet fill the bridge, one on each worker.
  const a = await phone(0);
  const b = await phone(0);
  await until(async () => (await health()).workers.every((w) => w.calls === 1));
  await once(await phone(1), 'close');
  assert.equal(await get(`/result?session=${id(1)}`), 'else:full:');
  a.destroy(); b.destroy();
  await until(async () => (await health()).workers.every((w) => w.calls === 0));

  await once(await phone(2), 'close');
  assert.equal(await get(`/result?session=${id(2)}`), 'else:no_vendor:');
  assert.equal(await get('/result?session=x'), '');

  // The server is down: the caller still moves on, and the report waits on disk over a restart.
  up = false;
  await once(await phone(3), 'close');
  assert.equal(await get(`/result?session=${id(3)}`), 'else:no_vendor:');
  await until(() => fs.existsSync(`${dir}/spool/${id(3)}.json`));
  bridge.kill('SIGTERM');
  await once(bridge, 'exit');
  up = true;
  bridge = run();
  await until(() => saved.some((x) => x.session === id(3)));
  await until(() => !fs.existsSync(`${dir}/spool/${id(3)}.json`));
  assert.deepEqual(saved.map((x) => [x.session, x.reason]), [[id(1), 'full'], [id(2), 'no_vendor'], [id(3), 'no_vendor']]);

  // A worker that dies is replaced.
  const { workers } = await until(async () => { const h = await health(); return h.workers?.length === 2 && h; });
  process.kill(workers[0].pid, 'SIGKILL');
  await until(async () => { const h = await health(); return h.workers.length === 2 && !h.workers.some((w) => w.pid === workers[0].pid); });
});
