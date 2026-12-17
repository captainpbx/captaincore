import { useEffect, useState, type ReactNode } from 'react';

type Props = {
  title: string;
  note?: ReactNode;
  /** Folds the section closed. It opens by itself when a field inside is wrong. */
  advanced?: boolean;
  invalid?: boolean;
  children: ReactNode;
};

/** Section name and note on the left, its fields on the right. */
export function FormSection({ title, note, advanced = false, invalid = false, children }: Props) {
  const [open, setOpen] = useState(!advanced || invalid);
  useEffect(() => {
    if (invalid) {
      setOpen(true);
    }
  }, [invalid]);
  return (
    <section className={`ax-form-section${advanced ? ' is-advanced' : ''}${open ? ' is-open' : ''}`}>
      <div className="ax-form-section__head">
        {advanced ? (
          <button type="button" className="ax-form-section__toggle ax-view-ok" aria-expanded={open} onClick={() => setOpen((value) => !value)}>
            <span className="ax-nav-chevron" aria-hidden="true" />
            {title}
          </button>
        ) : (
          <h2>{title}</h2>
        )}
        {note ? <p>{note}</p> : null}
      </div>
      {open ? <div className="ax-form-grid">{children}</div> : null}
    </section>
  );
}

/** The card around the sections of one record. */
export function RecordForm({ children }: { children: ReactNode }) {
  return <div className="ax-record">{children}</div>;
}
