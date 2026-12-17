import type { ReactNode } from 'react';
import { HelpTip } from './HelpTip';

type Props = {
  label: string;
  value: ReactNode;
  unit?: string;
  note?: ReactNode;
  help?: string;
  tone?: 'neutral' | 'success' | 'warning' | 'danger';
  pressed?: boolean;
  onClick?: () => void;
};

/** One number. With onClick it filters the report. The help button stays outside that button. */
export function Metric({ label, value, unit, note, help, tone = 'neutral', pressed = false, onClick }: Props) {
  return (
    <div className={`ax-metric is-${tone}${pressed ? ' is-pressed' : ''}${onClick ? ' is-clickable' : ''}`}>
      <span className="ax-metric__label">
        {onClick ? (
          <button type="button" className="ax-metric__hit ax-view-ok" aria-pressed={pressed} onClick={onClick}>
            {label}
          </button>
        ) : (
          label
        )}
        {help ? <HelpTip float label={label} help={help} /> : null}
      </span>
      <strong className="ax-metric__value">
        {typeof value === 'number' ? value.toLocaleString() : value}
        {unit ? <span className="ax-metric__unit"> {unit}</span> : null}
      </strong>
      {note ? <span className="ax-metric__note">{note}</span> : null}
    </div>
  );
}
