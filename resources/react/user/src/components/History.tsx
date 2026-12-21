import { useState, type ReactNode } from 'react';
import { api } from '../api/client';
import type { Paginated, Payout, Transaction } from '../api/types';
import { formatDate, humanize, num, toCoins, usd } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Coin, Icon, SectionHead, Seg } from './brand';
import { Empty, ErrorBox, Pager, SkeletonRows, StatusChip } from './ui';

const TX_TYPES = [
  { value: '', label: 'All' },
  { value: 'credit', label: 'Earnings' },
  { value: 'bonus', label: 'Bonuses' },
  { value: 'referral', label: 'Referrals' },
  { value: 'adjustment', label: 'Adjustments' },
  { value: 'chargeback', label: 'Chargebacks' },
];

export function CopyButton({ text, label = 'Copy' }: { text: string; label?: string }) {
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
    }
    setCopied(true);
    window.setTimeout(() => setCopied(false), 2000);
  };
  return (
    <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={copy} aria-label={copied ? 'Copied' : label}>
      <Icon name={copied ? 'check' : 'copy'} size={14} /> {copied ? 'Copied' : label}
    </button>
  );
}

function isDebit(t: Transaction): boolean {
  return t.direction === 'out' || t.is_chargeback || t.reward_usd < 0;
}

function TxIcon({ t }: { t: Transaction }) {
  const out = isDebit(t);
  return (
    <span className={`sow-txicon${out ? ' is-out' : ''}`} aria-hidden="true">
      <Icon name={out ? 'out' : 'in'} size={16} />
    </span>
  );
}

function TxCoins({ t }: { t: Transaction }) {
  const out = isDebit(t);
  return (
    <span className={`sow-coins ${out ? 'sow-neg' : 'sow-pos'}`}>
      {out ? '−' : '+'}
      {num(Math.abs(toCoins(t.reward_usd)))} <Coin size={13} />
    </span>
  );
}

/** Compact list for overview cards. */
export function RecentTransactions({ items }: { items: Transaction[] }) {
  return (
    <ul className="sow-list">
      {items.map((t) => (
        <li key={t.id} className="sow-list__item">
          <TxIcon t={t} />
          <span className="sow-list__main">
            <strong>{t.offer_name || humanize(t.type)}</strong>
            <span className="sow-muted sow-small">
              {t.network ? `${humanize(t.network)} · ` : ''}
              {formatDate(t.created_at)}
            </span>
          </span>
          <TxCoins t={t} />
        </li>
      ))}
    </ul>
  );
}

/** Paginated ledger. `fixedType` shows one type only (no filter), e.g. referral commissions. */
export function TransactionsTable({ title = 'Transactions', fixedType, empty }: { title?: string; fixedType?: string; empty?: ReactNode }) {
  const [page, setPage] = useState(1);
  const [filter, setFilter] = useState('');
  const type = fixedType ?? filter;
  const perPage = 15;
  const { data, error, loading, reload } = useAsync(() => api<Paginated<Transaction>>('/me/transactions', { query: { page, per_page: perPage, type } }), [page, type]);

  return (
    <section className="sow-band">
      <SectionHead title={title}>
        {fixedType === undefined && (
          <Seg
            label="Transaction type"
            value={filter}
            options={TX_TYPES}
            onChange={(v) => {
              setFilter(v);
              setPage(1);
            }}
          />
        )}
      </SectionHead>
      <div className="sow-panel sow-panel--flush">
        {loading && !data ? (
          <div className="sow-pad">
            <SkeletonRows />
          </div>
        ) : error ? (
          <div className="sow-pad">
            <ErrorBox message={error} onRetry={reload} />
          </div>
        ) : !data || data.items.length === 0 ? (
          (empty ?? (
            <Empty title="No transactions yet" icon="bars">
              Complete a task or survey and it will show up here.
            </Empty>
          ))
        ) : (
          <>
            <div className="sow-table-wrap">
              <table className="sow-table">
                <thead>
                  <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Type</th>
                    <th scope="col">Status</th>
                    <th scope="col">Amount</th>
                    <th scope="col">Date</th>
                  </tr>
                </thead>
                <tbody>
                  {data.items.map((t) => (
                    <tr key={t.id}>
                      <td data-label="ID" className="sow-muted">
                        #{t.id}
                      </td>
                      <td data-label="Type">
                        <span className="sow-txcell">
                          <TxIcon t={t} />
                          <span>
                            <span className="sow-tx-name">{t.offer_name || humanize(t.type)}</span>
                            <span className="sow-muted sow-small">
                              {humanize(t.type)}
                              {t.network ? ` · ${humanize(t.network)}` : ''}
                            </span>
                          </span>
                        </span>
                      </td>
                      <td data-label="Status">
                        <StatusChip status={t.status} />
                      </td>
                      <td data-label="Amount">
                        <TxCoins t={t} />
                      </td>
                      <td data-label="Date" className="sow-muted">
                        {formatDate(t.created_at)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="sow-tablefoot">
              <span className="sow-muted sow-small">
                Showing {num((data.page - 1) * data.per_page + 1)}–{num((data.page - 1) * data.per_page + data.items.length)} of {num(data.total)}
              </span>
              <Pager page={data.page} perPage={data.per_page} total={data.total} onPage={setPage} />
            </div>
          </>
        )}
      </div>
    </section>
  );
}

export function PayoutsList({ refreshKey = 0, title = 'Your withdrawals', action }: { refreshKey?: number; title?: string; action?: ReactNode }) {
  const { data, error, loading, reload } = useAsync(() => api<Payout[]>('/me/payouts'), [refreshKey]);
  return (
    <section className="sow-band">
      <SectionHead title={title} />
      <div className="sow-panel">
      {loading && !data ? (
        <SkeletonRows count={2} />
      ) : error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !data || data.length === 0 ? (
        <Empty title="No withdrawals yet" icon="card" action={action}>
          Your withdrawal requests and gift card codes will appear here.
        </Empty>
      ) : (
        <ul className="sow-list">
          {data.map((p) => (
            <li key={p.id} className="sow-list__item sow-payout">
              <div className="sow-payout__main">
                <strong className="sow-coins">
                  <Coin /> {num(toCoins(p.amount_usd))} <span className="sow-muted sow-small">({usd(p.amount_usd)})</span>
                </strong>
                <span className="sow-muted sow-small">
                  {humanize(p.method)}
                  {p.method === 'crypto' && p.currency ? ` · ${p.currency}` : ''}
                  {p.method === 'giftcard' ? ` · ${p.destination}` : ''}
                  {p.fee_usd > 0 ? ` · fee ${num(toCoins(p.fee_usd))} coins` : ''} · #{p.id} · {formatDate(p.requested_at)}
                </span>
                {p.rejection_reason && <span className="sow-small sow-neg">Reason: {p.rejection_reason}</span>}
                {p.gift_card_code && (
                  <span className="sow-code-row">
                    <code className="sow-code">{p.gift_card_code}</code>
                    <CopyButton text={p.gift_card_code} label="Copy code" />
                  </span>
                )}
              </div>
              <StatusChip status={p.status} />
            </li>
          ))}
        </ul>
      )}
      </div>
    </section>
  );
}
