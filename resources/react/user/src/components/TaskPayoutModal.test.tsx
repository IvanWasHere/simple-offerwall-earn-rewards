import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { api } from '../api/client';
import { TaskPayoutModal } from './TaskPayoutModal';

vi.mock('../api/client', () => ({ api: vi.fn(), errorMessage: (e: Error) => e.message }));
afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const task = (key: string, status: string, requestable: boolean, coins: number | null = 100) => ({ key, name: `Task ${key}`, coins, network_reward: null, status, requestable });

describe('TaskPayoutModal', () => {
  it('requests only the selected open tasks', async () => {
    const mock = vi.mocked(api);
    mock.mockResolvedValueOnce({ offer_id: 7, offer_name: 'Game', tasks: [task('a', 'available', true), task('b', 'paid', false), task('c', 'rejected', true), task('d', 'available', false, 0)] });
    mock.mockResolvedValueOnce({ id: 3 });
    const onCreated = vi.fn();
    render(<TaskPayoutModal offerId={7} name="Game" onClose={() => undefined} onCreated={onCreated} />);
    const all = (await screen.findByLabelText('Select all')) as HTMLInputElement;
    expect((screen.getByRole('button', { name: 'Select a task' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(all);
    fireEvent.click(screen.getByRole('button', { name: 'Request 2 tasks (200 coins)' }));
    await waitFor(() => expect(onCreated).toHaveBeenCalledWith({ id: 3 }));
    expect(mock).toHaveBeenLastCalledWith('/me/tickets', { method: 'POST', body: { offer_id: 7, tasks: ['a', 'c'], message: '' } });
  });

  it('has no submit button when nothing can be requested', async () => {
    vi.mocked(api).mockResolvedValueOnce({ offer_id: 7, offer_name: 'Game', tasks: [task('a', 'requested', false)] });
    render(<TaskPayoutModal offerId={7} name="Game" onClose={() => undefined} onCreated={() => undefined} />);
    await screen.findByText(/nothing to request/);
    expect(screen.queryByRole('button', { name: /Request|Select a task/ })).toBeNull();
  });
});
