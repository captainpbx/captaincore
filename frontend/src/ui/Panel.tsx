import type { ReactNode } from 'react';

export function Panel({ title, children }: { title?: string; children: ReactNode }) {
  return (
    <section className="ax-panel">
      {title ? <h2 className="ax-panel-title">{title}</h2> : null}
      {children}
    </section>
  );
}

export function PanelGrid({ children }: { children: ReactNode }) {
  return <div className="ax-panel-grid">{children}</div>;
}
