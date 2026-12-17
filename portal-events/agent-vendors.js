/**
 * The voice agent vendors this bridge knows. To add one, write agent-<vendor>.js and list it here,
 * next to the server-side vendor class (captainai/backend/vendors/<Vendor>Vendor.php, RunsVoiceAgents).
 *
 * cfg is the call spec from the server, the same for every vendor:
 *   language, voice, greeting, prompt, transcript, protection, max_seconds, silence_seconds, transfers,
 *   functions (name, description, parameters as JSON schema, final: must wait until the caller has finished)
 * plus how to reach the vendor:
 *   driver, api_key, and whatever that vendor's agentConnection() added
 *   (Deepgram: models, keep_private; ElevenLabs: vendor_agent).
 * An adapter turns the functions into its vendor's tool format.
 *
 * connect(cfg, on, options) opens one connection and returns { send(ulaw), answer(call, text), say(text), close() }.
 * say(text) speaks fixed text after what is being said now.
 * It may also return tell(text): a written message to the agent. The engine uses it to ask for the
 * summary after the caller hung up. Without it the report holds the last words instead.
 * It must call:
 *   on.open()                     connected, the vendor charges from here
 *   on.ready()                    the agent can listen
 *   on.audio(ulaw)                agent speech
 *   on.done()                     the last speech of a sentence was sent
 *   on.interrupt()                the caller started to speak
 *   on.user(text) on.agent(text)  what was said
 *   on.tool({ id, name, args })   one of cfg.functions
 *   on.cancelled(id)              the vendor took an action back because the caller went on talking
 *   on.closed(reason, code, words)  once, reason is vendor_error or vendor_slow; words is the vendor's own explanation
 * and may call:
 *   on.hearing()                  the caller is talking, for vendors that send the words only at the end
 *   on.corrected(text)            the part of the last answer the caller really heard
 *   on.requestId(id) on.refused() on.warning(code) on.rtt(ms)
 *   on.latency(part, ms)          the vendor's own timing; part is stt, llm, tts or total
 * Everything else is the engine's work (agent-call.js): slow answers, a lost connection, the standby vendor,
 * transfers, limits, timeline and reports. agent-socket.js holds the connection itself.
 * Audio is mu-law 8 kHz both ways; an adapter converts if its vendor needs something else.
 */
import { connectDeepgram } from './agent-deepgram.js';
import { connectElevenLabs } from './agent-elevenlabs.js';

const VENDORS = { deepgram: connectDeepgram, elevenlabs: connectElevenLabs };

/** Returns null for a vendor this bridge does not know. */
export function connectVendor(cfg, on, options = {}) {
  const list = options.vendors || VENDORS;
  const make = Object.hasOwn(list, cfg.driver) ? list[cfg.driver] : null;
  return make ? make(cfg, on, options) : null;
}
