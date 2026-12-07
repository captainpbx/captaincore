/**
 * The voice agent vendors this bridge knows. To add one, write agent-<vendor>.js and list it here.
 *
 * connect(cfg, on, options) opens one connection and returns { send(ulaw), answer(call, text), say(text), close() }.
 * It must call:
 *   on.open()                     connected, the vendor charges from here
 *   on.ready()                    the agent can listen
 *   on.audio(ulaw)                agent speech
 *   on.done()                     the last speech of a sentence was sent
 *   on.interrupt()                the caller started to speak
 *   on.user(text) on.agent(text)  what was said
 *   on.tool({ id, name, args })   an action from agent-functions.js
 *   on.closed(reason, code)       once, reason is vendor_error or vendor_slow
 * and may call:
 *   on.requestId(id) on.refused() on.warning(code) on.rtt(ms)
 *   on.latency(part, ms)          the vendor's own timing; part is stt, llm, tts or total
 * Audio is mu-law 8 kHz both ways; an adapter converts if its vendor needs something else.
 */
import { connectDeepgram } from './agent-deepgram.js';

const VENDORS = { deepgram: connectDeepgram };

/** Returns null for a vendor this bridge does not know. */
export function connectVendor(cfg, on, options = {}) {
  const make = Object.hasOwn(VENDORS, cfg.driver) ? VENDORS[cfg.driver] : null;
  return make ? make(cfg, on, options) : null;
}
