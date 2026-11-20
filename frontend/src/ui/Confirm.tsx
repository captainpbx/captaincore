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

export function Confirm({ title, body, confirmLabel = 'Confirm', danger, onCancel, onConfirm }: Props) {
  return (
    <Modal
      title={title}
      size="sm"
      onClose={onCancel}
      footer={
        <>
          <Button variant="secondary" onClick={onCancel}>
            Cancel
          </Button>
          <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <p className="ax-help-text">{body}</p>
    </Modal>
  );
}
