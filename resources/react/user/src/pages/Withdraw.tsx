import { useState, type FormEvent, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { GiftCardBrand, Payout, PayoutMethod } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Chevron, Coin, CoinAmount, Icon, IconBox, PageHead, Solid } from '../components/brand';
import { PromoCodeForm } from '../components/claims';
import { PayoutsList } from '../components/History';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { Empty, ErrorBox, Notice, SkeletonCards } from '../components/ui';
import { config } from '../config';
import { coinsToUsd, formatDate, isSafeUrl, num, toCoins, usd } from '../lib/format';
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

interface MethodRow {
  key: string;
  name: string;
  note: string;
  tag?: string;
  image?: string;
  disabled: boolean;
  target: WithdrawTarget;
}

function MethodsTitle({ title, count }: { title: string; count: number }) {
  return (
    <h2 className="sow-shead__title">
      {title} <span className="sow-count">{count}</span>
    </h2>
  );
}

function Methods({ title, rows, onPick, children }: { title: string; rows: MethodRow[]; onPick: (t: WithdrawTarget) => void; children?: ReactNode }) {
  return (
    <section className="sow-band">
      <div className="sow-shead">
        <MethodsTitle title={title} count={rows.length} />
        {children}
      </div>
      {rows.length === 0 && <p className="sow-muted">Nothing matches your search.</p>}
      <div className="sow-rowgrid">
        {rows.map((r) => (
          <button key={r.key} type="button" className="sow-rowcard" disabled={r.disabled} onClick={() => onPick(r.target)}>
            <span className="sow-rowcard__logo">{isSafeUrl(r.image) ? <img src={r.image} alt="" loading="lazy" referrerPolicy="no-referrer" /> : r.name.charAt(0).toUpperCase()}</span>
            <span className="sow-rowcard__text">
              <strong>{r.name}</strong>
              <span className="sow-muted sow-small">{r.disabled ? 'Not available' : r.note}</span>
            </span>
            {r.tag && <span className="sow-pill">{r.tag}</span>}
            <Chevron dir="right" />
          </button>
        ))}
      </div>
    </section>
  );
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
  const giftcard = list.find((m) => m.method === 'giftcard');
  const brands = (giftcard?.brands || []).filter((b) => b.label.toLowerCase().includes(search.trim().toLowerCase()));

  const lock = me.payout_available_at ?? null;
  const sections: { title: string; rows: MethodRow[] }[] = [
    { title: 'Cash', rows: [] },
    { title: 'Crypto', rows: [] },
  ];
  list.forEach((m) => {
    if (m.method === 'giftcard') return;
    const base = { disabled: !m.is_enabled, note: `From ${num(minCoins(m))} ${config.currencyPlural.toLowerCase()}` };
    if (m.method === 'crypto') {
      (m.currency_list || []).forEach((c) => sections[1].rows.push({ ...base, key: c.code, name: c.label, tag: c.code.toUpperCase(), image: c.image_url, target: { kind: 'crypto', method: m, currency: c.code, label: c.label } }));
    } else {
      sections[0].rows.push({ ...base, key: m.method, name: m.label, image: m.image_url, target: { kind: m.method === 'paypal' ? 'paypal' : 'other', method: m } });
    }
  });
  const hasAny = !!giftcard || sections.some((s) => s.rows.length > 0);

  return (
    <div className="sow-page">
      <PageHead title="Wallet" subtitle="Choose your favorite withdrawal method and get paid" />
      <div className="sow-wallet">
        <div className="sow-wallet__side">
          <section className="sow-blue sow-wcard" aria-label="Main wallet">
            <p className="sow-wcard__label">
              <Solid name="wallet" /> Main Wallet
            </p>
            <p className="sow-wcard__value">
              <Coin size={30} /> {num(toCoins(me.balance))}
            </p>
            <p>Available to withdraw · {usd(me.balance)}</p>
            <p className="sow-wcard__row">
              <span>
                <Solid name="hourglass" size={15} /> Pending
              </span>
              <strong>{num(toCoins(me.pending_balance))}</strong>
            </p>
            <p className="sow-wcard__row">
              <span>
                <Solid name="card" size={15} /> Paid out
              </span>
              <strong>{num(toCoins(me.lifetime_paid_out))}</strong>
            </p>
          </section>
          <section className="sow-panel" aria-labelledby="sow-promo">
            <div className="sow-iconhead">
              <IconBox name="ticket" />
              <div>
                <h2 id="sow-promo">Do you have a promo code?</h2>
                <p className="sow-muted">Redeem it and the reward lands in your wallet.</p>
              </div>
            </div>
            <PromoCodeForm />
          </section>
          <Link to="/faq" className="sow-rowcard">
            <IconBox name="headset" tone="neutral" size={40} />
            <span className="sow-rowcard__text">
              <strong>Payout question?</strong>
              <span className="sow-muted sow-small">Find answers in the help center</span>
            </span>
            <Chevron dir="right" />
          </Link>
        </div>

        <div className="sow-wallet__main">
          {lock && <Notice tone="warning">{payoutLockText(lock)}</Notice>}
          {methods.error ? (
            <ErrorBox message={methods.error} onRetry={methods.reload} />
          ) : !methods.data ? (
            <SkeletonCards count={6} />
          ) : !hasAny ? (
            <div className="sow-panel">
              <Empty title="No withdrawal methods are available right now" icon="card" />
            </div>
          ) : (
            sections.map((s) => s.rows.length > 0 && <Methods key={s.title} title={s.title} rows={s.rows} onPick={setTarget} />)
          )}
          {giftcard &&
            ((giftcard.brands || []).length === 0 ? (
              <section className="sow-band">
                <MethodsTitle title="Gift Cards" count={0} />
                <div className="sow-panel">
                  <Empty title="No gift cards in stock right now" icon="gift">
                    New codes are added regularly. Please check back soon.
                  </Empty>
                </div>
              </section>
            ) : (
              <Methods
                title="Gift Cards"
                rows={brands.map((b) => ({ key: b.code, name: b.label, image: b.image_url, disabled: !giftcard.is_enabled, note: 'Gift card', target: { kind: 'giftcard', method: giftcard, brand: b } }))}
                onPick={setTarget}
              >
                {(giftcard.brands || []).length > 8 && (
                  <label className="sow-search">
                    <Icon name="search" size={15} />
                    <span className="sow-sr-only">Search gift cards</span>
                    <input type="search" placeholder="Search gift cards…" value={search} onChange={(e) => setSearch(e.target.value)} />
                  </label>
                )}
              </Methods>
            ))}
        </div>
      </div>

      <PayoutsList refreshKey={refreshKey} />

      {target && (
        <Modal title={targetTitle(target)} onClose={() => setTarget(null)} size="md">
          <p className="sow-modal__balance">
            Balance <CoinAmount value={toCoins(me.balance)} strong />
          </p>
          <WithdrawForm
            target={target}
            balanceUsd={me.balance}
            defaultPaypal={me.payout_method === 'paypal' ? me.payout_address || '' : ''}
            lockedUntil={lock}
            onDone={(p) => {
              setTarget(null);
              toast(`Withdrawal #${p.id} requested: ${num(toCoins(p.amount_usd + p.fee_usd))} coins deducted.`);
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
