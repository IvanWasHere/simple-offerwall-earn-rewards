import type { PayoutMethod } from '../api/types';
import { config } from '../config';

const c = (usd: number) => `${Math.round(usd * config.usdToCurrency).toLocaleString('en-US')} coins ($${usd.toFixed(2)})`;

export interface PayoutDraft {
  method: string;
  amount: string;
  destination: string; // paypal email | gift card brand code | wallet address
  currency: string; // crypto only
}

export interface PayoutCalc {
  amount: number;
  fee: number;
  total: number;
}

const round2 = (n: number) => Math.round(n * 100) / 100;

/** Mirrors PayoutService::create: fee = round(amount * fee_pct / 100, 2); total = amount + fee. */
export function calcPayout(method: PayoutMethod | undefined, amountStr: string): PayoutCalc {
  const amount = round2(Number(amountStr) || 0);
  const fee = method ? round2((amount * (Number(method.fee_pct) || 0)) / 100) : 0;
  return { amount, fee, total: round2(amount + fee) };
}

export function currencyOptions(m: PayoutMethod | undefined): [string, string][] {
  const c = m?.currencies;
  if (!c || Array.isArray(c)) return [];
  return Object.entries(c).map(([code, label]) => [code, String(label)]);
}

/** Client-side validation; returns field → message. Server re-validates everything. */
export function validatePayout(draft: PayoutDraft, method: PayoutMethod | undefined, balance: number): Record<string, string> {
  const errors: Record<string, string> = {};
  if (!method) {
    errors.method = 'Please choose a payout method.';
    return errors;
  }
  if (!method.is_enabled) errors.method = 'This payout method is not available.';
  const { amount, total } = calcPayout(method, draft.amount);

  if (method.method === 'giftcard') {
    if (!draft.destination) errors.destination = 'Please choose a gift card brand.';
    if (!amount) errors.amount = 'Please choose a gift card value.';
  } else if (!(amount > 0)) {
    errors.amount = 'Please enter an amount in coins.';
  }
  if (amount > 0 && !errors.amount) {
    if (amount < method.min_amount) errors.amount = `The minimum for ${method.label} is ${c(method.min_amount)}.`;
    else if (method.max_amount > 0 && amount > method.max_amount) errors.amount = `The maximum for ${method.label} is ${c(method.max_amount)}.`;
    else if (total > balance + 1e-9) errors.amount = `Your balance (${c(balance)}) is too low — this withdrawal needs ${c(total)} including the fee.`;
  }

  if (method.method === 'paypal') {
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(draft.destination.trim())) errors.destination = 'Please enter your PayPal email address.';
  } else if (method.method === 'crypto') {
    if (!draft.currency) errors.currency = 'Please choose a cryptocurrency.';
    if (!/^[A-Za-z0-9:_-]{26,100}$/.test(draft.destination.trim())) errors.destination = 'Please enter a valid wallet address.';
  } else if (method.method !== 'giftcard' && !draft.destination.trim()) {
    errors.destination = 'Please enter where we should send your payout.';
  }
  return errors;
}

export function buildPayoutBody(draft: PayoutDraft, method: PayoutMethod) {
  const { amount } = calcPayout(method, draft.amount);
  const body: { method: string; amount_usd: number; destination: string; currency?: string } = {
    method: method.method,
    amount_usd: amount,
    destination: draft.destination.trim(),
  };
  if (method.method === 'crypto') body.currency = draft.currency;
  return body;
}
