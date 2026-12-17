/** What happened in one AI call, in order. Events carry codes and times, never what was said. */
const MAX_EVENTS = 300;
const MAX_SAID = 600;
const MAX_TEXT = 15500;

export class CallLog {
  constructor(now = Date.now()) {
    this.started = now;
    this.events = [];
    this.text = [];
    this.size = 0;
    this.said = 0;
  }

  add(event, detail = '') {
    // The last places are kept for how the call ended.
    if (this.events.length - Math.min(this.said, MAX_SAID) >= MAX_EVENTS && event !== 'end' && event !== 'leaving') return;
    const d = typeof detail === 'number' ? Math.round(detail) : String(detail ?? '').replace(/[^A-Za-z0-9_:.-]/g, '').slice(0, 64);
    this.events.push([Math.max(0, Date.now() - this.started), event, d]);
  }

  /** One spoken line and when it began. The times are events, in the same order as the lines. */
  say(who, text, at = Date.now()) {
    const line = `${who}: ${text.replace(/\s+/g, ' ').trim()}`;
    if (this.size + line.length >= MAX_TEXT) return;
    this.text.push(line);
    this.size += line.length + 1;
    if (this.said++ < MAX_SAID) this.events.push([Math.max(0, Math.round(at - this.started)), 'said', who.toLowerCase()]);
  }

  /** Replaces the last line that starts with who. */
  correct(who, line) {
    const i = this.text.findLastIndex((l) => l.startsWith(who));
    if (i < 0 || line.length > this.text[i].length) return;
    this.size += line.length - this.text[i].length;
    this.text[i] = line;
  }
}
