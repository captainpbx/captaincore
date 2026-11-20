import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { SESSION_LOST_EVENT } from './api';
import { App } from './App';

function fetchSurface(init?: RequestInit): string {
  return new Headers(init?.headers).get('X-Captain-Surface') ?? '';
}

describe('Admin shell', () => {
  it('shows the login gate when the session is empty', async () => {
    window.history.replaceState(null, '', '/');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 });
        }
        if (url.includes('/api/v1/auth/csrf')) {
          return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    render(<App />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Welcome to CaptainPBX' })).toBeInTheDocument();
    expect(screen.queryByText('Platform admin')).not.toBeInTheDocument();
    expect(screen.queryByLabelText('Color theme')).not.toBeInTheDocument();
    await waitFor(() => {
      expect(screen.getByLabelText(/^password$/i)).toBeInTheDocument();
    });
    await waitFor(() => {
      expect(window.location.pathname).toBe('/login');
    });
    vi.unstubAllGlobals();
  });

  it('rewrites /systemwatch to /login when signed out', async () => {
    window.history.replaceState(null, '', '/systemwatch');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 });
        }
        if (url.includes('/api/v1/auth/csrf')) {
          return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    render(<App />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Welcome to CaptainPBX' })).toBeInTheDocument();
    await waitFor(() => {
      expect(window.location.pathname).toBe('/login');
    });
    vi.unstubAllGlobals();
  });

  it('renders the signed-in shell for a platform admin', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'admin', email: null, is_platform_admin: true },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/captaincore/nav')) {
          return new Response(
            JSON.stringify({
              view: 'system',
              categories: [{ id: 'home', label: 'Home', order: 10 }],
              items: [{ id: 'systemwatch', label: 'Captain Watch', category: 'home', path: '/systemwatch', order: 10, scope: 'both' }],
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/tenants/context')) {
          return new Response(JSON.stringify({ scope: 'system', tenant: null, selectable: [] }), { status: 200 });
        }
        if (url.includes('/api/v1/auth/csrf')) {
          return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
        }
        if (url.includes('/api/v1/settings') || url.includes('/api/v1/auth/preferences')) {
          return new Response(
            JSON.stringify({
              settings: { product_name: 'CaptainPBX', timezone: 'Asia/Kolkata', language: 'en' },
              preferences: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/systemwatch/widgets')) {
          return new Response(JSON.stringify({ workspace: 'system', widgets: [] }), { status: 200 });
        }
        if (url.includes('/api/v1/onboarding/status')) {
          return new Response(
            JSON.stringify({
              onboarding: {
                required: false,
                completed: true,
                seed_username: 'captain',
                steps: {
                  locale: { done: true },
                  admin: { done: true, current_is_seed: false },
                  tenant: { done: true, count: 1 },
                  shield: { done: true, reminded: false, setup_needed: false },
                  extension: { done: true, skipped: false, count: 1 },
                },
                firewall_nag: false,
              },
            }),
            { status: 200 },
          );
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByTestId('session')).toHaveTextContent('admin');
      expect(screen.getByRole('button', { name: 'Collapse menu' })).toHaveClass('side-nav-collapse');
      expect(screen.getByText('Platform admin')).toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'User profile' })).toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Log out' })).not.toBeInTheDocument();
      fireEvent.click(screen.getByRole('button', { name: 'User profile' }));
      expect(await screen.findByRole('button', { name: 'Log out' })).toBeInTheDocument();
      expect(screen.getByRole('radiogroup', { name: 'Theme' })).toBeInTheDocument();
      expect(screen.getByRole('radio', { name: 'Light' })).toBeInTheDocument();
      expect(screen.getByRole('radio', { name: 'Dark' })).toBeInTheDocument();
      expect(screen.getByRole('radio', { name: 'System' })).toBeInTheDocument();
      expect(screen.getByLabelText('Language')).toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Alerts' })).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Notifications' })).not.toBeInTheDocument();
      expect(await screen.findByRole('heading', { level: 1, name: /Captain Watch/i })).toBeInTheDocument();
      expect(screen.queryByRole('navigation', { name: 'Breadcrumb' })).not.toBeInTheDocument();
      expect(document.querySelector('.top-header-brand .brand')).not.toBeNull();
      expect(screen.queryByText('Home')).not.toBeInTheDocument();
      const tenant = screen.getByLabelText('Organization');
      expect(tenant.closest('.session-slot')).not.toBeNull();
      expect(tenant).toHaveDisplayValue('SYSTEM — platform');
      expect(screen.getByLabelText(/System time/i)).toBeInTheDocument();
      await waitFor(() => {
        expect(screen.queryByText(/Captain Watch is unavailable/i)).not.toBeInTheDocument();
      });
    } finally {
      vi.unstubAllGlobals();
    }
  }, 15_000);

  it('opens setup first after a platform-admin login while onboarding is required', async () => {
    window.history.replaceState(null, '', '/login');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'captain', email: null, is_platform_admin: true },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/onboarding/status')) {
          return new Response(
            JSON.stringify({
              onboarding: {
                required: true,
                completed: false,
                seed_username: 'captain',
                language: 'en',
                timezone: 'UTC',
                client_ip: '192.168.1.50',
                admin_allow: ['192.168.1.50', '192.168.1.0/24'],
                steps: {
                  license: { done: false },
                  locale: { done: false },
                  admin: { done: false, current_is_seed: true },
                  tenant: { done: false, count: 0 },
                  shield: { done: false, reminded: false, setup_needed: true },
                  extension: { done: false, skipped: false, count: 0 },
                },
                firewall_nag: true,
              },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/captaincore/nav')) {
          return new Response(
            JSON.stringify({
              view: 'system',
              categories: [{ id: 'home', label: 'Home', order: 10 }],
              items: [{ id: 'systemwatch', label: 'Captain Watch', category: 'home', path: '/systemwatch', order: 10, scope: 'both' }],
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/tenants/context')) {
          return new Response(JSON.stringify({ scope: 'system', tenant: null, selectable: [] }), { status: 200 });
        }
        if (url.includes('/api/v1/auth/csrf') || url.includes('/api/v1/settings') || url.includes('/api/v1/auth/preferences')) {
          return new Response(JSON.stringify({ token: 'csrf-token', settings: {}, preferences: {} }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByRole('heading', { name: /License and terms/i })).toBeInTheDocument();
      await waitFor(() => {
        expect(window.location.pathname).toBe('/setup');
      });
      expect(screen.getByText('Setup wizard')).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 1, name: /Captain Watch/i })).not.toBeInTheDocument();
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  }, 15_000);

  it('shows portal sign-in at /portal when the session is empty', async () => {
    window.history.replaceState(null, '', '/portal');
    const fetchMock = vi.fn(async (input: RequestInfo, init?: RequestInit) => {
      const url = String(input);
      if (url.includes('/api/v1/framework/i18n')) {
        return new Response(
          JSON.stringify({
            locale: 'en',
            dir: 'ltr',
            locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
            catalogs: {},
          }),
          { status: 200 },
        );
      }
      if (url.includes('/api/v1/auth/me')) {
        return new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 });
      }
      if (url.includes('/api/v1/auth/csrf')) {
        return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
      }
      return new Response('{}', { status: 404 });
    });
    vi.stubGlobal('fetch', fetchMock);

    try {
      render(<App />);
      expect(await screen.findByRole('heading', { level: 1, name: 'Sign in to your phone' })).toBeInTheDocument();
      expect(screen.getByLabelText(/extension or email/i)).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 1, name: 'Welcome to CaptainPBX' })).not.toBeInTheDocument();
      const me = fetchMock.mock.calls.find(([url]) => String(url).includes('/api/v1/auth/me'));
      expect(fetchSurface(me?.[1] as RequestInit | undefined)).toBe('portal');
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  });

  it('does not use an admin session at /portal', async () => {
    window.history.replaceState(null, '', '/portal');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo, init?: RequestInit) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'admin', email: null, is_platform_admin: true },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/csrf')) {
          return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByRole('heading', { level: 1, name: 'Sign in to your phone' })).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 1, name: /Captain Watch/i })).not.toBeInTheDocument();
      expect(screen.queryByRole('navigation', { name: 'Portal' })).not.toBeInTheDocument();
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  });

  it('renders the portal shell when the portal session is signed in', async () => {
    window.history.replaceState(null, '', '/portal');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo, init?: RequestInit) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          if (fetchSurface(init) !== 'portal') {
            return new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 });
          }
          return new Response(
            JSON.stringify({
              user: {
                id: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
                username: 'alice',
                email: null,
                is_platform_admin: false,
                permissions: ['portal.read'],
              },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/portal/home')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'alice', email: null },
              tenant: { id: 't1', name: 'Acme', slug: 'acme', sip_domain: null },
              extension: {
                id: 'e1',
                number: '1001',
                display_name: 'Alice',
                dnd: false,
                call_waiting: true,
                fwd_always: '',
                fwd_busy: '',
                fwd_noanswer: '',
                fwd_unavailable: '',
                fmfm_enabled: false,
                fmfm_strategy: 'hunt',
                fmfm_list: '',
                registered: false,
              },
              unread_voicemail: 0,
              voicemail: [],
              calls: [],
              apply_pending: false,
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/csrf') || url.includes('/api/v1/auth/preferences')) {
          return new Response(JSON.stringify({ token: 'csrf-token', preferences: {} }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByRole('navigation', { name: 'Portal' })).toBeInTheDocument();
      expect(screen.queryByRole('heading', { level: 1, name: /Captain Watch/i })).not.toBeInTheDocument();
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  });

  it('returns the admin UI to /login when the session dies', async () => {
    window.history.replaceState(null, '', '/systemwatch');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'admin', email: null, is_platform_admin: true },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/captaincore/nav')) {
          return new Response(
            JSON.stringify({
              view: 'system',
              categories: [{ id: 'home', label: 'Home', order: 10 }],
              items: [{ id: 'systemwatch', label: 'Captain Watch', category: 'home', path: '/systemwatch', order: 10, scope: 'both' }],
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/tenants/context')) {
          return new Response(JSON.stringify({ scope: 'system', tenant: null, selectable: [] }), { status: 200 });
        }
        if (url.includes('/api/v1/auth/csrf')) {
          return new Response(JSON.stringify({ token: 'csrf-token' }), { status: 200 });
        }
        if (url.includes('/api/v1/settings') || url.includes('/api/v1/auth/preferences')) {
          return new Response(
            JSON.stringify({
              settings: { product_name: 'CaptainPBX', timezone: 'UTC', language: 'en' },
              preferences: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/systemwatch/widgets')) {
          return new Response(JSON.stringify({ workspace: 'system', widgets: [] }), { status: 200 });
        }
        if (url.includes('/api/v1/onboarding/status')) {
          return new Response(
            JSON.stringify({
              onboarding: {
                required: false,
                completed: true,
                seed_username: 'captain',
                steps: {
                  locale: { done: true },
                  admin: { done: true, current_is_seed: false },
                  tenant: { done: true, count: 1 },
                  shield: { done: true, reminded: false, setup_needed: false },
                  extension: { done: true, skipped: false, count: 1 },
                },
                firewall_nag: false,
              },
            }),
            { status: 200 },
          );
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByTestId('session')).toHaveTextContent('admin');
      window.dispatchEvent(new CustomEvent(SESSION_LOST_EVENT, { detail: { surface: 'portal' } }));
      expect(screen.getByTestId('session')).toHaveTextContent('admin');
      window.dispatchEvent(new CustomEvent(SESSION_LOST_EVENT, { detail: { surface: 'admin' } }));
      expect(await screen.findByRole('heading', { level: 1, name: 'Welcome to CaptainPBX' })).toBeInTheDocument();
      expect(screen.queryByTestId('session')).not.toBeInTheDocument();
      await waitFor(() => {
        expect(window.location.pathname).toBe('/login');
      });
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  });

  it('returns the agent UI to portal sign-in when the session dies', async () => {
    window.history.replaceState(null, '', '/portal/queues');
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo, init?: RequestInit) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'en',
              dir: 'ltr',
              locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
              catalogs: {},
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/me')) {
          if (fetchSurface(init) !== 'portal') {
            return new Response(JSON.stringify({ error: 'unauthenticated' }), { status: 401 });
          }
          return new Response(
            JSON.stringify({
              user: {
                id: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
                username: 'alice',
                email: null,
                is_platform_admin: false,
                permissions: ['portal.read'],
              },
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/portal/home')) {
          return new Response(
            JSON.stringify({
              user: { id: '01ARZ3NDEKTSV4RRFFQ69G5FAV', username: 'alice', email: null },
              tenant: { id: 't1', name: 'Acme', slug: 'acme', sip_domain: null },
              extension: {
                id: 'e1',
                number: '1001',
                display_name: 'Alice',
                dnd: false,
                call_waiting: true,
                fwd_always: '',
                fwd_busy: '',
                fwd_noanswer: '',
                fwd_unavailable: '',
                fmfm_enabled: false,
                fmfm_strategy: 'hunt',
                fmfm_list: '',
                registered: false,
              },
              unread_voicemail: 0,
              voicemail: [],
              calls: [],
              apply_pending: false,
            }),
            { status: 200 },
          );
        }
        if (url.includes('/api/v1/auth/csrf') || url.includes('/api/v1/auth/preferences')) {
          return new Response(JSON.stringify({ token: 'csrf-token', preferences: {} }), { status: 200 });
        }
        return new Response('{}', { status: 404 });
      }),
    );

    try {
      render(<App />);
      expect(await screen.findByRole('navigation', { name: 'Portal' })).toBeInTheDocument();
      window.dispatchEvent(new CustomEvent(SESSION_LOST_EVENT));
      expect(await screen.findByRole('heading', { level: 1, name: 'Sign in to your phone' })).toBeInTheDocument();
      expect(screen.queryByRole('navigation', { name: 'Portal' })).not.toBeInTheDocument();
      await waitFor(() => {
        expect(window.location.pathname).toBe('/portal');
      });
    } finally {
      window.history.replaceState(null, '', '/');
      vi.unstubAllGlobals();
    }
  });
});
