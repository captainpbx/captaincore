/**
 * One AI call: AudioSocket from the phone system on one side, a voice agent vendor on the other.
 * Every way out reports an outcome first and only then closes the socket, so the phone system can
 * read where the call goes next. If anything fails the outcome is "else".
 */
import { CallQuality } from './agent-quality.js';
import { connectVendor } from './agent-vendors.js';

export const BRIDGE_VERSION = 4;

export const LIMITS = {
  frameMs: 20,
  idMs: 2000, // the phone system must name the call
  readyMs: 6000, // claim plus vendor, until the agent can listen
  retryMs: 250, // before the one second try to reach the vendor
  deadSocketMs: 5000, // no audio from the phone system
  replyMs: 10000, // caller finished speaking and the vendor said nothing
  drainMs: 12000, // let the last sentence play before a transfer or goodbye
  reportMs: 2000,
  speakMs: 2500, // the agent's last sentence must start within this time after a transfer or goodbye was chosen
  settleMs: 800, // no new speech for this long means the sentence is complete
  goodbyeMs: 4000, // time for the agent's last words after the call was decided
  holdFrames: 300, // caller audio kept while connecting (6 s)
  queueFrames: 6000, // two minutes of agent speech
};

const T_HANGUP = 0x00;
const T_UUID = 0x01;
const T_AUDIO = 0x10;
const T_ERROR = 0xff;
const SILENCE = Buffer.alloc(320);
const ULAW_SILENCE = Buffer.alloc(160, 0xff);

const TO_LIN = new Int16Array(256);
for (let i = 0; i < 256; i++) {
  const u = ~i & 0xff;
  const t = (((u & 0x0f) << 3) + 0x84) << ((u & 0x70) >> 4);
  TO_LIN[i] = u & 0x80 ? 0x84 - t : t - 0x84;
}
function linToUlaw(value) {
  const sign = value < 0 ? 0x80 : 0;
  const sample = Math.min(32635, Math.abs(value)) + 0x84;
  let exponent = 7;
  for (let mask = 0x4000; (sample & mask) === 0 && exponent > 0; mask >>= 1) exponent--;
  return ~(sign | (exponent << 4) | ((sample >> (exponent + 3)) & 0x0f)) & 0xff;
}
export function slinToUlaw(buf) {
  const out = Buffer.alloc(buf.length >> 1);
  for (let i = 0; i < out.length; i++) out[i] = linToUlaw(buf.readInt16LE(i * 2));
  return out;
}
export function ulawToSlin(buf) {
  const out = Buffer.alloc(buf.length * 2);
  for (let i = 0; i < buf.length; i++) out.writeInt16LE(TO_LIN[buf[i]], i * 2);
  return out;
}
export function frame(type, payload = Buffer.alloc(0)) {
  const head = Buffer.alloc(3);
  head[0] = type;
  head.writeUInt16BE(payload.length, 1);
  return Buffer.concat([head, payload]);
}
/** Whole words only, so a blocked word inside a longer word does not count. */
export function wordPattern(list) {
  const safe = (Array.isArray(list) ? list : []).map((w) => String(w).replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')).filter(Boolean);
  return safe.length ? new RegExp(`(?<![\\p{L}\\p{N}])(?:${safe.join('|')})(?![\\p{L}\\p{N}])`, 'iu') : null;
}
function uuidOf(b) {
  return b.toString('hex').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

/**
 * @param sock   socket from the phone system
 * @param api    { claim(session) -> config or null, end(session, report) }
 * @param options { limits, vendorUrl, onEnd }
 * @returns { stop(reason) }
 */
export function handleCall(sock, api, options = {}) {
  const L = { ...LIMITS, ...(options.limits || {}) };
  const quality = new CallQuality();
  let buf = Buffer.alloc(0);
  let session = '';
  let cfg = null;
  let vendor = null;
  let vendorStarted = 0;
  let vendorEnded = 0;
  let retried = false;
  let lastSpeech = 0; // speech or words from the agent
  let requestId = '';
  let about = {};
  let lines = []; // last words, used when the agent left no summary
  const log = []; // everything said, when the organization keeps transcripts
  let logged = 0;
  let ready = false;
  let held = [];
  let queue = [];
  let part = Buffer.alloc(0);
  let words = null; // blocked words of the organization
  const counts = { off_topic: 0, abuse: 0, trick: 0 };
  let saying = null; // fixed text the vendor has not accepted yet
  let heardCaller = false;
  let pending = null; // outcome to report once queued speech has played
  let ending = false;
  let lastPhone = Date.now();
  let lastVoice = Date.now(); // caller words or agent speech
  let replyDue = 0;
  let timer = null;
  const deadlines = [];

  const later = (ms, fn) => {
    const t = setTimeout(fn, ms);
    deadlines.push(t);
    return t;
  };

  const finish = async (outcome, reason) => {
    if (ending) return;
    ending = true;
    deadlines.forEach(clearTimeout);
    const seconds = vendorStarted ? Math.ceil(((vendorEnded || Date.now()) - vendorStarted) / 1000) : 0;
    if (!about.summary && lines.length) about = { ...about, summary: `No summary. Last words:\n${lines.join('\n')}`.slice(0, 2000) };
    if (log.length) about = { ...about, transcript: log.join('\n') };
    vendor?.close();
    if (session) {
      // Audio keeps flowing as silence meanwhile: the phone system drops a quiet socket.
      await Promise.race([
        Promise.resolve(api.end(session, { outcome, reason, seconds, requestId, about, quality: quality.snapshot() })).catch(() => {}),
        new Promise((r) => { setTimeout(r, L.reportMs); }),
      ]);
    }
    clearInterval(timer);
    sock.end(frame(T_HANGUP));
    setTimeout(() => sock.destroy(), 1000).unref();
    options.onEnd?.();
  };

  const finishAfterSpeech = (outcome, reason, waitMs = 0) => {
    if (pending || ending) return;
    pending = { outcome, reason, from: Date.now() + waitMs };
    later(L.drainMs, () => finish(outcome, reason));
  };

  const note = (who, text) => {
    if (!text) return;
    lines.push(`${who}: ${text.slice(0, 300)}`);
    if (lines.length > 10) lines.shift();
    const line = `${who}: ${text}`;
    if (cfg.transcript && logged + line.length < 15500) {
      log.push(line);
      logged += line.length + 1;
    }
  };
  const remember = (args) => {
    for (const k of ['summary', 'caller_name', 'topic', 'urgency']) {
      // An empty answer must not wipe what was noted earlier in the call.
      if (typeof args[k] === 'string' && args[k].trim()) about[k] = args[k].slice(0, 2000);
    }
  };

  const say = (text) => {
    if (!text || ending) return;
    saying = { text, tries: 0 };
    vendor.say(text);
  };

  /** Counts one problem. Returns true when the limit is passed and the call is on its way out. */
  const problem = (kind, reason = kind) => {
    if (kind === 'threat' || kind === 'spam') {
      finishAfterSpeech('blocked', reason);
      return true;
    }
    counts[kind]++;
    if (counts[kind] <= (cfg.protection.max?.[kind] ?? 0)) return false;
    finishAfterSpeech(kind === 'off_topic' ? 'else' : 'blocked', reason, L.goodbyeMs);
    return true;
  };
  const ANSWERS = {
    off_topic: 'Steer the caller back to the subject in one short sentence.',
    abuse: 'Warn the caller politely that the call ends if this goes on.',
    trick: 'Refuse in one short sentence and go back to the subject.',
  };

  const started = Date.now();
  let sent = 0;
  timer = setInterval(() => {
    // Send by the clock, not by the number of ticks, so late timers do not slow the speech down.
    let due = Math.floor((Date.now() - started) / L.frameMs) - sent;
    if (due > 10) {
      sent += due - 10; // the process was paused; do not send a long burst
      due = 10;
    }
    for (; due > 0; due--, sent++) {
      const audio = ending ? undefined : queue.shift();
      if (audio) {
        lastVoice = Date.now();
        quality.played(queue.length, lastVoice);
      }
      if (!sock.destroyed && sock.writable) sock.write(frame(T_AUDIO, audio || SILENCE));
    }
    if (ending) return;
    const now = Date.now();
    if (now - lastPhone > L.deadSocketMs) finish('else', 'no_audio');
    else if (pending && queue.length === 0 && now >= pending.from && (vendorEnded || now - lastSpeech >= L.settleMs)) finish(pending.outcome, pending.reason);
    else if (ready && !pending && now - lastVoice > cfg.silence_seconds * 1000) finish(!heardCaller && cfg.protection.silent === 'blocked' ? 'blocked' : 'else', 'no_speech');
    else if (replyDue && now > replyDue) finish('else', 'vendor_slow');
  }, L.frameMs);

  const handlers = {
    open: () => {
      // Vendors charge from here, so the limit and the usage start here too.
      vendorStarted = Date.now();
      quality.mark('connect', vendorStarted);
      later(cfg.max_seconds * 1000, () => finish(pending?.outcome || 'else', pending?.reason || 'too_long'));
      const p = cfg.protection;
      if (p.wrap_text && p.wrap_seconds > 0 && cfg.max_seconds > p.wrap_seconds) later((cfg.max_seconds - p.wrap_seconds) * 1000, () => { if (!pending) say(p.wrap_text); });
    },
    requestId: (id) => { requestId = id; },
    ready: () => {
      if (ready || ending) return;
      ready = true;
      quality.mark('ready');
      lastVoice = Date.now();
      for (const f of held) vendor.send(f);
      held = [];
    },
    audio: (ulaw) => {
      if (ending) return;
      replyDue = 0;
      lastSpeech = Date.now();
      quality.received(lastSpeech);
      part = Buffer.concat([part, ulawToSlin(ulaw)]);
      while (part.length >= 320) {
        queue.push(part.subarray(0, 320));
        part = part.subarray(320);
      }
      if (queue.length > L.queueFrames) finish('else', 'vendor_error');
    },
    interrupt: () => {
      if (pending) return;
      quality.interrupted(queue.length > 0);
      queue = [];
      part = Buffer.alloc(0);
      lastVoice = Date.now();
    },
    refused: () => {
      // The caller was speaking. Try a few more times, then let it go.
      if (!saying || pending || ++saying.tries > 3) return;
      later(1500, () => { if (saying && !pending && !ending) vendor.say(saying.text); });
    },
    user: (text) => {
      if (text) {
        heardCaller = true;
        quality.said();
      }
      if (words?.test(text) && !pending && !problem('abuse', 'blocked_word')) say(cfg.protection.warning);
      note('Caller', text);
      lastVoice = Date.now();
      replyDue = Date.now() + L.replyMs;
    },
    agent: (text) => {
      note('Agent', text);
      lastSpeech = Date.now();
      replyDue = 0;
    },
    tool: (call) => {
      replyDue = 0;
      if (call.name === 'transfer_call' && cfg.transfers.some((t) => t.key === call.args.to)) {
        remember(call.args);
        vendor.answer(call, 'If you have not said so yet, tell the caller in one short sentence where you are connecting them. Then stop.');
        finishAfterSpeech(call.args.to, 'transfer', L.speakMs);
      } else if (call.name === 'end_call' && ['finished', 'blocked'].includes(call.args.result)) {
        remember(call.args);
        vendor.answer(call, 'If you have not said goodbye yet, say it in one short sentence. Then stop.');
        finishAfterSpeech(call.args.result, call.args.result === 'blocked' ? 'agent_blocked' : 'done', L.speakMs);
      } else if (call.name === 'save_notes') {
        remember(call.args);
        vendor.answer(call, 'Saved. Carry on with the call.');
      } else if (call.name === 'report_caller' && [...Object.keys(counts), 'threat', 'spam'].includes(call.args.kind)) {
        const k = call.args.kind;
        if ((k === 'threat' && !cfg.protection.threat) || (k === 'spam' && !cfg.protection.spam)) {
          vendor.answer(call, 'Carry on with the call.');
        } else {
          const out = pending || problem(k);
          vendor.answer(call, out ? 'Say one short goodbye. The call is ending.' : ANSWERS[k]);
        }
      } else {
        vendor.answer(call, 'This action is not available.');
      }
    },
    done: () => quality.sentenceDone(),
    latency: (p, ms) => quality.latency(p, ms),
    rtt: (ms) => quality.rtt(ms),
    warning: (code) => quality.warning(code),
    closed: (reason, code) => {
      // The vendor may hang up after its goodbye; the chosen outcome still holds.
      if (pending) {
        // What was already received still plays to its end.
        vendorEnded = Date.now();
        pending.from = 0;
        quality.sentenceDone();
      } else if (!vendorStarted && !retried && !ending) {
        // The connection never opened, so nothing was charged: try once more.
        retried = true;
        later(L.retryMs, () => { if (!ending) connect(); });
      } else {
        quality.failed(code);
        finish('else', reason);
      }
    },
  };

  const connect = () => {
    quality.tries++;
    vendor = connectVendor(cfg, handlers, options);
    if (!vendor) finish('else', 'no_vendor');
  };

  const begin = async (id) => {
    session = id;
    later(L.readyMs, () => { if (!ready) finish('else', vendor ? 'vendor_slow' : 'bridge_slow'); });
    let got = null;
    try { got = await api.claim(id); } catch { /* handled as not claimed */ }
    if (ending) {
      return;
    }
    quality.mark('claim');
    if (!got) {
      finish('else', 'not_claimed');
      return;
    }
    cfg = { transfers: [], protection: {}, ...got };
    words = wordPattern(cfg.protection.words);
    connect();
  };

  const onFrame = (type, payload) => {
    if (type === T_UUID && !session && payload.length === 16) {
      begin(uuidOf(payload));
    } else if (type === T_AUDIO && session && !ending) {
      const ulaw = slinToUlaw(payload);
      quality.caller(payload);
      // Once the way out is chosen the vendor hears silence, so the caller cannot cut off the last sentence.
      if (ready) vendor.send(pending ? ULAW_SILENCE : ulaw);
      else if (held.length < L.holdFrames) held.push(ulaw);
    } else if (type === T_HANGUP) {
      finish('finished', 'caller_hung_up');
    } else if (type === T_ERROR) {
      finish('else', 'phone_error');
    }
  };

  later(L.idMs, () => { if (!session) finish('else', 'no_id'); });
  sock.on('data', (data) => {
    lastPhone = Date.now();
    buf = buf.length ? Buffer.concat([buf, data]) : data;
    while (buf.length >= 3) {
      const len = buf.readUInt16BE(1);
      if (buf.length < 3 + len) break;
      onFrame(buf[0], buf.subarray(3, 3 + len));
      buf = buf.subarray(3 + len);
    }
  });
  sock.on('close', () => finish('finished', 'caller_hung_up'));
  sock.on('error', () => finish('finished', 'caller_hung_up'));

  return { stop: (reason) => finish('else', reason) };
}
