import { useState } from 'react';
import { useT } from '../i18n';

type Props = {
  presets: ReadonlyArray<{ key: string; label: string }>;
  /** The chosen preset, or an empty text when the dates were typed. */
  value: string;
  onPick: (key: string) => void;
  from?: string;
  to?: string;
  /** Without this the report has no custom dates. */
  onDates?: (field: 'from' | 'to', value: string) => void;
  type?: 'date' | 'datetime-local';
  summary?: string;
};

/** The period of a report. The same control on every report. */
export function RangeBar({ presets, value, onPick, from = '', to = '', onDates, type = 'date', summary }: Props) {
  const t = useT('captaincore');
  const [open, setOpen] = useState(false);
  const custom = onDates !== undefined && (open || value === '');
  return (
    <div className="ax-rangebar">
      <div className="ax-seg" role="group" aria-label={t('report.period')}>
        {presets.map((preset) => (
          <button
            key={preset.key}
            type="button"
            className="ax-view-ok"
            aria-pressed={!custom && value === preset.key}
            onClick={() => {
              setOpen(false);
              onPick(preset.key);
            }}
          >
            {preset.label}
          </button>
        ))}
        {onDates ? (
          <button type="button" className="ax-view-ok" aria-pressed={custom} onClick={() => setOpen(true)}>
            {t('report.custom')}
          </button>
        ) : null}
      </div>
      {custom ? (
        <div className="ax-rangebar__dates">
          <label>
            <span>{t('report.from')}</span>
            <input type={type} value={from} max={to || undefined} onChange={(event) => onDates('from', event.target.value)} />
          </label>
          <label>
            <span>{t('report.to')}</span>
            <input type={type} value={to} min={from || undefined} onChange={(event) => onDates('to', event.target.value)} />
          </label>
        </div>
      ) : summary ? (
        <span className="ax-rangebar__summary">{summary}</span>
      ) : null}
    </div>
  );
}
