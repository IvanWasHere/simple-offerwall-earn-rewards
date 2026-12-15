import { describe, expect, it } from 'vitest';
import type { PayoutMethod } from '../api/types';
import { buildPayoutBody, calcPayout, validatePayout } from './payout';

const paypal: PayoutMethod = { method: 'paypal', label: 'PayPal', fee_pct: 2, min_amount: 5, max_amount: 500, is_enabled: true };
const crypto: PayoutMethod = { method: 'crypto', label: 'Crypto', fee_pct: 1, min_amount: 10, max_amount: 1000, is_enabled: true, currencies: { BTC: 'Bitcoin' } };
const gift: PayoutMethod = {
  method: 'giftcard',
  label: 'Gift card',
  fee_pct: 0,
  min_amount: 5,
  max_amount: 100,
  is_enabled: true,
  brands: [{ code: 'amazon', label: 'Amazon', denominations: [{ value: 10, available: 3 }] }],
};

describe('calcPayout', () => {
  it('adds the fee like the server (rounded to cents)', () => {
    expect(calcPayout(paypal, '10')).toEqual({ amount: 10, fee: 0.2, total: 10.2 });
    expect(calcPayout(paypal, '7.77')).toEqual({ amount: 7.77, fee: 0.16, total: 7.93 });
  });
});

describe('validatePayout', () => {
  it('accepts a valid PayPal request', () => {
    expect(validatePayout({ method: 'paypal', amount: '10', destination: 'me@example.com', currency: '' }, paypal, 20)).toEqual({});
  });
  it('enforces min / max', () => {
    expect(validatePayout({ method: 'paypal', amount: '4', destination: 'me@example.com', currency: '' }, paypal, 100).amount).toMatch(/minimum/);
    expect(validatePayout({ method: 'paypal', amount: '501', destination: 'me@example.com', currency: '' }, paypal, 1000).amount).toMatch(/maximum/);
  });
  it('checks the balance against amount + fee', () => {
    // 10 + 2% = 10.20 > 10.10
    expect(validatePayout({ method: 'paypal', amount: '10', destination: 'me@example.com', currency: '' }, paypal, 10.1).amount).toMatch(/balance/);
    expect(validatePayout({ method: 'paypal', amount: '10', destination: 'me@example.com', currency: '' }, paypal, 10.2)).toEqual({});
  });
  it('validates PayPal email', () => {
    expect(validatePayout({ method: 'paypal', amount: '10', destination: 'nope', currency: '' }, paypal, 20).destination).toBeTruthy();
  });
  it('requires crypto currency and wallet', () => {
    const e = validatePayout({ method: 'crypto', amount: '10', destination: 'short', currency: '' }, crypto, 50);
    expect(e.currency).toBeTruthy();
    expect(e.destination).toBeTruthy();
    expect(validatePayout({ method: 'crypto', amount: '10', destination: 'bc1qxy2kgdygjrsqtzq2n0yrf2493p83kkfjhx0wlh', currency: 'BTC' }, crypto, 50)).toEqual({});
  });
  it('requires a gift card brand and denomination', () => {
    const e = validatePayout({ method: 'giftcard', amount: '', destination: '', currency: '' }, gift, 50);
    expect(e.destination).toBeTruthy();
    expect(e.amount).toBeTruthy();
    expect(validatePayout({ method: 'giftcard', amount: '10', destination: 'amazon', currency: '' }, gift, 50)).toEqual({});
  });
  it('builds the request body', () => {
    expect(buildPayoutBody({ method: 'crypto', amount: '12.5', destination: ' addr ', currency: 'BTC' }, crypto)).toEqual({
      method: 'crypto',
      amount_usd: 12.5,
      destination: 'addr',
      currency: 'BTC',
    });
    expect(buildPayoutBody({ method: 'paypal', amount: '10', destination: 'a@b.co', currency: 'X' }, paypal)).not.toHaveProperty('currency');
  });
});
