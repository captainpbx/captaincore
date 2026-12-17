/** Deepgram Voice Agent. Contract: agent-vendors.js. */
import { vendorSocket } from './agent-socket.js';

const LATENCY = { stt_latency: 'stt', ttt_token_latency: 'llm', tts_latency: 'tts', total_latency: 'total' };
const DEEPGRAM_URL = 'wss://agent.deepgram.com/v1/agent/converse';

// Languages the turn-aware listening model knows; others use nova-3.
const FLUX_LANGUAGES = ['en', 'es', 'fr', 'de', 'hi', 'ru', 'pt', 'ja', 'it', 'nl'];

function listenWith(model, language) {
  const short = String(language || 'en').slice(0, 2);
  if (model === 'flux-general-multi' && FLUX_LANGUAGES.includes(short)) return { type: 'deepgram', version: 'v2', model, language_hints: [short] };
  if (model === 'flux-general-en' && short === 'en') return { type: 'deepgram', version: 'v2', model };
  return { type: 'deepgram', model: !model || model.startsWith('flux-') ? 'nova-3' : model, language };
}

function speakWith(voice) {
  // The two voice families live behind different versions of the same service.
  return { type: 'deepgram', version: voice.startsWith('flux-') ? 'v2' : 'v1', model: voice };
}

export function deepgramSettings(cfg) {
  const models = cfg.models || {};
  // The vendor starts to answer before it is sure the caller has finished. Notes may be early; everything else must wait.
  const functions = cfg.functions.map(({ final, ...f }) => (final ? { ...f, defer_until_eot: true } : f));
  return {
    type: 'Settings',
    ...(cfg.keep_private ? { mip_opt_out: true } : {}),
    audio: {
      input: { encoding: 'mulaw', sample_rate: 8000 },
      output: { encoding: 'mulaw', sample_rate: 8000, container: 'none' },
    },
    agent: {
      listen: { provider: listenWith(models.listen, cfg.language) },
      think: { provider: { type: models.think_provider || 'open_ai', model: models.think || 'gpt-4o-mini' }, prompt: cfg.prompt, functions },
      speak: { provider: speakWith(cfg.voice || 'aura-2-thalia-en') },
      ...(cfg.greeting ? { greeting: cfg.greeting } : {}),
    },
  };
}

export function connectDeepgram(cfg, on, options) {
  const line = vendorSocket(options.vendorUrl || DEEPGRAM_URL, { Authorization: `Token ${cfg.api_key}` }, on, {
    audio: (data) => on.audio(data),
    text: (m) => {
      switch (m.type) {
        case 'Welcome':
          if (typeof m.request_id === 'string') on.requestId(m.request_id);
          line.json(deepgramSettings(cfg));
          break;
        case 'InjectionRefused': on.refused(); break;
        case 'SettingsApplied': on.ready(); break;
        case 'UserStartedSpeaking': on.interrupt(); break;
        case 'ConversationText': (m.role === 'user' ? on.user : on.agent)(String(m.content ?? '')); break;
        case 'FunctionCallRequest':
          for (const f of Array.isArray(m.functions) ? m.functions : []) {
            if (f.client_side === false) continue;
            let args = {};
            try { args = JSON.parse(f.arguments || '{}'); } catch { /* treated as no arguments */ }
            on.tool({ id: f.id, name: f.name, args: args && typeof args === 'object' ? args : {}, signature: f.thought_signature });
          }
          break;
        case 'FunctionCallCancelled':
          for (const f of Array.isArray(m.functions) ? m.functions : []) on.cancelled(f?.id);
          break;
        case 'AgentAudioDone': on.done(); break;
        case 'LatencyReport':
          for (const [field, part] of Object.entries(LATENCY)) if (m[field] !== undefined) on.latency(part, Number(m[field]) * 1000);
          break;
        case 'Warning': on.warning(m.code); break;
        case 'Error': line.fail('vendor_error', m.code, m.description); break;
        default:
      }
    },
  });

  return {
    send: (ulaw) => line.audio(ulaw),
    answer: (call, content) => line.json({ type: 'FunctionCallResponse', id: call.id, name: call.name, content, ...(call.signature ? { thought_signature: call.signature } : {}) }),
    say: (message) => line.json({ type: 'InjectAgentMessage', behavior: 'queue', message }),
    tell: (content) => line.json({ type: 'InjectUserMessage', content }),
    close: () => line.close(),
  };
}
