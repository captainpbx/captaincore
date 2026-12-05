/** Deepgram Voice Agent. Contract: agent-vendors.js. */
import WebSocket from 'ws';
import { agentFunctions } from './agent-functions.js';

const OPEN_MS = 2000;
const PING_MS = 10000;
const LATENCY = { stt_latency: 'stt', ttt_token_latency: 'llm', tts_latency: 'tts', total_latency: 'total' };
const MAX_BACKLOG = 64 * 1024; // eight seconds of audio the vendor has not taken

const DEEPGRAM_URL = 'wss://agent.deepgram.com/v1/agent/converse';

export function deepgramSettings(cfg) {
  const models = cfg.models || {};
  return {
    type: 'Settings',
    audio: {
      input: { encoding: 'mulaw', sample_rate: 8000 },
      output: { encoding: 'mulaw', sample_rate: 8000, container: 'none' },
    },
    agent: {
      listen: { provider: { type: 'deepgram', model: models.listen || 'nova-3', language: cfg.language } },
      think: { provider: { type: models.think_provider || 'open_ai', model: models.think || 'gpt-4o-mini' }, prompt: cfg.prompt, functions: agentFunctions(cfg) },
      speak: { provider: { type: 'deepgram', model: cfg.voice || 'aura-2-thalia-en' } },
      ...(cfg.greeting ? { greeting: cfg.greeting } : {}),
    },
  };
}

export function connectDeepgram(cfg, on, options) {
  const ws = new WebSocket(options.vendorUrl || DEEPGRAM_URL, {
    headers: { Authorization: `Token ${cfg.api_key}` },
    handshakeTimeout: OPEN_MS,
    maxPayload: 4 << 20,
  });
  let closed = false;
  let pinged = 0;
  const ping = () => {
    if (ws.readyState !== WebSocket.OPEN) return;
    pinged = Date.now();
    ws.ping();
  };
  let pinger = null;
  const stopPing = () => clearInterval(pinger);
  ws.on('open', () => {
    on.open();
    pinger = setInterval(ping, PING_MS);
    ping();
  });
  ws.on('pong', () => {
    if (pinged) on.rtt(Date.now() - pinged);
    pinged = 0;
  });
  const close = (reason, code = '') => {
    if (closed) return;
    closed = true;
    stopPing();
    try { ws.terminate(); } catch { /* already closed */ }
    on.closed(reason, code);
  };
  ws.on('message', (data, binary) => {
    if (closed) return;
    if (binary) {
      on.audio(data);
      return;
    }
    let m;
    try { m = JSON.parse(String(data)); } catch { return; }
    switch (m?.type) {
      case 'Welcome':
        if (typeof m.request_id === 'string') on.requestId(m.request_id);
        ws.send(JSON.stringify(deepgramSettings(cfg)));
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
      case 'AgentAudioDone': on.done(); break;
      case 'LatencyReport':
        for (const [field, part] of Object.entries(LATENCY)) if (m[field] !== undefined) on.latency(part, Number(m[field]) * 1000);
        break;
      case 'Warning': on.warning(m.code); break;
      case 'Error': close('vendor_error', m.code); break;
      default:
    }
  });
  ws.on('close', (code) => close('vendor_error', `WS_${code}`));
  ws.on('error', (e) => close('vendor_error', /^Unexpected server response: (\d+)/.exec(e.message)?.[1]?.replace(/^/, 'HTTP_') || e.code || 'CONNECT_FAILED'));

  return {
    send(ulaw) {
      if (closed || ws.readyState !== WebSocket.OPEN) return;
      if (ws.bufferedAmount > MAX_BACKLOG) {
        close('vendor_slow');
        return;
      }
      ws.send(ulaw);
    },
    answer(call, content) {
      if (!closed && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({ type: 'FunctionCallResponse', id: call.id, name: call.name, content, ...(call.signature ? { thought_signature: call.signature } : {}) }));
      }
    },
    /** Speaks fixed text after what is being said now. */
    say(message) {
      if (!closed && ws.readyState === WebSocket.OPEN) {
        ws.send(JSON.stringify({ type: 'InjectAgentMessage', behavior: 'queue', message }));
      }
    },
    close() {
      closed = true;
      stopPing();
      try { ws.close(1000); setTimeout(() => ws.terminate(), 500).unref(); } catch { /* already closed */ }
    },
  };
}
