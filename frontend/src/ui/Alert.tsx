import type { ReactNode } from 'react';

type Tone = 'info' | 'success' | 'warning' | 'danger';

export function Alert({ tone = 'info', children }: { tone?: Tone; children: ReactNode }) {
  return (
    <div className={`ax-alert ax-alert-${tone}`} role="alert">
      {children}
    </div>
  );
}

export function Badge({ tone = 'muted', children }: { tone?: 'muted' | 'ok' | 'warn' | 'bad'; children: ReactNode }) {
  const cls = tone === 'muted' ? 'ax-badge' : `ax-badge ax-badge-${tone}`;
  return <span className={cls}>{children}</span>;
}
