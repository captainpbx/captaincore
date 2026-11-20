import type { ReactNode } from 'react';

export type TabItem = {
  id: string;
  label: string;
  /** Optional count / badge shown after the label */
  badge?: string | number;
  disabled?: boolean;
};

type Props = {
  tabs: readonly TabItem[];
  current: string;
  onChange: (id: string) => void;
  /** Visual variants share the same branded chrome; kept for call-site compatibility. */
  variant?: 'pill' | 'bar' | 'line';
  size?: 'sm' | 'md';
  fullWidth?: boolean;
  className?: string;
  'aria-label'?: string;
};

export function Tabs({
  tabs,
  current,
  onChange,
  variant = 'bar',
  size = 'md',
  fullWidth = size !== 'sm',
  className,
  'aria-label': ariaLabel = 'Sections',
}: Props) {
  const classes = [
    'ax-tabs',
    `ax-tabs--${variant}`,
    size === 'sm' ? 'ax-tabs--sm' : '',
    fullWidth ? 'ax-tabs--full' : '',
    className ?? '',
  ]
    .filter(Boolean)
    .join(' ');

  return (
    <div className={classes} role="tablist" aria-label={ariaLabel}>
      {tabs.map((tab) => {
        const active = tab.id === current;
        return (
          <button
            key={tab.id}
            type="button"
            role="tab"
            id={`ax-tab-${tab.id}`}
            aria-selected={active}
            aria-controls={`ax-tabpanel-${tab.id}`}
            disabled={tab.disabled}
            className={active ? 'ax-tab is-active' : 'ax-tab'}
            onClick={() => onChange(tab.id)}
          >
            <span className="ax-tab__label">{tab.label}</span>
            {tab.badge !== undefined && tab.badge !== '' ? (
              <span className="ax-tab__badge">{tab.badge}</span>
            ) : null}
          </button>
        );
      })}
    </div>
  );
}

/** Accessible panel wrapper paired with Tabs ids. */
export function TabPanel({
  id,
  current,
  children,
  className,
}: {
  id: string;
  current: string;
  children: ReactNode;
  className?: string;
}) {
  if (id !== current) return null;
  const extra = className ? ` ${className}` : '';
  return (
    <div
      className={`ax-tab-panel${extra}`}
      role="tabpanel"
      id={`ax-tabpanel-${id}`}
      aria-labelledby={`ax-tab-${id}`}
    >
      {children}
    </div>
  );
}
