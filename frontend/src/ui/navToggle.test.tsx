import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { NavToggle, useNavMenu } from './shell';

function Menu({ onCollapse }: { onCollapse: (next: boolean) => void }) {
  const menu = useNavMenu(false, onCollapse);
  return <NavToggle menu={menu} openLabel="Expand menu" closeLabel="Collapse menu" />;
}

function screenSize(query: string): void {
  vi.stubGlobal('matchMedia', (q: string) => ({ matches: q === query, addEventListener: () => {}, removeEventListener: () => {} }));
}

afterEach(() => vi.unstubAllGlobals());

it('names the next action and saves it on a wide screen', () => {
  screenSize('');
  const onCollapse = vi.fn();
  render(<Menu onCollapse={onCollapse} />);
  fireEvent.click(screen.getByRole('button', { name: 'Collapse menu' }));
  expect(onCollapse).toHaveBeenCalledWith(true);
});

it('opens the full menu over the page on a medium screen', () => {
  screenSize('(max-width: 1100px) and (min-width: 801px)');
  const onCollapse = vi.fn();
  render(<Menu onCollapse={onCollapse} />);
  fireEvent.click(screen.getByRole('button', { name: 'Expand menu' }));
  expect(screen.getByRole('button', { name: 'Collapse menu' })).toHaveAttribute('aria-expanded', 'true');
  expect(onCollapse).not.toHaveBeenCalled();
});
