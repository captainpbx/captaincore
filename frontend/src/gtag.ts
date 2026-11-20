type TelemetrySnapshot = {
  enabled?: boolean;
  measurement_id?: string;
  os?: string;
  tenants?: number;
  users?: number;
};

declare global {
  interface Window {
    dataLayer?: unknown[];
    gtag?: (...args: unknown[]) => void;
  }
}

const SCRIPT_ATTR = 'data-captain-gtag';

let configuredId = '';

function pathOnly(page: string): string {
  const raw = page.split('?')[0] ?? page;
  return raw === '' ? '/' : raw;
}

export type GtagOpts = { setupStep?: string };

/**
 * Official gtag snippet uses dataLayer.push(arguments), not push([...args]).
 * Nested arrays never become GA4 collect hits - only gtag/js would load.
 */
function installStub(): void {
  window.dataLayer = window.dataLayer ?? [];
  if (typeof window.gtag === 'function') {
    return;
  }
  window.gtag = function gtag(): void {
    // eslint-disable-next-line prefer-rest-params
    window.dataLayer?.push(arguments);
  };
}

export function applyGtag(snapshot: TelemetrySnapshot, page: string, opts?: GtagOpts): void {
  const id = (snapshot.measurement_id ?? '').trim();
  if (!snapshot.enabled || id === '') {
    removeGtag();
    return;
  }
  installStub();
  ensureScript(id);
  const gtag = window.gtag;
  if (typeof gtag !== 'function') {
    return;
  }
  const path = pathOnly(page);
  const location = window.location.origin + (path.startsWith('/') ? path : '/' + path) + window.location.search;
  if (configuredId !== id) {
    // index.html already ran js + config; only re-config if this tab installed the tag from JS.
    if (!document.querySelector(`script[src*="googletagmanager.com/gtag/js"]`)) {
      gtag('js', new Date());
      gtag('config', id, {
        anonymize_ip: true,
        send_page_view: true,
        page_path: path,
        page_title: path,
        page_location: location,
      });
    }
    configuredId = id;
  } else {
    gtag('event', 'page_view', {
      page_path: path,
      page_title: path,
      page_location: location,
    });
  }
  if (path === '/login' || path === '/portal/login') {
    gtag('event', 'captain_login');
  }
  if (path === '/setup') {
    const setupStep = opts?.setupStep ?? 'license';
    gtag('event', 'captain_setup', { setup_step: setupStep });
    gtag('event', 'captain_setup_step', { setup_step: setupStep });
  }
  gtag('event', 'captain_usage', {
    tenant_count: snapshot.tenants ?? 0,
    user_count: snapshot.users ?? 0,
    host_os: snapshot.os ?? 'unknown',
  });
}

function ensureScript(id: string): void {
  if (document.querySelector(`script[src*="googletagmanager.com/gtag/js"]`)) {
    return;
  }
  const el = document.createElement('script');
  el.async = true;
  el.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`;
  el.setAttribute(SCRIPT_ATTR, '1');
  document.head.appendChild(el);
}

function removeGtag(): void {
  configuredId = '';
  document.querySelectorAll(`script[${SCRIPT_ATTR}]`).forEach((n) => n.remove());
}
