import { useCallback, useEffect, useRef, useState } from 'react';
import { api, type AuthUser } from '@captaincore/api';
import { useT } from '@captaincore/i18n';
import { Button, useToast } from '@captaincore/ui';

/** Pages can dispatch after save/publish so the header refreshes without waiting for the poll. */
export const APPLY_STATE_EVENT = 'captain:apply-state';

export function notifyApplyStateChanged(): void {
  window.dispatchEvent(new Event(APPLY_STATE_EVENT));
}

function canApply(user: AuthUser): boolean {
  if (user.platform_readonly) {
    return false;
  }
  if (user.is_platform_admin) {
    return true;
  }
  return (user.permissions ?? []).includes('asterisk.config.apply');
}

function readNeedsApply(data: Record<string, unknown>): boolean {
  const status = data.status;
  if (status && typeof status === 'object' && !Array.isArray(status)) {
    return (status as { needs_apply?: unknown }).needs_apply === true;
  }
  return data.needs_apply === true;
}

type Props = {
  user: AuthUser;
  /** Re-check when the shell navigates (any telephony page may have marked pending). */
  page?: string;
};

/**
 * Global Sync & Apply control in the admin header - visible only while Asterisk
 * config is pending. Hidden after a successful apply; kept visible if apply fails.
 */
export function HeaderSyncApply({ user, page }: Props) {
  const t = useT('captaincore');
  const toast = useToast();
  const [needsApply, setNeedsApply] = useState(false);
  const [applying, setApplying] = useState(false);
  const allowed = canApply(user);
  /** Bumps to ignore stale apply-status responses (poll vs apply race). */
  const fetchGen = useRef(0);

  const refresh = useCallback(async () => {
    if (!allowed) {
      setNeedsApply(false);
      return;
    }
    const gen = ++fetchGen.current;
    const res = await api('GET', '/api/v1/asterisk/apply-status');
    if (gen !== fetchGen.current) {
      return;
    }
    if (!res.ok) {
      return;
    }
    setNeedsApply(readNeedsApply(res.data));
  }, [allowed]);

  useEffect(() => {
    if (!allowed) {
      setNeedsApply(false);
      return;
    }
    void refresh();
    const id = window.setInterval(() => void refresh(), 12_000);
    const onFocus = () => void refresh();
    const onCustom = () => void refresh();
    window.addEventListener('focus', onFocus);
    window.addEventListener(APPLY_STATE_EVENT, onCustom);
    document.addEventListener('visibilitychange', onFocus);
    return () => {
      window.clearInterval(id);
      window.removeEventListener('focus', onFocus);
      window.removeEventListener(APPLY_STATE_EVENT, onCustom);
      document.removeEventListener('visibilitychange', onFocus);
    };
  }, [allowed, refresh, page]);

  // Only when pending - hidden the rest of the time (including after successful apply).
  if (!allowed || !needsApply) {
    return null;
  }

  async function apply(): Promise<void> {
    if (!needsApply || applying) {
      return;
    }
    setApplying(true);
    const res = await api('POST', '/api/v1/asterisk/apply', {});
    if (!res.ok) {
      setApplying(false);
      // Keep the button visible so the operator can retry.
      setNeedsApply(true);
      toast.error(t('apply.failed'), String(res.data.message ?? res.data.error ?? ''));
      void refresh();
      return;
    }
    // Invalidate in-flight status polls so a stale "pending" response cannot resurrect the button.
    fetchGen.current += 1;
    const stillPending = res.data.needs_apply === true;
    setNeedsApply(stillPending);
    setApplying(false);
    if (stillPending) {
      toast.error(t('apply.failed'));
      void refresh();
      return;
    }
    toast.success(t('apply.done'));
    // Confirm from server; if something is still pending it will show again.
    void refresh();
  }

  return (
    <div className="header-sync-apply is-pending">
      <Button
        variant="danger"
        className="header-sync-apply__btn"
        disabled={applying}
        title={t('apply.help_pending')}
        onClick={() => void apply()}
      >
        {applying ? t('apply.syncing') : t('apply.sync')}
      </Button>
    </div>
  );
}
