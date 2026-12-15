import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { NetworksIndex, Paginated, Transaction } from '../types';
import { dt, money4 } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, ErrorBox, KV, PageHeader, StatusBadge } from '../components/ui';
import { Drawer } from '../components/Modal';
import { JsonView } from '../components/JsonView';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

export function TransactionsPage() {
  const toast = useToast();
  const { prompt, confirm } = useDialogs();
  const [params] = useSearchParams();
  const [f, setF] = useState({
    network: params.get('network') || '',
    type: params.get('type') || '',
    status: params.get('status') || '',
    callback_type: '',
    user_id: params.get('user_id') || '',
    search: '',
    from: '',
    to: '',
  });
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [open, setOpen] = useState<Transaction | null>(null);
  const debounced = useDebounced(f);
  const networks = useAsync(() => api.get<NetworksIndex>('/admin/networks'), []);
  const list = useAsync(() => api.get<Paginated<Transaction>>('/admin/transactions', { ...debounced, page, per_page: perPage }), [JSON.stringify(debounced), page, perPage]);
  const set = (k: keyof typeof f, v: string) => {
    setF((s) => ({ ...s, [k]: v }));
    setPage(1);
  };

  const replaceRow = (t: Transaction) => {
    list.setData((d) => (d ? { ...d, items: d.items.map((x) => (String(x.id) === String(t.id) ? t : x)) } : d));
    if (open && String(open.id) === String(t.id)) setOpen(t);
  };

  const reverse = async (t: Transaction) => {
    const reason = await prompt({
      title: `Reverse transaction #${t.id}`,
      message: `Creates a chargeback row and removes ${money4(t.reward_usd)} from the user's balance (or pending).`,
      label: 'Reason',
      required: true,
      defaultValue: 'manual reversal',
      danger: true,
      confirmLabel: 'Reverse',
    });
    if (reason === null) return;
    try {
      replaceRow(await api.post<Transaction>(`/admin/transactions/${t.id}/reverse`, { reason }));
      toast.success(`Transaction #${t.id} reversed.`);
      list.reload();
    } catch (e) {
      toast.error(e);
    }
  };
  const approve = async (t: Transaction) => {
    if (!(await confirm({ title: `Approve transaction #${t.id}?`, message: `Confirms the ${t.status} credit of ${money4(t.reward_usd)} and moves it to the user's available balance.`, confirmLabel: 'Approve' }))) return;
    try {
      replaceRow(await api.post<Transaction>(`/admin/transactions/${t.id}/approve`));
      toast.success(`Transaction #${t.id} approved.`);
    } catch (e) {
      toast.error(e);
    }
  };

  const actions = (t: Transaction, stacked = false) => (
    <div className={stacked ? 'sow-actions-stack' : 'sow-row sow-row--tight'}>
      {['held', 'pending'].includes(t.status) && (
        <button className="sow-btn sow-btn--xs sow-btn--primary" onClick={() => approve(t)}>
          Approve
        </button>
      )}
      {t.type === 'credit' && t.status !== 'reversed' && (
        <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => reverse(t)}>
          Reverse
        </button>
      )}
    </div>
  );

  // 7 stacked columns instead of 12 single-value ones, so the ledger fits the page width without horizontal scrolling
  const columns: Column<Transaction>[] = [
    {
      key: 'id',
      header: 'Transaction',
      render: (t) => (
        <div className="sow-stack-cell">
          <span className="sow-muted">#{String(t.id)}</span>
          <small>{dt(t.created_at)}</small>
        </div>
      ),
    },
    {
      key: 'user',
      header: 'User / network',
      render: (t) => (
        <div className="sow-stack-cell">
          <Link to={`/users/${t.user_id}`}>{t.external_identifier || `#${t.user_id}`}</Link>
          <span>
            <Badge tone="blue">{t.network}</Badge>
          </span>
        </div>
      ),
    },
    {
      key: 'offer',
      header: 'Offer / network tx id',
      className: 'sow-fill',
      render: (t) => (
        <div className="sow-stack-cell">
          <span className="sow-clamp">{t.offer_name || (t.offer_id ? `#${t.offer_id}` : '—')}</span>
          <code className="sow-small sow-ellipsis" title={t.network_transaction_id}>
            {t.network_transaction_id}
          </code>
        </div>
      ),
    },
    {
      key: 'type',
      header: 'Type',
      render: (t) => (
        <div className="sow-stack-cell">
          <span>
            <StatusBadge status={t.type} />
          </span>
          <small>{t.callback_type || '—'}</small>
        </div>
      ),
    },
    {
      key: 'amount',
      header: 'Reward / payout',
      align: 'right',
      render: (t) => (
        <div className="sow-stack-cell">
          <strong>{money4(t.reward_usd)}</strong>
          <small>{money4(t.payout_usd)}</small>
        </div>
      ),
    },
    { key: 'status', header: 'Status', render: (t) => <span title={t.hold_reason || undefined}><StatusBadge status={t.status} /></span> },
    { key: 'act', header: '', className: 'sow-actions-cell', render: (t) => actions(t, true) },
  ];

  const nets = networks.data?.networks || [];

  return (
    <div className="sow-page">
      <PageHeader title="Transactions" subtitle="Raw conversion ledger incl. chargebacks and manual adjustments. Click a row for the raw payload." />
      <div className="sow-toolbar">
        <input type="search" className="sow-search" placeholder="Network tx id, external id or offer name…" value={f.search} onChange={(e) => set('search', e.target.value)} />
        <select value={f.network} onChange={(e) => set('network', e.target.value)} aria-label="Network">
          <option value="">All networks</option>
          {nets.map((n) => (
            <option key={n.code} value={n.code}>
              {n.display_name}
            </option>
          ))}
          <option value="admin">admin (manual)</option>
        </select>
        <select value={f.type} onChange={(e) => set('type', e.target.value)} aria-label="Type">
          <option value="">All types</option>
          <option value="credit">credit</option>
          <option value="chargeback">chargeback</option>
          <option value="adjustment">adjustment</option>
        </select>
        <select value={f.status} onChange={(e) => set('status', e.target.value)} aria-label="Status">
          <option value="">All statuses</option>
          {['pending', 'confirmed', 'held', 'failed', 'reversed'].map((s) => (
            <option key={s} value={s}>
              {s}
            </option>
          ))}
        </select>
        <input type="text" className="sow-input-sm" placeholder="Callback type" value={f.callback_type} onChange={(e) => set('callback_type', e.target.value)} />
        <input type="number" className="sow-input-sm" placeholder="User ID" value={f.user_id} onChange={(e) => set('user_id', e.target.value)} />
        <label className="sow-inline-label">
          From <input type="date" value={f.from} onChange={(e) => set('from', e.target.value)} />
        </label>
        <label className="sow-inline-label">
          To <input type="date" value={f.to} onChange={(e) => set('to', e.target.value)} />
        </label>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable fit columns={columns} rows={list.data?.items || []} rowKey={(t) => String(t.id)} loading={list.loading} onRowClick={setOpen} empty="No transactions match." />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}

      <Drawer open={!!open} onClose={() => setOpen(null)} title={open ? `Transaction #${open.id}` : ''} actions={open && actions(open)} width={720}>
        {open && (
          <>
            <KV
              items={[
                ['User', <Link to={`/users/${open.user_id}`}>{open.external_identifier || `#${open.user_id}`}</Link>],
                ['Network', open.network],
                ['Network tx id', <code>{open.network_transaction_id}</code>],
                ['Type / direction', `${open.type} / ${open.direction}`],
                ['Status', <StatusBadge status={open.status} />],
                ['Hold reason', open.hold_reason],
                ['Confirm after', dt(open.confirm_after)],
                ['Offer', open.offer_name ? `${open.offer_name}${open.offer_id ? ' #' + open.offer_id : ''}` : open.offer_id ? `#${open.offer_id}` : null],
                ['Survey id', open.survey_id ? String(open.survey_id) : null],
                ['Payout (to us)', money4(open.payout_usd)],
                ['Reward (to user)', money4(open.reward_usd)],
                ['Currency amount', open.currency_amount !== null ? `${open.currency_amount} ${open.currency_identifier || ''}` : null],
                ['Callback type', open.callback_type],
                ['Callback ts', open.callback_ts],
                ['Click date', open.click_date],
                ['Chargeback reason', open.chargeback_reason],
                ['Device', open.device_id ? `#${open.device_id}` : null],
                ['Created', open.created_at],
              ]}
            />
            <h4>Raw payload</h4>
            <JsonView value={open.raw_payload} maxHeight={480} />
          </>
        )}
      </Drawer>
    </div>
  );
}
