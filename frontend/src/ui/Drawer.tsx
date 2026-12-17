import { useId, useRef, type ReactNode } from 'react';
import { Dialog } from '@base-ui/react/dialog';
import { useT } from '../i18n';
import { Button } from './Button';
import { overlayHost } from './shell';
import { firstField } from './Modal';
import { ModalFooterContext } from './viewOnly';

type Props = {
  title: string;
  hint?: ReactNode;
  wide?: boolean;
  onClose: () => void;
  footer?: ReactNode;
  children: ReactNode;
};

/** A panel from the right for short forms and details. The page behind it stays in place. */
export function Drawer({ title, hint, wide = false, onClose, footer, children }: Props) {
  const t = useT('captaincore');
  const popup = useRef<HTMLDivElement | null>(null);
  const titleId = useId();
  return (
    <Dialog.Root open modal="trap-focus" disablePointerDismissal onOpenChange={(open) => (open ? undefined : onClose())}>
      <Dialog.Portal container={overlayHost()}>
        <Dialog.Backdrop className="ax-modal-backdrop" forceRender />
        <Dialog.Popup ref={popup} className={`ax-drawer${wide ? ' is-wide' : ''}`} aria-labelledby={titleId} initialFocus={() => firstField(popup.current)}>
          <header className="ax-modal-head">
            <div>
              <strong id={titleId}>{title}</strong>
              {hint ? <p>{hint}</p> : null}
            </div>
            <Button className="ax-modal-close" viewOk onClick={onClose}>
              {t('action.close')}
            </Button>
          </header>
          <div className="ax-drawer__body">{children}</div>
          {footer ? (
            <ModalFooterContext.Provider value={true}>
              <div className="ax-drawer__foot">{footer}</div>
            </ModalFooterContext.Provider>
          ) : null}
        </Dialog.Popup>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
