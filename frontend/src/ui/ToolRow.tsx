import type { ReactNode } from 'react';

/** Horizontal strip for secondary controls under section tabs (filters, refresh). */
export function ToolRow({ children, className }: { children: ReactNode; className?: string }) {
  const extra = className ? ` ${className}` : '';
  return <div className={`ax-tool-row${extra}`}>{children}</div>;
}
