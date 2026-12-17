import { useId, useRef, useState, type PointerEvent as ReactPointerEvent, type ReactNode } from 'react';
import { Dialog } from '@base-ui/react/dialog';
import { ModalFooterContext } from './viewOnly';
import { overlayHost } from './shell';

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

/** The first field of a form. A page that already focused one keeps it. */
export function firstField(popup: HTMLElement | null): HTMLElement | boolean {
  if (!popup || popup.contains(document.activeElement)) {
    return false;
  }
  return popup.querySelector<HTMLElement>('input:not([type="hidden"]):not([type="checkbox"]):not([disabled]), select:not([disabled]), textarea:not([disabled])') ?? popup;
}

function clamp(value: number, min: number, max: number): number {
  return Math.min(max, Math.max(min, value));
}

export function Modal({ title, eyebrow, hint, size = 'md', resizable = false, onClose, footer, children }: Props) {
  const dialogRef = useRef<HTMLDivElement | null>(null);
  const [box, setBox] = useState<{ width: number; height: number } | null>(null);

  const titleId = useId();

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
    <Dialog.Root open modal="trap-focus" disablePointerDismissal onOpenChange={(open) => (open ? undefined : onClose())}>
      <Dialog.Portal container={overlayHost()}>
        <Dialog.Backdrop className="ax-modal-backdrop" forceRender />
        <Dialog.Popup
          ref={dialogRef}
          className={`ax-modal${sizeClass}${resizeClass}`}
          aria-labelledby={titleId}
          initialFocus={() => firstField(dialogRef.current)}
          style={box ? { width: box.width, height: box.height, maxWidth: 'none', maxHeight: 'none' } : undefined}
        >
        <header className="ax-modal-head">
          <div>
            {eyebrow ? <p className="ax-modal-eyebrow">{eyebrow}</p> : null}
            <strong id={titleId}>{title}</strong>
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
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
