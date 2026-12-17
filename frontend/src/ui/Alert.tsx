import type { ReactNode } from 'react';

type Tone = 'info' | 'success' | 'warning' | 'danger';

export function Alert({ tone = 'info', children }: { tone?: Tone; children: ReactNode }) {
  return (
    <div className={`ax-alert ax-alert-${tone}`} role="alert">
      {children}
    </div>
  );
}

const STATUS = { ok: 'is-ok', warn: 'is-warn', bad: 'is-bad', muted: 'is-off' } as const;

/** With a tone it is a status: a dot and a word. Without one it is a small gray tag. */
export function Badge({ tone, children }: { tone?: keyof typeof STATUS; children: ReactNode }) {
  return tone ? (
    <span className={`ax-status ${STATUS[tone]}`}>
      <span>{children}</span>
    </span>
  ) : (
    <span className="ax-badge">{children}</span>
  );
}
