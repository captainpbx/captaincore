import { useEffect, useRef, useState } from 'react';
import { TextSizeSwitcher, ThemeSwitcher } from './Brand';
import { IconUser } from './icons';
import { api, type AuthUser, type Tenant } from './api';
import { useI18n, useT } from './i18n';
import { applyPreferenceBag, type TextSize, type ThemePreference } from './theme';

type Props = {
  user: AuthUser;
  tenant?: Tenant | null;
  who?: string;
  onLogout: () => void;
};

function sessionHint(
  user: AuthUser,
  tenant: Tenant | null | undefined,
  t: (key: string) => string,
): string {
  if (user.platform_readonly) {
    return t('profile.roleViewOnly');
  }
  if (user.is_platform_admin) {
    return t('profile.roleAdmin');
  }
  const slug = tenant?.slug?.trim();
  if (slug) {
    return `@${slug}`;
  }
  return t('profile.roleUser');
}

export function UserProfile({ user, tenant = null, who, onLogout }: Props) {
  const t = useT('captaincore');
  const i18n = useI18n();
  const [open, setOpen] = useState(false);
  const [language, setLanguage] = useState('');
  const root = useRef<HTMLDivElement>(null);
  const label = (who ?? '').trim() || user.username;

  useEffect(() => {
    if (!open) {
      return;
    }
    function onDoc(event: MouseEvent): void {
      if (root.current && !root.current.contains(event.target as Node)) {
        setOpen(false);
      }
    }
    document.addEventListener('mousedown', onDoc);
    return () => document.removeEventListener('mousedown', onDoc);
  }, [open]);

  useEffect(() => {
    if (!open) {
      return;
    }
    void (async () => {
      const res = await api('GET', '/api/v1/auth/preferences');
      if (!res.ok || !res.data.preferences || typeof res.data.preferences !== 'object') {
        return;
      }
      applyPreferenceBag(res.data.preferences);
      const bag = res.data.preferences as { language?: string };
      setLanguage(typeof bag.language === 'string' ? bag.language : '');
    })();
  }, [open]);

  async function persistTheme(preference: ThemePreference): Promise<void> {
    const res = await api('PUT', '/api/v1/auth/preferences', { theme: preference });
    if (res.ok) {
      applyPreferenceBag(res.data.preferences);
    }
  }

  async function persistTextSize(size: TextSize): Promise<void> {
    const res = await api('PUT', '/api/v1/auth/preferences', { text_size: size });
    if (res.ok) {
      applyPreferenceBag(res.data.preferences);
    }
  }

  async function persistLanguage(next: string): Promise<void> {
    const res = await api('PUT', '/api/v1/auth/preferences', { language: next });
    if (!res.ok) {
      return;
    }
    setLanguage(next);
    window.location.reload();
  }

  return (
    <div className={`user-profile${open ? ' is-open' : ''}`} ref={root}>
      <button
        type="button"
        className="user-profile-trigger"
        aria-label={t('profile.aria')}
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
      >
        <IconUser className="user-profile-icon" />
        <span className="user-profile-who">
          <span data-testid="session">{label}</span>
          <small>{sessionHint(user, tenant, t)}</small>
        </span>
      </button>
      {open ? (
        <div className="user-profile-panel" role="dialog" aria-label={t('profile.aria')}>
          <div className="user-profile-head">
            <strong>{label}</strong>
            <span>{user.platform_readonly ? t('profile.roleViewOnly') : user.is_platform_admin ? t('profile.roleAdmin') : t('profile.signedIn')}</span>
            {user.email ? <span>{user.email}</span> : null}
          </div>
          <ThemeSwitcher onPersist={persistTheme} />
          <TextSizeSwitcher onPersist={persistTextSize} />
          <label className="user-profile-pref">
            {t('profile.language')}
            <select
              value={language}
              onChange={(e) => void persistLanguage(e.target.value)}
              aria-label={t('profile.language')}
            >
              <option value="">{t('profile.languageDefault')}</option>
              {i18n.locales.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.native !== '' && row.native !== row.id ? `${row.native} (${row.id})` : row.id}
                </option>
              ))}
            </select>
          </label>
          <button type="button" className="btn btn-secondary" onClick={onLogout}>
            {t('profile.logout')}
          </button>
        </div>
      ) : null}
    </div>
  );
}
