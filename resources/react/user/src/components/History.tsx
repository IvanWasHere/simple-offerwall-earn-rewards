import { useState } from 'react';
import { api } from '../api/client';
import type { Paginated, Payout, Transaction } from '../api/types';
import { formatDate, humanize, num, toCoins, usd } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Coin, Icon } from './brand';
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

export function TransactionsTable() {
  const [page, setPage] = useState(1);
  const [type, setType] = useState('');
  const perPage = 15;
  const { data, error, loading, reload } = useAsync(() => api<Paginated<Transaction>>('/me/transactions', { query: { page, per_page: perPage, type } }), [page, type]);

  return (
    <div className="sow-panel">
      <div className="sow-panel__head">
        <h2 className="sow-panel__title">Earnings history</h2>
        <label className="sow-select">
          <span className="sow-sr-only">Type</span>
          <select
            value={type}
            onChange={(e) => {
              setType(e.target.value);
              setPage(1);
            }}
          >
            {TX_TYPES.map((t) => (
              <option key={t.value} value={t.value}>
                {t.label}
              </option>
            ))}
          </select>
        </label>
      </div>
      {loading && !data ? (
        <SkeletonRows />
      ) : error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !data || data.items.length === 0 ? (
        <Empty title="No earnings yet">Complete a survey or offer and it will show up here.</Empty>
      ) : (
        <>
          <div className="sow-table-wrap">
            <table className="sow-table">
              <thead>
                <tr>
                  <th scope="col">Date</th>
                  <th scope="col">Activity</th>
                  <th scope="col" className="sow-num">
                    Coins
                  </th>
                  <th scope="col">Status</th>
                </tr>
              </thead>
              <tbody>
                {data.items.map((t) => {
                  const negative = t.direction === 'out' || t.is_chargeback || t.reward_usd < 0;
                  return (
                    <tr key={t.id}>
                      <td data-label="Date">{formatDate(t.created_at)}</td>
                      <td data-label="Activity">
                        <span className="sow-tx-name">{t.offer_name || humanize(t.type)}</span>
                        <span className="sow-muted sow-small">
                          {humanize(t.type)}
                          {t.network ? ` · ${humanize(t.network)}` : ''}
                        </span>
                      </td>
                      <td data-label="Coins" className={`sow-num ${negative ? 'sow-neg' : 'sow-pos'}`}>
                        {negative ? '−' : '+'}
                        {num(Math.abs(toCoins(t.reward_usd)))} <Coin size={13} />
                      </td>
                      <td data-label="Status">
                        <StatusChip status={t.status} />
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          <Pager page={data.page} perPage={data.per_page} total={data.total} onPage={setPage} />
        </>
      )}
    </div>
  );
}

export function PayoutsList({ refreshKey = 0, title = 'Your withdrawals' }: { refreshKey?: number; title?: string }) {
  const { data, error, loading, reload } = useAsync(() => api<Payout[]>('/me/payouts'), [refreshKey]);
  return (
    <div className="sow-panel">
      <div className="sow-panel__head">
        <h2 className="sow-panel__title">{title}</h2>
      </div>
      {loading && !data ? (
        <SkeletonRows count={2} />
      ) : error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !data || data.length === 0 ? (
        <Empty title="No withdrawals yet">Your withdrawal requests and gift card codes will appear here.</Empty>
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
  );
}
