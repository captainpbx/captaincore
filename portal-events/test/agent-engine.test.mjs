// The engine with vendors that do not exist: nothing here may depend on a real one.
import test from 'node:test';
import assert from 'node:assert/strict';
import net from 'node:net';
import { once } from 'node:events';
import { frame, handleCall } from '../agent-call.js';

const ID = Buffer.from('0123456789abcdef0123456789abcdef', 'hex');
const CFG = { driver: 'one', api_key: 'k', language: 'en', greeting: 'Hi', prompt: 'Be kind.', transcript: true, max_seconds: 60, silence_seconds: 30, resume_text: 'Sorry, I am back.',
  transfers: [{ key: 't0000000a', name: 'Sales', when: '' }], clips: { wait: Buffer.alloc(640, 7).toString('base64') } };
const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });

/** plan(on, spec, n) drives connection number n. */
function vendor(plan) {
  const seen = [];
  const make = (spec, on) => {
    const n = seen.push(spec) - 1;
    const line = { send() {}, say() {}, close() { spec.closed = true; }, answer() {} };
    setImmediate(() => plan(on, spec, n));
    return line;
  };
  return { make, seen };
}

async function call(t, vendors, { cfg = {}, limits = {}, result } = {}) {
  let done;
  const ended = new Promise((r) => { done = r; });
  let c;
  const order = [];
  const server = net.createServer((sock) => {
    c = handleCall(sock, {
      claim: async () => ({ ...CFG, ...cfg }),
      end: async (s, r) => { order.push('end'); done(r); if (result) await sleep(1500); },
      ...(result ? { result: async () => { order.push('result'); return true; } } : {}),
    }, { vendors, limits: { retryMs: 10, drainMs: 1500, speakMs: 100, settleMs: 100, ...limits } });
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const phone = net.connect(server.address().port, '127.0.0.1');
  phone.on('error', () => {});
  phone.resume();
  await once(phone, 'connect');
  phone.write(frame(0x01, ID));
  const mic = setInterval(() => { if (phone.writable) phone.write(frame(0x10, Buffer.alloc(320))); }, 20);
  t.after(() => { clearInterval(mic); phone.destroy(); server.close(); c?.stop('test'); });
  return { ended, phone, order };
}
const names = (r) => r.events.map((e) => e[1]);
const talkThenDrop = (on, reason = 'vendor_error') => { on.open(); on.ready(); on.user('My boiler <b>leaks</b>'); on.agent('Where is it?'); setTimeout(() => on.closed(reason, 'GONE'), 30); };

test('a lost connection is made again and the new one knows what was said', async (t) => {
  const v = vendor((on, spec, n) => {
    if (n === 0) talkThenDrop(on);
    else { on.open(); on.ready(); on.tool({ id: 1, name: 'end_call', args: { result: 'finished', summary: 's' } }); }
  });
  const r = await (await call(t, { one: v.make })).ended;
  assert.deepEqual([v.seen.length, r.outcome, r.used.length], [2, 'finished', 2]);
  assert.equal(v.seen[1].greeting, 'Sorry, I am back.');
  assert.match(v.seen[1].prompt, /Be kind\.[\s\S]*<call_so_far>\nCaller: My boiler  b leaks /);
  assert.ok(names(r).includes('lost') && names(r).includes('clip') && names(r).includes('retry'));
  assert.ok(!JSON.stringify(r.events).includes('boiler'), 'events never hold what was said');
});

test('a second loss goes to a person', async (t) => {
  const v = vendor((on) => talkThenDrop(on));
  const r = await (await call(t, { one: v.make })).ended;
  assert.deepEqual([v.seen.length, r.outcome, r.reason], [2, 'else', 'vendor_error']);
});

test('the standby vendor takes over with its own key, before or during the call', async (t) => {
  for (const before of [true, false]) {
    const one = vendor((on) => (before ? on.closed('vendor_error', 'HTTP_401') : talkThenDrop(on, 'vendor_slow')));
    const two = vendor((on) => { on.open(); on.requestId('rq-2'); on.ready(); on.tool({ id: 1, name: 'transfer_call', args: { to: 't0000000a' } }); });
    const r = await (await call(t, { one: one.make, two: two.make }, { cfg: { standby: [{ driver: 'two', api_key: 'k2', voice: '' }] } })).ended;
    assert.deepEqual([one.seen.length, two.seen.length, two.seen[0].api_key, r.outcome], [1, 1, 'k2', 't0000000a']);
    assert.deepEqual(r.used.map((u) => u.driver), before ? ['two'] : ['one', 'two']);
    assert.equal(r.requestId, 'rq-2');
    assert.ok(names(r).includes('standby'));
  }
});

test('a vendor that never gets ready is replaced, and its late words are ignored', async (t) => {
  let late;
  const one = vendor((on) => { on.open(); late = on; });
  const two = vendor((on) => { on.open(); on.ready(); late.ready(); late.audio(Buffer.alloc(160)); late.closed('vendor_error', 'LATE'); setTimeout(() => on.tool({ id: 1, name: 'end_call', args: { result: 'finished' } }), 50); });
  const r = await (await call(t, { one: one.make, two: two.make }, { cfg: { standby: [{ driver: 'two', api_key: 'k2' }] }, limits: { readyMs: 200 } })).ended;
  assert.deepEqual([r.outcome, one.seen[0].closed], ['finished', true]);
});

test('several slow answers in a row hand the caller to a person', async (t) => {
  const v = vendor(async (on) => {
    on.open(); on.ready();
    for (let i = 0; i < 4; i++) { on.user('hello'); await sleep(120); on.audio(Buffer.alloc(160, 5)); on.done(); await sleep(60); }
  });
  const r = await (await call(t, { one: v.make }, { cfg: { slow_answers: 2 }, limits: { slowMs: 100 } })).ended;
  assert.deepEqual([r.outcome, r.reason], ['else', 'too_slow']);
  assert.equal(names(r).filter((e) => e === 'answered').length, 2);
});

test('slow answers are only counted when asked for, and one quick answer starts over', async (t) => {
  const v = vendor(async (on) => {
    on.open(); on.ready();
    for (const ms of [120, 5, 120]) { on.user('hello'); await sleep(ms); on.audio(Buffer.alloc(160, 5)); on.done(); await sleep(60); }
    on.tool({ id: 1, name: 'end_call', args: { result: 'finished' } });
  });
  const r = await (await call(t, { one: v.make }, { cfg: { slow_answers: 2 }, limits: { slowMs: 100 } })).ended;
  assert.equal(r.outcome, 'finished');
});

test('the organization sets how long a caller waits, and hears a word meanwhile', async (t) => {
  const v = vendor((on) => { on.open(); on.ready(); on.user('hello'); });
  const r = await (await call(t, { one: v.make }, { cfg: { max_wait_seconds: 0.4 }, limits: { waitMs: 100 } })).ended;
  assert.equal(r.reason, 'vendor_slow');
  assert.deepEqual(r.events.filter((e) => e[1] === 'clip').map((e) => e[2]), ['wait']);
});

test('the phone system does not wait for the database', async (t) => {
  const v = vendor((on) => { on.open(); on.ready(); on.tool({ id: 1, name: 'end_call', args: { result: 'finished' } }); });
  const c = await call(t, { one: v.make }, { cfg: { asks_bridge: true }, result: true });
  await c.ended;
  const from = Date.now();
  await once(c.phone, 'close');
  assert.ok(Date.now() - from < 1200, 'closed before the report was saved');
  assert.deepEqual([...c.order].sort(), ['end', 'result']);
});

/** A vendor that can be told something, and what it does then. */
const told = (says, reply) => (spec, on) => {
  setImmediate(() => { on.open(); on.ready(); says(on); });
  return { send() {}, say() {}, answer() {}, close() { spec.closed = true; }, tell: (text) => { assert.match(text, /save_notes/); reply(on); } };
};
const notes = (on, summary) => on.tool({ id: 9, name: 'save_notes', args: { summary, topic: 'Boiler' } });

test('when the caller hangs up the agent still writes its summary', async (t) => {
  const c = await call(t, { one: told((on) => { notes(on, 'Early.'); on.user('Come on Monday'); }, (on) => { on.agent('Goodbye'); on.audio(Buffer.alloc(160)); setTimeout(() => notes(on, 'Leak, come Monday.'), 50); }) });
  await sleep(150);
  c.phone.write(frame(0x00));
  const r = await c.ended;
  assert.deepEqual([r.reason, r.about.summary, r.about.topic], ['caller_hung_up', 'Leak, come Monday.', 'Boiler']);
  assert.ok(!r.about.transcript.includes('Goodbye'), 'nobody heard it');
});

test('no summary after a hang up: the last words are kept, and nothing waits for long', async (t) => {
  for (const reply of [() => {}, (on) => on.closed('vendor_error', 'GONE')]) {
    const c = await call(t, { one: told((on) => on.user('My boiler leaks'), reply) }, { limits: { notesMs: 200 } });
    await sleep(150);
    c.phone.destroy();
    const r = await c.ended;
    assert.match(r.about.summary, /Last words:\nCaller: My boiler leaks/);
    assert.equal(r.outcome, 'finished');
  }
});

test('no question is asked when the notes are complete or nobody spoke', async (t) => {
  for (const says of [() => {}, (on) => { on.user('Hi'); notes(on, 'All of it.'); }]) {
    const c = await call(t, { one: told(says, () => assert.fail('asked')) });
    await sleep(150);
    c.phone.destroy();
    assert.equal((await c.ended).reason, 'caller_hung_up');
  }
});
