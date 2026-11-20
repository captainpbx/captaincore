import { useEffect, useState } from 'react';
import {
  bundledLockupSrc,
  bundledMarkSrc,
  resolveTheme,
  subscribeSystemTheme,
  THEME_CHANGE_EVENT,
  type ResolvedTheme,
} from '../theme';
import { useT } from '../i18n';
import './boot-splash.css';

type Props = {
  /** Sit inside page chrome instead of covering the viewport. */
  embed?: boolean;
};

export function BootSplash({ embed = false }: Props) {
  const t = useT('captaincore');
  const [theme, setTheme] = useState<ResolvedTheme>(() => resolveTheme());

  useEffect(() => {
    const sync = (): void => setTheme(resolveTheme());
    window.addEventListener(THEME_CHANGE_EVENT, sync);
    const stop = subscribeSystemTheme(sync);
    return () => {
      window.removeEventListener(THEME_CHANGE_EVENT, sync);
      stop();
    };
  }, []);

  return (
    <div
      className={embed ? 'boot-splash boot-splash--embed' : 'boot-splash'}
      role="status"
      aria-live="polite"
      aria-label={t('loading')}
    >
      <div className="boot-splash-stage" aria-hidden="true">
        <span className="boot-splash-ring" />
        <img className="boot-splash-mark" src={bundledMarkSrc(theme)} alt="" />
      </div>
      <img className="boot-splash-word" src={bundledLockupSrc(theme)} alt="CaptainPBX" />
    </div>
  );
}
