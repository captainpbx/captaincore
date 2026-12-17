import { useCallback, useState, type ReactNode } from 'react';
import { useT } from '../i18n';
import { Confirm } from './Confirm';
import { Spinner } from './EmptyState';

type Props = {
  title: string;
  lede?: ReactNode;
  meta?: ReactNode;
  actions?: ReactNode;
  /** With `dirty`, leaving asks first. */
  back?: { label: string; onClick: () => void; dirty?: boolean };
  children: ReactNode;
  className?: string;
  /** First-load fetch: keep the title, replace the body with a spinner. */
  loading?: boolean;
};

export function Page({ title, lede, meta, actions, back, children, className, loading = false }: Props) {
  const t = useT('captaincore');
  const [leaving, setLeaving] = useState(false);
  const extra = className ? ` ${className}` : '';
  return (
    <section className={`ax-page${extra}`} aria-labelledby="ax-page-title">
      <header className="ax-page-head">
        <div>
          {back ? (
            <button type="button" className="ax-page-back ax-view-ok" onClick={() => (back.dirty ? setLeaving(true) : back.onClick())}>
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
      {leaving && back ? (
        <Confirm
          title={t('save.leave_title')}
          body={t('save.leave_body')}
          confirmLabel={t('save.leave')}
          danger
          onCancel={() => setLeaving(false)}
          onConfirm={back.onClick}
        />
      ) : null}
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
