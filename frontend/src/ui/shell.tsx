import { useEffect, useState, type ReactNode } from 'react';
import { IconMenu, IconPanelMove } from '../icons';

export const OVERLAY_HOST_ID = 'ax-overlay-host';

export function overlayHost(): HTMLElement {
  return document.getElementById(OVERLAY_HOST_ID) ?? document.body;
}

type HeaderProps = {
  brand: ReactNode;
  start?: ReactNode;
  end?: ReactNode;
};

export function AppHeader({ brand, start, end }: HeaderProps) {
  return (
    <header className="ax-header">
      <div className="ax-header-brand">{brand}</div>
      <div className="ax-header-start">{start}</div>
      <div className="ax-header-end">{end}</div>
    </header>
  );
}

export type SideNavItem = {
  id: string;
  label: string;
  icon?: ReactNode;
  active?: boolean;
  badge?: number;
  onSelect: () => void;
};

export type SideNavGroup = {
  id: string;
  label?: string;
  icon?: ReactNode;
  items: SideNavItem[];
  open?: boolean;
  onToggle?: () => void;
};

type NavProps = {
  label: string;
  groups: SideNavGroup[];
  collapsed?: boolean;
};

export function SideNav({ label, groups, collapsed = false }: NavProps) {
  return (
    <nav className={`ax-nav${collapsed ? ' is-collapsed' : ''}`} aria-label={label}>
      {groups.map((group) => {
        const open = group.onToggle ? group.open === true : true;
        return (
          <section key={group.id} className={`ax-nav-group${open ? ' is-open' : ''}`}>
            {group.label ? (
              group.onToggle ? (
                <button type="button" className="ax-nav-group-btn ax-view-ok" aria-expanded={open} title={group.label} onClick={group.onToggle}>
                  {group.icon ? <span className="ax-nav-icon">{group.icon}</span> : null}
                  <span className="ax-nav-label">{group.label}</span>
                  <span className="ax-nav-chevron" aria-hidden="true" />
                </button>
              ) : (
                <p className="ax-nav-group-label">{group.label}</p>
              )
            ) : null}
            {open ? (
              <ul>
                {group.items.map((item) => (
                  <li key={item.id}>
                    <button
                      type="button"
                      className={`ax-nav-item ax-view-ok${item.active ? ' is-active' : ''}`}
                      aria-current={item.active ? 'page' : undefined}
                      title={item.label}
                      onClick={item.onSelect}
                    >
                      {item.icon ? <span className="ax-nav-icon">{item.icon}</span> : null}
                      <span className="ax-nav-label">{item.label}</span>
                      {item.badge && item.badge > 0 ? <span className="ax-nav-badge">{item.badge}</span> : null}
                    </button>
                  </li>
                ))}
              </ul>
            ) : null}
          </section>
        );
      })}
    </nav>
  );
}

type LayoutProps = {
  className?: string;
  brand: ReactNode;
  headerStart?: ReactNode;
  headerEnd?: ReactNode;
  banner?: ReactNode;
  nav: ReactNode;
  footer?: ReactNode;
  dock?: ReactNode;
  children: ReactNode;
  collapsed?: boolean;
  navOpen?: boolean;
  onDismissNav?: () => void;
};

export function AppLayout({
  className = '',
  brand,
  headerStart,
  headerEnd,
  banner,
  nav,
  footer,
  dock,
  children,
  collapsed = false,
  navOpen = false,
  onDismissNav,
}: LayoutProps) {
  useEffect(() => {
    if (!navOpen) {
      return;
    }
    function onKey(event: KeyboardEvent): void {
      if (event.key === 'Escape') {
        onDismissNav?.();
      }
    }
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [navOpen, onDismissNav]);

  return (
    <div className={`ax-app${collapsed ? ' is-collapsed' : ''}${navOpen ? ' is-nav-open' : ''} ${className}`.trim()}>
      <AppHeader brand={brand} start={headerStart} end={headerEnd} />
      {banner}
      <div className="ax-app-body">
        {nav}
        {navOpen ? <button type="button" className="ax-nav-scrim ax-view-ok" aria-label="Close menu" onClick={onDismissNav} /> : null}
        <main className="ax-main app-main">
          <div className="ax-main-fill">{children}</div>
          {footer}
          <div id={OVERLAY_HOST_ID} className="ax-overlay-host" />
        </main>
      </div>
      {dock}
    </div>
  );
}

type ScreenSize = 'wide' | 'medium' | 'phone';

/**
 * The side menu at each screen size. Wide: the saved choice, full or icons only. Medium: icons
 * only, and the full menu opens over the page. Phone: hidden until it is opened.
 */
export function useNavMenu(collapsed: boolean, onCollapse: (next: boolean) => void) {
  const [size, setSize] = useState<ScreenSize>('wide');
  const [over, setOver] = useState(false);

  useEffect(() => {
    const phone = window.matchMedia('(max-width: 800px)');
    const medium = window.matchMedia('(max-width: 1100px) and (min-width: 801px)');
    const apply = (): void => {
      setSize(phone.matches ? 'phone' : medium.matches ? 'medium' : 'wide');
      setOver(false);
    };
    apply();
    phone.addEventListener('change', apply);
    medium.addEventListener('change', apply);
    return () => {
      phone.removeEventListener('change', apply);
      medium.removeEventListener('change', apply);
    };
  }, []);

  const open = size === 'wide' ? !collapsed : over;
  return {
    phone: size === 'phone',
    open,
    navOpen: size !== 'wide' && over,
    railOnly: size !== 'phone' && !open,
    show: () => setOver(true),
    close: () => setOver(false),
    toggle: () => (size === 'wide' ? onCollapse(!collapsed) : setOver(!over)),
  };
}

export function NavToggle({ menu, openLabel, closeLabel }: { menu: ReturnType<typeof useNavMenu>; openLabel: string; closeLabel: string }) {
  const label = menu.open ? closeLabel : openLabel;
  return (
    <button type="button" className="ax-nav-toggle ax-icon-btn ax-view-ok" aria-expanded={menu.open} aria-label={label} title={label} onClick={menu.toggle}>
      {menu.phone ? <IconMenu closes={menu.open} /> : <IconPanelMove opens={!menu.open} />}
    </button>
  );
}
