import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { CampaignRow, Paginated } from '../types';
import { int, money, pct } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, ErrorBox, IndicatorChip, PageHeader } from '../components/ui';

export function WindowSwitcher({ value, onChange }: { value: number; onChange: (n: number) => void }) {
  return (
    <div className="sow-segmented" title="Classification window for the High / Medium / Low indicator">
      <span className="sow-segmented__label">H/M/L window</span>
      {[7, 14, 30, 60].map((w) => (
        <button key={w} type="button" className={value === w ? 'is-active' : ''} onClick={() => onChange(w)}>
          {w}d
        </button>
      ))}
    </div>
  );
}

export function CampaignsPage() {
  const nav = useNavigate();
  const [range, setRange] = useState(30);
  const [win, setWin] = useState(30);
  const [sort, setSort] = useState('payout_usd');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const q = useDebounced(search);
  const list = useAsync(() => api.get<Paginated<CampaignRow>>('/admin/campaigns', { range, window: win, sort, search: q, page, per_page: perPage }), [range, win, sort, q, page, perPage]);

  const columns: Column<CampaignRow>[] = [
    {
      key: 'name',
      header: 'Campaign',
      className: 'sow-wrap',
      render: (c) => (
        <div>
          <Link to={`/campaigns/${c.network}/${c.campaign_id}`} className="sow-strong">
            {c.campaign_name || `Campaign #${c.campaign_id}`}
          </Link>
          <div className="sow-row sow-row--tight sow-small">
            <Badge tone="blue">{c.network}</Badge>
            <Badge tone={c.campaign_type === 'survey' ? 'purple' : 'grey'}>{c.campaign_type}</Badge>
            <span className="sow-muted">#{c.campaign_id}</span>
          </div>
        </div>
      ),
    },
    { key: 'clicks', header: 'Clicks', sortKey: 'clicks', align: 'right', render: (c) => int(c.clicks) },
    {
      key: 'conv',
      header: 'Conv. / CB',
      sortKey: 'conversions',
      align: 'right',
      render: (c) => (
        <span>
          {int(c.conversions)} <span className={c.chargebacks ? 'sow-text-bad' : 'sow-muted'}>/ {int(c.chargebacks)}</span>
        </span>
      ),
    },
    { key: 'reward', header: 'Earnings (cost)', sortKey: 'reward_usd', align: 'right', render: (c) => money(c.reward_usd) },
    { key: 'payout', header: 'Payouts (revenue)', sortKey: 'payout_usd', align: 'right', render: (c) => money(c.payout_usd) },
    {
      key: 'margin',
      header: 'Margin',
      sortKey: 'margin',
      align: 'right',
      render: (c) => (
        <span className={c.margin_usd < 0 ? 'sow-text-bad' : ''}>
          {money(c.margin_usd)} <span className="sow-muted">{c.margin_pct === null ? '' : `(${pct(c.margin_pct)})`}</span>
        </span>
      ),
    },
    {
      key: 'ind',
      header: 'Today C / E / P',
      render: (c) => (
        <span className="sow-row sow-row--tight">
          <IndicatorChip value={c.indicators.clicks} metric="clicks" />
          <IndicatorChip value={c.indicators.reward_usd} metric="reward_usd" />
          <IndicatorChip value={c.indicators.payout_usd} metric="payout_usd" />
        </span>
      ),
    },
  ];

  return (
    <div className="sow-page">
      <PageHeader title="Campaigns" subtitle="Per-offer / per-survey performance from the campaign daily stats table." actions={<WindowSwitcher value={win} onChange={(w) => (setWin(w), setPage(1))} />} />
      <div className="sow-toolbar">
        <input type="search" className="sow-search" placeholder="Search name or campaign id…" value={search} onChange={(e) => (setSearch(e.target.value), setPage(1))} />
        <label className="sow-inline-label">
          Range
          <select value={range} onChange={(e) => (setRange(Number(e.target.value)), setPage(1))}>
            {[7, 14, 30, 60, 90].map((r) => (
              <option key={r} value={r}>
                Last {r} days
              </option>
            ))}
          </select>
        </label>
        <label className="sow-inline-label">
          Sort
          <select value={sort} onChange={(e) => (setSort(e.target.value), setPage(1))}>
            <option value="payout_usd">Payouts</option>
            <option value="reward_usd">Earnings</option>
            <option value="margin">Margin</option>
            <option value="clicks">Clicks</option>
            <option value="conversions">Conversions</option>
            <option value="chargebacks">Chargebacks</option>
          </select>
        </label>
        <span className="sow-legend">
          <IndicatorChip value="high" metric="clicks" /> high <IndicatorChip value="medium" metric="clicks" /> medium <IndicatorChip value="low" metric="clicks" /> low · earnings high = <IndicatorChip value="high" metric="reward_usd" /> (cost)
        </span>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable
        columns={columns}
        rows={list.data?.items || []}
        rowKey={(c) => `${c.network}:${c.campaign_id}`}
        loading={list.loading}
        sort={{ sort, dir: 'desc' }}
        onSort={(k) => (setSort(k), setPage(1))}
        onRowClick={(c) => nav(`/campaigns/${c.network}/${c.campaign_id}`)}
        empty="No campaign activity in this range."
      />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}
    </div>
  );
}
