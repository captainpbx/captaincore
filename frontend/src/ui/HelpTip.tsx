import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { useT } from '../i18n';

type Props = {
  label: string;
  help: string;
  /**
   * Fixed viewport popover (portaled). Use in tables/lists where absolute
   * help is clipped or forces awkward page scroll.
   */
  float?: boolean;
};

/** Hover/focus “?” that shows full help text (same pattern as Field). */
export function HelpTip({ label, help, float = false }: Props) {
  const t = useT('captaincore');
  const helpId = useId();
  const hintId = useId();
  const btnRef = useRef<HTMLButtonElement>(null);
  const popRef = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top: number; left: number; width: number } | null>(null);

  function place(): void {
    const btn = btnRef.current;
    if (!btn) {
      return;
    }
    const r = btn.getBoundingClientRect();
    const width = Math.min(28 * 16, Math.max(16 * 16, window.innerWidth - 24));
    const left = Math.min(Math.max(12, r.left), window.innerWidth - width - 12);
    const gap = 8;
    const below = r.bottom + gap;
    const estimated = Math.min(window.innerHeight * 0.55, 320);
    const top =
      below + estimated > window.innerHeight - 12
        ? Math.max(12, r.top - gap - estimated)
        : below;
    setCoords({ top, left, width });
  }

  useLayoutEffect(() => {
    if (!float || !open) {
      return;
    }
    place();
  }, [float, open, help]);

  useEffect(() => {
    if (!float || !open) {
      return;
    }
    function onScrollOrResize(): void {
      place();
    }
    function onKey(ev: KeyboardEvent): void {
      if (ev.key === 'Escape') {
        setOpen(false);
      }
    }
    function onPointer(ev: MouseEvent): void {
      const node = ev.target as Node | null;
      if (btnRef.current?.contains(node) || popRef.current?.contains(node)) {
        return;
      }
      setOpen(false);
    }
    window.addEventListener('resize', onScrollOrResize);
    window.addEventListener('scroll', onScrollOrResize, true);
    window.addEventListener('keydown', onKey);
    window.addEventListener('mousedown', onPointer);
    return () => {
      window.removeEventListener('resize', onScrollOrResize);
      window.removeEventListener('scroll', onScrollOrResize, true);
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('mousedown', onPointer);
    };
  }, [float, open]);

  if (!float) {
    return (
      <span className="ax-help-wrap">
        <button
          type="button"
          className="ax-help"
          aria-label={t('field.about', { label })}
          aria-describedby={helpId}
          onMouseDown={(event) => {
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
    );
  }

  return (
    <span className={`ax-help-wrap ax-help-wrap--float${open ? ' is-open' : ''}`}>
      <button
        ref={btnRef}
        type="button"
        className={`ax-help${open ? ' is-open' : ''}`}
        aria-label={t('field.about_click', { label })}
        aria-expanded={open}
        aria-controls={helpId}
        aria-describedby={open ? undefined : hintId}
        title={open ? undefined : t('field.help_click')}
        onClick={(event) => {
          event.preventDefault();
          event.stopPropagation();
          if (open) {
            setOpen(false);
            return;
          }
          place();
          setOpen(true);
        }}
      >
        ?
      </button>
      {!open ? (
        <span id={hintId} className="ax-help-hint" role="tooltip">
          {t('field.help_click')}
        </span>
      ) : null}
      {open && coords
        ? createPortal(
            <p
              ref={popRef}
              id={helpId}
              className="ax-help-pop ax-help-pop--float"
              role="dialog"
              aria-label={label}
              style={{ top: coords.top, left: coords.left, width: coords.width }}
            >
              {help}
            </p>,
            document.body,
          )
        : null}
    </span>
  );
}
