import { useCallback, useEffect, useState } from 'react';
import { api, NOTIFICATIONS_CHANGED } from '@captaincore/api';
import { useT } from '@captaincore/i18n';
import { Button, useToast } from '@captaincore/ui';

type NotificationRow = {
  id: string;
  severity?: string;
  title?: string;
  body?: string;
  read_at?: string | null;
  created_at?: string;
  href?: string | null;
  action?: string | null;
};

export function NotificationBell({ onGo }: { onGo?: (path: string) => void }) {
  const t = useT('captaincore');
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [unread, setUnread] = useState(0);
  const [items, setItems] = useState<NotificationRow[]>([]);

  const refresh = useCallback(async () => {
    const res = await api('GET', '/api/v1/captaincore/notifications?limit=20');
    if (!res.ok) {
      return;
    }
    setUnread(typeof res.data.unread === 'number' ? res.data.unread : 0);
    setItems(Array.isArray(res.data.notifications) ? (res.data.notifications as NotificationRow[]) : []);
  }, []);

  useEffect(() => {
    void refresh();
    const timer = window.setInterval(() => void refresh(), 30000);
    const onChange = (): void => void refresh();
    window.addEventListener(NOTIFICATIONS_CHANGED, onChange);
    return () => {
      window.clearInterval(timer);
      window.removeEventListener(NOTIFICATIONS_CHANGED, onChange);
    };
  }, [refresh]);

  async function markRead(id: string): Promise<void> {
    await api('POST', `/api/v1/captaincore/notifications/${id}/read`);
    void refresh();
  }

  async function resolve(id?: string): Promise<void> {
    setBusy(true);
    try {
      const res = await api('POST', id ? `/api/v1/captaincore/notifications/${id}/dismiss` : '/api/v1/captaincore/notifications/dismiss-all');
      if (!res.ok) {
        toast.error(t('notify.resolve_failed'));
      } else if (!id && typeof res.data.remaining === 'number' && res.data.remaining > 0) {
        toast.success(t('notify.resolved_rest', { count: res.data.remaining }));
      }
    } finally {
      setBusy(false);
      window.dispatchEvent(new Event(NOTIFICATIONS_CHANGED));
    }
  }

  function openHref(href: string): void {
    setOpen(false);
    if (onGo) {
      onGo(href);
      return;
    }
    window.location.assign(href);
  }

  return (
    <div className={`notify-bell${open ? ' is-open' : ''}`}>
      <button
        type="button"
        className="notify-bell-trigger ax-icon-btn ax-view-ok"
        aria-label={unread > 0 ? t('notify.bell_unread', { count: unread }) : t('notify.bell')}
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M6 9.5a6 6 0 1 1 12 0c0 4 1.5 5.5 1.5 5.5H4.5S6 13.5 6 9.5z" stroke="currentColor" strokeWidth="1.6" strokeLinejoin="round" />
          <path d="M10 18.5a2 2 0 0 0 4 0" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" />
        </svg>
        {unread > 0 ? <span className="notify-badge">{unread > 99 ? '99+' : unread}</span> : null}
      </button>
      {open ? (
        <div className="notify-panel" role="dialog" aria-label={t('notify.title')}>
          <div className="notify-panel-head">
            <strong>{t('notify.title')}</strong>
            <div className="ax-row-actions">
              {items.length > 0 ? (
                <Button type="button" variant="ghost" busy={busy} onClick={() => void resolve()}>
                  {t('notify.resolve_all')}
                </Button>
              ) : null}
              <Button type="button" variant="ghost" viewOk onClick={() => setOpen(false)}>
                {t('notify.close')}
              </Button>
            </div>
          </div>
          {items.length === 0 ? (
            <p className="notify-empty">{t('notify.empty')}</p>
          ) : (
            <ul className="notify-list">
              {items.map((n) => {
                const href = typeof n.href === 'string' && n.href.startsWith('/') ? n.href : '';
                const action = typeof n.action === 'string' && n.action.trim() !== '' ? n.action : t('notify.open');
                return (
                  <li key={n.id} className={`notify-item severity-${n.severity ?? 'info'}${n.read_at ? '' : ' is-unread'}`}>
                    <div>
                      <div className="notify-title">{n.title ?? t('notify.alert')}</div>
                      <div className="notify-body">{n.body ?? ''}</div>
                    </div>
                    <div className="notify-actions">
                      {href ? (
                        <Button type="button" variant="ghost" viewOk onClick={() => openHref(href)}>
                          {action}
                        </Button>
                      ) : null}
                      {!n.read_at ? (
                        <Button type="button" variant="ghost" onClick={() => void markRead(n.id)}>
                          {t('notify.mark_read')}
                        </Button>
                      ) : null}
                      <Button type="button" variant="ghost" disabled={busy} onClick={() => void resolve(n.id)}>
                        {t('notify.resolve')}
                      </Button>
                    </div>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      ) : null}
    </div>
  );
}
