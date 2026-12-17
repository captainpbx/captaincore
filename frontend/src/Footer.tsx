import { useEffect, useState } from 'react';
import { Modal } from '@captaincore/ui';
import { useT } from './i18n';
import { BRAND_CHANGE_EVENT, readBrandName, readBrandProduct } from './theme';

/** Matches `bin/captain` / `bin/captain` Symfony Console version. */
export const APP_VERSION = '1.1.0';

/**
 * Appropriate Legal Notices required by the AGPL and by the additional terms
 * in NOTICE: the "Powered by CaptainPBX" attribution, the Corresponding Source
 * and the license. They open from the name and version in the footer, on every
 * page. A modified version must point SOURCE_URL at its own source.
 */
export const PROJECT_URL = 'https://www.captainpbx.com';
export const SOURCE_URL = 'https://github.com/captainpbx/captaincore';
export const LICENSE_URL = 'https://github.com/captainpbx/captaincore/blob/master/NOTICE';

export function AppFooter() {
  const t = useT('captaincore');
  const [about, setAbout] = useState(false);
  const [name, setName] = useState(readBrandName);
  const [product, setProduct] = useState(readBrandProduct);

  useEffect(() => {
    const sync = (): void => {
      setName(readBrandName());
      setProduct(readBrandProduct());
    };
    sync();
    window.addEventListener(BRAND_CHANGE_EVENT, sync);
    return () => window.removeEventListener(BRAND_CHANGE_EVENT, sync);
  }, []);

  const title = product !== '' ? `${name} ${product}` : name;

  return (
    <footer className="app-footer">
      <button type="button" className="app-footer-copy ax-view-ok" aria-label={t('about.open', { name: title })} title={t('about.open', { name: title })} onClick={() => setAbout(true)}>
        {title} {APP_VERSION}
      </button>
      {about ? (
        <Modal title={`${title} ${APP_VERSION}`} size="sm" onClose={() => setAbout(false)}>
          <ul className="app-about">
            <li>
              {t('about.powered_by')}{' '}
              <a href={PROJECT_URL} target="_blank" rel="noopener noreferrer">
                CaptainPBX
              </a>
            </li>
            <li>
              <a href={SOURCE_URL} target="_blank" rel="noopener noreferrer">
                {t('about.source')}
              </a>
            </li>
            <li>
              <a href={LICENSE_URL} target="_blank" rel="noopener noreferrer">
                {t('about.license')}
              </a>
            </li>
          </ul>
        </Modal>
      ) : null}
    </footer>
  );
}
