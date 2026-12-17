import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { AppLayout, SideNav } from './shell';

describe('shell', () => {
  it('keeps the page in main and names the current item', () => {
    render(
      <AppLayout
        brand={<span>Logo</span>}
        nav={
          <SideNav
            label="Primary"
            groups={[{ id: 'home', items: [{ id: 'watch', label: 'Captain Watch', active: true, onSelect: () => undefined }] }]}
          />
        }
      >
        <p>Calls today</p>
      </AppLayout>,
    );
    expect(screen.getByRole('navigation', { name: 'Primary' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Captain Watch' })).toHaveAttribute('aria-current', 'page');
    expect(screen.getByRole('main')).toHaveTextContent('Calls today');
    expect(document.getElementById('ax-overlay-host')).not.toBeNull();
  });

  it('closes an overlaid panel on Escape', () => {
    let open = true;
    const { rerender } = render(
      <AppLayout brand={<span>Logo</span>} nav={<SideNav label="Primary" groups={[]} />} navOpen onDismissNav={() => { open = false; }}>
        <p>Page</p>
      </AppLayout>,
    );
    fireEvent.keyDown(window, { key: 'Escape' });
    expect(open).toBe(false);
    rerender(
      <AppLayout brand={<span>Logo</span>} nav={<SideNav label="Primary" groups={[]} />}>
        <p>Page</p>
      </AppLayout>,
    );
  });
});
