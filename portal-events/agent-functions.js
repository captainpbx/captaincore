/** What an agent may do during a call, the same for every vendor: name, description and JSON schema. */
const ABOUT = {
  summary: { type: 'string', description: 'Short notes for staff: who called, what they need, every detail they gave (numbers, dates, addresses) and what was promised. Only what the caller really said.' },
  caller_name: { type: 'string', description: 'The caller\'s name if they gave it, else empty.' },
  topic: { type: 'string', description: 'What the call is about in two to four words.' },
  urgency: { type: 'string', enum: ['low', 'normal', 'high'], description: 'High only when waiting would harm the caller or the business.' },
};

export function agentFunctions(cfg) {
  const functions = [{
    name: 'save_notes',
    description: 'Save what you know so far, in silence. Use it once you know why they call, and again when something important is added, because callers may hang up at any time.',
    parameters: { type: 'object', properties: { ...ABOUT }, required: ['summary', 'topic'] },
  }, {
    name: 'end_call',
    description: 'End the call. Use "finished" when the caller is done, "blocked" only for abuse, spam, a recorded message, or when your instructions say so.',
    parameters: { type: 'object', properties: { result: { type: 'string', enum: ['finished', 'blocked'] }, ...ABOUT }, required: ['result', 'summary', 'topic'] },
  }];
  if (cfg.protection) {
    const kinds = ['off_topic', 'abuse', 'trick'];
    if (cfg.protection.threat) kinds.push('threat');
    if (cfg.protection.spam) kinds.push('spam');
    functions.push({
      name: 'report_caller',
      description: 'Report a problem with the caller, every time it happens. Do what the answer says.',
      parameters: { type: 'object', properties: { kind: { type: 'string', enum: kinds } }, required: ['kind'] },
    });
  }
  if (cfg.transfers.length > 0) {
    functions.push({
      name: 'transfer_call',
      description: 'Send the caller to a person or team. Choices: '
        + cfg.transfers.map((t) => `${t.key} = ${t.name}${t.when ? ` (${t.when})` : ''}`).join('; '),
      parameters: { type: 'object', properties: { to: { type: 'string', enum: cfg.transfers.map((t) => t.key) }, ...ABOUT }, required: ['to', 'summary', 'topic'] },
    });
  }
  return functions;
}
