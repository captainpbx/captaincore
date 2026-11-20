import { useContext, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { ModalFooterContext, useViewOnly } from './viewOnly';

export type ButtonVariant = 'primary' | 'secondary' | 'danger' | 'ghost' | 'pill';

type Props = ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: ButtonVariant;
  children: ReactNode;
  /** In-flight save: spinner, disabled, aria-busy. */
  busy?: boolean;
  /** Stay clickable for a view-only platform admin (back, close, refresh, export). */
  viewOk?: boolean;
};

export function Button({
  variant = 'secondary',
  className,
  type = 'button',
  busy = false,
  disabled,
  viewOk = false,
  children,
  ...rest
}: Props) {
  const viewOnly = useViewOnly();
  const inModalFoot = useContext(ModalFooterContext);
  const marked = (className ?? '').split(/\s+/).includes('ax-view-ok');
  const keep = viewOk || marked || (inModalFoot && variant === 'secondary');
  const extra = className ? ` ${className}` : '';
  return (
    <button
      type={type}
      className={`ax-btn ax-btn-${variant}${busy ? ' is-busy' : ''}${keep ? ' ax-view-ok' : ''}${extra}`}
      disabled={disabled || busy || (viewOnly && !keep)}
      aria-busy={busy || undefined}
      {...rest}
    >
      {busy ? <span className="ax-spinner" aria-hidden="true" /> : null}
      {children}
    </button>
  );
}
