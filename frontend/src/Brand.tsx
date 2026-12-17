import { useEffect, useId, useState } from 'react';
import {
  applyTheme,
  BRAND_CHANGE_EVENT,
  brandTitle,
  bundledLockupSrc,
  bundledMarkSrc,
  isBundledLockupSrc,
  readBrandLogoUrl,
  readBrandName,
  readBrandProduct,
  readBrandTagline,
  isRuntimeLogoSrc,
  readThemePreference,
  subscribeSystemTheme,
  THEME_CHANGE_EVENT,
  writeThemePreference,
  writeTextSize,
  readTextSize,
  type TextSize,
  type ThemePreference,
} from './theme';
import { useT } from './i18n';
import { IconMoon, IconSun, IconSystem } from './icons';

const DEFAULT_LOCKUP = bundledLockupSrc();

const THEME_OPTIONS: { id: ThemePreference; label: string; Icon: typeof IconSun }[] = [
  { id: 'light', label: 'theme.light', Icon: IconSun },
  { id: 'dark', label: 'theme.dark', Icon: IconMoon },
  { id: 'system', label: 'theme.system', Icon: IconSystem },
];

type ThemeSwitcherProps = {
  onPersist?: (preference: ThemePreference) => void | Promise<void>;
  busy?: boolean;
};

export function ThemeSwitcher({ onPersist, busy = false }: ThemeSwitcherProps) {
  const t = useT('captaincore');
  const labelId = useId();
  const [preference, setPreference] = useState<ThemePreference>(readThemePreference);

  useEffect(() => {
    applyTheme(readThemePreference());
    const sync = (): void => {
      const next = readThemePreference();
      setPreference(next);
      applyTheme(next);
    };
    window.addEventListener(THEME_CHANGE_EVENT, sync);
    const stop = subscribeSystemTheme(sync);
    return () => {
      window.removeEventListener(THEME_CHANGE_EVENT, sync);
      stop();
    };
  }, []);

  function onChange(next: ThemePreference): void {
    writeThemePreference(next);
    applyTheme(next);
    setPreference(next);
    void onPersist?.(next);
  }

  return (
    <div className={`user-profile-pref${busy ? ' is-busy' : ''}`}>
      <div className="user-profile-pref-head">
        <span id={labelId}>{t('profile.theme')}</span>
        {busy ? <span className="ax-spinner" aria-hidden="true" /> : null}
      </div>
      <div className="user-profile-pref-box" role="radiogroup" aria-labelledby={labelId} aria-busy={busy || undefined}>
        {THEME_OPTIONS.map(({ id, label, Icon }) => (
          <button
            key={id}
            type="button"
            role="radio"
            aria-label={t(label)}
            aria-checked={preference === id}
            className={preference === id ? 'is-active' : undefined}
            disabled={busy}
            onClick={() => onChange(id)}
          >
            <Icon />
          </button>
        ))}
      </div>
    </div>
  );
}

const TEXT_SIZE_OPTIONS: TextSize[] = ['small', 'standard', 'large', 'extra'];

export function TextSizeSwitcher({ onPersist, busy = false }: { onPersist?: (size: TextSize) => void | Promise<void>; busy?: boolean }) {
  const t = useT('captaincore');
  const [size, setSize] = useState<TextSize>(readTextSize);

  function onChange(next: TextSize): void {
    writeTextSize(next);
    setSize(next);
    void onPersist?.(next);
  }

  return (
    <label className="user-profile-pref">
      {t('profile.textSize')}
      <select aria-label={t('profile.textSize')} value={size} disabled={busy} onChange={(e) => onChange(e.target.value as TextSize)}>
        {TEXT_SIZE_OPTIONS.map((id) => (
          <option key={id} value={id}>
            {t(`profile.textSize.${id}`)}
          </option>
        ))}
      </select>
      <span className="user-profile-pref-help">{t('profile.textSizeHelp')}</span>
    </label>
  );
}

type BrandMarkProps = {
  variant?: 'compact' | 'full';
  showTagline?: boolean;
  href?: string;
  onNavigate?: (href: string) => void;
};

export function BrandMark({ variant = 'compact', showTagline = false, href, onNavigate }: BrandMarkProps) {
  const [name, setName] = useState(readBrandName);
  const [product, setProduct] = useState(readBrandProduct);
  const [tagline, setTagline] = useState(readBrandTagline);
  const [logo, setLogo] = useState(DEFAULT_LOCKUP);
  const [mark, setMark] = useState(bundledMarkSrc);

  useEffect(() => {
    const sync = (): void => {
      setName(readBrandName());
      setProduct(readBrandProduct());
      setTagline(readBrandTagline());
      const next = readBrandLogoUrl();
      if (isRuntimeLogoSrc(next) && !isBundledLockupSrc(next)) {
        setLogo(next);
        setMark(next);
        return;
      }
      setLogo(bundledLockupSrc());
      setMark(bundledMarkSrc());
    };
    sync();
    window.addEventListener(BRAND_CHANGE_EVENT, sync);
    window.addEventListener(THEME_CHANGE_EVENT, sync);
    const stop = subscribeSystemTheme(sync);
    return () => {
      window.removeEventListener(BRAND_CHANGE_EVENT, sync);
      window.removeEventListener(THEME_CHANGE_EVENT, sync);
      stop();
    };
  }, []);

  const title = brandTitle(name, product);
  const lockup = logo.includes('logo-lockup');

  const body = (
    <div className={`brand brand-${variant}${lockup ? ' brand-lockup' : ''}`} aria-label={title}>
      <img className="brand-logo-img brand-lockup-img" src={logo} alt={lockup ? title : ''} />
      <img className="brand-logo-img brand-mark-img" src={mark} alt="" />
      {lockup ? null : (
        <div className="brand-wordmark">
          <strong className="brand-name">{name}</strong>
          {product !== '' ? (
            <span className="brand-product">
              <i />
              {product}
              <i />
            </span>
          ) : null}
          {showTagline && tagline !== '' ? <span className="brand-tagline">{tagline}</span> : null}
        </div>
      )}
    </div>
  );
  if (!href) {
    return body;
  }
  return (
    <a
      className="brand-home"
      href={href}
      onClick={(event) => {
        if (!onNavigate || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
          return;
        }
        event.preventDefault();
        onNavigate(href);
      }}
    >
      {body}
    </a>
  );
}
