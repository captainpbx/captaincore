import { Fragment, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { useT } from '../i18n';
import { ColHelp } from './ColHelp';

/** Colors by meaning: a and b tell two things apart, the others say good, warning, bad, or not important. */
export type ChartTone = 'a' | 'b' | 'good' | 'warn' | 'bad' | 'off';

export type ChartSeries = {
  key: string;
  label: string;
  tone: ChartTone;
  values: Record<string, number | null | undefined>;
};

const count = (n: number): string => n.toLocaleString();

/** "2026-12-16" is a day and "2026-12-16 14:00" is an hour of that day. */
function bucketLabel(bucket: string, withDay = false): string {
  if (/^\d{4}-\d{2}-\d{2}$/.test(bucket)) {
    return new Date(`${bucket}T12:00:00Z`).toLocaleDateString(undefined, { month: 'short', day: 'numeric', timeZone: 'UTC' });
  }
  const hour = bucket.match(/[ T](\d{2}:\d{2})/);
  if (!hour) {
    return bucket;
  }
  return withDay ? `${bucketLabel(bucket.slice(0, 10))}, ${hour[1]}` : (hour[1] ?? bucket);
}

function topOf(max: number): number {
  const size = 10 ** Math.floor(Math.log10(Math.max(1, max)));
  return ([2, 4, 6, 8, 10].find((n) => n * size >= max) ?? 10) * size;
}

export function Legend({ items }: { items: Array<{ key: string; label: string; tone: ChartTone }> }) {
  return (
    <ul className="ax-legend">
      {items.map((item) => (
        <li key={item.key}>
          <span className={`ax-dot ax-tone--${item.tone}`} aria-hidden="true" />
          {item.label}
        </li>
      ))}
    </ul>
  );
}

/** One column per day or hour. Point at it, or use the arrow keys, for the numbers. */
export function Chart({
  label,
  days,
  series,
  also = [],
  format = count,
}: {
  label: string;
  days: string[];
  series: ChartSeries[];
  /** Numbers that show when pointing at a column but are not drawn. */
  also?: ChartSeries[];
  format?: (n: number) => string;
}) {
  const plot = useRef<HTMLDivElement>(null);
  const [on, setOn] = useState<number | null>(null);
  const sum = (day: string): number => series.reduce((n, item) => n + (item.values[day] ?? 0), 0);
  const long = days[0]?.slice(0, 10) !== days[days.length - 1]?.slice(0, 10);
  const top = topOf(Math.max(0, ...days.map(sum)));
  const marks = [0, Math.floor((days.length - 1) / 2), days.length - 1].filter((n, i, all) => n >= 0 && all.indexOf(n) === i);
  const clamp = (n: number): number => Math.min(days.length - 1, Math.max(0, n));

  function point(event: PointerEvent): void {
    const box = plot.current?.getBoundingClientRect();
    if (box) {
      setOn(clamp(Math.floor(((event.clientX - box.left) / box.width) * days.length)));
    }
  }

  function key(event: KeyboardEvent): void {
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
    if (step === 0) {
      return;
    }
    event.preventDefault();
    setOn(clamp((on ?? (step > 0 ? -1 : days.length)) + step));
  }

  const day = on === null ? undefined : days[on];
  const at = on === null ? 0 : ((on + 0.5) / days.length) * 100;
  return (
    <div className="ax-plot">
      <div className="ax-plot__axis" aria-hidden="true">
        {[top, top / 2, 0].map((n) => (
          <span key={n}>{format(n)}</span>
        ))}
      </div>
      <div
        ref={plot}
        className="ax-plot__area"
        role="group"
        aria-label={label}
        tabIndex={0}
        onPointerMove={point}
        onPointerLeave={() => setOn(null)}
        onKeyDown={key}
        onBlur={() => setOn(null)}
      >
        {days.map((item, index) => (
          <span key={item} className={`ax-plot__day${index === on ? ' is-on' : ''}`} aria-hidden="true">
            {series.map((entry) => {
              const n = entry.values[item] ?? 0;
              return n > 0 ? (
                <span key={entry.key} className={`ax-tone--${entry.tone}`} style={{ height: `max(3px, ${(n / top) * 100}%)` }} />
              ) : null;
            })}
          </span>
        ))}
        {day !== undefined ? (
          <div className={`ax-plot__tip${at > 60 ? ' is-left' : ''}`} style={{ insetInlineStart: `${at}%` }} role="status">
            <strong>{bucketLabel(day, long)}</strong>
            {[...series, ...also].map((entry) => (
              <span key={entry.key}>
                <span className={`ax-dot ax-tone--${entry.tone}`} aria-hidden="true" />
                <b>{typeof entry.values[day] === 'number' ? format(entry.values[day]) : '—'}</b> {entry.label}
              </span>
            ))}
          </div>
        ) : null}
      </div>
      <div className="ax-plot__days" aria-hidden="true">
        {marks.map((i) => (
          <span key={i}>{bucketLabel(days[i] ?? '', long)}</span>
        ))}
      </div>
    </div>
  );
}

export type Share = { key: string; label: string; value: number; tone?: ChartTone };

/** One whole in parts. With onOpen, a click on a part opens what is behind it. */
export function Split({ items, onOpen }: { items: Share[]; onOpen?: (key: string) => void }) {
  const t = useT('captaincore');
  const all = items.reduce((n, item) => n + item.value, 0);
  return (
    <>
      <div className="ax-split" aria-hidden="true">
        {items.map((item) =>
          item.value > 0 ? <span key={item.key} className={`ax-tone--${item.tone ?? 'off'}`} style={{ flexGrow: item.value }} /> : null,
        )}
      </div>
      <ul className="ax-shares">
        {items.map((item) => {
          const row = (
            <>
              <span className={`ax-dot ax-tone--${item.tone ?? 'off'}`} aria-hidden="true" />
              <span className="ax-shares__label">{item.label}</span>
              <strong>{item.value.toLocaleString()}</strong>
              <span className="ax-shares__pct">{all > 0 ? `${Math.round((item.value / all) * 100)}%` : '—'}</span>
            </>
          );
          return (
            <li key={item.key}>
              {onOpen && item.value > 0 ? (
                <button type="button" className="ax-view-ok" title={t('report.show_list')} onClick={() => onOpen(item.key)}>
                  {row}
                </button>
              ) : (
                <div>{row}</div>
              )}
            </li>
          );
        })}
      </ul>
    </>
  );
}

/** The most common ones, longest bar first. */
export function Ranking({
  items,
  empty,
  tone = 'a',
  onOpen,
}: {
  items: Array<{ key: string; label: ReactNode; value: number; text?: string; tone?: ChartTone }>;
  empty: string;
  tone?: ChartTone;
  onOpen?: (key: string) => void;
}) {
  const t = useT('captaincore');
  const max = Math.max(1, ...items.map((item) => item.value));
  if (items.length === 0) {
    return <p className="ax-chart-empty">{empty}</p>;
  }
  return (
    <ol className="ax-rank">
      {items.map((item) => {
        const row = (
          <>
            <span className="ax-rank__label">{item.label}</span>
            <strong>{item.text ?? item.value.toLocaleString()}</strong>
            <span className="ax-rank__track" aria-hidden="true">
              <span className={`ax-tone--${item.tone ?? tone}`} style={{ width: `${(item.value / max) * 100}%` }} />
            </span>
          </>
        );
        return (
          <li key={item.key}>
            {onOpen ? (
              <button type="button" className="ax-view-ok" title={t('report.show_list')} onClick={() => onOpen(item.key)}>
                {row}
              </button>
            ) : (
              <div>{row}</div>
            )}
          </li>
        );
      })}
    </ol>
  );
}

/** A titled card for one chart, split, ranking, or table in a report. */
export function ReportCard({
  title,
  help,
  action,
  wide = false,
  children,
}: {
  title: string;
  help?: string;
  action?: ReactNode;
  wide?: boolean;
  children: ReactNode;
}) {
  return (
    <section className={`ax-card${wide ? ' is-wide' : ''}`}>
      <header className="ax-card__head">
        <h2>{help ? <ColHelp label={title} help={help} /> : title}</h2>
        {action}
      </header>
      <div className="ax-card__body">{children}</div>
    </section>
  );
}

/** Days down the side, hours along the top. A darker cell means more. */
export function Heatmap({
  label,
  rows,
  hours,
  cell,
}: {
  label: string;
  rows: Array<{ key: string; label: string }>;
  hours: number[];
  /** `share` goes from 0 to 1. Null means there is nothing to show. */
  cell: (row: string, hour: number) => { share: number | null; title?: string };
}) {
  return (
    <div className="ax-heat" role="img" aria-label={label} style={{ gridTemplateColumns: `max-content repeat(${hours.length}, minmax(0.5rem, 1fr))` }}>
      <span />
      {hours.map((hour, index) => (
        <span key={hour} className="ax-heat__hour">
          {index % 3 === 0 ? hour : ''}
        </span>
      ))}
      {rows.map((row) => (
        <Fragment key={row.key}>
          <span className="ax-heat__day">{row.label}</span>
          {hours.map((hour) => {
            const { share, title } = cell(row.key, hour);
            return (
              <span
                key={hour}
                className="ax-heat__cell"
                title={title}
                style={share ? { background: `color-mix(in srgb, var(--captain-color-accent) ${Math.round(15 + share * 85)}%, var(--captain-color-surface))` } : undefined}
              />
            );
          })}
        </Fragment>
      ))}
    </div>
  );
}

/** Range, filters, metrics, picture, table: the same order on every report. */
export function ReportFrame({
  range,
  filters,
  metrics,
  picture,
  busy = false,
  children,
}: {
  range?: ReactNode;
  filters?: ReactNode;
  metrics?: ReactNode;
  picture?: ReactNode;
  busy?: boolean;
  children?: ReactNode;
}) {
  return (
    <div className={`ax-report${busy ? ' is-busy' : ''}`} aria-busy={busy || undefined}>
      {range}
      {filters}
      {metrics ? <div className="ax-metrics">{metrics}</div> : null}
      {picture ? <div className="ax-report__picture">{picture}</div> : null}
      {children}
    </div>
  );
}
