import { useCallback, useEffect, useState } from 'react';
import { api } from '@captaincore/api';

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
  const [open, setOpen] = useState(false);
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
    const t = window.setInterval(() => void refresh(), 30000);
    return () => window.clearInterval(t);
  }, [refresh]);

  async function markRead(id: string): Promise<void> {
    await api('POST', `/api/v1/captaincore/notifications/${id}/read`);
    void refresh();
  }

  async function dismiss(id: string): Promise<void> {
    await api('POST', `/api/v1/captaincore/notifications/${id}/dismiss`);
    void refresh();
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
        className="notify-bell-trigger"
        aria-label="Notifications"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        Alerts
        {unread > 0 ? <span className="notify-badge">{unread > 99 ? '99+' : unread}</span> : null}
      </button>
      {open ? (
        <div className="notify-panel" role="dialog" aria-label="Notification center">
          <div className="notify-panel-head">
            <strong>Notification center</strong>
            <button type="button" onClick={() => setOpen(false)}>
              Close
            </button>
          </div>
          {items.length === 0 ? (
            <p className="notify-empty">No alerts right now.</p>
          ) : (
            <ul className="notify-list">
              {items.map((n) => {
                const href = typeof n.href === 'string' && n.href.startsWith('/') ? n.href : '';
                const action = typeof n.action === 'string' && n.action.trim() !== '' ? n.action : 'Open';
                return (
                  <li key={n.id} className={`notify-item severity-${n.severity ?? 'info'}${n.read_at ? '' : ' is-unread'}`}>
                    <div>
                      <div className="notify-title">{n.title ?? 'Alert'}</div>
                      <div className="notify-body">{n.body ?? ''}</div>
                    </div>
                    <div className="notify-actions">
                      {href ? (
                        <button type="button" onClick={() => openHref(href)}>
                          {action}
                        </button>
                      ) : null}
                      {!n.read_at ? (
                        <button type="button" onClick={() => void markRead(n.id)}>
                          Mark read
                        </button>
                      ) : null}
                      <button type="button" onClick={() => void dismiss(n.id)}>
                        Dismiss
                      </button>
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
