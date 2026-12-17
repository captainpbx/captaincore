import { useEffect } from 'react';
import { useT } from '../i18n';
import { Button } from './Button';

type Props = {
  dirty: boolean;
  busy?: boolean;
  onSave: () => void;
  onDiscard: () => void;
  saveLabel?: string;
  error?: string | null;
};

/** Stays at the bottom of a record while something is not saved. */
export function SaveBar({ dirty, busy = false, onSave, onDiscard, saveLabel, error }: Props) {
  const t = useT('captaincore');
  useEffect(() => {
    if (!dirty) {
      return;
    }
    function warn(event: BeforeUnloadEvent): void {
      event.preventDefault();
    }
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);
  if (!dirty) {
    return null;
  }
  return (
    <div className="ax-savebar" role="region" aria-label={t('save.unsaved')}>
      <p className={error ? 'is-error' : undefined} role={error ? 'alert' : undefined}>
        {error || t('save.unsaved')}
      </p>
      <Button disabled={busy} onClick={onDiscard}>
        {t('save.discard')}
      </Button>
      <Button variant="primary" busy={busy} onClick={onSave}>
        {saveLabel ?? t('save.save')}
      </Button>
    </div>
  );
}
