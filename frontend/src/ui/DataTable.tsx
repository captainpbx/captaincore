import { Fragment, useEffect, useRef, useState, type ReactNode } from 'react';
import { useT } from '../i18n';
import { Button } from './Button';
import { HelpTip } from './HelpTip';
import { Pagination } from './Pagination';

export type DataColumn<T> = {
  key: string;
  label: string;
  /** Keeps the label for screen readers only, for action and checkbox columns. */
  hideLabel?: boolean;
  /** Replaces the label, for a select-all checkbox. */
  head?: ReactNode;
  help?: string;
  align?: 'start' | 'end' | 'center';
  /** The name the server sorts by. Without it the header is not clickable. */
  sort?: string;
  /** Direction of the first click. */
  first?: 'asc' | 'desc';
  width?: string;
  className?: string;
  render: (row: T) => ReactNode;
};

export type SortState = { by: string; dir: 'asc' | 'desc' };

type Props<T> = {
  columns: DataColumn<T>[];
  rows: T[];
  rowKey: (row: T) => string;
  label?: string;
  sort?: SortState;
  onSort?: (next: SortState) => void;
  /** Opens the record. The first cell also needs a real link or button for the keyboard. */
  onRow?: (row: T) => void;
  rowClass?: (row: T) => string | undefined;
  /** Content under an open row, or null when it is closed. */
  detail?: (row: T) => ReactNode;
  title?: ReactNode;
  tools?: ReactNode;
  loading?: boolean;
  empty?: ReactNode;
  error?: ReactNode;
  onRetry?: () => void;
  page?: number;
  pageCount?: number;
  hasMore?: boolean;
  total?: number | null;
  perPage?: number;
  perPageOptions?: readonly number[];
  onPage?: (page: number) => void;
  onPerPage?: (size: number) => void;
};

const interactive = 'a, button, input, select, textarea, label, audio, [role="button"], [role="switch"]';

/** The table of every list and report. Sorting, filtering, and paging are done by the server. */
export function DataTable<T>({
  columns,
  rows,
  rowKey,
  label,
  sort,
  onSort,
  onRow,
  rowClass,
  detail,
  title,
  tools,
  loading = false,
  empty,
  error,
  onRetry,
  page = 1,
  pageCount,
  hasMore = false,
  total,
  perPage = 25,
  perPageOptions = [25, 50, 100],
  onPage,
  onPerPage,
}: Props<T>) {
  const t = useT('captaincore');
  const bare = rows.length === 0;
  const scroll = useRef<HTMLDivElement>(null);
  const [fits, setFits] = useState(false);

  /* The column names can only stay in view while the page scrolls if the table needs no sideways scroll of its own. */
  useEffect(() => {
    const box = scroll.current;
    const table = box?.firstElementChild;
    if (!box || !table || typeof ResizeObserver === 'undefined') {
      return;
    }
    const watch = new ResizeObserver(() => setFits(table.scrollWidth <= box.clientWidth + 1));
    watch.observe(box);
    watch.observe(table);
    return () => watch.disconnect();
  }, []);

  function sortBy(column: DataColumn<T>): void {
    if (!column.sort || !onSort) {
      return;
    }
    const active = sort?.by === column.sort;
    onSort({ by: column.sort, dir: active ? (sort.dir === 'asc' ? 'desc' : 'asc') : (column.first ?? 'asc') });
  }

  return (
    <section className={`ax-datatable${loading ? ' is-loading' : ''}`} aria-busy={loading || undefined}>
      {title || tools ? (
        <header className="ax-datatable__head">
          {title ? <h2>{title}</h2> : null}
          {tools}
        </header>
      ) : null}
      <div ref={scroll} className={`ax-datatable__scroll${fits ? ' is-fit' : ''}`}>
        <table className="ax-table" aria-label={label}>
          <thead>
            <tr>
              {columns.map((column) => {
                const active = column.sort !== undefined && sort?.by === column.sort;
                return (
                  <th
                    key={column.key}
                    scope="col"
                    className={[column.align ? `is-${column.align}` : '', column.className ?? ''].join(' ').trim() || undefined}
                    style={column.width ? { width: column.width } : undefined}
                    aria-sort={active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : undefined}
                  >
                    <span className="ax-th">
                      {column.head ??
                        (column.hideLabel ? (
                          <span className="visually-hidden">{column.label}</span>
                        ) : column.sort && onSort ? (
                          <button type="button" className={`ax-th__sort ax-view-ok${active ? ' is-active' : ''}`} onClick={() => sortBy(column)}>
                            {column.label}
                            <svg viewBox="0 0 12 12" aria-hidden="true" className={active ? `is-${sort.dir}` : undefined}>
                              <path d="M6 2v8M3 7l3 3 3-3" />
                            </svg>
                          </button>
                        ) : (
                          column.label
                        ))}
                      {column.help ? <HelpTip float label={column.label} help={column.help} /> : null}
                    </span>
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody>
            {error
              ? null
              : rows.map((row) => {
                  const id = rowKey(row);
                  const below = detail?.(row) ?? null;
                  const extra = [rowClass?.(row) ?? '', below !== null ? 'is-open' : '', onRow ? 'is-link' : ''].join(' ').trim();
                  return (
                    <Fragment key={id}>
                      <tr
                        className={extra || undefined}
                        onClick={
                          onRow
                            ? (event) => {
                                const picked = window.getSelection()?.toString();
                                if (!picked && !(event.target as HTMLElement).closest(interactive)) {
                                  onRow(row);
                                }
                              }
                            : undefined
                        }
                      >
                        {columns.map((column) => (
                          <td key={column.key} className={[column.align ? `is-${column.align}` : '', column.className ?? ''].join(' ').trim() || undefined}>
                            {column.render(row)}
                          </td>
                        ))}
                      </tr>
                      {below !== null ? (
                        <tr className="ax-table__detail">
                          <td colSpan={columns.length}>{below}</td>
                        </tr>
                      ) : null}
                    </Fragment>
                  );
                })}
            {!error && bare && loading
              ? [0, 1, 2, 3, 4, 5].map((n) => (
                  <tr key={n} className="ax-table__shape" aria-hidden="true">
                    {columns.map((column) => (
                      <td key={column.key}>
                        <span />
                      </td>
                    ))}
                  </tr>
                ))
              : null}
          </tbody>
        </table>
        {error ? (
          <div className="ax-datatable__state" role="alert">
            <p>{error}</p>
            {onRetry ? (
              <Button viewOk onClick={onRetry}>
                {t('table.retry')}
              </Button>
            ) : null}
          </div>
        ) : bare && !loading ? (
          <div className="ax-datatable__state">{empty ?? <p>{t('table.empty')}</p>}</div>
        ) : null}
      </div>
      {onPage && !error && !bare ? (
        <footer className="ax-datatable__foot">
          {onPerPage ? (
            <label className="ax-datatable__size">
              <span>{t('table.rows')}</span>
              <select className="ax-view-ok" value={perPage} onChange={(event) => onPerPage(Number(event.target.value))}>
                {perPageOptions.map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </select>
            </label>
          ) : null}
          <Pagination page={page} pageCount={pageCount} hasMore={hasMore} total={total} perPage={perPage} onPage={onPage} always />
        </footer>
      ) : null}
    </section>
  );
}
