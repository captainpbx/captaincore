/**
 * The vendor connection every adapter shares: opening, pings, a limit on waiting audio, and closing
 * exactly once. An adapter only translates messages.
 */
import WebSocket from 'ws';

const OPEN_MS = 2000;
const PING_MS = 10000;
const MAX_BACKLOG = 64 * 1024; // eight seconds of audio the vendor has not taken

/**
 * @param url      address of the vendor, or a promise of it
 * @param headers  sign-in headers
 * @param on       the engine's handlers (agent-vendors.js)
 * @param handlers { opened(), text(message), audio(data) }; text gets parsed JSON
 * @returns { json(message), audio(data), fail(reason, code, words), close() }
 */
export function vendorSocket(url, headers, on, handlers) {
  let ws = null;
  let closed = false;
  let pinged = 0;
  let pinger = null;
  const ping = () => {
    if (ws?.readyState !== WebSocket.OPEN) return;
    pinged = Date.now();
    ws.ping();
  };
  const fail = (reason, code = '', words = '') => {
    if (closed) return;
    closed = true;
    clearInterval(pinger);
    try { ws?.terminate(); } catch { /* already closed */ }
    on.closed(reason, code, words);
  };
  const usable = () => !closed && ws?.readyState === WebSocket.OPEN;
  const start = (address) => {
    if (closed) return;
    ws = new WebSocket(address, { headers, handshakeTimeout: OPEN_MS, maxPayload: 4 << 20 });
    ws.on('open', () => {
      if (closed) return;
      on.open();
      pinger = setInterval(ping, PING_MS);
      ping();
      handlers.opened?.();
    });
    ws.on('pong', () => {
      if (pinged) on.rtt(Date.now() - pinged);
      pinged = 0;
    });
    ws.on('message', (data, binary) => {
      if (closed) return;
      if (binary) {
        handlers.audio?.(data);
        return;
      }
      let m;
      try { m = JSON.parse(String(data)); } catch { return; }
      if (m && typeof m === 'object') handlers.text(m);
    });
    ws.on('close', (code, why) => fail('vendor_error', `WS_${code}`, String(why || '')));
    ws.on('error', (e) => {
      const status = /^Unexpected server response: (\d+)/.exec(e.message)?.[1];
      fail('vendor_error', status ? `HTTP_${status}` : e.code || 'CONNECT_FAILED');
    });
  };
  if (typeof url === 'string') start(url);
  else url.then(start, (e) => fail('vendor_error', e.code || e.message));

  return {
    json(message) {
      if (usable()) ws.send(JSON.stringify(message));
    },
    /** Caller audio: raw bytes, or text when the vendor wants audio inside JSON. */
    audio(data) {
      if (!usable()) return;
      if (ws.bufferedAmount > MAX_BACKLOG) fail('vendor_slow');
      else ws.send(data);
    },
    fail,
    close() {
      closed = true;
      clearInterval(pinger);
      try { if (ws) { ws.close(1000); setTimeout(() => ws.terminate(), 500).unref(); } } catch { /* already closed */ }
    },
  };
}
