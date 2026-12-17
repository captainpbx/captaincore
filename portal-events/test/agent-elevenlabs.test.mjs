// node --test test/
import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { once } from 'node:events';
import { WebSocketServer } from 'ws';
import { connectElevenLabs, elevenLabsStart } from '../agent-elevenlabs.js';

const CFG = { driver: 'elevenlabs', api_key: 'secret', vendor_agent: 'agent_1', language: 'en', voice: 'v1', greeting: 'Hi {{name}}', prompt: 'Be kind. {{x}}',
  functions: [{ name: 'end_call', description: 'e', parameters: {}, final: true }, { name: 'report_caller', description: 'r', parameters: {} }, { name: 'transfer_call', description: 'Choices: t1 = Sales', parameters: {} }] };
const sleep = (ms) => new Promise((r) => { setTimeout(r, ms); });

/** A vendor with a sign address and a conversation socket. */
async function vendor(t, { sign = 200, onStart = () => {}, refuse = false } = {}) {
  const seen = { signs: 0, keys: [], messages: [] };
  const wss = new WebSocketServer({ noServer: true });
  const server = http.createServer((req, res) => {
    seen.signs++;
    seen.keys.push(req.headers['xi-api-key']);
    res.writeHead(sign, { 'content-type': 'application/json' });
    res.end(JSON.stringify({ signed_url: `ws://127.0.0.1:${server.address().port}/talk?n=${seen.signs}` }));
  });
  server.on('upgrade', (req, sock, head) => wss.handleUpgrade(req, sock, head, (ws) => {
    seen.wsKey = req.headers['xi-api-key'];
    if (refuse) { ws.close(3000, 'not available'); return; }
    ws.on('message', (d) => {
      const m = JSON.parse(String(d));
      seen.messages.push(m);
      if (m.type === 'conversation_initiation_client_data') {
        const send = (o) => ws.send(JSON.stringify(o));
        send({ type: 'conversation_initiation_metadata', conversation_initiation_metadata_event: { conversation_id: 'conv_1', agent_output_audio_format: 'ulaw_8000', user_input_audio_format: 'ulaw_8000' } });
        onStart(send);
      }
    });
  }));
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => { for (const c of wss.clients) c.terminate(); server.close(); server.closeAllConnections(); });
  const calls = [];
  const on = Object.fromEntries(['open', 'ready', 'audio', 'done', 'interrupt', 'hearing', 'user', 'agent', 'corrected', 'tool', 'closed', 'requestId', 'rtt'].map((name) => [name, (...a) => { calls.push([name, ...a]); }]));
  const names = (n) => calls.filter((c) => c[0] === n).map((c) => c.slice(1));
  return { seen, calls, names, connect: (cfg = {}) => connectElevenLabs({ ...CFG, ...cfg }, on, { signUrl: `http://127.0.0.1:${server.address().port}/sign` }) };
}
const audio = (id, byte) => ({ type: 'audio', audio_event: { event_id: id, audio_base_64: Buffer.alloc(8, byte).toString('base64') } });

test('a call carries its own words, with nothing left to fill in', () => {
  const m = elevenLabsStart(CFG);
  const { prompt } = m.conversation_config_override.agent.prompt;
  assert.ok(!JSON.stringify(m).includes('{{'));
  assert.match(prompt, /Choices: t1 = Sales/);
  assert.ok(!('first_message' in m.conversation_config_override.agent));
  assert.equal(m.dynamic_variables.greeting, 'Hi { {name} }');
  assert.deepEqual(m.conversation_config_override.tts, { model_id: 'eleven_v4_turbo', voice_id: 'v1' });
});

test('actions this call does not have are forbidden in words', () => {
  const { prompt } = elevenLabsStart({ ...CFG, functions: [CFG.functions[0]] }).conversation_config_override.agent.prompt;
  assert.match(prompt, /Never use transfer_call/);
  assert.match(prompt, /Never use report_caller/);
});

test('the fast voice has one version for English and one for the rest', () => {
  const model = (language) => elevenLabsStart({ ...CFG, speech: 'flash', language }).conversation_config_override.tts.model_id;
  assert.deepEqual([model('en'), model('en-GB'), model('de')], ['eleven_flash_v2', 'eleven_flash_v2', 'eleven_flash_v2_5']);
  assert.equal(elevenLabsStart({ ...CFG, language: 'pt-BR' }).conversation_config_override.agent.language, 'pt-br');
});

test('the key goes to the sign address only, and the address is used again', async (t) => {
  const v = await vendor(t);
  const a = v.connect({ vendor_agent: 'again' });
  await sleep(150);
  const b = v.connect({ vendor_agent: 'again' });
  await sleep(150);
  assert.equal(v.seen.signs, 1);
  assert.deepEqual(v.seen.keys, ['secret']);
  assert.equal(v.seen.wsKey, undefined);
  assert.deepEqual(v.names('requestId'), [['conv_1'], ['conv_1']]);
  assert.equal(v.names('ready').length, 2);
  a.close(); b.close();
});

test('a refused address is not used again', async (t) => {
  const v = await vendor(t, { refuse: true });
  v.connect({ vendor_agent: 'refused' });
  await sleep(150);
  v.connect({ vendor_agent: 'refused' });
  await sleep(150);
  assert.equal(v.seen.signs, 2);
  assert.deepEqual(v.names('closed'), [['vendor_error', 'WS_3000', 'not available'], ['vendor_error', 'WS_3000', 'not available']]);
});

test('a wrong key is reported once, without the key', async (t) => {
  const v = await vendor(t, { sign: 401 });
  v.connect({ vendor_agent: 'wrongkey' });
  await sleep(150);
  assert.deepEqual(v.names('closed'), [['vendor_error', 'HTTP_401', '']]);
});

test('a call that ends while the address is fetched never connects', async (t) => {
  const v = await vendor(t);
  v.connect({ vendor_agent: 'early' }).close();
  await sleep(150);
  assert.equal(v.seen.messages.length, 0);
  assert.equal(v.names('open').length, 0);
});

test('speech that was cut off is not heard, the next answer is', async (t) => {
  const v = await vendor(t, { onStart: (send) => {
    send(audio(1, 1));
    send({ type: 'interruption', interruption_event: { event_id: 1 } });
    send(audio(1, 2));
    send({ type: 'agent_response_correction', agent_response_correction_event: { corrected_agent_response: 'We are' } });
    send(audio(2, 3));
    send({ type: 'agent_response_complete' });
  } });
  const c = v.connect({ vendor_agent: 'cut' });
  await sleep(200);
  assert.deepEqual(v.names('audio').map(([b]) => b[0]), [1, 3]);
  assert.equal(v.names('interrupt').length, 1);
  assert.deepEqual(v.names('corrected'), [['We are']]);
  assert.equal(v.names('done').length, 1);
  c.close();
});

test('somebody who talks for long is not silent', async (t) => {
  const v = await vendor(t, { onStart: (send) => {
    for (const n of [0.1, 0.95]) send({ type: 'vad_score', vad_score_event: { vad_score: n } });
  } });
  const c = v.connect({ vendor_agent: 'vad' });
  await sleep(150);
  assert.equal(v.names('hearing').length, 1);
  c.close();
});

test('pings, actions and caller audio', async (t) => {
  const v = await vendor(t, { onStart: (send) => {
    send({ type: 'ping', ping_event: { event_id: 7 } });
    send({ type: 'client_tool_call', client_tool_call: { tool_name: 'end_call', tool_call_id: 'c1', parameters: { result: 'finished' }, expects_response: true } });
  } });
  const c = v.connect({ vendor_agent: 'tools' });
  await sleep(150);
  const [[call]] = v.names('tool');
  assert.deepEqual([call.id, call.name, call.args], ['c1', 'end_call', { result: 'finished' }]);
  c.answer(call, 'ok');
  for (let i = 0; i < 4; i++) c.send(Buffer.alloc(160, i));
  c.say('We have to stop "now" {{x}}');
  await sleep(100);
  const of = (type) => v.seen.messages.filter((m) => m.type === type);
  assert.deepEqual(of('pong'), [{ type: 'pong', event_id: 7 }]);
  assert.deepEqual(of('client_tool_result'), [{ type: 'client_tool_result', tool_call_id: 'c1', result: 'ok', is_error: false }]);
  const sound = v.seen.messages.filter((m) => m.user_audio_chunk);
  assert.equal(sound.length, 1);
  assert.equal(Buffer.from(sound[0].user_audio_chunk, 'base64').length, 480);
  assert.match(of('user_message')[0].text, /We have to stop/);
  c.close();
});

test('no line at the vendor ends the attempt at once', async (t) => {
  const v = await vendor(t, { onStart: (send) => send({ type: 'queue_status' }) });
  v.connect({ vendor_agent: 'full' });
  await sleep(150);
  assert.deepEqual(v.names('closed'), [['vendor_error', 'VENDOR_FULL', '']]);
});
