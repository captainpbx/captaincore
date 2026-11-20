import type { ReactNode } from 'react';
import { useViewOnly } from './viewOnly';

type Props = {
  checked: boolean;
  onChange: (next: boolean) => void;
  disabled?: boolean;
  onLabel?: string;
  offLabel?: string;
  id?: string;
  'aria-describedby'?: string;
};

/**
 * Shared Enable / Disable control for CaptainPBX forms.
 * Always place inside Field so the label is the field name and this is the value.
 * Order is Enable then Disable; the current value is highlighted.
 */
export function Toggle({
  checked,
  onChange,
  disabled = false,
  onLabel = 'Enable',
  offLabel = 'Disable',
  id,
  'aria-describedby': describedBy,
}: Props): ReactNode {
  const locked = disabled || useViewOnly();
  return (
    <div
      id={id}
      className={`ax-toggle${locked ? ' is-disabled' : ''}${checked ? ' is-on' : ' is-off'}`}
      role="group"
      aria-describedby={describedBy}
    >
      <button
        type="button"
        className={`ax-toggle__btn${checked ? ' is-active' : ''}`}
        aria-pressed={checked}
        disabled={locked}
        onClick={() => onChange(true)}
      >
        {onLabel}
      </button>
      <button
        type="button"
        className={`ax-toggle__btn${!checked ? ' is-active' : ''}`}
        aria-pressed={!checked}
        disabled={locked}
        onClick={() => onChange(false)}
      >
        {offLabel}
      </button>
    </div>
  );
}
