import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { applyTheme, writeThemePreference } from '../theme';
import { BootSplash } from './BootSplash';
import { Button } from './Button';
import { Badge } from './Alert';
import { Modal } from './Modal';
import { Page } from './Page';
import { RowExpandButton } from './RowExpandButton';
import { ToastProvider, useToast } from './Toast';

describe('UI kit', () => {
  it('renders a branded boot splash with the lockup for the active theme', () => {
    writeThemePreference('dark');
    applyTheme('dark');
    const { unmount } = render(<BootSplash />);
    expect(screen.getByRole('status', { name: 'Loading…' })).toBeInTheDocument();
    expect(screen.getByAltText('CaptainPBX')).toHaveAttribute('src', '/brand/logo-lockup-dark.png');
    expect(document.querySelector('.boot-splash-mark')).toHaveAttribute('src', '/brand/logo-mark-dark.png');
    unmount();

    writeThemePreference('light');
    applyTheme('light');
    render(<BootSplash />);
    expect(screen.getByAltText('CaptainPBX')).toHaveAttribute('src', '/brand/logo-lockup.png');
    expect(document.querySelector('.boot-splash-mark')).toHaveAttribute('src', '/brand/logo-mark.png');
  });

  it('renders a primary button', () => {
    render(<Button variant="primary">Save</Button>);
    expect(screen.getByRole('button', { name: 'Save' })).toHaveClass('ax-btn-primary');
  });

  it('shows a spinner and disables the button while busy', () => {
    render(
      <Button variant="primary" busy>
        Saving…
      </Button>,
    );
    const btn = screen.getByRole('button', { name: 'Saving…' });
    expect(btn).toBeDisabled();
    expect(btn).toHaveAttribute('aria-busy', 'true');
    expect(btn.querySelector('.ax-spinner')).not.toBeNull();
  });

  it('renders page chrome and a status badge', () => {
    render(
      <Page title="Organizations" lede="Customers on this PBX.">
        <Badge tone="ok">active</Badge>
      </Page>,
    );
    expect(screen.getByRole('heading', { name: 'Organizations' })).toBeInTheDocument();
    expect(screen.getByText('active')).toHaveClass('ax-badge-ok');
  });

  it('keeps the header account chip on the dark header', () => {
    const css = readFileSync(path.resolve(__dirname, '../styles.css'), 'utf8');
    expect(css).toMatch(/\.user-profile-trigger\s*\{[^}]*appearance:\s*none/s);
    expect(css).toMatch(/\.user-profile-trigger\s*\{[^}]*--captain-color-chip/s);
    expect(css).toContain(':not(.user-profile-trigger)');
    expect(css).toMatch(/\.side-nav-collapse\s*\{[^}]*appearance:\s*none/s);
    expect(css).toMatch(/\.side-nav-collapse\s*\{[^}]*--captain-color-chip/s);
    expect(css).toContain(':not(.side-nav-collapse)');
    expect(css).toMatch(/\.side-nav-sub\s*\{[^}]*margin:\s*0\.05rem 0 0\.5rem 0\.7rem/s);
    expect(css).toMatch(/\.side-nav-sub\s*\{[^}]*border-left:/s);

    writeThemePreference('dark');
    applyTheme('dark');
    render(
      <div className="shell top-header">
        <button type="button" className="user-profile-trigger">
          test-1001
        </button>
      </div>,
    );
    expect(screen.getByRole('button', { name: 'test-1001' })).toHaveClass('user-profile-trigger');
  });

  it('keeps modal Close readable in light theme', () => {
    writeThemePreference('light');
    applyTheme('light');
    render(
      <div className="app-main">
        <div className="shell">
          <Modal title="Extension 1001" onClose={() => undefined}>
            body
          </Modal>
        </div>
      </div>,
    );
    const close = screen.getByRole('button', { name: 'Close' });
    expect(close).toHaveClass('ax-btn-secondary');
    expect(getComputedStyle(close).color).not.toBe('rgb(255, 255, 255)');
  });

  it('shows a fetching spinner instead of page body while loading', () => {
    render(
      <Page title="Users" loading>
        <span>user table</span>
      </Page>,
    );
    expect(screen.getByRole('heading', { name: 'Users' })).toBeInTheDocument();
    expect(screen.getByRole('status', { name: 'Loading…' })).toBeInTheDocument();
    expect(screen.queryByText('user table')).not.toBeInTheDocument();
  });

  it('shows shared success and error toasts at the top', async () => {
    function Probe() {
      const toast = useToast();
      return (
        <>
          <button type="button" onClick={() => toast.success('Saved')}>
            ok
          </button>
          <button type="button" onClick={() => toast.error('Failed', 'Try again')}>
            fail
          </button>
        </>
      );
    }

    render(
      <ToastProvider>
        <Probe />
      </ToastProvider>,
    );

    fireEvent.click(screen.getByRole('button', { name: 'ok' }));
    expect(screen.getByText('Success')).toBeInTheDocument();
    expect(screen.getByText('Saved')).toBeInTheDocument();
    expect(document.querySelector('.ax-toasts')).not.toBeNull();
    expect(document.querySelector('.ax-toast-success')).not.toBeNull();

    fireEvent.click(screen.getByRole('button', { name: 'fail' }));
    expect(screen.getByRole('alert')).toHaveTextContent('Failed');
    expect(screen.getByText('Try again')).toBeInTheDocument();

    fireEvent.click(screen.getAllByRole('button', { name: 'Dismiss notification' })[0]!);
    await waitFor(() => {
      expect(screen.queryByText('Saved')).not.toBeInTheDocument();
    });
  });

  it('renders a chevron that tells the user a row can expand', () => {
    const css = readFileSync(path.resolve(__dirname, '../styles.css'), 'utf8');
    expect(css).toContain(':not(.ax-row-expand)');

    const { rerender } = render(
      <RowExpandButton open={false} onClick={() => undefined} label="Show call details" />,
    );
    const btn = screen.getByRole('button', { name: 'Show call details' });
    expect(btn).toHaveClass('ax-row-expand');
    expect(btn).not.toHaveAttribute('aria-expanded', 'true');
    expect(btn.querySelector('svg')).not.toBeNull();
    expect(btn).toHaveAttribute('title', 'Show call details');

    rerender(<RowExpandButton open onClick={() => undefined} label="Show call details" />);
    expect(screen.getByRole('button', { name: 'Show call details' })).toHaveClass('is-open');
    expect(screen.getByRole('button', { name: 'Show call details' })).toHaveAttribute('aria-expanded', 'true');
  });
});
