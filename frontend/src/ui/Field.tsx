import { cloneElement, isValidElement, useId, type ReactElement, type ReactNode } from 'react';
import { useT } from '../i18n';

function bindId(node: ReactNode, id: string, describedBy?: string): ReactNode {
  if (!isValidElement(node)) {
    return node;
  }
  const el = node as ReactElement<{ id?: string; 'aria-describedby'?: string }>;
  return cloneElement(el, describedBy ? { id, 'aria-describedby': describedBy } : { id });
}

type Props = {
  name: string;
  label: string;
  help?: string;
  children: ReactNode;
};

export function Field({ name, label, help, children }: Props) {
  const t = useT('captaincore');
  const uid = useId();
  const inputId = uid + '-' + name;
  const helpId = uid + '-help';

  return (
    <div className={`ax-field${help ? ' ax-field--help' : ''}`}>
      <div className="ax-field-head">
        <label htmlFor={inputId}>{label}</label>
        {help ? (
          <span className="ax-help-wrap">
            <button
              type="button"
              className="ax-help"
              aria-label={t('field.about', { label })}
              aria-describedby={helpId}
              onMouseDown={(event) => {
                /* Keep focus on the button so help stays open; avoid layout thrash. */
                event.preventDefault();
                event.currentTarget.focus();
              }}
            >
              ?
            </button>
            <p id={helpId} className="ax-help-pop" role="tooltip">
              {help}
            </p>
          </span>
        ) : null}
      </div>
      {bindId(children, inputId, help ? helpId : undefined)}
    </div>
  );
}

export function Fields({ compact, children }: { compact?: boolean; children: ReactNode }) {
  return <div className={compact ? 'ax-fields ax-fields-compact' : 'ax-fields'}>{children}</div>;
}
