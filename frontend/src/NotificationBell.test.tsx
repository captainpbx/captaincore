import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { api } from '@captaincore/api';
import { ToastProvider } from '@captaincore/ui';
import { NotificationBell } from './NotificationBell';

vi.mock('@captaincore/api', async (original) => ({ ...(await original<object>()), api: vi.fn() }));

afterEach(() => vi.clearAllMocks());

it('clears every notification with one button', async () => {
  let items = [{ id: 'n1', title: 'Disk high' }, { id: 'n2', title: 'Trunk down' }];
  vi.mocked(api).mockImplementation(async (method: string) => {
    if (method === 'POST') {
      items = [];
    }
    return { ok: true, status: 200, data: { notifications: items, unread: items.length, remaining: 0 } } as never;
  });
  render(
    <ToastProvider>
      <NotificationBell />
    </ToastProvider>,
  );
  fireEvent.click(await screen.findByRole('button', { name: /2 unread/ }));
  fireEvent.click(screen.getByRole('button', { name: 'Resolve all' }));
  await waitFor(() => expect(screen.queryByText('Disk high')).toBeNull());
  expect(api).toHaveBeenCalledWith('POST', '/api/v1/captaincore/notifications/dismiss-all');
  expect(screen.queryByRole('button', { name: 'Resolve all' })).toBeNull();
});
