export type ThemePreference = 'light' | 'dark' | 'system';
export type ResolvedTheme = 'light' | 'dark';

export const THEME_STORAGE_KEY = 'captain-theme';
export const THEME_CHANGE_EVENT = 'captain-theme-change';
export const BRAND_CHANGE_EVENT = 'captain-brand-change';

const PREFERENCES: ThemePreference[] = ['light', 'dark', 'system'];

export type BrandSettings = {
  product_name?: string;
  logo_path?: string | null;
};

export function isThemePreference(value: string | null | undefined): value is ThemePreference {
  return value === 'light' || value === 'dark' || value === 'system';
}

export function readThemePreference(): ThemePreference {
  if (typeof window === 'undefined') {
    return 'system';
  }
  try {
    const stored = window.localStorage.getItem(THEME_STORAGE_KEY);
    return isThemePreference(stored) ? stored : 'system';
  } catch {
    return 'system';
  }
}

export type TextSize = 'small' | 'standard' | 'large' | 'extra';

export const TEXT_SIZE_STORAGE_KEY = 'captain-text-size';

const TEXT_SIZES: TextSize[] = ['small', 'standard', 'large', 'extra'];

export function isTextSize(value: string | null | undefined): value is TextSize {
  return value === 'small' || value === 'standard' || value === 'large' || value === 'extra';
}

export function readTextSize(): TextSize {
  if (typeof window === 'undefined') {
    return 'standard';
  }
  try {
    const stored = window.localStorage.getItem(TEXT_SIZE_STORAGE_KEY);
    return isTextSize(stored) ? stored : 'standard';
  } catch {
    return 'standard';
  }
}

export function applyTextSize(size: TextSize = readTextSize()): void {
  if (typeof document === 'undefined') {
    return;
  }
  document.documentElement.setAttribute('data-text-size', size);
}

export function writeTextSize(size: TextSize): void {
  try {
    window.localStorage.setItem(TEXT_SIZE_STORAGE_KEY, size);
  } catch {
    /* private mode */
  }
  applyTextSize(size);
}

export function applyPreferenceBag(bag: unknown): ThemePreference | null {
  if (bag === null || typeof bag !== 'object') {
    return null;
  }
  const size = (bag as { text_size?: unknown }).text_size;
  if (typeof size === 'string' && isTextSize(size)) {
    writeTextSize(size);
  }
  const theme = (bag as { theme?: unknown }).theme;
  if (typeof theme !== 'string' || !isThemePreference(theme)) {
    return null;
  }
  writeThemePreference(theme);
  applyTheme(theme);
  return theme;
}

export function writeThemePreference(preference: ThemePreference): void {
  try {
    window.localStorage.setItem(THEME_STORAGE_KEY, preference);
  } catch {
    /* private mode */
  }
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new Event(THEME_CHANGE_EVENT));
  }
}

export function resolveTheme(preference: ThemePreference = readThemePreference()): ResolvedTheme {
  if (preference === 'light' || preference === 'dark') {
    return preference;
  }
  if (typeof window !== 'undefined' && window.matchMedia('(prefers-color-scheme: light)').matches) {
    return 'light';
  }
  return 'dark';
}

export function applyTheme(preference: ThemePreference = readThemePreference()): ResolvedTheme {
  const resolved = resolveTheme(preference);
  if (typeof document === 'undefined') {
    return resolved;
  }
  const root = document.documentElement;
  root.dataset.theme = resolved;
  root.style.colorScheme = resolved;
  const meta = document.querySelector('meta[name="color-scheme"]');
  if (meta) {
    meta.setAttribute('content', resolved);
  }
  return resolved;
}

export function subscribeSystemTheme(onChange: () => void): () => void {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return () => undefined;
  }
  const media = window.matchMedia('(prefers-color-scheme: light)');
  const listener = (): void => {
    if (readThemePreference() === 'system') {
      applyTheme('system');
      onChange();
    }
  };
  media.addEventListener('change', listener);
  return () => media.removeEventListener('change', listener);
}

export function unquoteCssString(value: string): string {
  const trimmed = value.trim();
  if (
    (trimmed.startsWith('"') && trimmed.endsWith('"')) ||
    (trimmed.startsWith("'") && trimmed.endsWith("'"))
  ) {
    return trimmed.slice(1, -1);
  }
  return trimmed;
}

export function readCssToken(name: string, fallback = ''): string {
  if (typeof document === 'undefined') {
    return fallback;
  }
  const raw = unquoteCssString(getComputedStyle(document.documentElement).getPropertyValue(name));
  return raw === '' ? fallback : raw;
}

export function readBrandName(): string {
  return readCssToken('--captain-brand-name', 'Captain');
}

export function readBrandProduct(): string {
  return readCssToken('--captain-brand-product', 'PBX');
}

export function readBrandTagline(): string {
  return readCssToken('--captain-brand-tagline', 'Next-Generation Voice Platform');
}

export function readBrandLogoUrl(): string {
  const raw = readCssToken('--captain-brand-logo');
  const match = raw.match(/^url\(\s*["']?([^"')]+)["']?\s*\)$/i);
  return match?.[1] ?? raw;
}

export const BUNDLED_LOCKUP_LIGHT = '/brand/logo-lockup.png';
export const BUNDLED_LOCKUP_DARK = '/brand/logo-lockup-dark.png';
export const BUNDLED_MARK_LIGHT = '/brand/logo-mark.png';
export const BUNDLED_MARK_DARK = '/brand/logo-mark-dark.png';

export function isBundledLockupSrc(path: string): boolean {
  return path.includes('/brand/logo-lockup');
}

/** Default CaptainPBX lockup for the current light/dark theme. */
export function bundledLockupSrc(theme: ResolvedTheme = resolveTheme()): string {
  return theme === 'dark' ? BUNDLED_LOCKUP_DARK : BUNDLED_LOCKUP_LIGHT;
}

/** Mark / spinner glyph for the current light/dark theme. */
export function bundledMarkSrc(theme: ResolvedTheme = resolveTheme()): string {
  return theme === 'dark' ? BUNDLED_MARK_DARK : BUNDLED_MARK_LIGHT;
}

/** Site-root logos only. Relative CSS urls are not copied into Vite dist. */
export function brandTitle(name = readBrandName(), product = readBrandProduct()): string {
  if (name === 'Captain' && product === 'PBX') {
    return 'CaptainPBX';
  }
  return product !== '' ? `${name} ${product}` : name;
}

export function isRuntimeLogoSrc(path: string): boolean {
  return path.startsWith('/') && !path.startsWith('//') && !/[\s"'()\\]/.test(path);
}

function isSafeLogoPath(path: string): boolean {
  return path.startsWith('/') && !path.startsWith('//') && !/[\s"'()\\]/.test(path);
}

function splitProductName(raw: string): { name: string; product: string | null } {
  const trimmed = raw.trim();
  if (trimmed === 'CaptainPBX' || trimmed === 'Captain PBX') {
    return { name: 'Captain', product: 'PBX' };
  }
  return { name: trimmed, product: null };
}

export function applyBrand(brand: BrandSettings): string {
  const productName = brand.product_name?.trim() || 'CaptainPBX';
  if (typeof document === 'undefined') {
    return productName;
  }
  const root = document.documentElement;
  const parts = splitProductName(productName);
  root.style.setProperty('--captain-brand-name', JSON.stringify(parts.name));
  if (parts.product !== null) {
    root.style.setProperty('--captain-brand-product', JSON.stringify(parts.product));
  }
  const logo = brand.logo_path?.trim() ?? '';
  if (logo !== '' && isSafeLogoPath(logo)) {
    root.style.setProperty('--captain-brand-logo', `url("${logo}")`);
  }
  document.title = productName;
  window.dispatchEvent(new Event(BRAND_CHANGE_EVENT));
  return productName;
}

export { PREFERENCES as THEME_PREFERENCES };
