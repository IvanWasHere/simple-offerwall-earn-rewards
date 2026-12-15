import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { CampaignDetail } from '../types';
import { int, money, money4 } from '../format';
import { Badge, Card, ErrorBox, IndicatorChip, PageHeader, Spinner } from '../components/ui';
import { Sparkline } from '../components/charts';
import { WindowSwitcher } from './Campaigns';

const METRICS: { key: 'clicks' | 'reward_usd' | 'payout_usd'; label: string; fmt: (v: number) => string }[] = [
  { key: 'clicks', label: 'Clicks', fmt: (v) => int(v) },
  { key: 'reward_usd', label: 'Earnings (reward_usd)', fmt: (v) => money(v) },
  { key: 'payout_usd', label: 'Payouts (payout_usd)', fmt: (v) => money(v) },
];

export function CampaignDetailPage() {
  const { network = '', id = '' } = useParams();
  const [days, setDays] = useState(30);
  const [win, setWin] = useState(30);
  const [metric, setMetric] = useState<'clicks' | 'reward_usd' | 'payout_usd'>('clicks');
  const res = useAsync(() => api.get<CampaignDetail>(`/admin/campaigns/${encodeURIComponent(network)}/${encodeURIComponent(id)}/stats`, { days, metric, window: win }), [network, id, days, metric, win]);
  const d = res.data;
  const labels = d?.rows.map((r) => r.day) || [];
  const rowsDesc = d ? [...d.rows].reverse() : [];
  const totals = d
    ? d.rows.reduce(
        (a, r) => ({ clicks: a.clicks + r.clicks, conversions: a.conversions + r.conversions, chargebacks: a.chargebacks + r.chargebacks, reward_usd: a.reward_usd + r.reward_usd, payout_usd: a.payout_usd + r.payout_usd }),
        { clicks: 0, conversions: 0, chargebacks: 0, reward_usd: 0, payout_usd: 0 },
      )
    : null;

  return (
    <div className="sow-page">
      <PageHeader
        back={<Link to="/campaigns">← Campaigns</Link>}
        title={d?.campaign_name || `Campaign #${id}`}
        subtitle={
          <span className="sow-row sow-row--tight">
            <Badge tone="blue">{network}</Badge>
            <span className="sow-muted">#{id}</span>
          </span>
        }
        actions={
          <>
            <label className="sow-inline-label">
              Days
              <select value={days} onChange={(e) => setDays(Number(e.target.value))}>
                {[7, 14, 30, 60, 90].map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </select>
            </label>
            <WindowSwitcher value={win} onChange={setWin} />
          </>
        }
      />
      <ErrorBox error={res.error} onRetry={res.reload} />
      {res.loading && !d && <Spinner />}
      {d && totals && (
        <>
          <div className="sow-grid sow-grid--3">
            {METRICS.map((m) => {
              const series = d.sparklines[m.key] || [];
              return (
                <Card key={m.key} className={`sow-sparkcard${metric === m.key ? ' is-selected' : ''}`}>
                  <button type="button" className="sow-sparkcard__btn" onClick={() => setMetric(m.key)} title="Use this metric for the per-day indicator">
                    <span className="sow-stat__label">{m.label}</span>
                    <span className="sow-sparkcard__row">
                      <strong className="sow-sparkcard__value">{m.fmt(totals[m.key])}</strong>
                      <Sparkline values={series} labels={labels} format={m.fmt} title={`${m.label}, last ${days} days`} />
                    </span>
                    <span className="sow-muted sow-small">today {m.fmt(series[series.length - 1] ?? 0)}</span>
                  </button>
                </Card>
              );
            })}
          </div>
          <Card
            title={`Daily breakdown (${d.rows.length} days)`}
            actions={
              <label className="sow-inline-label">
                Indicator metric
                <select value={metric} onChange={(e) => setMetric(e.target.value as typeof metric)}>
                  {METRICS.map((m) => (
                    <option key={m.key} value={m.key}>
                      {m.label}
                    </option>
                  ))}
                </select>
              </label>
            }
          >
            <div className="sow-table-wrap">
              <table className="sow-table sow-table--compact">
                <thead>
                  <tr>
                    <th>Day</th>
                    <th className="is-right">Clicks</th>
                    <th className="is-right">Conversions</th>
                    <th className="is-right">Chargebacks</th>
                    <th className="is-right">Earnings</th>
                    <th className="is-right">Payouts</th>
                    <th className="is-right">Margin</th>
                    <th>Indicator ({d.metric})</th>
                  </tr>
                </thead>
                <tbody>
                  {rowsDesc.map((r) => (
                    <tr key={r.day}>
                      <td>{r.day}</td>
                      <td className="is-right">{int(r.clicks)}</td>
                      <td className="is-right">{int(r.conversions)}</td>
                      <td className="is-right">{r.chargebacks ? <span className="sow-text-bad">{int(r.chargebacks)}</span> : '0'}</td>
                      <td className="is-right">{money4(r.reward_usd)}</td>
                      <td className="is-right">{money4(r.payout_usd)}</td>
                      <td className="is-right">{money4(r.payout_usd - r.reward_usd)}</td>
                      <td>
                        <IndicatorChip value={r.indicator} metric={d.metric} title={r.p33 !== null ? `p33 ${r.p33} · p66 ${r.p66}` : 'Not enough history (min. 10 non-zero-signal days)'} />
                        {r.p33 !== null && (
                          <span className="sow-muted sow-small">
                            {' '}
                            p33 {r.p33} · p66 {r.p66}
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
                <tfoot>
                  <tr>
                    <th>Total</th>
                    <th className="is-right">{int(totals.clicks)}</th>
                    <th className="is-right">{int(totals.conversions)}</th>
                    <th className="is-right">{int(totals.chargebacks)}</th>
                    <th className="is-right">{money(totals.reward_usd)}</th>
                    <th className="is-right">{money(totals.payout_usd)}</th>
                    <th className="is-right">{money(totals.payout_usd - totals.reward_usd)}</th>
                    <th />
                  </tr>
                </tfoot>
              </table>
            </div>
          </Card>
        </>
      )}
    </div>
  );
}
