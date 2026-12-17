import { useCallback, useState, type ReactNode } from 'react';
import { Spinner } from './EmptyState';

type Props = {
  title: string;
  lede?: ReactNode;
  meta?: ReactNode;
  actions?: ReactNode;
  back?: { label: string; onClick: () => void };
  children: ReactNode;
  className?: string;
  /** First-load fetch: keep the title, replace the body with a spinner. */
  loading?: boolean;
};

export function Page({ title, lede, meta, actions, back, children, className, loading = false }: Props) {
  const extra = className ? ` ${className}` : '';
  return (
    <section className={`ax-page${extra}`} aria-labelledby="ax-page-title">
      <header className="ax-page-head">
        <div>
          {back ? (
            <button type="button" className="ax-page-back ax-view-ok" onClick={back.onClick}>
              {back.label}
            </button>
          ) : null}
          <h1 id="ax-page-title">{title}</h1>
          {lede ? <p className="ax-page-lede">{lede}</p> : null}
        </div>
        {meta || actions ? (
          <div className="ax-page-meta">
            {meta}
            {actions ? <div className="ax-page-actions">{actions}</div> : null}
          </div>
        ) : null}
      </header>
      {loading ? <Spinner block /> : children}
    </section>
  );
}

/** True until `done()` runs once - use for the first API fetch on a page. */
export function usePageLoading(): [boolean, () => void] {
  const [loading, setLoading] = useState(true);
  const done = useCallback(() => {
    setLoading(false);
  }, []);
  return [loading, done];
}
