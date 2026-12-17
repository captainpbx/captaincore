import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useT } from '../i18n';
import { HelpTip } from './HelpTip';

export type FilterChip = { key: string; label: string; onClear: () => void };

type BarProps = {
  search?: ReactNode;
  children?: ReactNode;
  chips?: FilterChip[];
  onReset?: () => void;
  count?: ReactNode;
  action?: ReactNode;
};

/** Search on the left, then the filters, then the main action on the right. */
export function FilterBar({ search, children, chips = [], onReset, count, action }: BarProps) {
  const t = useT('captaincore');
  return (
    <div className="ax-filterbar">
      <div className="ax-filterbar__row">
        {search}
        {children}
        {count ? <span className="ax-filterbar__count">{count}</span> : null}
        {action ? <div className="ax-filterbar__action">{action}</div> : null}
      </div>
      {chips.length > 0 ? (
        <div className="ax-filterbar__chips" role="group" aria-label={t('filter.active')}>
          {chips.map((chip) => (
            <button key={chip.key} type="button" className="ax-chip ax-view-ok" title={t('filter.clear_one')} onClick={chip.onClear}>
              {chip.label}
              <span aria-hidden="true">×</span>
            </button>
          ))}
          {onReset ? (
            <button type="button" className="ax-linkbtn ax-view-ok" onClick={onReset}>
              {t('filter.clear_all')}
            </button>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

type SearchProps = {
  value: string;
  onSearch: (value: string) => void;
  label: string;
  placeholder?: string;
  /** Filter on every key. Without it the search waits until typing stops. */
  live?: boolean;
};

/** Holds what is being typed and passes it on when typing stops. */
function useTyped(value: string, onSearch: (value: string) => void, live: boolean) {
  const [draft, setDraft] = useState(value);
  const timer = useRef<number | undefined>(undefined);
  const send = useRef(onSearch);
  send.current = onSearch;

  useEffect(() => {
    setDraft(value);
  }, [value]);
  useEffect(() => () => window.clearTimeout(timer.current), []);

  function change(next: string): void {
    setDraft(next);
    window.clearTimeout(timer.current);
    if (live) {
      onSearch(next);
      return;
    }
    timer.current = window.setTimeout(() => send.current(next), 450);
  }
  function now(): void {
    window.clearTimeout(timer.current);
    onSearch(draft);
  }
  return { draft, change, now };
}

export function SearchBox({ value, onSearch, label, placeholder, live = false }: SearchProps) {
  const { draft, change, now } = useTyped(value, onSearch, live);
  return (
    <span className="ax-searchbox">
      <svg viewBox="0 0 24 24" aria-hidden="true">
        <circle cx="11" cy="11" r="7" />
        <path d="m20 20-4-4" />
      </svg>
      <input
        type="search"
        className="ax-view-ok"
        value={draft}
        aria-label={label}
        placeholder={placeholder ?? label}
        onChange={(event) => change(event.target.value)}
        onKeyDown={(event) => {
          if (event.key === 'Enter' && !live) {
            event.preventDefault();
            now();
          }
        }}
      />
    </span>
  );
}

type InputProps = {
  label: string;
  value: string;
  onChange: (value: string) => void;
  numeric?: boolean;
};

/** A filter to type in, for a number or an extension. */
export function FilterInput({ label, value, onChange, numeric = false }: InputProps) {
  const { draft, change, now } = useTyped(value, onChange, false);
  return (
    <label className={`ax-filterselect${value !== '' ? ' is-set' : ''}`}>
      <span>{label}:</span>
      <input
        className="ax-view-ok"
        inputMode={numeric ? 'numeric' : undefined}
        value={draft}
        onChange={(event) => change(numeric ? event.target.value.replace(/\D/g, '') : event.target.value)}
        onKeyDown={(event) => {
          if (event.key === 'Enter') {
            event.preventDefault();
            now();
          }
        }}
      />
    </label>
  );
}

type SelectProps = {
  label: string;
  help?: string;
  /** The value that means nothing was picked. */
  base?: string;
  value: string;
  onChange: (value: string) => void;
  options: ReadonlyArray<{ value: string; label: string }>;
};

/** A filter that shows its own name, so "All" always says all of what. */
export function FilterSelect({ label, help, base = '', value, onChange, options }: SelectProps) {
  const select = (
    <label className={`ax-filterselect${value !== base ? ' is-set' : ''}`}>
      <span>{label}:</span>
      <select className="ax-view-ok" value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>
    </label>
  );
  return help ? (
    <span className="ax-filterhelp">
      {select}
      <HelpTip float label={label} help={help} />
    </span>
  ) : (
    select
  );
}
