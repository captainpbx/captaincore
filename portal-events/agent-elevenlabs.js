/**
 * ElevenLabs voice agents. Contract: agent-vendors.js.
 * The server made one agent on the account (ElevenLabsVendor.php); everything about this call is sent
 * when the conversation starts.
 */
import { vendorSocket } from './agent-socket.js';

const SIGN_URL = 'https://api.elevenlabs.io/v1/convai/conversation/get-signed-url';
const SIGN_MS = 2500;
const FRESH_MS = 600000; // an address works for 15 minutes; a new one is fetched in the background before that
const TALKING = 0.7;
const PACK = 480; // 60 ms of caller audio per message

/** Double braces are placeholders there, and an unknown one ends the call. */
const plain = (text) => String(text ?? '').replace(/\{(?=\{)/g, '{ ').replace(/\}(?=\})/g, '} ');

/** Their actions are fixed for all calls, so the instructions say what this call allows. */
function actionRules(cfg) {
  const have = cfg.functions.map((f) => f.name);
  const transfer = cfg.functions.find((f) => f.name === 'transfer_call');
  return `\n- ${transfer ? `transfer_call: ${transfer.description}` : 'You cannot transfer this call. Never use transfer_call or promise a transfer.'}${
    have.includes('report_caller') ? '' : '\n- Never use report_caller.'}`;
}

export function elevenLabsStart(cfg) {
  const language = String(cfg.language || 'en').toLowerCase().startsWith('pt-br') ? 'pt-br' : String(cfg.language || 'en').slice(0, 2).toLowerCase();
  // The fast model has one version for English and one for everything else; the wrong one is refused.
  const model = cfg.speech !== 'flash' ? 'eleven_v4_turbo' : language === 'en' ? 'eleven_flash_v2' : 'eleven_flash_v2_5';
  return {
    type: 'conversation_initiation_client_data',
    dynamic_variables: { greeting: plain(cfg.greeting) },
    conversation_config_override: {
      agent: {
        prompt: { prompt: plain(cfg.prompt + actionRules(cfg)) },
        language,
      },
      tts: { model_id: model, ...(cfg.voice ? { voice_id: cfg.voice } : {}) },
    },
  };
}

const addresses = new Map(); // by agent: { key, at, url }

async function sign(cfg, signUrl) {
  const r = await fetch(`${signUrl}?agent_id=${encodeURIComponent(cfg.vendor_agent || '')}`, { headers: { 'xi-api-key': cfg.api_key }, signal: AbortSignal.timeout(SIGN_MS) })
    .catch(() => { throw new Error('SIGN_FAILED'); });
  if (!r.ok) throw new Error(`HTTP_${r.status}`);
  const url = (await r.json().catch(() => ({}))).signed_url;
  if (typeof url !== 'string') throw new Error('SIGN_FAILED');
  addresses.set(cfg.vendor_agent, { key: cfg.api_key, at: Date.now(), url });
  return url;
}

/** Only a signed address may connect. Getting one takes half a second, so it is kept for the next calls. */
function address(cfg, signUrl) {
  const have = addresses.get(cfg.vendor_agent);
  const age = have && have.key === cfg.api_key ? Date.now() - have.at : Infinity;
  if (age > FRESH_MS) return sign(cfg, signUrl);
  if (age > FRESH_MS / 2) sign(cfg, signUrl).catch(() => {});
  return have.url;
}

export function connectElevenLabs(cfg, on, options) {
  let mic = [];
  let size = 0;
  let started = false;
  let cut = -1; // everything up to this event was interrupted and must not be heard
  const handlers = {
    ...on,
    closed: (reason, code, words) => {
      if (!started) addresses.delete(cfg.vendor_agent); // it may be the address; the next try gets a new one
      on.closed(reason, code, words);
    },
  };
  const line = vendorSocket(options.vendorUrl || address(cfg, options.signUrl || SIGN_URL), {}, handlers, {
    opened: () => line.json(elevenLabsStart(cfg)),
    text: (m) => {
      switch (m.type) {
        case 'conversation_initiation_metadata': {
          const e = m.conversation_initiation_metadata_event || {};
          started = true;
          if (typeof e.conversation_id === 'string') on.requestId(e.conversation_id);
          if ([e.agent_output_audio_format, e.user_input_audio_format].some((f) => f && f !== 'ulaw_8000')) line.fail('vendor_error', 'AUDIO_FORMAT');
          else on.ready();
          break;
        }
        case 'ping':
          line.json({ type: 'pong', event_id: m.ping_event?.event_id });
          break;
        case 'audio':
          if (typeof m.audio_event?.audio_base_64 !== 'string' || m.audio_event.event_id <= cut) break;
          on.audio(Buffer.from(m.audio_event.audio_base_64, 'base64'));
          if (m.audio_event.is_final) on.done();
          break;
        case 'interruption':
          cut = Math.max(cut, Number(m.interruption_event?.event_id ?? -1));
          on.interrupt();
          break;
        // The words come only when the caller has finished; until then this tells that somebody is talking.
        case 'vad_score': if (m.vad_score_event?.vad_score >= TALKING) on.hearing(); break;
        case 'user_transcript': on.user(String(m.user_transcription_event?.user_transcript ?? '')); break;
        case 'agent_response': on.agent(String(m.agent_response_event?.agent_response ?? '').trim()); break;
        case 'agent_response_correction': on.corrected(String(m.agent_response_correction_event?.corrected_agent_response ?? '').trim()); break;
        case 'agent_response_complete': on.done(); break;
        case 'client_tool_call': {
          const c = m.client_tool_call || {};
          on.tool({ id: c.tool_call_id, name: c.tool_name, args: c.parameters && typeof c.parameters === 'object' ? c.parameters : {}, silent: c.expects_response === false });
          break;
        }
        case 'queue_status': line.fail('vendor_error', 'VENDOR_FULL'); break;
        case 'client_error': line.fail('vendor_error', m.error_event?.error_name || 'CLIENT_ERROR', m.error_event?.message); break;
        default:
      }
    },
  });

  return {
    send: (ulaw) => {
      mic.push(ulaw);
      size += ulaw.length;
      if (size < PACK) return;
      line.audio(JSON.stringify({ user_audio_chunk: Buffer.concat(mic).toString('base64') }));
      mic = [];
      size = 0;
    },
    answer: (call, result) => { if (!call.silent) line.json({ type: 'client_tool_result', tool_call_id: call.id, result, is_error: false }); },
    // There is no way to speak fixed words, so the agent is asked to.
    say: (text) => line.json({ type: 'user_message', text: `(Message from the phone system, not from the caller. Say exactly this and nothing else: "${plain(text)}")` }),
    tell: (text) => line.json({ type: 'user_message', text }),
    close: () => line.close(),
  };
}
