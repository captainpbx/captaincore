import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { I18nProvider, useI18n, useT } from './i18n';

describe('i18n lookup', () => {
  it('interpolates placeholders from the English fallback without a provider', () => {
    function Probe() {
      const t = useT('auth');
      return <p>{t('welcome', { title: 'CaptainPBX' })}</p>;
    }
    render(<Probe />);
    expect(screen.getByText('Welcome to CaptainPBX')).toBeInTheDocument();
  });

  it('uses fetched catalogs when the provider is ready', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn(async (input: RequestInfo) => {
        const url = String(input);
        if (url.includes('/api/v1/framework/i18n')) {
          return new Response(
            JSON.stringify({
              locale: 'es',
              dir: 'ltr',
              locales: [{ id: 'es', name: 'Spanish', native: 'Español', dir: 'ltr' }],
              catalogs: { auth: { welcome: 'Hola {{title}}' } },
            }),
            { status: 200 },
          );
        }
        return new Response('{}', { status: 404 });
      }),
    );

    function Probe() {
      const { locale } = useI18n();
      const t = useT('auth');
      return (
        <p>
          {locale}:{t('welcome', { title: 'CaptainPBX' })}
        </p>
      );
    }
    render(
      <I18nProvider>
        <Probe />
      </I18nProvider>,
    );
    expect(await screen.findByText('es:Hola CaptainPBX')).toBeInTheDocument();
    vi.unstubAllGlobals();
  });

  it('shows & instead of HTML amp entities in catalog copy', async () => {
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
              catalogs: { captainshield: { 'action.save_amp_enable': 'Save &amp; enable' } },
            }),
            { status: 200 },
          );
        }
        return new Response('{}', { status: 404 });
      }),
    );

    function Probe() {
      const t = useT('captainshield');
      return <button type="button">{t('action.save_amp_enable')}</button>;
    }
    render(
      <I18nProvider>
        <Probe />
      </I18nProvider>,
    );
    expect(await screen.findByRole('button', { name: 'Save & enable' })).toBeInTheDocument();
    vi.unstubAllGlobals();
  });
});
