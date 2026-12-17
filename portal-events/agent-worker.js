/** Holds the AI calls the bridge hands to this process. */
import { serverApi, reportBody } from './agent-api.js';
import { handleCall } from './agent-call.js';
import { Reports } from './agent-reports.js';
import { resultLine } from './agent-results.js';

const server = serverApi(process.env.APP_SECRET || '', { port: Number(process.env.CAPTAIN_API_PORT || 443) });
const reports = new Reports(process.env.CAPTAIN_AGENT_SPOOL || '/var/lib/captainpbx/agent-reports', (body) => server.end(body));
const calls = new Set();
const waiting = new Map();
let asks = 0;

const api = {
  claim: (session) => server.claim(session),
  end: (session, r) => reports.deliver(reportBody(session, r)),
  // The main process answers the phone system; wait until it has the outcome.
  result: (session, r) => new Promise((resolve) => {
    const id = ++asks;
    const done = (ok) => { waiting.delete(id); resolve(ok); };
    waiting.set(id, done);
    setTimeout(() => done(false), 500).unref();
    process.send({ type: 'result', id, session, line: resultLine(r) }, (e) => { if (e) done(false); });
  }),
};

process.on('message', (m, sock) => {
  if (m?.type === 'kept') {
    waiting.get(m.id)?.(true);
  } else if (m?.type === 'call') {
    if (!sock) { // the caller hung up on the way here
      process.send({ type: 'free' });
      return;
    }
    sock.setNoDelay(true);
    const call = handleCall(sock, api, {
      vendorUrl: process.env.CAPTAIN_AGENT_VENDOR_URL || '',
      onEnd: () => {
        calls.delete(call);
        if (process.connected) process.send({ type: 'free' });
      },
    });
    calls.add(call);
    sock.resume();
  } else if (m?.type === 'stop') {
    for (const call of calls) call.stop('bridge_stopping');
    const wait = setInterval(() => { if (calls.size === 0 && reports.busy === 0) process.exit(0); }, 50);
    setTimeout(() => { clearInterval(wait); process.exit(0); }, 4000);
  }
});
// The main process decides when to stop; without it there is nothing to do here.
for (const signal of ['SIGTERM', 'SIGINT']) process.on(signal, () => {});
process.on('disconnect', () => process.exit(0));
