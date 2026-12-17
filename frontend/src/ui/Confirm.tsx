import { useT } from '../i18n';
import { Modal } from './Modal';
import { Button } from './Button';

type Props = {
  title: string;
  body: string;
  confirmLabel?: string;
  danger?: boolean;
  onCancel: () => void;
  onConfirm: () => void;
};

export function Confirm({ title, body, confirmLabel, danger, onCancel, onConfirm }: Props) {
  const t = useT('captaincore');
  return (
    <Modal
      title={title}
      size="sm"
      onClose={onCancel}
      footer={
        <>
          <Button variant="secondary" onClick={onCancel}>
            {t('action.cancel')}
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm}>
            {confirmLabel ?? t('action.confirm')}
          </Button>
        </>
      }
    >
      <p className="ax-help-text">{body}</p>
    </Modal>
  );
}
