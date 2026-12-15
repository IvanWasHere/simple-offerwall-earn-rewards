import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { NetworkDetail, NetworkSummary, NetworksIndex } from '../types';
import { dt, int, money, pct } from '../format';
import { DataTable, type Column } from '../components/Table';
import { Badge, Card, CopyButton, ErrorBox, PageHeader, StatusBadge, Toggle } from '../components/ui';
import { BarChart } from '../components/charts';
import { Counter } from '../components/StatCard';
import { useToast } from '../components/Toast';
import { NetworkDrawer } from './network/NetworkDrawer';
import { AddNetworkDialog } from './network/AddNetworkDialog';

export const MODE_TONES: Record<string, 'blue' | 'purple' | 'amber' | 'green' | 'grey'> = { survey_api: 'purple', offerwall_api: 'blue', static_api: 'green', iframe: 'amber', redirect: 'grey' };

export function NetworksPage() {
  const { code } = useParams();
  const nav = useNavigate();
  const toast = useToast();
  const [days, setDays] = useState(30);
  const [barMetric, setBarMetric] = useState<'payout_usd' | 'reward_usd' | 'conversions' | 'chargebacks'>('payout_usd');
  const [showArchived, setShowArchived] = useState(false);
  const idx = useAsync(() => api.get<NetworksIndex>('/admin/networks', { days, archived: showArchived ? 1 : undefined }), [days, showArchived]);
  const [pending, setPending] = useState<Set<string>>(new Set());
  const [adding, setAdding] = useState(false);

  const patch = (s: Partial<NetworkSummary> & { code: string }) =>
    idx.setData((d) => (d ? { ...d, networks: d.networks.map((n) => (n.code === s.code ? { ...n, ...s } : n)) } : d));

  const toggleEnabled = async (n: NetworkSummary, v: boolean) => {
    setPending((p) => new Set(p).add(n.code));
    try {
      const r = await api.put<NetworkDetail>(`/admin/networks/${n.code}`, { is_enabled: v });
      patch(r);
      toast.success(`${n.display_name} ${r.is_enabled ? 'enabled' : 'disabled'}.`);
    } catch (e) {
      toast.error(e);
      idx.reload();
    } finally {
      setPending((p) => {
        const s = new Set(p);
        s.delete(n.code);
        return s;
      });
    }
  };
  const clearError = async (n: NetworkSummary) => {
    try {
      await api.post(`/admin/networks/${n.code}/clear-error`);
      patch({ code: n.code, last_error: null, last_error_at: null });
    } catch (e) {
      toast.error(e);
    }
  };

  // Keep list in sync when the drawer saves.
  const [drawerTick, setDrawerTick] = useState(0);
  useEffect(() => {
    if (drawerTick) idx.reload();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [drawerTick]);

  const t = idx.data?.stats.totals;
  const names: Record<string, string> = {};
  idx.data?.networks.forEach((n) => (names[n.code] = n.display_name));
  const bars = (idx.data?.stats.by_network || []).map((r) => ({ label: names[r.network] || r.network, value: r[barMetric] }));
  const isMoney = barMetric === 'payout_usd' || barMetric === 'reward_usd';

  // 5 compact columns that fit the page width (no horizontal scroll); long values wrap or ellipsize
  const columns: Column<NetworkSummary>[] = [
    {
      key: 'name',
      header: 'Network',
      className: 'sow-nw-col-name',
      render: (n) => (
        <div className="sow-nw-cell">
          <div className="sow-row sow-row--tight sow-row--wrap">
            <span className="sow-strong">{n.display_name}</span>
            <Badge tone={MODE_TONES[n.integration_mode] || 'grey'}>{n.integration_mode}</Badge>
            {n.archived_at && <Badge tone="grey">archived</Badge>}
          </div>
          <div className="sow-row sow-row--tight sow-row--wrap sow-small">
            <code>{n.code}</code>
            {n.adapter_name && <span className="sow-muted">· {n.adapter_name}</span>}
          </div>
          <div className="sow-row sow-row--tight sow-small">
            <span className="sow-muted">hash</span>
            <code>{n.provider_hash}</code>
            <CopyButton text={n.provider_hash} />
          </div>
        </div>
      ),
    },
    {
      key: 'state',
      header: 'Status',
      className: 'sow-nw-col-state',
      render: (n) => (
        <div className="sow-nw-cell" onClick={(e) => e.stopPropagation()}>
          <div className="sow-row sow-row--tight">
            <Toggle checked={n.is_enabled} disabled={pending.has(n.code) || !!n.archived_at} onChange={(v) => toggleEnabled(n, v)} />
            <StatusBadge status={n.status} />
          </div>
          <div className="sow-small sow-muted">
            Share {n.reward_share_pct === null ? `${pct(n.effective_reward_share_pct, 0)} (default)` : pct(n.reward_share_pct, 0)}
          </div>
        </div>
      ),
    },
    {
      key: 'postback',
      header: 'Postback',
      className: 'sow-nw-col-postback',
      render: (n) => (
        <div className="sow-nw-cell" onClick={(e) => e.stopPropagation()}>
          <div className="sow-row sow-row--tight sow-nw-url">
            <code className="sow-small sow-ellipsis" title={n.postback_url}>
              {n.postback_url}
            </code>
            <CopyButton text={n.postback_url} />
          </div>
          <div className="sow-small">
            {n.last_postback_at ? (
              <>
                <span className="sow-muted">last </span>
                {dt(n.last_postback_at)} <StatusBadge status={n.last_postback_status} />
              </>
            ) : (
              <span className="sow-muted">no postback yet</span>
            )}
          </div>
        </div>
      ),
    },
    {
      key: 'err',
      header: 'Last error',
      className: 'sow-nw-col-err',
      render: (n) =>
        n.last_error ? (
          <div className="sow-nw-cell sow-small" onClick={(e) => e.stopPropagation()}>
            <span className="sow-text-bad sow-break">{n.last_error}</span>
            <div className="sow-row sow-row--tight">
              <span className="sow-muted">{dt(n.last_error_at)}</span>
              <button className="sow-btn sow-btn--xs" onClick={() => clearError(n)}>
                Clear
              </button>
            </div>
          </div>
        ) : (
          <span className="sow-muted">—</span>
        ),
    },
    {
      key: 'act',
      header: '',
      className: 'sow-nw-col-act',
      align: 'right',
      render: (n) => (
        <button className="sow-btn sow-btn--xs" onClick={() => nav(`/networks/${n.code}`)}>
          Configure
        </button>
      ),
    },
  ];

  return (
    <div className="sow-page">
      <PageHeader
        title="Networks"
        subtitle="Offerwall and survey providers. Click a row to edit credentials, postback mapping and run a test postback."
        actions={
          <div className="sow-row sow-row--wrap">
          <button className="sow-btn sow-btn--primary" onClick={() => setAdding(true)}>
            + Add network
          </button>
          <label className="sow-inline-label">
            Stats range
            <select value={days} onChange={(e) => setDays(Number(e.target.value))}>
              {[1, 7, 14, 30, 60, 90].map((d) => (
                <option key={d} value={d}>
                  {d === 1 ? 'Today' : `Last ${d} days`}
                </option>
              ))}
            </select>
          </label>
          </div>
        }
      />
      <ErrorBox error={idx.error} onRetry={idx.reload} />
      <div className="sow-grid sow-grid--networks">
        <div className="sow-grid sow-grid--2 sow-grid--tight">
          <Counter label="Conversions" value={t ? int(t.conversions) : '…'} />
          <Counter label="Chargebacks" value={t ? `${int(t.chargebacks)}` : '…'} hint={t ? `${pct(t.chargeback_rate)} rate` : undefined} tone={t && t.chargeback_rate > 10 ? 'bad' : undefined} />
          <Counter label="Payout received" value={t ? money(t.payout_usd) : '…'} hint="payout_usd" />
          <Counter label="Rewards credited" value={t ? money(t.reward_usd) : '…'} hint={t ? `margin ${money(t.payout_usd - t.reward_usd)}` : 'reward_usd'} />
        </div>
        <Card
          title="By network"
          actions={
            <select value={barMetric} onChange={(e) => setBarMetric(e.target.value as typeof barMetric)} aria-label="Metric">
              <option value="payout_usd">Payout received</option>
              <option value="reward_usd">Rewards credited</option>
              <option value="conversions">Conversions</option>
              <option value="chargebacks">Chargebacks</option>
            </select>
          }
        >
          <BarChart data={bars} format={(v) => (isMoney ? money(v) : int(v))} title="By network" />
        </Card>
      </div>
      <div className="sow-section__head">
        <h2>{showArchived ? 'All networks incl. archived' : 'Networks'} {idx.data ? <span className="sow-muted">({idx.data.networks.length})</span> : null}</h2>
        <div className="sow-row sow-row--wrap">
        {(idx.data?.archived_count ?? 0) > 0 || showArchived ? (
          <Toggle checked={showArchived} onChange={setShowArchived} label={`Show archived (${idx.data?.archived_count ?? 0})`} />
        ) : null}
        <button className="sow-btn sow-btn--primary" onClick={() => setAdding(true)}>
          + Add network
        </button>
        </div>
      </div>
      <div className="sow-nw-table">
      <DataTable columns={columns} rows={idx.data?.networks || []} rowKey={(n) => n.code} rowClass={(n) => (n.archived_at ? 'is-archived' : '')} loading={idx.loading} onRowClick={(n) => nav(`/networks/${n.code}`)} empty="No networks yet — click “Add network” to create one." />
      </div>
      <AddNetworkDialog
        open={adding}
        onClose={() => setAdding(false)}
        onCreated={(n) => {
          setAdding(false);
          idx.reload();
          nav(`/networks/${n.code}`);
        }}
      />
      {code && <NetworkDrawer code={code} onClose={() => nav('/networks')} onChanged={() => setDrawerTick((x) => x + 1)} />}
    </div>
  );
}
