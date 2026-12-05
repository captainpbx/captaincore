/**
 * Measures one AI call: how fast the agent answers and how clean the audio is.
 * Works the same for every vendor; all times are milliseconds.
 */
const FRAME_MS = 20;
const LOUD_FRAMES = 3; // this many loud frames in a row are speech
const QUIET_RMS = 250;
const MAX_GAP_MS = 200; // longer pauses are silence suppression, not jitter
const PAUSE_MS = 40; // a gap in the agent's speech the caller can hear
const PAUSE_MAX_MS = 3000;
const MAX_SAMPLES = 500;

const avg = (list) => (list.length ? Math.round(list.reduce((a, b) => a + b, 0) / list.length) : null);
const max = (list) => (list.length ? Math.round(Math.max(...list)) : null);
function p95(list) {
  if (!list.length) return null;
  const sorted = [...list].sort((a, b) => a - b);
  return Math.round(sorted[Math.ceil(sorted.length * 0.95) - 1]);
}
const keep = (list, value) => {
  if (Number.isFinite(value) && value >= 0 && list.length < MAX_SAMPLES) list.push(value);
};

export class CallQuality {
  constructor(now = Date.now()) {
    this.started = now;
    this.marks = {};
    this.tries = 0;
    this.replies = [];
    this.vendor = { stt: [], llm: [], tts: [], total: [] };
    this.rtts = [];
    this.warnings = new Set();
    this.error = '';
    this.interrupts = 0;
    // caller
    this.frames = 0;
    this.firstFrame = 0;
    this.lastFrame = 0;
    this.deltas = 0;
    this.jitterSum = 0;
    this.gapMax = 0;
    this.floor = QUIET_RMS / 3;
    this.loud = 0;
    this.lastSpeech = 0;
    this.speechFrames = 0;
    this.speechPower = 0;
    this.samples = 0;
    this.clipped = 0;
    // agent
    this.agentFrames = 0;
    this.turn = 0; // when the caller stopped speaking and waits for an answer
    this.open = false; // the vendor has not finished this sentence
    this.dry = 0; // when speech ran out in the middle of a sentence
    this.pauses = 0;
    this.pauseMs = 0;
  }

  /** First time only: claim, connect, ready, first. */
  mark(name, now = Date.now()) {
    this.marks[name] ??= Math.max(0, now - this.started);
  }

  /** One audio frame from the caller, 16 bit 8 kHz. */
  caller(slin, now = Date.now()) {
    this.frames++;
    this.firstFrame ||= now;
    if (this.lastFrame) {
      const d = now - this.lastFrame;
      this.gapMax = Math.max(this.gapMax, d);
      if (d < MAX_GAP_MS) {
        this.deltas++;
        this.jitterSum += Math.abs(d - FRAME_MS);
      }
    }
    this.lastFrame = now;
    const n = slin.length >> 1;
    if (!n) return;
    let sum = 0;
    for (let i = 0; i < n; i++) {
      const v = slin.readInt16LE(i * 2);
      sum += v * v;
      if (v > 32000 || v < -32000) this.clipped++;
    }
    this.samples += n;
    const power = sum / n;
    const rms = Math.sqrt(power);
    this.floor = rms < this.floor ? rms : Math.min(this.floor * 1.01 + 0.1, 1500);
    if (rms > Math.max(QUIET_RMS, this.floor * 2.5)) {
      this.speechFrames++;
      this.speechPower += power;
      if (++this.loud >= LOUD_FRAMES) this.lastSpeech = now;
    } else this.loud = 0;
  }

  /** The vendor understood what the caller said. */
  said(now = Date.now()) {
    this.turn = this.lastSpeech && now - this.lastSpeech < 6000 ? this.lastSpeech : now;
  }

  /** Speech arrived from the vendor. */
  received(now = Date.now()) {
    if (this.dry) {
      const gap = now - this.dry;
      if (gap >= PAUSE_MS && gap <= PAUSE_MAX_MS) {
        this.pauses++;
        this.pauseMs += gap;
      }
      this.dry = 0;
    }
    this.open = true;
  }

  /** One frame of speech went to the caller; left is what still waits. */
  played(left, now = Date.now()) {
    this.agentFrames++;
    this.mark('first', now);
    if (this.turn) {
      if (now - this.turn <= 30000) keep(this.replies, now - this.turn);
      this.turn = 0;
    }
    this.dry = this.open && left === 0 ? now : 0;
  }

  sentenceDone() {
    this.open = false;
    this.dry = 0;
  }

  interrupted(speaking) {
    if (speaking) this.interrupts++;
    this.sentenceDone();
  }

  /** The vendor's own timing, in milliseconds. */
  latency(part, ms) {
    if (this.vendor[part] && ms < 60000) keep(this.vendor[part], ms);
  }

  rtt(ms) { keep(this.rtts, ms); }

  warning(code) {
    const c = String(code || '').replace(/[^A-Za-z0-9_]/g, '').slice(0, 48);
    if (c && this.warnings.size < 10) this.warnings.add(c);
  }

  failed(code) {
    this.error ||= String(code || '').replace(/[^A-Za-z0-9_]/g, '').slice(0, 48);
  }

  snapshot() {
    const span = this.lastFrame - this.firstFrame + FRAME_MS;
    return {
      claim_ms: this.marks.claim ?? null,
      connect_ms: this.marks.connect ?? null,
      ready_ms: this.marks.ready ?? null,
      first_ms: this.marks.first ?? null,
      tries: this.tries,
      turns: this.replies.length,
      reply_ms: avg(this.replies),
      reply_p95_ms: p95(this.replies),
      reply_max_ms: max(this.replies),
      stt_ms: avg(this.vendor.stt),
      llm_ms: avg(this.vendor.llm),
      tts_ms: avg(this.vendor.tts),
      vendor_ms: avg(this.vendor.total),
      rtt_ms: avg(this.rtts),
      rtt_max_ms: max(this.rtts),
      received_pct: this.frames > 50 ? Math.min(100, Math.round((this.frames * FRAME_MS * 100) / span)) : null,
      jitter_ms: this.deltas > 50 ? Math.round(this.jitterSum / this.deltas) : null,
      gap_max_ms: this.frames > 1 ? this.gapMax : null,
      level_db: this.speechFrames > 25 ? Math.round(20 * Math.log10(Math.sqrt(this.speechPower / this.speechFrames) / 32768)) : null,
      clip_permille: this.samples ? Math.round((this.clipped * 1000) / this.samples) : null,
      pauses: this.pauses,
      pause_ms: this.pauseMs,
      interrupts: this.interrupts,
      caller_talk_ms: this.speechFrames * FRAME_MS,
      agent_talk_ms: this.agentFrames * FRAME_MS,
      warnings: [...this.warnings],
      error: this.error,
    };
  }
}
