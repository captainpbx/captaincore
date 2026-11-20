import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  api,
  resetSessionLostGuard,
  SESSION_LOST_EVENT,
  SESSION_SURFACE_HEADER,
  sessionSurface,
  surfaceHeaders,
} from './api';

describe('sessionSurface', () => {
  it('treats /portal as the portal session', () => {
    window.history.replaceState(null, '', '/portal');
    expect(sessionSurface()).toBe('portal');
    expect(surfaceHeaders()[SESSION_SURFACE_HEADER]).toBe('portal');
    window.history.replaceState(null, '', '/');
    expect(sessionSurface()).toBe('admin');
    expect(sessionSurface('portal')).toBe('portal');
  });
});

describe('session lost', () => {
  afterEach(() => {
    resetSessionLostGuard();
    vi.unstubAllGlobals();
  });

  it('emits once when a product API returns 401 unauthenticated', async () => {
    const seen: string[] = [];
    const onLost = (event: Event): void => {
      seen.push((event as CustomEvent<{ surface?: string }>).detail?.surface ?? 'lost');
    };
    window.addEventListener(SESSION_LOST_EVENT, onLost);
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 })),
    );

    await api('GET', '/api/v1/queue-command/me');
    await api('GET', '/api/v1/queue-command/me');
    expect(seen).toEqual(['admin']);
    window.removeEventListener(SESSION_LOST_EVENT, onLost);
  });

  it('does not emit a portal 401 against the admin session', async () => {
    window.history.replaceState(null, '', '/systemwatch');
    const seen: string[] = [];
    const onLost = (event: Event): void => {
      seen.push((event as CustomEvent<{ surface?: string }>).detail?.surface ?? '');
    };
    window.addEventListener(SESSION_LOST_EVENT, onLost);
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 })),
    );

    await api('GET', '/api/v1/queue-command/me');
    window.history.replaceState(null, '', '/portal');
    await api('GET', '/api/v1/queue-command/me');
    expect(seen).toEqual(['admin', 'portal']);
    window.removeEventListener(SESSION_LOST_EVENT, onLost);
    window.history.replaceState(null, '', '/');
  });

  it('does not emit for /auth/me or /portal/login', async () => {
    const seen: string[] = [];
    const onLost = (): void => {
      seen.push('lost');
    };
    window.addEventListener(SESSION_LOST_EVENT, onLost);
    vi.stubGlobal(
      'fetch',
      vi.fn(async () => new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 })),
    );

    await api('GET', '/api/v1/auth/me');
    await api('POST', '/api/v1/portal/login', { login: '1001', password: 'x' });
    expect(seen).toEqual([]);
    window.removeEventListener(SESSION_LOST_EVENT, onLost);
  });
});
