import { useT } from '../i18n';

type Props = {
  page: number;
  pageCount?: number;
  hasMore?: boolean;
  onPage: (page: number) => void;
  total?: number | null;
  perPage?: number;
  numeric?: boolean;
  /** Keep the line with the row count when there is only one page. */
  always?: boolean;
};

export function Pagination({
  page,
  pageCount,
  hasMore = false,
  onPage,
  total,
  perPage,
  numeric = true,
  always = false,
}: Props) {
  const t = useT('captaincore');
  const knownTotal = typeof total === 'number' && total >= 0;
  const knownCount = typeof pageCount === 'number' && pageCount > 0 && knownTotal;
  const canPrev = page > 1;
  const canNext = knownCount ? page < pageCount : hasMore;
  if (!canPrev && !canNext && !always) {
    return null;
  }
  const showNumbers = numeric && knownCount && pageCount <= 500;
  const buttons: number[] = [];
  if (showNumbers && pageCount) {
    const start = Math.max(1, page - 2);
    const end = Math.min(pageCount, start + 4);
    for (let n = start; n <= end; n++) {
      buttons.push(n);
    }
  }
  const size = perPage ?? 25;
  const from = knownTotal ? (page - 1) * size + 1 : null;
  const to = knownTotal && from !== null ? Math.min(total, page * size) : null;
  return (
    <>
      {canPrev || canNext ? <nav className="ax-pagination" aria-label="Pagination">
        <button type="button" className="ax-page-btn" disabled={!canPrev} onClick={() => onPage(page - 1)}>
          {t('table.previous')}
        </button>
        {buttons.map((n) => (
          <button
            key={n}
            type="button"
            className={n === page ? 'ax-page-btn is-active' : 'ax-page-btn'}
            aria-current={n === page ? 'page' : undefined}
            onClick={() => onPage(n)}
          >
            {n}
          </button>
        ))}
        <button type="button" className="ax-page-btn" disabled={!canNext} onClick={() => onPage(page + 1)}>
          {t('table.next')}
        </button>
      </nav> : null}
      {from !== null && to !== null && knownTotal ? (
        <p className="ax-pagination-meta">
          {t('table.showing', { from: from.toLocaleString(), to: to.toLocaleString(), total: total.toLocaleString() })}
        </p>
      ) : (
        <p className="ax-pagination-meta">{t('table.page', { n: page })}</p>
      )}
    </>
  );
}
