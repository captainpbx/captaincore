/** Outcomes of calls that just ended, so the phone system can read them without waiting for the database. */
const KEEP_MS = 120000;
const OUTCOME = /^(finished|blocked|else|t[0-9a-f]{8})$/;

/** Who is calling and why, in the letters a phone screen and the dialplan can take. */
export function phoneLabel(about = {}) {
  return [about.caller_name, about.topic]
    .map((s) => String(s ?? '').normalize('NFKD').replace(/[^A-Za-z0-9 .-]/g, '').trim())
    .filter(Boolean).join(' - ').slice(0, 48);
}

export function resultLine(r) {
  const outcome = OUTCOME.test(r.outcome) ? r.outcome : 'else';
  return `${outcome}:${String(r.reason).replace(/[^a-z0-9_]/g, '').slice(0, 32) || 'unknown'}:${phoneLabel(r.about)}`;
}

export class Results {
  constructor(keepMs = KEEP_MS) {
    this.keepMs = keepMs;
    this.lines = new Map();
  }

  set(session, line) {
    const old = Date.now() - this.keepMs;
    for (const [k, v] of this.lines) {
      if (v.at >= old) break; // oldest first
      this.lines.delete(k);
    }
    this.lines.set(session, { line, at: Date.now() });
  }

  get(session) {
    const v = this.lines.get(session);
    return v && Date.now() - v.at <= this.keepMs ? v.line : '';
  }
}
