import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { Offer } from '../api/types';
import { OfferModal } from './cards';

vi.mock('../auth/AuthContext', () => ({ useAuth: () => ({ me: null, openAuth: vi.fn() }) }));
vi.mock('../lib/useOpen', () => ({ useOpenRedirect: () => ({ open: vi.fn(), openingId: null, error: '' }) }));
afterEach(cleanup);

it('shows the public name of the network as provider, not its code', () => {
  const o = { id: 1, network: 'ayet_offers_api', provider_name: 'Acme Offers', name: 'Game', description: '', platforms: [], reward_usd: 1, reward_display: '', tasks: null, instructions: null } as unknown as Offer;
  render(<OfferModal o={o} sort="epc" onClose={() => undefined} />);
  expect(screen.getByText('Provider: Acme Offers')).toBeTruthy();
  expect(screen.queryByText(/ayet/i)).toBeNull();
});

it('replaces the start button by sharing when the offer needs another device', () => {
  const o = { id: 42, network: 'x', provider_name: 'X', name: 'Game', description: '', platforms: ['ios'], reward_usd: 1, reward_display: '', tasks: null, instructions: null, wrong_device: true, open_on: ['iphone', 'ipad'] } as unknown as Offer;
  render(<OfferModal o={o} sort="epc" onClose={() => undefined} />);
  expect(screen.getByText(/only works on an iPhone or iPad/)).toBeTruthy();
  expect(screen.queryByRole('button', { name: /Start Task|Log in/ })).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: 'Share on device' }));
  const url = `${window.location.origin}/surveys/offers?offer=42`;
  expect((screen.getByLabelText('Link to this task') as HTMLInputElement).value).toBe(url);
  expect(screen.getByRole('img', { name: /QR code/ })).toBeTruthy();
  expect(screen.getByRole('button', { name: 'Messenger' })).toBeTruthy();
  for (const app of ['WhatsApp', 'Telegram', 'Email']) expect(screen.getByRole('link', { name: app }).getAttribute('href')).toContain(encodeURIComponent(url));
});

it('shows the reward of each task in coins', () => {
  const tasks = [
    { key: 'a', name: 'Reach Level 50', coins: 15, network_reward: null, completed: false },
    { key: 'b', name: 'Reach Level 90', coins: null, network_reward: '204 Points', completed: true },
  ];
  const o = { id: 1, network: 'x', provider_name: 'X', name: 'Game', description: '', platforms: [], reward_usd: 1, reward_display: '', tasks, instructions: null } as unknown as Offer;
  render(<OfferModal o={o} sort="epc" onClose={() => undefined} />);
  const [a, b] = screen.getAllByRole('listitem');
  expect(a.textContent).toContain('15');
  expect(b.textContent).toContain('204 Points');
  expect(b.className).toBe('is-done');
});
