import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import type { GiftCardBrand, Payout, PayoutMethod } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Coin, CoinAmount, Icon, LogoOrName, SectionHead } from '../components/brand';
import { PayoutsList } from '../components/History';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { Empty, ErrorBox, Notice, SkeletonCards } from '../components/ui';
import { config } from '../config';
import { coinsToUsd, formatDate, num, toCoins, usd } from '../lib/format';
import { buildPayoutBody, calcPayout, validatePayout, type PayoutDraft } from '../lib/payout';
import { useAsync } from '../lib/useAsync';

export type WithdrawTarget =
  | { kind: 'paypal'; method: PayoutMethod }
  | { kind: 'crypto'; method: PayoutMethod; currency: string; label: string }
  | { kind: 'giftcard'; method: PayoutMethod; brand: GiftCardBrand }
  | { kind: 'other'; method: PayoutMethod };

export function minCoins(m: PayoutMethod): number {
  return m.min_coins ?? toCoins(m.min_amount);
}
export function maxCoins(m: PayoutMethod): number {
  return m.max_coins ?? toCoins(m.max_amount);
}

/** Withdrawal form for one method/currency/brand. Amounts are entered in coins and sent as USD. */
export function WithdrawForm({ target, balanceUsd, defaultPaypal = '', lockedUntil = null, onDone }: { target: WithdrawTarget; balanceUsd: number; defaultPaypal?: string; lockedUntil?: string | null; onDone: (p: Payout) => void }) {
  const m = target.method;
  const [coinsStr, setCoinsStr] = useState('');
  const [dest, setDest] = useState(target.kind === 'paypal' ? defaultPaypal : '');
  const [denom, setDenom] = useState<number | null>(null);
  const [touched, setTouched] = useState(false);
  const [busy, setBusy] = useState(false);
  const [serverError, setServerError] = useState<string | null>(null);

  const draft: PayoutDraft =
    target.kind === 'giftcard'
      ? { method: m.method, amount: denom != null ? String(denom) : '', destination: target.brand.code, currency: '' }
      : { method: m.method, amount: coinsStr ? String(coinsToUsd(Number(coinsStr))) : '', destination: dest, currency: target.kind === 'crypto' ? target.currency : '' };
  const errors = validatePayout(draft, m, balanceUsd);
  const calc = calcPayout(m, draft.amount);
  const show = (k: string) => (touched && errors[k] ? errors[k] : null);
  const balanceCoins = toCoins(balanceUsd);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setTouched(true);
    setServerError(null);
    if (lockedUntil || Object.keys(errors).length) return;
    setBusy(true);
    try {
      const p = await api<Payout>('/me/payouts', { method: 'POST', body: buildPayoutBody(draft, m) });
      onDone(p);
    } catch (err) {
      setServerError(errorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="sow-form" onSubmit={submit} noValidate>
      {target.kind === 'giftcard' ? (
        <fieldset className="sow-fieldset">
          <legend>Choose a value</legend>
          {target.brand.denominations.length === 0 ? (
            <Notice tone="warning">This gift card is out of stock right now.</Notice>
          ) : (
            <div className="sow-denoms">
              {target.brand.denominations.map((d) => {
                const out = d.available <= 0;
                // the method's min/max apply to gift cards too: a $1 card under a $5 minimum can never be redeemed
                const range = d.value < m.min_amount ? 'below the minimum' : d.value > m.max_amount ? 'above the maximum' : '';
                const off = out || range !== '';
                return (
                  <label key={d.value} className={`sow-denom${denom === d.value ? ' is-checked' : ''}${off ? ' is-disabled' : ''}`}>
                    <input type="radio" name="sow-denom" checked={denom === d.value} disabled={off} onChange={() => setDenom(d.value)} />
                    <span className="sow-denom__coins">
                      <Coin /> {num(toCoins(d.value))}
                    </span>
                    <span className="sow-muted sow-small">
                      {usd(d.value)} · {out ? 'out of stock' : range || `${d.available} in stock`}
                    </span>
                  </label>
                );
              })}
            </div>
          )}
          {show('amount') && <p className="sow-field__error">{show('amount')}</p>}
        </fieldset>
      ) : (
        <>
          <div className="sow-field">
            <label htmlFor="sow-wd-dest">{target.kind === 'paypal' ? 'PayPal email' : target.kind === 'crypto' ? `${target.label} wallet address` : 'Destination'}</label>
            <input
              id="sow-wd-dest"
              type={target.kind === 'paypal' ? 'email' : 'text'}
              autoComplete={target.kind === 'paypal' ? 'email' : 'off'}
              spellCheck={false}
              value={dest}
              onChange={(e) => setDest(e.target.value)}
              aria-invalid={!!show('destination')}
            />
            {show('destination') && <p className="sow-field__error">{show('destination')}</p>}
            {show('currency') && <p className="sow-field__error">{show('currency')}</p>}
          </div>
          <div className="sow-field">
            <label htmlFor="sow-wd-amt">Amount (coins)</label>
            <div className="sow-amount-row">
              <span className="sow-input-icon">
                <Coin />
                <input
                  id="sow-wd-amt"
                  type="number"
                  inputMode="numeric"
                  min={minCoins(m)}
                  max={maxCoins(m)}
                  step={1}
                  value={coinsStr}
                  onChange={(e) => setCoinsStr(e.target.value)}
                  aria-invalid={!!show('amount')}
                  aria-describedby="sow-wd-hint"
                />
              </span>
              <button
                type="button"
                className="sow-btn sow-btn--ghost sow-btn--sm"
                onClick={() => {
                  const byBalance = Math.floor(balanceCoins / (1 + (m.fee_pct || 0) / 100));
                  const v = Math.min(byBalance, maxCoins(m));
                  setCoinsStr(v > 0 ? String(v) : '');
                }}
              >
                Max
              </button>
            </div>
            <small id="sow-wd-hint" className="sow-muted">
              Between {num(minCoins(m))} and {num(maxCoins(m))} coins.
            </small>
            {show('amount') && <p className="sow-field__error">{show('amount')}</p>}
          </div>
        </>
      )}

      {calc.amount > 0 && (
        <dl className="sow-summary">
          <div>
            <dt>You receive</dt>
            <dd>{usd(calc.amount)}</dd>
          </div>
          <div>
            <dt>Fee ({m.fee_pct}%)</dt>
            <dd>
              {num(toCoins(calc.fee))} coins ({usd(calc.fee)})
            </dd>
          </div>
          <div className="sow-summary__total">
            <dt>Total deducted</dt>
            <dd>
              <CoinAmount value={toCoins(calc.total)} strong />
            </dd>
          </div>
        </dl>
      )}
      {lockedUntil && <Notice tone="warning">{payoutLockText(lockedUntil)}</Notice>}
      {serverError && <Notice tone="error">{serverError}</Notice>}
      <button type="submit" className="sow-btn sow-btn--primary sow-btn--block" disabled={busy || !!lockedUntil}>
        {busy ? 'Submitting…' : 'Withdraw'}
      </button>
    </form>
  );
}

function payoutLockText(until: string): string {
  return `New accounts can withdraw after a short waiting period. You can request your first withdrawal from ${formatDate(until)}.`;
}

function targetTitle(t: WithdrawTarget): string {
  if (t.kind === 'crypto') return `Withdraw ${t.label}`;
  if (t.kind === 'giftcard') return `${t.brand.label} gift card`;
  return `Withdraw with ${t.method.label}`;
}

export function WithdrawPage() {
  const { me, refreshMe } = useAuth();
  const toast = useToast();
  const methods = useAsync(() => api<PayoutMethod[]>('/me/payout-methods'), []);
  const [target, setTarget] = useState<WithdrawTarget | null>(null);
  const [search, setSearch] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);
  if (!me) return null;

  const list = methods.data || [];
  const enabled = list.filter((m) => m.is_enabled);
  const lowest = enabled.length ? Math.min(...enabled.map(minCoins)) : 0;
  const giftcard = list.find((m) => m.method === 'giftcard');
  const brands = (giftcard?.brands || []).filter((b) => b.label.toLowerCase().includes(search.trim().toLowerCase()));

  const tiles: { key: string; name: string; image?: string; target: WithdrawTarget; disabled: boolean; min: number }[] = [];
  list.forEach((m) => {
    if (m.method === 'giftcard') return;
    if (m.method === 'crypto') {
      (m.currency_list || []).forEach((c) =>
        tiles.push({ key: `crypto-${c.code}`, name: c.label, image: c.image_url, target: { kind: 'crypto', method: m, currency: c.code, label: c.label }, disabled: !m.is_enabled, min: minCoins(m) }),
      );
      return;
    }
    tiles.push({ key: m.method, name: m.label, image: m.image_url, target: { kind: m.method === 'paypal' ? 'paypal' : 'other', method: m } as WithdrawTarget, disabled: !m.is_enabled, min: minCoins(m) });
  });

  return (
    <div className="sow-page">
      <SectionHead title="Withdraw" subtitle={lowest ? `Choose how you want to get paid. Options start from ${num(lowest)} coins.` : 'Choose how you want to get paid.'} />
      <div className="sow-balpill">
        <Coin /> <strong>{num(toCoins(me.balance))}</strong> = {usd(me.balance)}
      </div>
      {me.payout_available_at && <Notice tone="warning">{payoutLockText(me.payout_available_at)}</Notice>}

      {methods.loading && !methods.data ? (
        <SkeletonCards count={4} />
      ) : methods.error ? (
        <ErrorBox message={methods.error} onRetry={methods.reload} />
      ) : tiles.length === 0 && !giftcard ? (
        <Empty title="No withdrawal methods are available right now" />
      ) : (
        <div className="sow-mgrid">
          {tiles.map((t) => (
            <button key={t.key} type="button" className="sow-mtile" disabled={t.disabled} onClick={() => setTarget(t.target)} aria-label={`${t.name}, minimum ${num(t.min)} coins`}>
              <LogoOrName url={t.image} name={t.name} className="sow-mtile__logo" />
              <span className="sow-mtile__min">
                <Coin size={13} /> {num(t.min)}+
              </span>
            </button>
          ))}
        </div>
      )}

      {giftcard && (
        <section className="sow-band">
          <SectionHead title="Gift cards" subtitle={giftcard.fee_pct > 0 ? `Redeem your ${config.currencyPlural.toLowerCase()} for gift cards from popular brands.` : `Redeem your ${config.currencyPlural.toLowerCase()} for gift cards from popular brands — no fees.`}>
            <label className="sow-search">
              <Icon name="search" size={15} />
              <span className="sow-sr-only">Search gift cards</span>
              <input type="search" placeholder="Search gift cards…" value={search} onChange={(e) => setSearch(e.target.value)} />
            </label>
          </SectionHead>
          {(giftcard.brands || []).length === 0 ? (
            <Empty title="No gift cards in stock right now">New codes are added regularly — please check back soon.</Empty>
          ) : brands.length === 0 ? (
            <Empty title="No gift cards match your search" />
          ) : (
            <div className="sow-ggrid">
              {brands.map((b) => (
                <button key={b.code} type="button" className="sow-gtile" disabled={!giftcard.is_enabled} onClick={() => setTarget({ kind: 'giftcard', method: giftcard, brand: b })} aria-label={`${b.label} gift card`}>
                  <LogoOrName url={b.image_url} name={b.label} className="sow-gtile__logo" />
                </button>
              ))}
            </div>
          )}
        </section>
      )}

      <PayoutsList refreshKey={refreshKey} />

      {target && (
        <Modal title={targetTitle(target)} onClose={() => setTarget(null)} size="md">
          <div className="sow-balpill sow-balpill--sm">
            Balance: <Coin /> <strong>{num(toCoins(me.balance))}</strong>
          </div>
          <WithdrawForm
            target={target}
            balanceUsd={me.balance}
            defaultPaypal={me.payout_method === 'paypal' ? me.payout_address || '' : ''}
            lockedUntil={me.payout_available_at ?? null}
            onDone={(p) => {
              setTarget(null);
              toast(`Withdrawal #${p.id} requested — ${num(toCoins(p.amount_usd + p.fee_usd))} coins deducted.`);
              setRefreshKey((k) => k + 1);
              refreshMe();
              methods.reload();
            }}
          />
        </Modal>
      )}
    </div>
  );
}
