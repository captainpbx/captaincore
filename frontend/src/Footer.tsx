import { useEffect, useState } from 'react';
import { BRAND_CHANGE_EVENT, readBrandName, readBrandProduct } from './theme';

/** Matches `bin/captain` / `bin/captain` Symfony Console version. */
export const APP_VERSION = '1.1.0';

/**
 * Appropriate Legal Notices required by the AGPL and by the additional terms
 * in NOTICE: the "Powered by CaptainPBX" attribution, the Corresponding Source
 * and the license. A modified version must point SOURCE_URL at its own source.
 */
export const PROJECT_URL = 'https://www.captainpbx.com';
export const SOURCE_URL = 'https://github.com/captainpbx/captaincore';
export const LICENSE_URL = 'https://github.com/captainpbx/captaincore/blob/master/NOTICE';

export function AppFooter() {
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
      <p className="app-footer-copy">
        {title} {APP_VERSION}
      </p>
      <p className="app-footer-legal">
        Powered by{' '}
        <a href={PROJECT_URL} target="_blank" rel="noopener noreferrer">
          CaptainPBX
        </a>
        {' · '}
        <a href={SOURCE_URL} target="_blank" rel="noopener noreferrer">
          Source code
        </a>
        {' · '}
        <a href={LICENSE_URL} target="_blank" rel="noopener noreferrer">
          License (AGPL-3.0)
        </a>
      </p>
    </footer>
  );
}
