import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react';
import { ModalFooterContext } from './viewOnly';

type Props = {
  title: string;
  eyebrow?: string;
  hint?: ReactNode;
  size?: 'sm' | 'md' | 'lg' | 'xl';
  resizable?: boolean;
  onClose: () => void;
  footer?: ReactNode;
  children: ReactNode;
};

function clamp(value: number, min: number, max: number): number {
  return Math.min(max, Math.max(min, value));
}

export function Modal({ title, eyebrow, hint, size = 'md', resizable = false, onClose, footer, children }: Props) {
  const dialogRef = useRef<HTMLDivElement | null>(null);
  const [box, setBox] = useState<{ width: number; height: number } | null>(null);

  useEffect(() => {
    function onKey(e: KeyboardEvent): void {
      if (e.key === 'Escape') {
        onClose();
      }
    }
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);

  function onResizePointerDown(event: ReactPointerEvent<HTMLSpanElement>): void {
    if (event.button !== 0) {
      return;
    }
    event.preventDefault();
    const el = dialogRef.current;
    if (!el) {
      return;
    }
    const startX = event.clientX;
    const startY = event.clientY;
    const startW = el.offsetWidth;
    const startH = el.offsetHeight;

    function move(ev: PointerEvent): void {
      setBox({
        width: clamp(startW + ev.clientX - startX, 480, window.innerWidth - 24),
        height: clamp(startH + ev.clientY - startY, 360, window.innerHeight - 24),
      });
    }

    function up(): void {
      document.removeEventListener('pointermove', move);
      document.removeEventListener('pointerup', up);
      document.removeEventListener('pointercancel', up);
    }

    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', up);
    document.addEventListener('pointercancel', up);
  }

  const sizeClass = size === 'sm' ? ' ax-modal-sm' : size === 'lg' ? ' ax-modal-lg' : size === 'xl' ? ' ax-modal-xl' : '';
  const resizeClass = resizable ? ' is-resizable' : '';

  return (
    <div className="ax-modal-backdrop" role="presentation">
      <div
        ref={dialogRef}
        className={`ax-modal${sizeClass}${resizeClass}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby="ax-modal-title"
        style={box ? { width: box.width, height: box.height, maxWidth: 'none', maxHeight: 'none' } : undefined}
      >
        <header className="ax-modal-head">
          <div>
            {eyebrow ? <p className="ax-modal-eyebrow">{eyebrow}</p> : null}
            <strong id="ax-modal-title">{title}</strong>
            {hint ? <p>{hint}</p> : null}
          </div>
          <button type="button" className="ax-btn ax-btn-secondary ax-modal-close" onClick={onClose} aria-label="Close">
            Close
          </button>
        </header>
        <div className="ax-modal-body">
          {children}
          {footer ? (
            <ModalFooterContext.Provider value={true}>
              <div className="ax-modal-foot">{footer}</div>
            </ModalFooterContext.Provider>
          ) : null}
        </div>
        {resizable ? (
          <span
            className="ax-modal-resize"
            role="slider"
            aria-label="Resize"
            aria-orientation="vertical"
            onPointerDown={onResizePointerDown}
          />
        ) : null}
      </div>
    </div>
  );
}
