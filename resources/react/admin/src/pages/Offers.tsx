import { useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { NetworksIndex, OfferDetail, OfferListItem, OffersIndex } from '../types';
import { dt, int, money4, safeUrl } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, ErrorBox, KV, PageHeader, Spinner, StatusBadge } from '../components/ui';
import { Drawer } from '../components/Modal';
import { JsonView } from '../components/JsonView';
import { useToast } from '../components/Toast';

const list = (v: string[] | null | undefined, max = 4) => {
  const a = Array.isArray(v) ? v : [];
  if (!a.length) return <span className="sow-muted">all</span>;
  return a.length > max ? `${a.slice(0, max).join(', ')} +${a.length - max}` : a.join(', ');
};

export function OffersPage() {
  const toast = useToast();
  const [params] = useSearchParams();
  const [f, setF] = useState({
    network: params.get('network') || '',
    offer_status: params.get('offer_status') || '',
    conversion_type: '',
    category: '',
    platform: '',
    country: '',
    search: '',
  });
  const [sort, setSort] = useState('last_refreshed_at');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [openId, setOpenId] = useState<number | string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const debounced = useDebounced(f);
  const networks = useAsync(() => api.get<NetworksIndex>('/admin/networks'), []);
  const offers = useAsync(() => api.get<OffersIndex>('/admin/offers', { ...debounced, sort, page, per_page: perPage }), [JSON.stringify(debounced), sort, page, perPage]);
  const detail = useAsync(() => api.get<OfferDetail>(`/admin/offers/${openId}`), [openId], openId !== null);
  const set = (k: keyof typeof f, v: string) => {
    setF((s) => ({ ...s, [k]: v }));
    setPage(1);
  };

  const nets = networks.data?.networks || [];
  const offerNets = nets.filter((n) => n.integration_mode === 'static_api' || n.integration_mode === 'offerwall_api');
  const selectedNet = nets.find((n) => n.code === f.network);

  const refresh = async () => {
    if (!selectedNet) return;
    setRefreshing(true);
    try {
      const r = await api.post<{ ok: boolean; count: number; expired: number; error: string | null }>(`/admin/networks/${selectedNet.code}/refresh-catalog`);
      if (r.ok) toast.success(`${selectedNet.display_name}: ${r.count} offers saved, ${r.expired} expired.`);
      else toast.error(r.error || 'Refresh failed');
      offers.reload();
      networks.reload();
    } catch (e) {
      toast.error(e);
    } finally {
      setRefreshing(false);
    }
  };

  const sortDir = sort === 'name' ? 'asc' : 'desc';
  /** Header sort button for stacked columns that sort by more than one key. */
  const sortBtn = (key: string, label: string) => (
    <button type="button" className={`sow-sort${sort === key ? ' is-active' : ''}`} onClick={() => (setSort(key), setPage(1))}>
      {label}
      <span className="sow-sort__arrow">{sort === key ? (sortDir === 'asc' ? '▲' : '▼') : '↕'}</span>
    </button>
  );
  const allCountries = (v: string[] | null | undefined) => (Array.isArray(v) && v.length ? v.join(', ') : undefined);

  // stacked cells (two or three values per column) so the catalog fits the page width without horizontal scrolling
  const columns: Column<OfferListItem>[] = [
    {
      key: 'name',
      header: 'Offer',
      sortKey: 'name',
      className: 'sow-fill',
      render: (o) => (
        <div className="sow-offer-cell">
          {safeUrl(o.icon) ? <img src={safeUrl(o.icon)} alt="" width={32} height={32} loading="lazy" /> : <span className="sow-offer-cell__ph" />}
          <div className="sow-stack-cell">
            <strong className="sow-clamp" title={o.name}>
              {o.name}
            </strong>
            <small className="sow-ellipsis">
              #{String(o.network_offer_id)}
              {o.category ? ` · ${o.category}` : ''}
            </small>
          </div>
        </div>
      ),
    },
    {
      key: 'net',
      header: 'Network',
      render: (o) => (
        <div className="sow-stack-cell sow-stack-cell--start">
          <Badge tone="blue">{o.network}</Badge>
          <small>adslot {String(o.adslot_id)}</small>
        </div>
      ),
    },
    {
      key: 'targeting',
      header: 'Type / targeting',
      render: (o) => (
        <div className="sow-stack-cell sow-stack-cell--start sow-cap">
          {o.conversion_type ? <Badge>{o.conversion_type}</Badge> : <span className="sow-muted">—</span>}
          <small className="sow-ellipsis">{list(o.platforms?.length ? o.platforms : o.platform ? [o.platform] : [])}</small>
          <small className="sow-ellipsis" title={allCountries(o.countries)}>
            {list(o.countries)}
          </small>
        </div>
      ),
    },
    {
      key: 'money',
      align: 'right',
      header: (
        <div className="sow-stack-cell">
          {sortBtn('reward_usd', 'Reward')}
          {sortBtn('payout_usd', 'Payout')}
          {sortBtn('epc', 'EPC')}
        </div>
      ),
      render: (o) => (
        <div className="sow-stack-cell">
          <strong>{money4(o.reward_usd)}</strong>
          <small>{money4(o.payout_usd)} payout</small>
          <small>{o.epc !== null ? `${money4(o.epc)} EPC` : '— EPC'}</small>
        </div>
      ),
    },
    {
      key: 'status',
      header: (
        <div className="sow-stack-cell">
          <span>Status</span>
          {sortBtn('last_refreshed_at', 'Refreshed')}
        </div>
      ),
      render: (o) => (
        <div className="sow-stack-cell sow-stack-cell--start">
          <StatusBadge status={o.offer_status} />
          <small>{dt(o.last_refreshed_at)}</small>
        </div>
      ),
    },
  ];


  const counts = offers.data?.status_counts || {};
  const d = detail.data;

  return (
    <div className="sow-page">
      <PageHeader
        title="Offers"
        subtitle="Offers saved from the networks' offer APIs (static_api catalogs are refreshed by cron). Click a row for full details and the raw API payload."
        actions={
          selectedNet?.integration_mode === 'static_api' ? (
            <button className="sow-btn sow-btn--primary sow-btn--sm" disabled={refreshing} onClick={refresh} title={selectedNet.last_refresh_at ? `Last refresh ${selectedNet.last_refresh_at}` : 'Never refreshed'}>
              {refreshing ? 'Refreshing…' : `Refresh ${selectedNet.display_name}`}
            </button>
          ) : undefined
        }
      />
      <div className="sow-toolbar">
        <input type="search" className="sow-search" placeholder="Offer name or offer id…" value={f.search} onChange={(e) => set('search', e.target.value)} />
        <select value={f.network} onChange={(e) => set('network', e.target.value)} aria-label="Network">
          <option value="">All networks</option>
          {offerNets.map((n) => (
            <option key={n.code} value={n.code}>
              {n.display_name}
            </option>
          ))}
        </select>
        <select value={f.offer_status} onChange={(e) => set('offer_status', e.target.value)} aria-label="Status">
          <option value="">All statuses</option>
          {Array.from(new Set(['active', 'new', 'expired', 'ended', 'archived', ...Object.keys(counts)])).map((s) => (
            <option key={s} value={s}>
              {s} ({int(counts[s] || 0)})
            </option>
          ))}
        </select>
        <select value={f.conversion_type} onChange={(e) => set('conversion_type', e.target.value)} aria-label="Conversion type">
          <option value="">All types</option>
          {(offers.data?.conversion_types || []).map((t) => (
            <option key={t} value={t}>
              {t}
            </option>
          ))}
        </select>
        <select value={f.category} onChange={(e) => set('category', e.target.value)} aria-label="Category">
          <option value="">All categories</option>
          {(offers.data?.categories || []).map((t) => (
            <option key={t} value={t}>
              {t}
            </option>
          ))}
        </select>
        <select value={f.platform} onChange={(e) => set('platform', e.target.value)} aria-label="Platform">
          <option value="">All platforms</option>
          {['android', 'ios', 'desktop', 'web'].map((p) => (
            <option key={p} value={p}>
              {p}
            </option>
          ))}
        </select>
        <input type="text" className="sow-input-sm" placeholder="Country (US)" maxLength={2} value={f.country} onChange={(e) => set('country', e.target.value.toUpperCase())} />
      </div>
      <ErrorBox error={offers.error} onRetry={offers.reload} />
      <DataTable
        fit
        columns={columns}
        rows={offers.data?.items || []}
        rowKey={(o) => String(o.id)}
        loading={offers.loading}
        onRowClick={(o) => setOpenId(o.id)}
        sort={{ sort, dir: sortDir }}
        onSort={(k) => (setSort(k), setPage(1))}
        empty={offerNets.length ? 'No offers match. Pick a static_api network and refresh its catalog.' : 'No offer networks yet — add a static_api or offerwall_api network first.'}
      />
      {offers.data && <Pagination page={page} perPage={perPage} total={offers.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}

      <Drawer open={openId !== null} onClose={() => setOpenId(null)} title={d ? d.name : 'Offer'} width={760}>
        {detail.loading && <Spinner />}
        <ErrorBox error={detail.error} onRetry={detail.reload} />
        {d && !detail.loading && (
          <>
            {safeUrl(d.icon) && <img src={safeUrl(d.icon)} alt="" width={64} height={64} style={{ borderRadius: 10, marginBottom: 12 }} />}
            <KV
              items={[
                ['Network', `${d.network} (adslot ${d.adslot_id})`],
                ['Network offer id', <code>{String(d.network_offer_id)}</code>],
                ['Status', <StatusBadge status={d.offer_status} />],
                ['Category', d.category],
                ['Conversion type', d.conversion_type],
                ['Payout (to us)', money4(d.payout_usd)],
                ['Reward (to user)', money4(d.reward_usd)],
                ['Currency amount', d.currency_amount !== null ? `${d.currency_amount} ${d.currency_name || ''}` : null],
                ['Virtual payout', d.payout !== null ? `${d.payout} ${d.payout_name || ''}` : null],
                ['EPC', d.epc !== null ? money4(d.epc) : null],
                ['Platforms', list(d.platforms?.length ? d.platforms : d.platform ? [d.platform] : [], 20)],
                ['Devices', list(d.devices, 20)],
                ['Countries', list(d.countries, 50)],
                ['Daily cap', d.daily_cap !== null ? String(d.daily_cap) : null],
                ['Start / end', d.start_date || d.end_date ? `${dt(d.start_date)} → ${dt(d.end_date)}` : null],
                ['Landing page', safeUrl(d.landing_page) ? <a href={safeUrl(d.landing_page)} target="_blank" rel="noreferrer noopener">{d.landing_page}</a> : null],
                ['Tracking link template', d.tracking_link_tpl ? <code className="sow-small sow-wrap">{d.tracking_link_tpl}</code> : null],
                ['First seen', dt(d.first_seen_at)],
                ['Last refreshed', dt(d.last_refreshed_at)],
              ]}
            />
            {d.description && (
              <>
                <h4>Description</h4>
                <p className="sow-wrap">{d.description}</p>
              </>
            )}
            {(d.conversion_instructions_short || d.conversion_instructions_long) && (
              <>
                <h4>Conversion instructions</h4>
                <p className="sow-wrap">{d.conversion_instructions_long || d.conversion_instructions_short}</p>
              </>
            )}
            {!!d.tasks && (
              <>
                <h4>Tasks</h4>
                <JsonView value={d.tasks} maxHeight={320} />
              </>
            )}
            <h4>Raw API payload</h4>
            <JsonView value={d.raw_payload} maxHeight={480} />
          </>
        )}
      </Drawer>
    </div>
  );
}
