export type AuthUser = {
  id: string;
  username: string;
  email: string | null;
  is_platform_admin: boolean;
  /** Platform administrator who can view every screen and cannot change anything. */
  platform_readonly?: boolean;
  /** Portal session on a public-demo appliance: view and play only. */
  portal_readonly?: boolean;
  permissions?: string[];
};

export type Tenant = {
  id: string;
  name: string;
  slug: string;
  status: string;
  timezone: string;
  language: string;
  sip_domain?: string;
  short_code?: string;
  sip_base?: string;
  accept_unidentified_sip?: boolean;
  max_users?: number;
  max_extensions?: number;
  max_supervisors?: number;
  max_devices?: number;
  max_concurrent_calls?: number;
  max_outbound_calls?: number;
  voicemail_max_mb?: number;
  cdr_records_days?: number | null;
  recordings_days?: number | null;
  users_used?: number;
  extensions_used?: number;
  supervisors_used?: number;
  devices_used?: number;
};

export type NavItem = {
  id: string;
  label: string;
  category: string;
  path: string;
  order: number;
  scope?: 'platform' | 'tenant' | 'both';
};

export type NavCategory = {
  id: string;
  label: string;
  order: number;
};

export const SESSION_SURFACE_HEADER = 'X-Captain-Surface';
/** Sent after an alert is resolved, so the bell and the Watch board agree at once. */
export const NOTIFICATIONS_CHANGED = 'captain:notifications:changed';
export const SESSION_LOST_EVENT = 'captain:session-lost';
export type SessionSurface = 'admin' | 'portal';

const sessionLostNotified: Partial<Record<SessionSurface, boolean>> = {};

function requestUrl(input: RequestInfo | URL): string {
  if (typeof input === 'string') {
    return input;
  }
  if (input instanceof URL) {
    return input.href;
  }

  return input.url;
}

function requestPath(url: string): string {
  try {
    if (url.startsWith('http://') || url.startsWith('https://')) {
      return new URL(url).pathname;
    }
  } catch {
    /* relative */
  }

  return url.split('?')[0] ?? url;
}

/** Login / session probes - a 401 here is not “session just died mid-page”. */
function isAuthSessionProbe(url: string): boolean {
  const path = requestPath(url);

  return (
    path === '/api/v1/auth/me' ||
    path === '/api/v1/auth/csrf' ||
    path === '/api/v1/auth/login' ||
    path === '/api/v1/auth/logout' ||
    path === '/api/v1/portal/login' ||
    path.startsWith('/api/v1/auth/token/')
  );
}

function isSessionLostBody(body: Record<string, unknown>): boolean {
  const error = typeof body.error === 'string' ? body.error : '';

  return error === '' || error === 'unauthenticated' || error === 'token_expired';
}

export function resetSessionLostGuard(surface?: SessionSurface): void {
  if (surface) {
    sessionLostNotified[surface] = false;
    return;
  }
  sessionLostNotified.admin = false;
  sessionLostNotified.portal = false;
}

export function noteSessionLost(url?: string, surface?: SessionSurface): void {
  if (url !== undefined && isAuthSessionProbe(url)) {
    return;
  }
  if (typeof window === 'undefined') {
    return;
  }
  const which = sessionSurface(surface);
  if (sessionLostNotified[which]) {
    return;
  }
  sessionLostNotified[which] = true;
  window.dispatchEvent(new CustomEvent(SESSION_LOST_EVENT, { detail: { surface: which } }));
}

async function noteSessionLostFromResponse(url: string, res: Response, surface?: SessionSurface): Promise<void> {
  if (res.status !== 401 || isAuthSessionProbe(url)) {
    return;
  }
  const body = await readJson(res.clone());
  if (isSessionLostBody(body)) {
    noteSessionLost(url, surface);
  }
}

export function sessionSurface(explicit?: SessionSurface): SessionSurface {
  if (explicit) {
    return explicit;
  }
  if (typeof window === 'undefined') {
    return 'admin';
  }
  const raw = window.location.pathname.replace(/\/+$/, '') || '/';
  return raw === '/portal' || raw.startsWith('/portal/') ? 'portal' : 'admin';
}

export function surfaceHeaders(explicit?: SessionSurface): Record<string, string> {
  return { [SESSION_SURFACE_HEADER]: sessionSurface(explicit) };
}

/** Same-origin fetch that binds the admin or portal session cookie. */
export async function axFetch(
  input: RequestInfo | URL,
  init?: RequestInit,
  surface?: SessionSurface,
): Promise<Response> {
  const headers = new Headers(init?.headers);
  const bound = sessionSurface(surface);
  if (!headers.has(SESSION_SURFACE_HEADER)) {
    headers.set(SESSION_SURFACE_HEADER, bound);
  }
  const used = (headers.get(SESSION_SURFACE_HEADER) === 'portal' ? 'portal' : 'admin') as SessionSurface;
  const res = await fetch(input, {
    ...init,
    credentials: init?.credentials ?? 'same-origin',
    headers,
  });
  if (!res.ok) {
    await noteSessionLostFromResponse(requestUrl(input), res, used);
  }

  return res;
}

async function readJson(res: Response): Promise<Record<string, unknown>> {
  try {
    return (await res.json()) as Record<string, unknown>;
  } catch {
    return {};
  }
}

export async function fetchCsrf(surface?: SessionSurface): Promise<string> {
  const res = await axFetch('/api/v1/auth/csrf', undefined, surface);
  const body = await readJson(res);
  return typeof body.token === 'string' ? body.token : '';
}

/**
 * Raw validation codes for one field of a failed API body, such as ['unique'].
 * The fields entry holds readable text, so match on these instead.
 */
export function errorCodes(body: Record<string, unknown>, field: string): string[] {
  for (const source of [body.codes, body.fields]) {
    if (source && typeof source === 'object' && !Array.isArray(source)) {
      const raw = (source as Record<string, unknown>)[field];
      if (Array.isArray(raw)) {
        return raw.map(String);
      }
    }
  }
  return [];
}

/** Human text from a failed API JSON body (never the bare code "validation"). */
export function formatApiError(body: Record<string, unknown>, fallback = 'Request failed'): string {
  const message = typeof body.message === 'string' ? body.message.trim() : '';
  const generic = new Set(['', 'validation', 'Validation failed', 'error.validation']);
  if (message !== '' && !generic.has(message)) {
    return message;
  }
  const fields = body.fields;
  if (fields && typeof fields === 'object' && !Array.isArray(fields)) {
    const parts: string[] = [];
    for (const raw of Object.values(fields as Record<string, unknown>)) {
      if (Array.isArray(raw)) {
        for (const item of raw) {
          const text = String(item).trim();
          if (text !== '' && text !== 'validation') {
            parts.push(text);
          }
        }
      } else if (typeof raw === 'string' && raw.trim() !== '') {
        parts.push(raw.trim());
      }
    }
    if (parts.length > 0) {
      return parts.join('; ');
    }
  }
  if (message !== '') {
    return message;
  }
  if (typeof body.error === 'string' && body.error !== '' && body.error !== 'validation') {
    return body.error;
  }
  return fallback;
}

export async function postMultipart(
  url: string,
  fd: FormData,
  onProgress?: (pct: number) => void,
  surface?: SessionSurface,
): Promise<Record<string, unknown>> {
  const csrf = await fetchCsrf(surface);
  fd.set('csrf_token', csrf);
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', url);
    xhr.withCredentials = true;
    xhr.setRequestHeader('X-CSRF-Token', csrf);
    xhr.setRequestHeader(SESSION_SURFACE_HEADER, sessionSurface(surface));
    xhr.upload.onprogress = (ev) => {
      if (ev.lengthComputable && onProgress) {
        onProgress(Math.round((ev.loaded / ev.total) * 100));
      }
    };
    xhr.onload = () => {
      let body: Record<string, unknown> = {};
      try {
        body = JSON.parse(xhr.responseText) as Record<string, unknown>;
      } catch {
        /* ignore */
      }
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve(body);
        return;
      }
      if (xhr.status === 401 && isSessionLostBody(body)) {
        noteSessionLost(url, surface);
      }
      reject(new Error(formatApiError(body, `save_failed_${xhr.status}`)));
    };
    xhr.onerror = () => reject(new Error('network_error'));
    xhr.send(fd);
  });
}

export async function api(
  method: string,
  url: string,
  body?: Record<string, unknown>,
  csrf?: string,
): Promise<{ ok: boolean; status: number; data: Record<string, unknown> }> {
  const headers: Record<string, string> = { ...surfaceHeaders() };
  if (method !== 'GET' && method !== 'HEAD') {
    headers['Content-Type'] = 'application/json';
    const token = csrf ?? (await fetchCsrf());
    headers['X-CSRF-Token'] = token;
  }
  const res = await axFetch(url, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  return { ok: res.ok, status: res.status, data: await readJson(res) };
}
