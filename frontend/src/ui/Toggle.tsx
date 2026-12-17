import type { ReactNode } from 'react';
import { useT } from '../i18n';
import { useViewOnly } from './viewOnly';

type Props = {
  checked: boolean;
  onChange: (next: boolean) => void;
  disabled?: boolean;
  onLabel?: string;
  offLabel?: string;
  /** Two answers that are not on and off, such as Allow and Block. Both stay readable. */
  choice?: boolean;
  id?: string;
  'aria-describedby'?: string;
};

/**
 * Shared on / off control. Place it inside Field, so the label is the field
 * name and this is the value.
 */
export function Toggle({
  checked,
  onChange,
  disabled = false,
  onLabel,
  offLabel,
  choice = false,
  id,
  'aria-describedby': describedBy,
}: Props): ReactNode {
  const t = useT('captaincore');
  const viewOnly = useViewOnly();
  const locked = disabled || viewOnly;
  const on = onLabel ?? t('toggle.on');
  const off = offLabel ?? t('toggle.off');

  if (!choice) {
    return (
      <button
        type="button"
        role="switch"
        id={id}
        className={`ax-toggle ax-switch${checked ? ' is-on' : ''}`}
        aria-checked={checked}
        aria-describedby={describedBy}
        disabled={locked}
        onClick={() => onChange(!checked)}
      >
        <span className="ax-switch__track" aria-hidden="true" />
        <span className="ax-switch__text">{checked ? on : off}</span>
      </button>
    );
  }
  return (
    <div id={id} className={`ax-toggle ax-seg${locked ? ' is-disabled' : ''}`} role="group" aria-describedby={describedBy}>
      <button type="button" aria-pressed={checked} disabled={locked} onClick={() => onChange(true)}>
        {on}
      </button>
      <button type="button" aria-pressed={!checked} disabled={locked} onClick={() => onChange(false)}>
        {off}
      </button>
    </div>
  );
}
