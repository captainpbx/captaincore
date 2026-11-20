import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import {
  applyBrand,
  applyPreferenceBag,
  applyTheme,
  isThemePreference,
  readBrandLogoUrl,
  readBrandName,
  readThemePreference,
  resolveTheme,
  THEME_STORAGE_KEY,
  writeThemePreference,
} from './theme';

function stubMatchMedia(light: boolean): void {
  vi.stubGlobal(
    'matchMedia',
    vi.fn((query: string) => ({
      matches: light && query.includes('prefers-color-scheme: light'),
      media: query,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      addListener: vi.fn(),
      removeListener: vi.fn(),
      dispatchEvent: vi.fn(),
      onchange: null,
    })),
  );
}

describe('theme tokens runtime', () => {
  beforeEach(() => {
    window.localStorage.clear();
    document.documentElement.removeAttribute('data-theme');
    document.documentElement.style.removeProperty('--captain-brand-name');
    document.documentElement.style.removeProperty('--captain-brand-logo');
    document.documentElement.style.colorScheme = '';
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it('accepts only light, dark, and system preferences', () => {
    expect(isThemePreference('light')).toBe(true);
    expect(isThemePreference('dark')).toBe(true);
    expect(isThemePreference('system')).toBe(true);
    expect(isThemePreference('dim')).toBe(false);
  });

  it('resolves system to light when the OS prefers light', () => {
    stubMatchMedia(true);
    expect(resolveTheme('system')).toBe('light');
    expect(resolveTheme('dark')).toBe('dark');
  });

  it('resolves system to dark when the OS prefers dark', () => {
    stubMatchMedia(false);
    expect(resolveTheme('system')).toBe('dark');
    expect(resolveTheme('light')).toBe('light');
  });

  it('persists the preference and stamps html[data-theme]', () => {
    stubMatchMedia(false);
    writeThemePreference('light');
    expect(readThemePreference()).toBe('light');
    expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');
    expect(applyTheme('light')).toBe('light');
    expect(document.documentElement.dataset.theme).toBe('light');
    expect(document.documentElement.style.colorScheme).toBe('light');
  });

  it('applies a safe product name to the brand CSS variable', () => {
    document.documentElement.style.setProperty('--captain-brand-name', '"Captain"');
    expect(readBrandName()).toBe('Captain');
    applyBrand({ product_name: 'Acme Voice' });
    expect(readBrandName()).toBe('Acme Voice');
    expect(document.title).toBe('Acme Voice');
  });

  it('ignores unsafe logo paths', () => {
    applyBrand({ product_name: 'CaptainPBX', logo_path: 'url("javascript:alert(1)")' });
    expect(document.documentElement.style.getPropertyValue('--captain-brand-logo')).toBe('');
    applyBrand({ product_name: 'CaptainPBX', logo_path: '/theme/brand/custom.svg' });
    expect(document.documentElement.style.getPropertyValue('--captain-brand-logo')).toBe(
      'url("/theme/brand/custom.svg")',
    );
    expect(readBrandLogoUrl()).toBe('/theme/brand/custom.svg');
  });

  it('applies a theme bag from the signed-in account', () => {
    stubMatchMedia(false);
    expect(applyPreferenceBag({ theme: 'light' })).toBe('light');
    expect(readThemePreference()).toBe('light');
    expect(document.documentElement.dataset.theme).toBe('light');
    expect(applyPreferenceBag({ theme: 'sepia' })).toBeNull();
    expect(readThemePreference()).toBe('light');
  });
});
