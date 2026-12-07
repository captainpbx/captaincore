import { useEffect, useMemo, useRef, useState, useTransition } from 'react';
// Shell wiring only: module pages live under @modules/*/frontend. Do not put
// module markup, CSS, or business UI here - import the page and switch on path.
import { LoginPage, type AuthUser } from '@modules/auth/frontend/LoginPage';
import { CaptainAuthPage } from '@modules/auth/frontend/CaptainAuthPage';
import { MfaChallenge, MfaEnrollWizard, MfaSetupInPortal } from '@modules/auth/frontend/MfaGates';
import { TenantsPage } from '@modules/tenants/frontend/TenantsPage';
import { UsersPage } from '@modules/users/frontend/UsersPage';
import { RolesPage } from '@modules/users/frontend/RolesPage';
import { GroupsPage } from '@modules/groups/frontend/GroupsPage';
import { DirectoryPage } from '@modules/directory/frontend/DirectoryPage';
import { ExtensionsPage } from '@modules/extensions/frontend/ExtensionsPage';
import { AsteriskUsersPage } from '@modules/asterisk/frontend/AsteriskUsersPage';
import { GlobalSipPage } from '@modules/asterisk/frontend/GlobalSipPage';
import { WebrtcPage } from '@modules/webrtc/frontend/WebrtcPage';
import { CdrPage } from '@modules/cdr/frontend/CdrPage';
import { CdrReportsPage } from '@modules/cdr/frontend/CdrReportsPage';
import { AuditPage } from '@modules/audit/frontend/AuditPage';
import { SystemPage } from '@modules/system/frontend/SystemPage';
import { ModulesPage } from '@modules/system/frontend/ModulesPage';
import { SettingsPage } from '@modules/settings/frontend/SettingsPage';
import { MaintenancePage } from '@modules/settings/frontend/MaintenancePage';
import { OnboardingPage } from '@modules/onboarding/frontend/OnboardingPage';
import { OnboardingFirewallNag } from '@modules/onboarding/frontend/OnboardingFirewallNag';
import { CaptainSystemPage } from '@modules/captainsystem/frontend/CaptainSystemPage';
import { CertsPage } from '@modules/certs/frontend/CertsPage';
import { CaptainShieldPage } from '@modules/captainshield/frontend/CaptainShieldPage';
import { VoicemailPage } from '@modules/voicemail/frontend/VoicemailPage';
import { TrunksPage } from '@modules/trunks/frontend/TrunksPage';
import { InboundPage } from '@modules/inbound/frontend/InboundPage';
import { OutboundPage } from '@modules/outbound/frontend/OutboundPage';
import { CallingPolicyPage } from '@modules/callingpolicy/frontend/CallingPolicyPage';
import { CallingPolicyUsagePage } from '@modules/callingpolicy/frontend/CallingPolicyUsagePage';
import { BusinessHoursPage } from '@modules/businesshours/frontend/BusinessHoursPage';
import { FeatureCodesPage } from '@modules/featurecodes/frontend/FeatureCodesPage';
import { ApiTokensPage } from '@modules/apitokens/frontend/ApiTokensPage';
import { IvrPage } from '@modules/ivr/frontend/IvrPage';
import { IvrReportsPage } from '@modules/ivr/frontend/IvrReportsPage';
import { MohPage } from '@modules/moh/frontend/MohPage';
import { SoundsPage } from '@modules/sounds/frontend/SoundsPage';
import { RecordingsPage } from '@modules/recordings/frontend/RecordingsPage';
import { LogsPage } from '@modules/logs/frontend/LogsPage';
import { RinggroupsPage } from '@modules/ringgroups/frontend/RinggroupsPage';
import { QueuesPage } from '@modules/queues/frontend/QueuesPage';
import { QueueReportsPage } from '@modules/queuereports/frontend/QueueReportsPage';
import { ParkingPage } from '@modules/parking/frontend/ParkingPage';
import { ConferencesPage } from '@modules/conferences/frontend/ConferencesPage';
import { ConferenceReportsPage } from '@modules/conferences/frontend/ConferenceReportsPage';
import { CaptainRemindPage } from '@modules/captainremind/frontend/CaptainRemindPage';
import { ReminderAnalyticsPage } from '@modules/captainremind/frontend/ReminderAnalyticsPage';
import { CaptainCodePage } from '@modules/captaincode/frontend/CaptainCodePage';
import { ReportsPage as CaptainCodeReportsPage } from '@modules/captaincode/frontend/ReportsPage';
import { CaptainConnectPage } from '@modules/captainconnect/frontend/CaptainConnectPage';
import { PagingPage } from '@modules/paging/frontend/PagingPage';
import { SystemWatchPage } from '@modules/systemwatch/frontend/SystemWatchPage';
import { VaultPage } from '@modules/vault/frontend/VaultPage';
import { BulkPage } from '@modules/bulk/frontend/BulkPage';
import { CaptainImportPage } from '@modules/captainimport/frontend/CaptainImportPage';
import { CaptainAiAgentsPage } from '@modules/captainai/frontend/CaptainAiAgentsPage';
import { CaptainAiPlatformPage } from '@modules/captainai/frontend/CaptainAiPlatformPage';
import { CaptainAiTenantPage } from '@modules/captainai/frontend/CaptainAiTenantPage';
import { EndpointWatchPage } from '@modules/endpointwatch/frontend/EndpointWatchPage';
import { PortalApp } from '@modules/portal/frontend/PortalApp';
import { loadPlugins, usePluginPage } from './plugins';
import { PortalHandoffPage } from '@modules/portal/frontend/PortalHandoffPage';
import { PortalLoginPage } from '@modules/portal/frontend/PortalLoginPage';
import { canEnterPortal, isPortalPath } from '@modules/portal/frontend/portalUser';
import { BrandMark } from '@captaincore/Brand';
import { AppFooter } from '@captaincore/Footer';
import { HeaderClock } from '@captaincore/HeaderClock';
import { HeaderSyncApply } from '@captaincore/HeaderSyncApply';
import { NotificationBell } from '@captaincore/NotificationBell';
import { IconNavCollapse, iconForCategory, iconForPath } from '@captaincore/icons';
import { UserProfile } from '@captaincore/UserProfile';
import { applyBrand, applyPreferenceBag } from '@captaincore/theme';
import { api, axFetch, resetSessionLostGuard, SESSION_LOST_EVENT, sessionSurface, type NavCategory, type NavItem, type Tenant } from '@captaincore/api';
import { applyGtag } from '@captaincore/gtag';
import { ToastProvider, Page, BootSplash, ViewOnlyProvider } from '@captaincore/ui';
import { I18nProvider, useT } from '@captaincore/i18n';

type MfaSession = { state: 'ok' | 'pending' | 'enroll'; enabled: boolean };

async function fetchMe(): Promise<{ user: AuthUser; mfa: MfaSession } | null> {
  const res = await axFetch('/api/v1/auth/me');
  if (!res.ok) {
    return null;
  }
  const body = (await res.json()) as {
    user?: AuthUser;
    preferences?: unknown;
    mfa?: { state?: string; enabled?: boolean };
  };
  const user = body.user ?? null;
  // Shared/legacy sessions can return the admin identity on /portal.
  // Platform admin is never a portal user - show the portal sign-in instead.
  if (user && sessionSurface() === 'portal' && !canEnterPortal(user)) {
    return null;
  }
  applyPreferenceBag(body.preferences);
  if (!user) {
    return null;
  }
  const state = body.mfa?.state;
  const mfa: MfaSession = {
    state: state === 'pending' || state === 'enroll' ? state : 'ok',
    enabled: Boolean(body.mfa?.enabled),
  };
  return { user, mfa };
}

function applyNavPayload(
  data: Record<string, unknown>,
  setCategories: (c: NavCategory[]) => void,
  setItems: (i: NavItem[]) => void,
): void {
  const nav = (data.nav as Record<string, unknown> | undefined) ?? data;
  if (Array.isArray(nav.categories)) {
    setCategories(nav.categories as NavCategory[]);
  }
  if (Array.isArray(nav.items)) {
    setItems(nav.items as NavItem[]);
  }
}

/** Admin home after sign-in (Captain Watch). Guest gate uses LOGIN_PATH. */
const HOME_PATH = '/systemwatch';
const LOGIN_PATH = '/login';

function pageAllowed(path: string, items: NavItem[]): boolean {
  if (path === '/setup' || path === LOGIN_PATH) {
    return true;
  }
  return items.some(
    (item) =>
      item.path === path ||
      ((item.path === '/queues' || item.path === '/trunks') && path.startsWith(`${item.path}/`)),
  );
}

/** Map browser path → shell page. Deep links require nginx try_files → index.html (already configured). */
function pathFromLocation(): string {
  const raw = window.location.pathname.replace(/\/+$/, '');
  // /api/* belongs to PHP. If the SPA shell ever loads on that URL, keep a
  // placeholder page id - do not rewrite to home (that hid API docs).
  if (raw.startsWith('/api/') || raw === '/api') {
    return raw;
  }
  if (raw === '/portal' || raw.startsWith('/portal/')) {
    return raw;
  }
  if (raw === LOGIN_PATH) {
    return LOGIN_PATH;
  }
  if (raw === '' || raw === '/') {
    return HOME_PATH;
  }
  // Legacy Pulse home URL.
  if (raw === '/pulse') {
    return HOME_PATH;
  }
  // Legacy prompts / announcements modules folded into Sounds.
  if (raw === '/prompts' || raw === '/announcements') {
    const tab = raw === '/announcements' ? 'announcements' : 'prompts';
    const next = `/sounds?tab=${tab}`;
    if (`${window.location.pathname}${window.location.search}` !== next) {
      window.history.replaceState(null, '', next);
    }
    return '/sounds';
  }
  return raw;
}

function syncUrl(path: string, mode: 'push' | 'replace' = 'push'): void {
  // Never push /api/* into History as an SPA route - hard-navigate to PHP.
  if (path.startsWith('/api/') || path === '/api') {
    window.location.assign(path);
    return;
  }
  const next = path === '' ? HOME_PATH : path;
  if (`${window.location.pathname}${window.location.search}` === next) {
    return;
  }
  if (mode === 'replace') {
    window.history.replaceState(null, '', next);
  } else {
    window.history.pushState(null, '', next);
  }
}

export function App() {
  const [sessionKey, setSessionKey] = useState('');
  return (
    <I18nProvider sessionKey={sessionKey}>
      <AppFrame onSessionKey={setSessionKey} />
    </I18nProvider>
  );
}

function AppFrame({ onSessionKey }: { onSessionKey: (key: string) => void }) {
  const t = useT('captaincore');
  const [boundSurface, setBoundSurface] = useState<'admin' | 'portal' | null>(null);
  const [user, setUser] = useState<AuthUser | null>(null);
  const [mfa, setMfa] = useState<MfaSession>({ state: 'ok', enabled: false });
  const [categories, setCategories] = useState<NavCategory[]>([]);
  const [items, setItems] = useState<NavItem[]>([]);
  const [page, setPage] = useState(pathFromLocation);
  const [tenant, setTenant] = useState<Tenant | null>(null);
  const [tenantContextReady, setTenantContextReady] = useState(false);
  const [selectable, setSelectable] = useState<Tenant[]>([]);
  const [collapsed, setCollapsed] = useState(false);
  const [openCats, setOpenCats] = useState<string[]>([]);
  const [switching, setSwitching] = useState(false);
  const [systemTimezone, setSystemTimezone] = useState('UTC');
  const [onboardingRequired, setOnboardingRequired] = useState(false);
  const [onboardingReady, setOnboardingReady] = useState(false);
  const [, startTransition] = useTransition();
  const plugin = usePluginPage(page);

  useEffect(() => {
    if (user) {
      void loadPlugins();
    }
  }, [user]);

  function goTo(path: string, mode: 'push' | 'replace' = 'push'): void {
    const pathOnly = (path.split('?')[0] ?? path) || HOME_PATH;
    setPage(pathOnly);
    syncUrl(path, mode);
  }

  useEffect(() => {
    if (user?.platform_readonly !== true) {
      return;
    }
    function onSubmit(event: Event): void {
      const form = event.target;
      if (!(form instanceof HTMLFormElement) || !form.closest('main') || form.closest('.ax-view-ok')) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
    }
    document.addEventListener('submit', onSubmit, true);
    return () => document.removeEventListener('submit', onSubmit, true);
  }, [user?.platform_readonly]);

  const portalSurface = isPortalPath(page);
  const expectedSurface = portalSurface ? 'portal' : 'admin';
  const expectedSurfaceRef = useRef(expectedSurface);
  expectedSurfaceRef.current = expectedSurface;

  useEffect(() => {
    let cancelled = false;
    setBoundSurface(null);
    void fetchMe()
      .then((next) => {
        if (cancelled) {
          return;
        }
        setUser(next?.user ?? null);
        setMfa(next?.mfa ?? { state: 'ok', enabled: false });
        onSessionKey(next?.user?.id ?? '');
        if (next?.user) {
          resetSessionLostGuard(expectedSurface);
        }
        setBoundSurface(expectedSurface);
      })
      .catch(() => {
        if (cancelled) {
          return;
        }
        setUser(null);
        setMfa({ state: 'ok', enabled: false });
        onSessionKey('');
        setBoundSurface(expectedSurface);
      });
    return () => {
      cancelled = true;
    };
  }, [expectedSurface, onSessionKey]);

  useEffect(() => {
    const onPopState = (): void => {
      setPage(pathFromLocation());
    };
    window.addEventListener('popstate', onPopState);
    return () => window.removeEventListener('popstate', onPopState);
  }, []);

  useEffect(() => {
    const onLost = (event: Event): void => {
      const lost = (event as CustomEvent<{ surface?: string }>).detail?.surface;
      const here = expectedSurfaceRef.current;
      if (lost === 'admin' || lost === 'portal') {
        if (lost !== here) {
          return;
        }
      }
      const stayPortal = here === 'portal' || isPortalPath(page) || isPortalPath();
      setUser(null);
      setMfa({ state: 'ok', enabled: false });
      setOnboardingRequired(false);
      setOnboardingReady(false);
      onSessionKey('');
      goTo(stayPortal ? '/portal' : LOGIN_PATH, 'replace');
    };
    window.addEventListener(SESSION_LOST_EVENT, onLost);
    return () => window.removeEventListener(SESSION_LOST_EVENT, onLost);
  }, [page, onSessionKey]);

  // Guest admin gate: keep the address bar on /login (not /systemwatch) to avoid confusion.
  useEffect(() => {
    if (boundSurface !== expectedSurface || portalSurface) {
      return;
    }
    if (user === null) {
      if (window.location.pathname !== LOGIN_PATH || page !== LOGIN_PATH) {
        goTo(LOGIN_PATH, 'replace');
      }
      return;
    }
    // Signed in: leave /login (and bare /) for setup when required, else Captain Watch.
    if (page === LOGIN_PATH || window.location.pathname === '/' || window.location.pathname === '') {
      if (user.is_platform_admin && !onboardingReady) {
        return;
      }
      if (user.is_platform_admin && onboardingRequired) {
        goTo('/setup', 'replace');
        return;
      }
      goTo(HOME_PATH, 'replace');
      return;
    }
    if (window.location.pathname === '/pulse') {
      goTo(HOME_PATH, 'replace');
    }
  }, [boundSurface, expectedSurface, portalSurface, user, page, onboardingReady, onboardingRequired]);

  useEffect(() => {
    if (user === null) {
      setOnboardingRequired(false);
      setOnboardingReady(false);
      setTenant(null);
      setTenantContextReady(false);
      return;
    }
    let cancelled = false;
    setTenantContextReady(false);
    void (async () => {
      if (user.is_platform_admin) {
        const setup = await api('GET', '/api/v1/onboarding/status');
        if (cancelled) {
          return;
        }
        const bag =
          setup.ok && setup.data.onboarding && typeof setup.data.onboarding === 'object'
            ? (setup.data.onboarding as { required?: boolean })
            : null;
        const required = bag?.required === true;
        setOnboardingRequired(required);
        setOnboardingReady(true);
        if (required) {
          goTo('/setup', 'replace');
          setTenantContextReady(true);
          return;
        }
        if (
          window.location.pathname === LOGIN_PATH ||
          window.location.pathname === '/' ||
          window.location.pathname === ''
        ) {
          goTo(HOME_PATH, 'replace');
        }
      } else {
        setOnboardingRequired(false);
        setOnboardingReady(true);
      }
      const ctx = await api('GET', '/api/v1/tenants/context');
      if (cancelled) {
        return;
      }
      if (ctx.ok) {
        let nextTenant = (ctx.data.tenant as Tenant | null) ?? null;
        const nextSelectable = Array.isArray(ctx.data.selectable) ? (ctx.data.selectable as Tenant[]) : [];
        setSelectable(nextSelectable);
        // Non-platform users with exactly one tenant: lock into that tenant (no switcher).
        if (
          !user.is_platform_admin &&
          nextTenant === null &&
          nextSelectable.length === 1 &&
          nextSelectable[0]?.id
        ) {
          const selected = await api('POST', '/api/v1/tenants/select', {
            tenant_id: nextSelectable[0].id,
          });
          if (cancelled) {
            return;
          }
          if (selected.ok) {
            nextTenant = (selected.data.tenant as Tenant | null) ?? nextSelectable[0];
            if (Array.isArray(selected.data.selectable)) {
              setSelectable(selected.data.selectable as Tenant[]);
            }
          } else {
            nextTenant = nextSelectable[0];
          }
        }
        setTenant(nextTenant);
      }
      if (cancelled) {
        return;
      }
      setTenantContextReady(true);
      const nav = await api('GET', '/api/v1/captaincore/nav');
      if (cancelled) {
        return;
      }
      if (nav.ok) {
        applyNavPayload(nav.data, setCategories, setItems);
      }
      const settings = await api('GET', '/api/v1/settings');
      if (settings.ok) {
        const brand = settings.data.settings as {
          product_name?: string;
          logo_path?: string | null;
          language?: string;
          timezone?: string;
        } | undefined;
        if (brand) {
          applyBrand(brand);
          if (typeof brand.timezone === 'string' && brand.timezone !== '') {
            setSystemTimezone(brand.timezone);
          }
        }
      }
      const prefs = await api('GET', '/api/v1/auth/preferences');
      if (prefs.ok && prefs.data.preferences && typeof prefs.data.preferences === 'object') {
        applyPreferenceBag(prefs.data.preferences);
        const bag = prefs.data.preferences as { sidebar_collapsed?: boolean };
        if (typeof bag.sidebar_collapsed === 'boolean') {
          setCollapsed(bag.sidebar_collapsed);
        }
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [user]);

  useEffect(() => {
    if (boundSurface === null) {
      return;
    }
    // Wizard owns /setup hits (license is step 0). Do not count BootSplash as login.
    if (user !== null && (page === '/setup' || onboardingRequired)) {
      return;
    }
    if (user !== null && !onboardingReady && page !== '/setup') {
      return;
    }
    let cancelled = false;
    const screen =
      user === null
        ? expectedSurface === 'portal'
          ? '/portal/login'
          : LOGIN_PATH
        : page;
    void (async () => {
      const res = await api('GET', '/api/v1/telemetry/snapshot');
      if (cancelled || !res.ok) {
        return;
      }
      applyGtag(
        {
          enabled: Boolean(res.data.enabled),
          measurement_id: typeof res.data.measurement_id === 'string' ? res.data.measurement_id : '',
          os: typeof res.data.os === 'string' ? res.data.os : '',
          tenants: typeof res.data.tenants === 'number' ? res.data.tenants : 0,
          users: typeof res.data.users === 'number' ? res.data.users : 0,
        },
        screen,
      );
    })();
    return () => {
      cancelled = true;
    };
  }, [user, page, boundSurface, expectedSurface, onboardingRequired, onboardingReady]);

  useEffect(() => {
    if (items.length === 0) {
      return;
    }
    // API docs / REST are not SPA pages - leave the URL alone (hard load via <a>).
    if (page.startsWith('/api/') || page === '/api' || page.startsWith('/portal') || page === '/setup') {
      return;
    }
    if (onboardingRequired && page !== '/setup') {
      goTo('/setup', 'replace');
      return;
    }
    if (page === LOGIN_PATH) {
      if (onboardingReady && !onboardingRequired) {
        goTo(HOME_PATH, 'replace');
      }
      return;
    }
    if (!pageAllowed(page, items)) {
      goTo(HOME_PATH, 'replace');
    }
  }, [items, page, onboardingRequired, onboardingReady]);

  const groups = useMemo(
    () =>
      categories
        .map((cat) => ({
          ...cat,
          items: items.filter((item) => item.category === cat.id).sort((a, b) => a.order - b.order),
        }))
        .filter((cat) => cat.items.length > 0),
    [categories, items],
  );

  const currentItem = items.find((item) => item.path === page);
  const inTenant = tenant !== null;

  useEffect(() => {
    if (!currentItem?.category) {
      return;
    }
    const id = currentItem.category;
    setOpenCats((prev) => (prev.includes(id) ? prev : [...prev, id]));
  }, [currentItem?.category]);

  async function logout(nextPath?: string): Promise<void> {
    const stayPortal = isPortalPath(page);
    await api('POST', '/api/v1/auth/logout', {});
    setUser(null);
    setMfa({ state: 'ok', enabled: false });
    setOnboardingRequired(false);
    setOnboardingReady(false);
    onSessionKey('');
    goTo(nextPath ?? (stayPortal ? '/portal' : LOGIN_PATH), 'replace');
  }

  async function selectTenant(id: string): Promise<void> {
    const next = id === '' ? null : (selectable.find((row) => row.id === id) ?? null);
    const view = next === null ? 'system' : 'tenant';
    setSwitching(true);
    // Optimistic nav only - do not flip tenant (and remount SystemWatch) until the session is updated.
    startTransition(() => {
      setItems((prev) =>
        prev.filter((item) => {
          const scope = item.scope ?? 'both';
          if (scope === 'platform') {
            return view === 'system';
          }
          if (scope === 'tenant') {
            return view === 'tenant';
          }
          return true;
        }),
      );
    });

    const res = await api('POST', '/api/v1/tenants/select', {
      tenant_id: id === '' ? null : id,
    });
    if (!res.ok) {
      setSwitching(false);
      const nav = await api('GET', '/api/v1/captaincore/nav');
      if (nav.ok) {
        applyNavPayload(nav.data, setCategories, setItems);
      }
      const ctx = await api('GET', '/api/v1/tenants/context');
      if (ctx.ok) {
        setTenant((ctx.data.tenant as Tenant | null) ?? null);
      }
      return;
    }
    setTenant((res.data.tenant as Tenant | null) ?? null);
    if (Array.isArray(res.data.selectable)) {
      setSelectable(res.data.selectable as Tenant[]);
    }
    if (res.data.nav && typeof res.data.nav === 'object') {
      applyNavPayload(res.data as Record<string, unknown>, setCategories, setItems);
    } else {
      const nav = await api('GET', '/api/v1/captaincore/nav');
      if (nav.ok) {
        applyNavPayload(nav.data, setCategories, setItems);
      }
    }
    setSwitching(false);
  }

  function toggleCategory(id: string): void {
    setOpenCats((prev) => (prev.includes(id) ? prev.filter((c) => c !== id) : [...prev, id]));
  }

  function persistCollapsed(next: boolean): void {
    setCollapsed(next);
    void api('PUT', '/api/v1/auth/preferences', { sidebar_collapsed: next });
  }

  function acceptSession(next: AuthUser): void {
    resetSessionLostGuard();
    setUser(next);
    onSessionKey(next.id);
    void fetchMe().then((bag) => {
      if (bag) {
        setUser(bag.user);
        setMfa(bag.mfa);
      }
    });
  }

  if (boundSurface !== expectedSurface) {
    return (
      <ToastProvider>
        <BootSplash />
      </ToastProvider>
    );
  }

  // Admin "Web portal" always lands on /portal/handoff?ticket=… . Prefer that over
  // any leftover CAPTAINPORTAL session so opening extension B after A does not keep A.
  const portalEntry = isPortalPath(page) || isPortalPath();
  const handoffTicket =
    portalEntry && page.startsWith('/portal/handoff')
      ? new URLSearchParams(window.location.search).get('ticket')?.trim() || ''
      : '';
  if (handoffTicket !== '') {
    return (
      <ToastProvider>
        <PortalHandoffPage
          ticket={handoffTicket}
          onLoggedIn={(next) => {
            acceptSession(next);
            goTo('/portal', 'replace');
          }}
          onFailed={() => goTo('/portal/login', 'replace')}
        />
      </ToastProvider>
    );
  }

  if (user === null) {
    return (
      <ToastProvider>
        {portalEntry ? (
          <PortalLoginPage
            onLoggedIn={(next) => {
              acceptSession(next);
              goTo('/portal', 'replace');
            }}
          />
        ) : (
          <LoginPage
            onLoggedIn={(next) => {
              acceptSession(next);
            }}
          />
        )}
      </ToastProvider>
    );
  }

  if (mfa.state === 'pending') {
    return (
      <ToastProvider>
        <MfaChallenge
          surface={isPortalPath(page) ? 'portal' : 'admin'}
          onVerified={() => setMfa({ state: 'ok', enabled: true })}
          onLogout={() => void logout()}
        />
      </ToastProvider>
    );
  }

  if (mfa.state === 'enroll') {
    const portal = isPortalPath(page);
    return (
      <ToastProvider>
        {portal ? (
          <MfaEnrollWizard
            forced
            surface="portal"
            onFinished={() => {
              void logout();
            }}
          />
        ) : (
          <MfaSetupInPortal onContinue={() => void logout('/portal')} onLogout={() => void logout()} />
        )}
      </ToastProvider>
    );
  }

  if (isPortalPath(page)) {
    if (!canEnterPortal(user)) {
      return (
        <ToastProvider>
          <PortalLoginPage
            onLoggedIn={(next) => {
              acceptSession(next);
              goTo('/portal', 'replace');
            }}
          />
        </ToastProvider>
      );
    }
    return (
      <ToastProvider>
        <PortalApp
          user={user}
          page={page.startsWith('/portal') ? page : '/portal'}
          onGo={goTo}
          onLogout={() => void logout()}
        />
      </ToastProvider>
    );
  }

  if (
    page !== '/setup' &&
    !onboardingRequired &&
    ((user.is_platform_admin && !onboardingReady) || !tenantContextReady)
  ) {
    return (
      <ToastProvider>
        <BootSplash />
      </ToastProvider>
    );
  }

  if (page === '/setup' || onboardingRequired) {
    return (
      <ToastProvider>
        <ViewOnlyProvider value={user.platform_readonly === true}>
          {user.platform_readonly ? (
            <div className="app-frame is-platform-readonly">
              <main>
                <OnboardingPage
                  onContinue={() => {
                    setUser(null);
                    setMfa({ state: 'ok', enabled: false });
                    setOnboardingRequired(false);
                    setOnboardingReady(false);
                    onSessionKey('');
                    goTo(LOGIN_PATH, 'replace');
                  }}
                />
              </main>
            </div>
          ) : (
            <OnboardingPage
              onContinue={() => {
                setUser(null);
                setMfa({ state: 'ok', enabled: false });
                setOnboardingRequired(false);
                setOnboardingReady(false);
                onSessionKey('');
                goTo(LOGIN_PATH, 'replace');
              }}
            />
          )}
        </ViewOnlyProvider>
      </ToastProvider>
    );
  }

  const showTenantSwitcher = user.is_platform_admin || selectable.length > 1;
  const singleTenantLabel =
    !user.is_platform_admin && selectable.length === 1 ? (tenant ?? selectable[0]) : null;

  return (
    <ToastProvider>
    <ViewOnlyProvider value={user.platform_readonly === true}>
    <div className={`app-frame${switching ? ' is-switching-tenant' : ''}${inTenant ? ' is-tenant-view' : ' is-system-view'}${user.platform_readonly ? ' is-platform-readonly' : ''}`}>
      <header className="top-header">
        <div className="top-header-brand">
          <BrandMark variant="full" />
        </div>
        <div className="session-slot">
          <HeaderSyncApply user={user} page={page} />
          {showTenantSwitcher ? (
            <label className={`tenant-switcher${switching ? ' is-busy' : ''}`}>
              <span className="tenant-switcher-label">{inTenant ? t('tenant.label') : t('tenant.view')}</span>
              <select
                aria-label={t('tenant.label')}
                aria-busy={switching}
                disabled={switching}
                value={tenant?.id ?? ''}
                onChange={(e) => void selectTenant(e.target.value)}
              >
                {user.is_platform_admin ? <option value="">{t('tenant.system')}</option> : null}
                {selectable.map((row) => (
                  <option key={row.id} value={row.id}>
                    {row.name}
                  </option>
                ))}
              </select>
              {switching ? <span className="tenant-switcher-status">{t('tenant.switching')}</span> : null}
            </label>
          ) : singleTenantLabel ? (
            <div className="tenant-switcher tenant-switcher--static" aria-label={t('tenant.label')}>
              <span className="tenant-switcher-label">{t('tenant.label')}</span>
              <span className="tenant-switcher-name">{singleTenantLabel.name}</span>
            </div>
          ) : null}
          <HeaderClock timezone={systemTimezone} />
          <NotificationBell onGo={goTo} />
          <UserProfile user={user} tenant={tenant} onLogout={() => void logout()} />
        </div>
      </header>
      {user.platform_readonly ? <p className="view-only-banner" role="status">{t('banner.viewOnly')}</p> : null}

      <div className="app-body" data-nav-side="left">
        <aside className={`side-nav${collapsed ? ' is-collapsed' : ''}`} aria-label={t('nav.primary')}>
          <div className="side-nav-tools">
            <button
              type="button"
              className="side-nav-collapse"
              aria-expanded={!collapsed}
              aria-label={collapsed ? t('nav.expand') : t('nav.collapse')}
              onClick={() => persistCollapsed(!collapsed)}
            >
              <IconNavCollapse className="side-nav-collapse-icon" collapsed={collapsed} />
            </button>
          </div>
          {groups.map((cat) => {
            if (cat.id === 'home') {
              return (
                <ul key={cat.id} className="side-nav-home">
                  {cat.items.map((item) => {
                    const ItemIcon = iconForPath(item.path, item.id);
                    return (
                      <li key={item.id}>
                        <button
                          type="button"
                          className={`menu-item${page === item.path || ((item.path === '/queues' || item.path === '/trunks') && page.startsWith(`${item.path}/`)) ? ' is-active' : ''}`}
                          onClick={() => goTo(item.path)}
                          title={item.label}
                        >
                          <ItemIcon className="side-nav-icon" />
                          <span>{item.label}</span>
                        </button>
                      </li>
                    );
                  })}
                </ul>
              );
            }
            const CatIcon = iconForCategory(cat.id);
            const open = openCats.includes(cat.id);
            return (
              <section key={cat.id} className={`side-nav-group${open ? ' is-open' : ''}`}>
                <h2>
                  <button
                    type="button"
                    className="side-nav-acc"
                    aria-expanded={open}
                    onClick={() => toggleCategory(cat.id)}
                    title={cat.label}
                  >
                    <CatIcon className="side-nav-icon" />
                    <span>{cat.label}</span>
                  </button>
                </h2>
                {open ? (
                  <ul className="side-nav-sub">
                    {cat.items.map((item) => {
                      const ItemIcon = iconForPath(item.path, item.id);
                      return (
                        <li key={item.id}>
                          <button
                            type="button"
                            className={`menu-item${page === item.path || ((item.path === '/queues' || item.path === '/trunks') && page.startsWith(`${item.path}/`)) ? ' is-active' : ''}`}
                            onClick={() => goTo(item.path)}
                            title={item.label}
                          >
                            <ItemIcon className="side-nav-icon" />
                            <span>{item.label}</span>
                          </button>
                        </li>
                      );
                    })}
                  </ul>
                ) : null}
              </section>
            );
          })}
        </aside>
        <main className="app-main" key={tenant?.id ?? 'system'}>
          <OnboardingFirewallNag
            active={user.is_platform_admin && !inTenant}
            onOpenSetup={() => goTo('/setup')}
            onOpenShield={() => goTo('/captain-shield')}
          />
          {switching ? (
            <Page title={t('tenant.switchingTitle')} lede={t('tenant.switchingLede')}>
              <p className="lede">{t('tenant.oneMoment')}</p>
            </Page>
          ) : page === '/tenants' ? (
            <TenantsPage onChanged={() => void selectTenant(tenant?.id ?? '')} />
          ) : page === '/users/roles' ? (
            <RolesPage currentTenantId={tenant?.id ?? ''} platformAdmin={user.is_platform_admin} readOnly={user.platform_readonly === true} />
          ) : page === '/users' ? (
            <UsersPage />
          ) : page === '/groups' ? (
            <GroupsPage onGo={goTo} />
          ) : page === '/directory' || page === '/directory/people' || page === '/directory/guide' ? (
            <DirectoryPage onGo={goTo} />
          ) : page === '/extensions' || page === '/devices' ? (
            <ExtensionsPage tenant={tenant} user={user} />
          ) : page === '/asterisk/global-sip' ? (
            <GlobalSipPage />
          ) : page === '/webrtc' ? (
            <WebrtcPage />
          ) : page === '/asterisk/users' ? (
            <AsteriskUsersPage />
          ) : page === '/call-analytics' || page === '/cdr' ? (
            <CdrPage />
          ) : page === '/cdr/reports' ? (
            <CdrReportsPage />
          ) : page === '/audit' ? (
            <AuditPage />
          ) : page === '/system/modules' ? (
            <ModulesPage />
          ) : page === '/system' ? (
            <SystemPage />
          ) : page === '/settings/api' ? (
            <ApiTokensPage />
          ) : page === '/settings/maintenance' ? (
            <MaintenancePage />
          ) : page === '/settings' || page === '/settings/branding' ? (
            <SettingsPage />
          ) : page === '/captain-system' ? (
            <CaptainSystemPage />
          ) : page === '/certs' ? (
            <CertsPage />
          ) : page === '/voicemail' || page.startsWith('/voicemail/') ? (
            <VoicemailPage />
          ) : page === '/trunks' || page.startsWith('/trunks/') ? (
            <TrunksPage />
          ) : page === '/inbound' ? (
            <InboundPage />
          ) : page === '/outbound' ? (
            <OutboundPage />
          ) : page === '/calling-policy-analytics' || page === '/calling-policy/usage' ? (
            <CallingPolicyUsagePage />
          ) : page === '/calling-policy' ? (
            <CallingPolicyPage />
          ) : page === '/businesshours' ? (
            <BusinessHoursPage />
          ) : page === '/feature-codes' ? (
            <FeatureCodesPage />
          ) : page === '/ivr-analytics' || page === '/ivr/reports' ? (
            <IvrReportsPage />
          ) : page === '/ivr' ? (
            <IvrPage />
          ) : page === '/moh' ? (
            <MohPage />
          ) : page === '/sounds' || page === '/prompts' || page === '/announcements' ? (
            <SoundsPage />
          ) : page === '/recordings' ? (
            <RecordingsPage />
          ) : page === '/logs' ? (
            <LogsPage platformAdmin={user.is_platform_admin} inTenant={inTenant} />
          ) : page === '/ringgroups' ? (
            <RinggroupsPage />
          ) : page === '/queues' || page.startsWith('/queues/') ? (
            <QueuesPage />
          ) : page === '/queue-analytics' || page === '/queue-reports' ? (
            <QueueReportsPage />
          ) : page === '/parking' ? (
            <ParkingPage />
          ) : page === '/conference-analytics' || page === '/conferences/report' ? (
            <ConferenceReportsPage />
          ) : page === '/conferences' ? (
            <ConferencesPage />
          ) : page === '/captain-remind' ? (
            <CaptainRemindPage />
          ) : page === '/reminder-analytics' ? (
            <ReminderAnalyticsPage />
          ) : page === '/captain-code' ? (
            <CaptainCodePage />
          ) : page === '/captain-code-reports' ? (
            <CaptainCodeReportsPage />
          ) : page === '/captain-connect' ? (
            <CaptainConnectPage />
          ) : page === '/paging' ? (
            <PagingPage />
          ) : page === '/captain-auth' ? (
            <CaptainAuthPage />
          ) : page === '/captain-shield' ? (
            <CaptainShieldPage />
          ) : page === '/captain-vault' ? (
            <VaultPage />
          ) : page === '/captain-bulk' ? (
            <BulkPage />
          ) : page === '/captain-import' ? (
            <CaptainImportPage />
          ) : page === '/captain-ai' ? (
            <CaptainAiPlatformPage />
          ) : page === '/captain-ai-agents' ? (
            <CaptainAiAgentsPage />
          ) : page === '/captain-ai-tenant' ? (
            <CaptainAiTenantPage />
          ) : page === '/endpointwatch' ? (
            <EndpointWatchPage />
          ) : plugin.Page ? (
            <plugin.Page />
          ) : plugin.pending && items.some((i) => i.path === page) ? (
            <BootSplash />
          ) : (
            <SystemWatchPage tenantId={tenant?.id ?? ''} onGo={goTo} />
          )}
        </main>
      </div>
      <AppFooter />
    </div>
    </ViewOnlyProvider>
    </ToastProvider>
  );
}
