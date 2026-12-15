import { useEffect, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage } from '../api';
import { useAsync } from '../hooks';
import type { Overview, PeriodCard } from '../types';
import { int, money } from '../format';
import { StatCard, Counter } from '../components/StatCard';
import { LineChart } from '../components/charts';
import { Alert, Card, ErrorBox, PageHeader } from '../components/ui';
import { JsonToggle } from '../components/JsonView';
import { PerformanceChart } from '../components/PerformanceChart';

const PERIODS = ['today', 'yesterday', '7d', '30d'] as const;
const fmtInt = (v: number) => int(v);
const fmtMoney = (v: number) => money(v);

const MONEY_METRICS: { key: string; label: string }[] = [
  { key: 'payout_usd', label: 'Network revenue (payout_usd)' },
  { key: 'reward_usd', label: 'User earnings (reward_usd)' },
  { key: 'payout_paid_usd', label: 'Payouts paid (payout_paid_usd)' },
];

/** One row of period cards for a metric. */
function CardRow({ metric, title, money: isMoney, extra }: { metric: string; title: string; money?: boolean; extra?: ReactNode }) {
  const [cards, setCards] = useState<Record<string, PeriodCard | null>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => {
    let alive = true;
    setCards({});
    setErrors({});
    PERIODS.forEach((p) => {
      const req = metric === 'signups' ? api.get<PeriodCard>('/admin/stats/signups', { period: p }) : api.get<PeriodCard>('/admin/stats/card', { metric, period: p });
      req
        .then((c) => alive && setCards((m) => ({ ...m, [p]: c })))
        .catch((e) => alive && setErrors((m) => ({ ...m, [p]: errorMessage(e) })));
    });
    return () => {
      alive = false;
    };
  }, [metric]);
  return (
    <section className="sow-section">
      <div className="sow-section__head">
        <h2>{title}</h2>
        {extra}
      </div>
      <div className="sow-grid sow-grid--4">
        {PERIODS.map((p) => (
          <StatCard key={p} card={cards[p] || null} error={errors[p]} format={isMoney ? fmtMoney : fmtInt} label={undefined} />
        ))}
      </div>
    </section>
  );
}

export function Dashboard() {
  const overview = useAsync(() => api.get<Overview>('/admin/stats/overview'), []);
  const [moneyMetric, setMoneyMetric] = useState('payout_usd');
  const [reloadKey, setReloadKey] = useState(0);
  const o = overview.data;

  return (
    <div className="sow-page">
      <PageHeader title="Dashboard" subtitle="All figures come from the event-driven daily stats tables (site timezone)." actions={<button className="sow-btn" onClick={() => { overview.reload(); setReloadKey((k) => k + 1); }}>Refresh</button>} />
      <ErrorBox error={overview.error} onRetry={overview.reload} />
      {o?.reconciliation_note && (
        <Alert tone="info">
          <strong>Stats reconciled</strong> at {o.reconciliation_note.at}: the nightly check corrected drift in the counters. <JsonToggle value={o.reconciliation_note.detail} label="Details" />
        </Alert>
      )}

      <PerformanceChart reloadKey={reloadKey} />

      <div className="sow-grid sow-grid--6">
        <Counter label="Users" value={o ? int(o.users.total) : '…'} hint={o ? `${int(o.users.active)} active · ${int(o.users.banned)} banned` : undefined} to="#/users" />
        <Counter label="Pending payouts" value={o ? int(o.payouts_pending.count) : '…'} hint={o ? money(o.payouts_pending.total_usd) + ' total' : undefined} tone={o && o.payouts_pending.count > 0 ? 'warn' : undefined} to="#/payouts" />
        <Counter label="Held transactions" value={o ? int(o.held_transactions) : '…'} hint="awaiting review" tone={o && o.held_transactions > 0 ? 'warn' : undefined} to="#/transactions" />
        <Counter label="Open tickets" value={o ? int(o.open_tickets) : '…'} hint="open + in review" tone={o && o.open_tickets > 0 ? 'warn' : undefined} to="#/tickets" />
        <Counter label="Fraud alerts today" value={o ? int(o.fraud_alerts_today) : '…'} hint="warning + critical" tone={o && o.fraud_alerts_today > 0 ? 'bad' : undefined} to="#/fraud" />
        <Counter label="Conversions today" value={o ? int(o.conversions_today.count) : '…'} hint={o ? `${money(o.revenue_today.count)} revenue · ${money(o.earnings_today.count)} earned` : undefined} />
      </div>

      <CardRow metric="signups" title="Signups" />
      <CardRow metric="conversions" title="Conversions" />
      <CardRow
        metric={moneyMetric}
        title="Payout volume"
        money
        extra={
          <select value={moneyMetric} onChange={(e) => setMoneyMetric(e.target.value)} aria-label="Money metric">
            {MONEY_METRICS.map((m) => (
              <option key={m.key} value={m.key}>
                {m.label}
              </option>
            ))}
          </select>
        }
      />

      <section className="sow-section">
        <div className="sow-section__head">
          <h2>Last 30 days</h2>
        </div>
        {o ? (
          <div className="sow-grid sow-grid--2">
            <Card>
              <LineChart title="Signups" points={o.series_30d.signups} format={fmtInt} />
            </Card>
            <Card>
              <LineChart title="Conversions" points={o.series_30d.conversions} format={fmtInt} />
            </Card>
            <Card>
              <LineChart title="Network revenue (payout_usd)" points={o.series_30d.payout_usd} format={fmtMoney} />
            </Card>
            <Card>
              <LineChart title="User earnings (reward_usd)" points={o.series_30d.reward_usd} format={fmtMoney} />
            </Card>
          </div>
        ) : (
          !overview.error && <div className="sow-muted">Loading charts…</div>
        )}
      </section>

      <section className="sow-section">
        <div className="sow-section__head">
          <h2>Quick links</h2>
        </div>
        <div className="sow-quicklinks">
          <Link to="/payouts">Review payout queue</Link>
          <Link to="/tickets">Answer support tickets</Link>
          <Link to="/transactions?status=held">Held transactions</Link>
          <Link to="/networks">Configure networks</Link>
          <Link to="/fraud">Fraud rules &amp; events</Link>
          <Link to="/users">Find a user</Link>
          <Link to="/settings">Settings</Link>
        </div>
      </section>
    </div>
  );
}
