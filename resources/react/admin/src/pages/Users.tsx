import { useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { api, downloadCsv } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { AdminUser, Paginated } from '../types';
import { dt, int, money } from '../format';
import { DataTable, Pagination, type Column, type SortState } from '../components/Table';
import { ErrorBox, PageHeader, StatusBadge, CopyButton, Badge, RoleChip } from '../components/ui';
import { useToast } from '../components/Toast';
import { CreateUserModal, GrantRewardModal, useBlockUser } from './userDialogs';

export function UsersPage() {
  const nav = useNavigate();
  const toast = useToast();
  const block = useBlockUser();
  const [params] = useSearchParams();
  const [search, setSearch] = useState(params.get('search') || '');
  const [status, setStatus] = useState('');
  const [role, setRole] = useState(params.get('role') || '');
  const [country, setCountry] = useState('');
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [sort, setSort] = useState<SortState>({ sort: 'id', dir: 'desc' });
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [creating, setCreating] = useState(false);
  const [granting, setGranting] = useState<AdminUser | null>(null);
  const [exporting, setExporting] = useState(false);
  const q = useDebounced(search);
  const c = useDebounced(country);

  const filters = { search: q, status, role, country: c, from, to, sort: sort.sort, dir: sort.dir };
  const list = useAsync(() => api.get<Paginated<AdminUser>>('/admin/users', { ...filters, page, per_page: perPage }), [JSON.stringify(filters), page, perPage]);

  const patchRow = (u: AdminUser) => list.setData((d) => (d ? { ...d, items: d.items.map((x) => (x.id === u.id ? { ...x, ...u, device_count: x.device_count } : x)) } : d));

  const onSort = (k: string) => {
    setSort((s) => ({ sort: k, dir: s.sort === k && s.dir === 'desc' ? 'asc' : 'desc' }));
    setPage(1);
  };

  const exportCsv = async () => {
    setExporting(true);
    try {
      downloadCsv(await api.get<{ filename: string; csv: string }>('/admin/users', { ...filters, format: 'csv' }));
    } catch (e) {
      toast.error(e);
    } finally {
      setExporting(false);
    }
  };

  /** Header sort button for a stacked column that sorts by two different keys. */
  const sortBtn = (key: string, label: string) => (
    <button type="button" className={`sow-sort${sort.sort === key ? ' is-active' : ''}`} onClick={() => onSort(key)}>
      {label}
      <span className="sow-sort__arrow">{sort.sort === key ? (sort.dir === 'asc' ? '▲' : '▼') : '↕'}</span>
    </button>
  );

  // stacked cells (two values per column) so the table fits the page width without horizontal scrolling
  const columns: Column<AdminUser>[] = [
    {
      key: 'user',
      header: 'User',
      sortKey: 'id',
      className: 'sow-fill',
      render: (u) => (
        <div className="sow-stack-cell">
          <Link to={`/users/${u.id}`} className="sow-strong sow-ellipsis" title={u.email}>
            {u.email}
          </Link>
          <span className="sow-row sow-row--tight sow-nowrap">
            <code className="sow-small">{u.external_identifier}</code>
            <CopyButton text={u.external_identifier} />
          </span>
          {(u.display_name || u.created_by_admin) && (
            <small className="sow-ellipsis">
              {u.created_by_admin && <Badge tone="blue">admin-created</Badge>} {u.display_name}
            </small>
          )}
        </div>
      ),
    },
    {
      key: 'state',
      header: 'Role / status',
      render: (u) => (
        <div className="sow-stack-cell sow-stack-cell--start">
          <RoleChip role={u.role || 'user'} />
          <StatusBadge status={u.status} />
        </div>
      ),
    },
    {
      key: 'balance',
      header: 'Balance',
      sortKey: 'balance',
      align: 'right',
      render: (u) => (
        <div className="sow-stack-cell">
          <strong>{money(u.balance)}</strong>
          <small>{money(u.pending_balance)} pending</small>
        </div>
      ),
    },
    {
      key: 'lifetime',
      header: 'Lifetime',
      sortKey: 'lifetime_earned',
      align: 'right',
      render: (u) => (
        <div className="sow-stack-cell">
          <span>{money(u.lifetime_earned)}</span>
          <small>{money(u.lifetime_paid_out)} paid out</small>
        </div>
      ),
    },
    {
      key: 'geo',
      header: 'Country',
      render: (u) => (
        <div className="sow-stack-cell">
          <span>{u.country_code || <span className="sow-muted">—</span>}</span>
          <small>
            {int(u.device_count)} device{Number(u.device_count) === 1 ? '' : 's'}
          </small>
        </div>
      ),
    },
    {
      key: 'dates',
      header: (
        <div className="sow-stack-cell">
          {sortBtn('created_at', 'Signed up')}
          {sortBtn('last_login_at', 'Last login')}
        </div>
      ),
      render: (u) => (
        <div className="sow-stack-cell">
          <span>{dt(u.created_at)}</span>
          <small>{u.last_login_at ? dt(u.last_login_at) : 'never'}</small>
        </div>
      ),
    },
    {
      key: 'actions',
      header: '',
      className: 'sow-actions-cell',
      render: (u) => (
        <div className="sow-actions-grid">
          <Link className="sow-btn sow-btn--xs" to={`/users/${u.id}`}>
            View
          </Link>
          <button className="sow-btn sow-btn--xs" onClick={() => setGranting(u)}>
            Grant
          </button>
          <button
            className={`sow-btn sow-btn--xs ${u.status === 'active' ? 'sow-btn--danger-ghost' : ''}`}
            onClick={async () => {
              const r = await block(u);
              if (r) patchRow(r);
            }}
          >
            {u.status === 'active' ? 'Block' : 'Unblock'}
          </button>
          <Link className="sow-btn sow-btn--xs" to={`/payouts?user_id=${u.id}`} title="Payout requests of this user">
            Payouts
          </Link>
        </div>
      ),
    },
  ];


  return (
    <div className="sow-page">
      <PageHeader
        title="Users"
        subtitle={list.data ? `${int(list.data.total)} accounts match` : undefined}
        actions={
          <>
            <button className="sow-btn" onClick={exportCsv} disabled={exporting}>
              {exporting ? 'Exporting…' : 'Export CSV'}
            </button>
            <button className="sow-btn sow-btn--primary" onClick={() => setCreating(true)}>
              + Create user
            </button>
          </>
        }
      />
      <div className="sow-toolbar">
        <input
          type="search"
          className="sow-search"
          placeholder="Search email, external id, signup IP, #id…"
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
        />
        <select value={status} onChange={(e) => (setStatus(e.target.value), setPage(1))} aria-label="Status">
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="banned">Banned</option>
          <option value="locked">Locked</option>
        </select>
        <select value={role} onChange={(e) => (setRole(e.target.value), setPage(1))} aria-label="Role">
          <option value="">All roles</option>
          <option value="user">Users</option>
          <option value="admin">Admins</option>
        </select>
        <input type="text" maxLength={2} placeholder="Country" className="sow-input-xs" value={country} onChange={(e) => (setCountry(e.target.value.toUpperCase()), setPage(1))} />
        <label className="sow-inline-label">
          From <input type="date" value={from} onChange={(e) => (setFrom(e.target.value), setPage(1))} />
        </label>
        <label className="sow-inline-label">
          To <input type="date" value={to} onChange={(e) => (setTo(e.target.value), setPage(1))} />
        </label>
        {(search || status || role || country || from || to) && (
          <button className="sow-btn sow-btn--ghost" onClick={() => (setSearch(''), setStatus(''), setRole(''), setCountry(''), setFrom(''), setTo(''), setPage(1))}>
            Clear
          </button>
        )}
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable fit columns={columns} rows={list.data?.items || []} rowKey={(u) => u.id} loading={list.loading} sort={sort} onSort={onSort} onRowClick={(u) => nav(`/users/${u.id}`)} empty="No users match these filters." />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}

      <CreateUserModal open={creating} onClose={() => setCreating(false)} onDone={() => list.reload()} />
      <GrantRewardModal user={granting} open={!!granting} onClose={() => setGranting(null)} onDone={patchRow} />
    </div>
  );
}
