import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { Ticket, TicketList } from '../types';
import { money, relAge, int } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, ErrorBox, PageHeader, StatusBadge, type Tone } from '../components/ui';
import { Counter } from '../components/StatCard';

export const CATEGORY_TONES: Record<string, Tone> = { task_payout: 'green', missing_reward: 'purple', payout: 'blue', account: 'amber', other: 'grey' };

const STATUS_OPTS = [
  { v: 'open,in_review', l: 'Open + in review' },
  { v: 'open', l: 'Open' },
  { v: 'in_review', l: 'In review' },
  { v: 'resolved_granted', l: 'Granted' },
  { v: 'resolved_rejected', l: 'Rejected' },
  { v: 'closed', l: 'Closed' },
  { v: 'all', l: 'All' },
];

export function TicketsPage() {
  const nav = useNavigate();
  const [params] = useSearchParams();
  const [status, setStatus] = useState('open,in_review');
  const [userId, setUserId] = useState(params.get('user_id') || '');
  const [sort, setSort] = useState('age');
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const uid = useDebounced(userId);
  const list = useAsync(() => api.get<TicketList>('/admin/tickets', { status, user_id: uid, sort, page, per_page: perPage }), [status, uid, sort, page, perPage]);
  const c = list.data?.counters;

  const columns: Column<Ticket>[] = [
    { key: 'id', header: 'ID', render: (t) => <Link to={`/tickets/${t.id}`}>#{t.id}</Link> },
    { key: 'cat', header: 'Category', render: (t) => <Badge tone={CATEGORY_TONES[t.category] || 'grey'}>{t.category.replace(/_/g, ' ')}</Badge> },
    { key: 'subject', header: 'Subject', className: 'sow-wrap', render: (t) => <span className="sow-strong">{t.subject}</span> },
    { key: 'user', header: 'User', render: (t) => (t.user_id ? <Link to={`/users/${t.user_id}`}>{t.email || `#${t.user_id}`}</Link> : '—') },
    { key: 'claimed', header: 'Claimed', align: 'right', render: (t) => money(t.amount_claimed_usd) },
    {
      key: 'campaign',
      header: 'Network / campaign',
      render: (t) =>
        t.network ? (
          t.network_campaign_id ? (
            <Link to={`/campaigns/${t.network}/${t.network_campaign_id}`}>
              {t.network} #{t.network_campaign_id}
            </Link>
          ) : (
            t.network
          )
        ) : (
          '—'
        ),
    },
    { key: 'age', header: 'Age', render: (t) => <span className={(t.age_hours ?? 0) > 48 && ['open', 'in_review'].includes(t.status) ? 'sow-text-bad sow-strong' : ''}>{relAge(t.age_hours ?? 0)}</span> },
    { key: 'status', header: 'Status', render: (t) => <StatusBadge status={t.status} /> },
  ];

  return (
    <div className="sow-page">
      <PageHeader title="Support tickets" subtitle="Users claiming missing rewards, payout or account problems." />
      <div className="sow-grid sow-grid--3">
        <Counter label="Open" value={c ? int(c.open) : '…'} tone={c && c.open > 0 ? 'warn' : undefined} />
        <Counter label="In review" value={c ? int(c.in_review) : '…'} />
        <Counter label="Resolved today" value={c ? int(c.resolved_today) : '…'} tone="good" />
      </div>
      <div className="sow-toolbar">
        <div className="sow-segmented">
          {STATUS_OPTS.map((o) => (
            <button key={o.v} type="button" className={status === o.v ? 'is-active' : ''} onClick={() => (setStatus(o.v), setPage(1))}>
              {o.l}
            </button>
          ))}
        </div>
        <input type="number" className="sow-input-sm" placeholder="User ID" value={userId} onChange={(e) => (setUserId(e.target.value), setPage(1))} />
        <label className="sow-inline-label">
          Sort
          <select value={sort} onChange={(e) => setSort(e.target.value)}>
            <option value="age">Oldest first</option>
            <option value="amount">Highest claim</option>
            <option value="newest">Newest first</option>
          </select>
        </label>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable columns={columns} rows={list.data?.items || []} rowKey={(t) => t.id} loading={list.loading} onRowClick={(t) => nav(`/tickets/${t.id}`)} empty="No tickets in this queue." />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}
    </div>
  );
}
