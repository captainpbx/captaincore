// node --test test/
import test from 'node:test';
import assert from 'node:assert/strict';
import net from 'node:net';
import { once } from 'node:events';
import { WebSocketServer } from 'ws';
import { frame, handleCall, slinToUlaw, ulawToSlin, wordPattern } from '../agent-call.js';
import { deepgramSettings } from '../agent-deepgram.js';
import { CallQuality } from '../agent-quality.js';

const ID = Buffer.from('0123456789abcdef0123456789abcdef', 'hex');
const notes = { type: 'object', properties: { summary: { type: 'string' }, topic: { type: 'string' } }, required: ['summary', 'topic'] };
const transferTo = (...keys) => ({ name: 'transfer_call', description: `Send the caller on. Choices: ${keys.join('; ')}`, parameters: { type: 'object', properties: { to: { type: 'string', enum: keys } } }, final: true });
// The server sends these, see AgentActions.php.
const FUNCTIONS = [
  { name: 'save_notes', description: 'n', parameters: notes },
  { name: 'end_call', description: 'e', parameters: notes, final: true },
  { name: 'report_caller', description: 'r', parameters: { type: 'object', properties: { kind: { type: 'string' } } }, final: true },
];
const CFG = { functions: [...FUNCTIONS, transferTo('t0000000a')], driver: 'deepgram', api_key: 'k', language: 'en', voice: '', greeting: 'Hi', prompt: 'p', max_seconds: 60, silence_seconds: 30,
  transfers: [{ key: 't0000000a', name: 'Sales', when: '' }] };
const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });

async function setup(t, { cfg = {}, onWs = () => {}, limits = {}, claim, vendorUrl, settle = true } = {}) {
  const wss = new WebSocketServer({ port: 0, host: '127.0.0.1' });
  await once(wss, 'listening');
  const heard = [];
  wss.on('connection', (ws) => {
    if (!settle) return;
    ws.send(JSON.stringify({ type: 'Welcome', request_id: 'rq' }));
    ws.on('message', (d, bin) => {
      if (bin) { heard.push(d); return; }
      const m = JSON.parse(String(d));
      if (m.type === 'Settings') {
        setTimeout(() => { ws.send(JSON.stringify({ type: 'SettingsApplied' })); onWs(ws); }, 100);
      }
    });
  });
  const report = {};
  let done;
  const ended = new Promise((r) => { done = r; });
  let call;
  const server = net.createServer((sock) => {
    call = handleCall(sock, {
      claim: claim || (async () => ({ ...CFG, ...cfg })),
      end: async (s, r) => { Object.assign(report, r, { session: s, socketOpen: !sock.destroyed && sock.writable, n: (report.n || 0) + 1 }); done(); },
    }, { vendorUrl: vendorUrl || `ws://127.0.0.1:${wss.address().port}`, limits: { drainMs: 1500, ...limits } });
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const phone = net.connect(server.address().port, '127.0.0.1');
  phone.on('error', () => {});
  const got = { frames: 0, voiced: 0 };
  let rest = Buffer.alloc(0);
  phone.on('data', (chunk) => {
    const d = Buffer.concat([rest, chunk]);
    let i = 0;
    while (i + 3 <= d.length) {
      const len = d.readUInt16BE(i + 1);
      if (i + 3 + len > d.length) break;
      if (d[i] === 0x10) { got.frames++; if (!d.subarray(i + 3, i + 3 + len).every((x) => x === 0)) got.voiced++; }
      i += 3 + len;
    }
    rest = d.subarray(i);
  });
  const closed = once(phone, 'close'); // only now everything the caller gets has arrived
  await once(phone, 'connect');
  const mic = setInterval(() => { if (phone.writable) phone.write(frame(0x10, Buffer.alloc(320, 1))); }, 20);
  t.after(() => { clearInterval(mic); phone.destroy(); server.close(); for (const c of wss.clients) c.terminate(); wss.close(); call?.stop('test'); });
  return { phone, closed, ended, report, got, heard, mic, wss, stop: (r) => call.stop(r), start: () => phone.write(frame(0x01, ID)) };
}
const tool = (name, args) => JSON.stringify({ type: 'FunctionCallRequest', functions: [{ id: 'f', name, arguments: JSON.stringify(args), client_side: true }] });

test('mu-law survives a round trip', () => {
  for (const v of [0, 100, -100, 5000, -5000, 32000, -32768]) {
    const b = Buffer.alloc(2); b.writeInt16LE(v);
    assert.ok(Math.abs(ulawToSlin(slinToUlaw(b)).readInt16LE(0) - v) <= Math.max(16, Math.abs(v) * 0.07), String(v));
  }
});

test('audio spoken while connecting is kept, and the caller hears the agent', async (t) => {
  const c = await setup(t, { onWs: (ws) => ws.send(Buffer.alloc(1600, 5)) });
  c.start();
  await sleep(600);
  const heard = c.heard.reduce((n, b) => n + b.length, 0) / 160;
  assert.ok(heard > 15, `heard ${heard}`);
  for (let i = 0; i < 40 && c.got.voiced < 10; i++) await sleep(50);
  assert.equal(c.got.voiced, 10);
  assert.ok(c.got.frames >= 24 && c.got.frames <= 36, `paced ${c.got.frames}`);
});

test('transfer waits for speech, then reports before closing', async (t) => {
  const c = await setup(t, { onWs: (ws) => { ws.send(Buffer.alloc(3200, 5)); ws.send(tool('transfer_call', { to: 't0000000a', summary: 'Wants a quote', topic: 'Quote', caller_name: 'Ann' })); } });
  c.start();
  await c.ended;
  assert.deepEqual([c.report.outcome, c.report.reason, c.report.requestId, c.report.socketOpen], ['t0000000a', 'transfer', 'rq', true]);
  assert.deepEqual(c.report.about, { summary: 'Wants a quote', caller_name: 'Ann', topic: 'Quote' });
  await c.closed;
  assert.equal(c.got.voiced, 20);
  assert.equal(c.report.n, 1);
});

test('a goodbye spoken after the transfer was chosen plays to its end, and the caller cannot cut it off', async (t) => {
  let sentAt = 0;
  const c = await setup(t, { limits: { drainMs: 4000, speakMs: 900, settleMs: 200 }, onWs: (ws) => {
    ws.send(tool('transfer_call', { to: 't0000000a', summary: 's', topic: 't' }));
    setTimeout(() => { sentAt = c.heard.length; ws.send(Buffer.alloc(8000, 5)); ws.send(JSON.stringify({ type: 'UserStartedSpeaking' })); }, 500);
  } });
  c.start();
  await c.ended;
  assert.equal(c.report.outcome, 't0000000a');
  await c.closed;
  assert.equal(c.got.voiced, 50);
  const late = c.heard.slice(sentAt);
  assert.ok(late.length > 5 && late.every((b) => b.every((x) => x === 0xff)), 'the vendor hears silence');
});

test('a goodbye already received plays when the vendor hangs up', async (t) => {
  const c = await setup(t, { limits: { drainMs: 4000 }, onWs: (ws) => { ws.send(Buffer.alloc(8000, 5)); ws.send(tool('end_call', { result: 'finished', summary: 's', topic: 't' })); setTimeout(() => ws.close(), 100); } });
  c.start();
  await c.ended;
  assert.deepEqual([c.report.outcome, c.report.reason], ['finished', 'done']);
  await c.closed;
  assert.equal(c.got.voiced, 50);
});

test('no goodbye does not hold up a transfer', async (t) => {
  const c = await setup(t, { limits: { drainMs: 5000, speakMs: 300, settleMs: 100 }, onWs: (ws) => ws.send(tool('transfer_call', { to: 't0000000a' })) });
  c.start();
  const from = Date.now();
  await c.ended;
  assert.ok(Date.now() - from < 1500);
});

test('a connection that fails at first is tried once more', async (t) => {
  let tries = 0;
  const wss = new WebSocketServer({ port: 0, host: '127.0.0.1', verifyClient: () => ++tries > 1 });
  await once(wss, 'listening');
  t.after(() => { for (const x of wss.clients) x.terminate(); wss.close(); });
  wss.on('connection', (ws) => {
    ws.send(JSON.stringify({ type: 'Welcome' }));
    ws.on('message', (d, bin) => { if (!bin && JSON.parse(String(d)).type === 'Settings') { ws.send('{"type":"SettingsApplied"}'); ws.send(tool('end_call', { result: 'finished' })); } });
  });
  const c = await setup(t, { vendorUrl: `ws://127.0.0.1:${wss.address().port}`, limits: { speakMs: 100 } });
  c.start();
  await c.ended;
  assert.deepEqual([tries, c.report.outcome], [2, 'finished']);
});

test('a connection that keeps failing is tried twice only', async (t) => {
  let tries = 0;
  const wss = new WebSocketServer({ port: 0, host: '127.0.0.1', verifyClient: () => { tries++; return false; } });
  await once(wss, 'listening');
  t.after(() => wss.close());
  const c = await setup(t, { vendorUrl: `ws://127.0.0.1:${wss.address().port}` });
  c.start();
  await c.ended;
  assert.deepEqual([tries, c.report.reason, c.report.seconds], [2, 'vendor_error', 0]);
});

test('a thought signature is sent back with the answer, and vendor-side actions are left alone', async (t) => {
  const answers = [];
  const c = await setup(t, { onWs: (ws) => {
    ws.on('message', (d, bin) => { if (!bin) answers.push(JSON.parse(String(d))); });
    ws.send(JSON.stringify({ type: 'FunctionCallRequest', functions: [
      { id: 'a', name: 'save_notes', arguments: '{"summary":"x"}', client_side: true, thought_signature: 'sig' },
      { id: 'b', name: 'save_notes', arguments: '{"summary":"y"}', client_side: true },
      { id: 'c', name: 'end_call', arguments: '{"result":"finished"}', client_side: false }] }));
  } });
  c.start();
  await sleep(500);
  assert.deepEqual(answers.map((x) => [x.id, x.thought_signature]), [['a', 'sig'], ['b', undefined]]);
  assert.equal(c.report.n, undefined);
});

test('a transfer that is not on the list does nothing', async (t) => {
  const c = await setup(t, { onWs: (ws) => { ws.send(tool('transfer_call', { to: 'tffffffff' })); ws.send(tool('end_call', { result: 'blocked' })); } });
  c.start();
  await c.ended;
  assert.equal(c.report.outcome, 'blocked');
});

test('a call that ends early still leaves its last words', async (t) => {
  const c = await setup(t, { onWs: (ws) => ws.send('{"type":"ConversationText","role":"user","content":"My boiler leaks"}') });
  c.start();
  await sleep(300);
  c.phone.destroy();
  await c.ended;
  assert.match(c.report.about.summary, /Caller: My boiler leaks/);
});

test('notes saved during the call survive a hang up, with the transcript', async (t) => {
  const said = (role, content) => JSON.stringify({ type: 'ConversationText', role, content });
  const c = await setup(t, { cfg: { transcript: true }, onWs: (ws) => { ws.send(said('assistant', 'Hello')); ws.send(said('user', 'My boiler leaks')); ws.send(tool('save_notes', { summary: 'Boiler leaks', topic: 'Leak', caller_name: 'Ann', urgency: 'high' })); ws.send(tool('save_notes', { summary: 'Boiler leaks, 5 Elm St', topic: 'Leak', caller_name: '' })); } });
  c.start();
  await sleep(300);
  c.phone.destroy();
  await c.ended;
  assert.deepEqual(c.report.about, { summary: 'Boiler leaks, 5 Elm St', topic: 'Leak', caller_name: 'Ann', urgency: 'high', transcript: 'Agent: Hello\nCaller: My boiler leaks' });
  const said_ = c.report.events.filter((e) => e[1] === 'said');
  assert.deepEqual(said_.map((e) => e[2]), ['agent', 'caller'], 'one time for every line, in the same order');
  assert.ok(said_.every((e) => Number.isInteger(e[0]) && e[0] >= 0));
});

test('the vendor models can be chosen', () => {
  const a = deepgramSettings({ ...CFG, models: { listen: 'nova-2', think_provider: 'anthropic', think: 'x' } }).agent;
  assert.deepEqual([a.listen.provider.model, a.think.provider], ['nova-2', { type: 'anthropic', model: 'x' }]);
  assert.equal(deepgramSettings(CFG).agent.think.provider.model, 'gpt-4o-mini');
});

test('a vendor that never connected costs nothing', async (t) => {
  const c = await setup(t, { vendorUrl: 'ws://127.0.0.1:1' });
  c.start();
  await c.ended;
  assert.equal(c.report.seconds, 0);
});

test('the caller can interrupt', async (t) => {
  const c = await setup(t, { onWs: (ws) => { ws.send(Buffer.alloc(16000, 5)); setTimeout(() => ws.send(JSON.stringify({ type: 'UserStartedSpeaking' })), 200); } });
  c.start();
  await sleep(1000);
  assert.ok(c.got.voiced < 25, `voiced ${c.got.voiced}`);
});

for (const [name, opt, reason] of [
  ['vendor refuses', { vendorUrl: 'ws://127.0.0.1:1' }, 'vendor_error'],
  ['vendor never ready', { settle: false, limits: { readyMs: 400 } }, 'vendor_slow'],
  ['vendor drops', { onWs: (ws) => ws.terminate() }, 'vendor_error'],
  ['vendor error', { onWs: (ws) => ws.send('{"type":"Error","code":"X"}') }, 'vendor_error'],
  ['vendor answers nothing', { limits: { replyMs: 200 }, onWs: (ws) => ws.send('{"type":"ConversationText","role":"user","content":"hi"}') }, 'vendor_slow'],
  ['session gone', { claim: async () => null }, 'not_claimed'],
  ['api fails', { claim: async () => { throw new Error('x'); } }, 'not_claimed'],
  ['api hangs', { claim: () => new Promise(() => {}), limits: { readyMs: 300 } }, 'bridge_slow'],
  ['unknown vendor', { cfg: { driver: '__proto__' } }, 'no_vendor'],
  ['no speech', { cfg: { silence_seconds: 0.3 } }, 'no_speech'],
  ['too long', { cfg: { max_seconds: 0.3 } }, 'too_long'],
]) {
  test(`else: ${name}`, async (t) => {
    const c = await setup(t, opt);
    c.start();
    await c.ended;
    assert.deepEqual([c.report.outcome, c.report.reason, c.report.socketOpen], ['else', reason, true]);
    await once(c.phone, 'close');
  });
}

test('stopping the service sends calls to else', async (t) => {
  const c = await setup(t);
  c.start();
  await sleep(300);
  c.stop('bridge_stopping');
  await c.ended;
  assert.deepEqual([c.report.outcome, c.report.reason], ['else', 'bridge_stopping']);
});

test('caller hang up ends the vendor and is counted', async (t) => {
  const c = await setup(t);
  c.start();
  await sleep(300);
  c.phone.destroy();
  await c.ended;
  assert.deepEqual([c.report.reason, c.report.seconds], ['caller_hung_up', 1]);
});

test('a connection that never names a call is closed and not reported', async (t) => {
  const c = await setup(t, { limits: { idMs: 200 } });
  await once(c.phone, 'close');
  assert.equal(c.report.n, undefined);
});

test('a dead phone side ends the call', async (t) => {
  const c = await setup(t, { limits: { deadSocketMs: 300 } });
  c.start();
  await sleep(100);
  clearInterval(c.mic);
  await c.ended;
  assert.equal(c.report.reason, 'no_audio');
});

const GUARD = { max: { off_topic: 1, abuse: 1, trick: 0 }, spam: true, threat: true, silent: 'else', words: ['darn', 'c++'], warning: 'Please stay polite.', wrap_seconds: 0, wrap_text: '' };
const report = (kind) => tool('report_caller', { kind });
const said = (role, content) => JSON.stringify({ type: 'ConversationText', role, content });

test('blocked words match whole words only', () => {
  const p = wordPattern(['darn', 'c++', 'grüße']);
  for (const s of ['Darn!', 'oh darn it', 'I like c++.', 'GRÜSSE grüße']) assert.ok(p.test(s), s);
  for (const s of ['darning', 'xdarn', 'c']) assert.ok(!p.test(s), s);
  assert.equal(wordPattern([]), null);
});

test('off topic is steered back, then takes the other path', async (t) => {
  const c = await setup(t, { cfg: { protection: GUARD }, limits: { goodbyeMs: 200 }, onWs: (ws) => { ws.send(report('off_topic')); setTimeout(() => ws.send(report('off_topic')), 200); } });
  c.start();
  await c.ended;
  assert.deepEqual([c.report.outcome, c.report.reason], ['else', 'off_topic']);
});

test('one report of off topic does not end the call', async (t) => {
  const c = await setup(t, { cfg: { protection: GUARD }, onWs: (ws) => ws.send(report('off_topic')) });
  c.start();
  await sleep(700);
  assert.equal(c.report.outcome, undefined);
});

test('a threat and a robot are blocked at once, unless switched off', async (t) => {
  for (const kind of ['threat', 'spam']) {
    const c = await setup(t, { cfg: { protection: GUARD }, onWs: (ws) => ws.send(report(kind)) });
    c.start();
    await c.ended;
    assert.deepEqual([c.report.outcome, c.report.reason], ['blocked', kind]);
  }
  const c = await setup(t, { cfg: { protection: { ...GUARD, spam: false } }, onWs: (ws) => ws.send(report('spam')) });
  c.start();
  await sleep(600);
  assert.equal(c.report.outcome, undefined);
});

test('a blocked word warns first, then blocks, without help from the model', async (t) => {
  const heard = [];
  const c = await setup(t, { cfg: { protection: GUARD }, limits: { goodbyeMs: 100 }, onWs: (ws) => {
    ws.on('message', (d, bin) => { if (!bin) heard.push(JSON.parse(String(d))); });
    ws.send(said('user', 'Darn it'));
    setTimeout(() => ws.send(said('user', 'darn darn')), 200);
  } });
  c.start();
  await c.ended;
  assert.deepEqual([c.report.outcome, c.report.reason], ['blocked', 'blocked_word']);
  assert.deepEqual(heard.filter((m) => m.type === 'InjectAgentMessage').map((m) => [m.message, m.behavior]), [['Please stay polite.', 'queue']]);
});

test('the wrap-up is spoken before the time limit, and again when refused', async (t) => {
  let n = 0;
  const c = await setup(t, { cfg: { max_seconds: 4, protection: { ...GUARD, wrap_seconds: 3, wrap_text: 'One minute left.' } }, onWs: (ws) => {
    ws.on('message', (d, bin) => { if (!bin && JSON.parse(String(d)).type === 'InjectAgentMessage' && ++n === 1) ws.send('{"type":"InjectionRefused"}'); });
  } });
  c.start();
  await c.ended;
  assert.equal(n, 2);
  assert.equal(c.report.reason, 'too_long');
});

test('a silent caller is blocked only when chosen and only if never heard', async (t) => {
  const quiet = { silence_seconds: 1, protection: { ...GUARD, silent: 'blocked' } };
  const a = await setup(t, { cfg: quiet });
  a.start();
  await a.ended;
  assert.deepEqual([a.report.outcome, a.report.reason], ['blocked', 'no_speech']);
  const b = await setup(t, { cfg: quiet, onWs: (ws) => { ws.send(said('user', 'Hello')); ws.send(said('assistant', 'Hi')); } });
  b.start();
  await b.ended;
  assert.deepEqual([b.report.outcome, b.report.reason], ['else', 'no_speech']);
});

const voice = (amp) => { const b = Buffer.alloc(320); for (let i = 0; i < 160; i++) b.writeInt16LE(i % 8 < 4 ? amp : -amp, i * 2); return b; };

test('reply time runs from the end of the caller speech to the first agent audio', () => {
  const q = new CallQuality(0);
  let now = 0;
  for (; now < 1000; now += 20) q.caller(voice(20), now);
  for (; now < 2000; now += 20) q.caller(voice(4000), now);
  for (; now < 2500; now += 20) q.caller(voice(20), now);
  q.said(2500);
  q.received(3000);
  q.played(0, 3180);
  q.received(3500); // the speech ran dry in the middle of a sentence
  q.played(3, 3520);
  q.sentenceDone();
  const s = q.snapshot();
  assert.deepEqual([s.reply_ms, s.turns, s.first_ms, s.pauses, s.pause_ms, s.jitter_ms, s.received_pct], [1200, 1, 3180, 1, 320, 0, 100]);
  assert.ok(s.level_db < -15 && s.level_db > -22, String(s.level_db));
  assert.ok(s.caller_talk_ms > 900 && s.caller_talk_ms <= 1000);
});

test('speech that was still playing is not taken for the answer, and late words count as a slow answer', () => {
  const talk = (q, from, to) => { for (let now = from; now < to; now += 20) q.caller(voice(now < from + 200 ? 20 : 4000), now); };
  const q = new CallQuality(0);
  talk(q, 0, 2000);
  q.said(2500);
  q.played(1, 2510); // the greeting goes on
  assert.equal(q.snapshot().reply_ms, null);
  q.received(3000, 2);
  q.played(1, 3020);
  q.played(0, 3040);
  q.played(0, 3060);
  assert.equal(q.snapshot().reply_ms, 1080);
  const late = new CallQuality(0);
  talk(late, 0, 2000);
  late.said(10000);
  late.received(10010);
  late.played(0, 10020);
  assert.equal(late.snapshot().reply_ms, 8040);
  const unknown = new CallQuality(0);
  unknown.said(5000);
  unknown.received(5001);
  unknown.played(0, 5002);
  assert.equal(unknown.snapshot().reply_ms, null);
});

test('steady noise is not speech, silence suppression is not jitter, loud audio is clipped', () => {
  const q = new CallQuality(0);
  for (let now = 0; now < 4000; now += 20) q.caller(voice(1200), now);
  q.caller(voice(1200), 9000);
  const talk = q.snapshot().caller_talk_ms;
  assert.equal(q.snapshot().jitter_ms, 0);
  assert.equal(q.snapshot().gap_max_ms, 5020);
  for (let now = 9020; now < 10000; now += 20) q.caller(voice(32700), now);
  assert.ok(q.snapshot().clip_permille > 100);
  assert.ok(talk < 4100);
});

test('quality of a call is reported', async (t) => {
  const c = await setup(t, { onWs: (ws) => {
    ws.send(Buffer.alloc(1600, 5));
    for (const x of [{ type: 'LatencyReport', tts_latency: 0.1 }, { type: 'LatencyReport', ttt_token_latency: '0.46' }, { type: 'LatencyReport', total_latency: 0.62 }, { type: 'Warning', code: 'SLOW_THINK_REQUEST' }, { type: 'AgentAudioDone' }]) ws.send(JSON.stringify(x));
    setTimeout(() => ws.send(JSON.stringify({ type: 'ConversationText', role: 'user', content: 'hi' })), 300);
    setTimeout(() => ws.send(Buffer.alloc(1600, 5)), 700);
  } });
  c.start();
  await sleep(1300);
  c.phone.destroy();
  await c.ended;
  const q = c.report.quality;
  assert.deepEqual([q.tts_ms, q.llm_ms, q.vendor_ms, q.warnings, q.turns, q.tries, q.pauses, q.error], [100, 460, 620, ['SLOW_THINK_REQUEST'], 1, 1, 0, '']);
  assert.ok(q.reply_ms >= 350 && q.reply_ms < 600, String(q.reply_ms));
  assert.ok(q.claim_ms <= q.connect_ms && q.connect_ms <= q.ready_ms && q.ready_ms <= q.first_ms);
  assert.ok(q.rtt_ms !== null && q.rtt_ms < 100);
});

test('a failed call says why', async (t) => {
  const c = await setup(t, { onWs: (ws) => ws.send('{"type":"Error","code":"FAILED_TO_THINK"}') });
  c.start();
  await c.ended;
  assert.equal(c.report.quality.error, 'FAILED_TO_THINK');
});

test('actions that cannot be undone wait until the caller has finished', () => {
  const f = deepgramSettings(CFG).agent.think.functions;
  assert.ok(f.every((x) => !('final' in x)));
  assert.deepEqual(Object.fromEntries(f.map((x) => [x.name, x.defer_until_eot === true])), { save_notes: false, end_call: true, report_caller: true, transfer_call: true });
});

test('the voice and listening family choose the right version', () => {
  const s = (o) => deepgramSettings({ ...CFG, ...o });
  assert.deepEqual(s({ voice: 'flux-artur-pt', language: 'pt' }).agent.speak.provider, { type: 'deepgram', version: 'v2', model: 'flux-artur-pt' });
  assert.equal(s({ voice: 'aura-2-thalia-en' }).agent.speak.provider.version, 'v1');
  assert.deepEqual(s({ language: 'pt-BR', models: { listen: 'flux-general-multi' } }).agent.listen.provider, { type: 'deepgram', version: 'v2', model: 'flux-general-multi', language_hints: ['pt'] });
  assert.deepEqual(s({ language: 'pl', models: { listen: 'flux-general-multi' } }).agent.listen.provider, { type: 'deepgram', model: 'nova-3', language: 'pl' });
  assert.equal(s({ keep_private: true }).mip_opt_out, true);
  assert.ok(!('mip_opt_out' in s({})));
});

test('a goodbye is taken back when the caller goes on talking, being blocked is not', async (t) => {
  const run = async (result) => {
    const c = await setup(t, { limits: { drainMs: 600, speakMs: 300, settleMs: 100 }, onWs: (ws) => {
      ws.send(tool('end_call', { result }));
      setTimeout(() => ws.send(JSON.stringify({ type: 'FunctionCallCancelled', functions: [{ id: 'f', name: 'end_call' }] })), 100);
    } });
    c.start();
    return Promise.race([c.ended.then(() => 'ended'), sleep(1300).then(() => 'talking')]);
  };
  assert.equal(await run('finished'), 'talking');
  assert.equal(await run('blocked'), 'ended');
});
