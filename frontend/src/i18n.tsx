import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react';
import captaincoreEn from '../../i18n/en.json';
import authEn from '@modules/auth/i18n/en.json';
import systemwatchEn from '@modules/systemwatch/i18n/en.json';
import endpointwatchEn from '@modules/endpointwatch/i18n/en.json';
import portalEn from '@modules/portal/i18n/en.json';
import parkingEn from '@modules/parking/i18n/en.json';
import conferencesEn from '@modules/conferences/i18n/en.json';
import webrtcEn from '@modules/webrtc/i18n/en.json';
import onboardingEn from '@modules/onboarding/i18n/en.json';
import voicemailEn from '@modules/voicemail/i18n/en.json';
import captainaiEn from '@modules/captainai/i18n/en.json';
import { axFetch } from './api';

export type I18nLocale = {
  id: string;
  name: string;
  native: string;
  dir: 'ltr' | 'rtl' | string;
};

type Catalogs = Record<string, Record<string, string>>;

type Vars = Record<string, string | number>;

type I18nApi = {
  ready: boolean;
  locale: string;
  dir: string;
  locales: I18nLocale[];
  t: (ns: string, key: string, vars?: Vars) => string;
  /** Re-fetch catalogs after the appliance/view language changes (no full page reload). */
  reload: () => Promise<void>;
};

const fallbackCatalogs: Catalogs = {
  captaincore: captaincoreEn as Record<string, string>,
  auth: authEn as Record<string, string>,
  systemwatch: systemwatchEn as Record<string, string>,
  endpointwatch: endpointwatchEn as Record<string, string>,
  portal: portalEn as Record<string, string>,
  voicemail: voicemailEn as Record<string, string>,
  parking: parkingEn as Record<string, string>,
  conferences: conferencesEn as Record<string, string>,
  webrtc: webrtcEn as Record<string, string>,
  onboarding: onboardingEn as Record<string, string>,
  captainai: captainaiEn as Record<string, string>,
};

const I18nContext = createContext<I18nApi | null>(null);

function decodeEntities(value: string): string {
  return value
    .replace(/&amp;/gi, '&')
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&quot;/gi, '"')
    .replace(/&#39;|&apos;/gi, "'")
    .replace(/&nbsp;/gi, ' ');
}

function interpolate(value: string, vars?: Vars): string {
  if (vars === undefined) {
    return value;
  }
  return value.replace(/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g, (full, name: string) => {
    const next = vars[name];
    return next === undefined ? full : String(next);
  });
}

function lookup(catalogs: Catalogs, ns: string, key: string, vars?: Vars): string {
  const value = catalogs[ns]?.[key] ?? catalogs.captaincore?.[key];
  if (typeof value !== 'string' || value === '') {
    return key;
  }
  return interpolate(decodeEntities(value), vars);
}

function applyDocument(locale: string, dir: string): void {
  document.documentElement.lang = locale;
  document.documentElement.dir = dir === 'rtl' ? 'rtl' : 'ltr';
}

export function I18nProvider({ children, sessionKey = '' }: { children: ReactNode; sessionKey?: string }) {
  const [locale, setLocale] = useState('en');
  const [dir, setDir] = useState('ltr');
  const [locales, setLocales] = useState<I18nLocale[]>([
    { id: 'en', name: 'English', native: 'English', dir: 'ltr' },
  ]);
  const [catalogs, setCatalogs] = useState<Catalogs>(fallbackCatalogs);
  const [ready, setReady] = useState(false);

  const loadCatalogs = useCallback(async (): Promise<void> => {
    const res = await axFetch('/api/v1/framework/i18n');
    if (!res.ok) {
      return;
    }
    const body = (await res.json()) as {
      locale?: string;
      dir?: string;
      locales?: I18nLocale[];
      catalogs?: Catalogs;
    };
    const nextLocale = typeof body.locale === 'string' && body.locale !== '' ? body.locale : 'en';
    const nextDir = body.dir === 'rtl' ? 'rtl' : 'ltr';
    setLocale(nextLocale);
    setDir(nextDir);
    if (Array.isArray(body.locales) && body.locales.length > 0) {
      setLocales(body.locales);
    }
    if (body.catalogs && typeof body.catalogs === 'object') {
      setCatalogs({ ...fallbackCatalogs, ...body.catalogs });
    }
    applyDocument(nextLocale, nextDir);
  }, []);

  useEffect(() => {
    let cancelled = false;
    void (async () => {
      try {
        await loadCatalogs();
      } finally {
        if (!cancelled) {
          setReady(true);
        }
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [sessionKey, loadCatalogs]);

  const t = useCallback(
    (ns: string, key: string, vars?: Vars) => lookup(catalogs, ns, key, vars),
    [catalogs],
  );

  const reload = useCallback(async () => {
    await loadCatalogs();
  }, [loadCatalogs]);

  const api = useMemo<I18nApi>(
    () => ({ ready, locale, dir, locales, t, reload }),
    [ready, locale, dir, locales, t, reload],
  );

  return <I18nContext.Provider value={api}>{children}</I18nContext.Provider>;
}

export function useI18n(): I18nApi {
  const ctx = useContext(I18nContext);
  if (ctx) {
    return ctx;
  }
  return {
    ready: true,
    locale: 'en',
    dir: 'ltr',
    locales: [{ id: 'en', name: 'English', native: 'English', dir: 'ltr' }],
    t: (ns, key, vars) => lookup(fallbackCatalogs, ns, key, vars),
    reload: async () => undefined,
  };
}

export function useT(ns: string): (key: string, vars?: Vars) => string {
  const { t } = useI18n();
  return useCallback((key: string, vars?: Vars) => t(ns, key, vars), [ns, t]);
}
