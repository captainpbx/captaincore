import type { ReactNode } from 'react';
import { useT } from '../i18n';

type SpinnerProps = {
  /** Centered fetch placeholder for a page body. */
  block?: boolean;
};

export function Spinner({ block = false }: SpinnerProps) {
  const t = useT('captaincore');
  const label = t('loading');
  if (block) {
    return (
      <div className="ax-loading" role="status" aria-live="polite" aria-label={label}>
        <span className="ax-spinner" aria-hidden="true" />
        <span className="ax-loading-label">{label}</span>
      </div>
    );
  }
  return <span className="ax-spinner" role="status" aria-label={label} />;
}

export function EmptyState({
  title,
  children,
  action,
}: {
  title: string;
  children?: ReactNode;
  action?: ReactNode;
}) {
  return (
    <div className="ax-empty">
      <strong>{title}</strong>
      {children ? <p>{children}</p> : null}
      {action ? <div className="ax-empty-action">{action}</div> : null}
    </div>
  );
}
