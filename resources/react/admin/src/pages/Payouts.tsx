import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api, downloadCsv } from '../api';
import { useAsync } from '../hooks';
import type { GiftInventoryRow, Payout, Paginated } from '../types';
import { asObject, dt, int, money } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Badge, Card, ErrorBox, Field, PageHeader, StatusBadge } from '../components/ui';
import { Tabs } from '../components/Tabs';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

const STATUSES = ['requested', 'approved', 'processing', 'paid', 'rejected', 'all'];

function MarkPaidModal({ payout, onClose, onDone }: { payout: Payout | null; onClose: () => void; onDone: (p: Payout) => void }) {
  const toast = useToast();
  const [ext, setExt] = useState('');
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    setExt(payout?.external_payout_id || '');
    setNote('');
  }, [payout]);
  if (!payout) return null;
  const label = payout.method === 'paypal' ? 'PayPal transaction id' : payout.method === 'crypto' ? 'On-chain tx hash' : 'External reference';
  const submit = async () => {
    setBusy(true);
    try {
      const p = await api.post<Payout>(`/admin/payouts/${payout.id}/mark-paid`, { external_payout_id: ext.trim() || undefined, note: note.trim() || undefined });
      toast.success(`Payout #${payout.id} marked paid.`);
      onDone(p);
      onClose();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal
      open
      onClose={onClose}
      size="sm"
      title={`Mark payout #${payout.id} paid`}
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || (payout.method !== 'giftcard' && ext.trim() === '')} onClick={submit}>
            Mark paid
          </button>
        </>
      }
    >
      <p className="sow-muted">
        {money(payout.amount_usd)} via {payout.method} to <code>{payout.destination || '—'}</code>
      </p>
      <Field label={label} required={payout.method !== 'giftcard'}>
        <input type="text" value={ext} onChange={(e) => setExt(e.target.value)} className="sow-mono" autoFocus />
      </Field>
      <Field label="Processor note">
        <input type="text" value={note} onChange={(e) => setNote(e.target.value)} />
      </Field>
    </Modal>
  );
}

function Queue() {
  const toast = useToast();
  const { prompt, confirm } = useDialogs();
  const [params] = useSearchParams();
  const [status, setStatus] = useState('requested');
  const [method, setMethod] = useState('');
  const userId = params.get('user_id') || '';
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(50);
  const [selected, setSelected] = useState<Set<string | number>>(new Set());
  const [paying, setPaying] = useState<Payout | null>(null);
  const [busy, setBusy] = useState(false);
  const list = useAsync(() => api.get<Paginated<Payout>>('/admin/payouts', { status, method, user_id: userId, page, per_page: perPage }), [status, method, userId, page, perPage]);
  useEffect(() => setSelected(new Set()), [status, method, page, perPage]);

  const items = list.data?.items || [];
  const selectedRows = items.filter((p) => selected.has(p.id));
  const replace = (p: Payout) => list.setData((d) => (d ? { ...d, items: d.items.map((x) => (x.id === p.id ? { ...x, ...p } : x)) } : d));

  const approve = async (p: Payout) => {
    if (!(await confirm({ title: `Approve payout #${p.id}?`, message: `${money(p.amount_usd)} via ${p.method} to ${p.destination || '—'}${p.method === 'giftcard' ? '. The reserved code is revealed to the user.' : ''}`, confirmLabel: 'Approve' }))) return;
    try {
      replace(await api.post<Payout>(`/admin/payouts/${p.id}/approve`));
      toast.success(`Payout #${p.id} approved.`);
    } catch (e) {
      toast.error(e);
    }
  };
  const reject = async (p: Payout) => {
    const reason = await prompt({ title: `Reject payout #${p.id}`, message: 'The amount is refunded to the user balance.', label: 'Reason (shown to the user)', required: true, multiline: true, danger: true, confirmLabel: 'Reject' });
    if (reason === null) return;
    try {
      replace(await api.post<Payout>(`/admin/payouts/${p.id}/reject`, { reason }));
      toast.success(`Payout #${p.id} rejected.`);
    } catch (e) {
      toast.error(e);
    }
  };
  const bulkApprove = async () => {
    const rows = selectedRows.filter((p) => p.status === 'requested');
    if (!rows.length || !(await confirm({ title: `Approve ${rows.length} payouts?`, message: `Total ${money(rows.reduce((a, p) => a + p.amount_usd, 0))}.`, confirmLabel: 'Approve all' }))) return;
    setBusy(true);
    let ok = 0;
    for (const p of rows) {
      try {
        replace(await api.post<Payout>(`/admin/payouts/${p.id}/approve`));
        ok++;
      } catch (e) {
        toast.error(e);
      }
    }
    setBusy(false);
    toast.success(`${ok} payouts approved.`);
  };
  const exportPaypal = async () => {
    const ids = selectedRows.filter((p) => p.method === 'paypal' && ['requested', 'approved'].includes(p.status)).map((p) => p.id);
    if (!ids.length) {
      toast.info('Select PayPal payouts in requested or approved status.');
      return;
    }
    if (!(await confirm({ title: `Export ${ids.length} PayPal payouts?`, message: 'The exported payouts move to "processing". Upload the CSV to PayPal Payouts, then mark each one paid with its PayPal transaction id.', confirmLabel: 'Export CSV' }))) return;
    setBusy(true);
    try {
      const r = await api.post<{ filename: string; csv: string; count: number; ids: number[] }>('/admin/payouts/paypal-export', { ids });
      downloadCsv(r);
      toast.success(`Exported ${r.count} payouts.`);
      setSelected(new Set());
      list.reload();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  // stacked cells (two values per column) so the queue fits the page width without horizontal scrolling
  const columns: Column<Payout>[] = [
    {
      key: 'id',
      header: 'Payout',
      render: (p) => (
        <div className="sow-stack-cell">
          <span className="sow-muted">#{p.id}</span>
          <small>{dt(p.requested_at)}</small>
        </div>
      ),
    },
    {
      key: 'user',
      header: 'User',
      render: (p) =>
        p.user_id ? (
          <div className="sow-stack-cell sow-cap">
            <Link to={`/users/${p.user_id}`} className="sow-ellipsis" title={p.email || undefined}>
              {p.email || `#${p.user_id}`}
            </Link>
            {p.user_status && p.user_status !== 'active' ? (
              <span>
                <StatusBadge status={p.user_status} />
              </span>
            ) : (
              <small>#{p.user_id}</small>
            )}
          </div>
        ) : (
          '—'
        ),
    },
    {
      key: 'dest',
      header: 'Method / destination',
      className: 'sow-fill',
      render: (p) => {
        const note = p.external_payout_id || p.rejection_reason || p.processor_note;
        return (
          <div className="sow-stack-cell">
            <span>
              <Badge tone={p.method === 'paypal' ? 'blue' : p.method === 'crypto' ? 'purple' : 'amber'}>{p.method}</Badge>
            </span>
            {p.destination ? (
              <code className="sow-small sow-ellipsis" title={p.destination}>
                {p.destination}
              </code>
            ) : (
              <span className="sow-muted">—</span>
            )}
            {note && (
              <small className="sow-clamp" title={note}>
                {note}
              </small>
            )}
          </div>
        );
      },
    },
    {
      key: 'amount',
      header: 'Amount / fee',
      align: 'right',
      render: (p) => (
        <div className="sow-stack-cell">
          <strong>{money(p.amount_usd)}</strong>
          <small>{money(p.fee_usd)} fee</small>
        </div>
      ),
    },
    { key: 'status', header: 'Status', render: (p) => <span title={p.rejection_reason || undefined}><StatusBadge status={p.status} /></span> },
    {
      key: 'act',
      header: '',
      className: 'sow-actions-cell',
      render: (p) => (
        <div className="sow-actions-stack">
          {p.status === 'requested' && (
            <button className="sow-btn sow-btn--xs sow-btn--primary" onClick={() => approve(p)}>
              Approve
            </button>
          )}
          {['requested', 'approved', 'processing'].includes(p.status) && (
            <>
              <button className="sow-btn sow-btn--xs" onClick={() => setPaying(p)}>
                Mark paid
              </button>
              <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => reject(p)}>
                Reject
              </button>
            </>
          )}
        </div>
      ),
    },
  ];

  const selTotal = selectedRows.reduce((a, p) => a + p.amount_usd, 0);

  return (
    <>
      <div className="sow-toolbar">
        <div className="sow-segmented">
          {STATUSES.map((s) => (
            <button key={s} type="button" className={status === s ? 'is-active' : ''} onClick={() => (setStatus(s), setPage(1))}>
              {s}
            </button>
          ))}
        </div>
        <select value={method} onChange={(e) => (setMethod(e.target.value), setPage(1))} aria-label="Method">
          <option value="">All methods</option>
          <option value="paypal">PayPal</option>
          <option value="giftcard">Gift card</option>
          <option value="crypto">Crypto</option>
        </select>
        {userId && (
          <span className="sow-row sow-row--tight">
            <Badge tone="blue">user #{userId}</Badge>
            <Link to="/payouts">clear</Link>
          </span>
        )}
      </div>
      {selected.size > 0 && (
        <div className="sow-bulkbar">
          <span>
            <strong>{selected.size}</strong> selected · {money(selTotal)}
          </span>
          <button className="sow-btn sow-btn--sm sow-btn--primary" disabled={busy} onClick={bulkApprove}>
            Approve selected
          </button>
          <button className="sow-btn sow-btn--sm" disabled={busy} onClick={exportPaypal}>
            Export PayPal CSV
          </button>
          <button className="sow-btn sow-btn--sm sow-btn--ghost" onClick={() => setSelected(new Set())}>
            Clear
          </button>
        </div>
      )}
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable
        fit
        columns={columns}
        rows={items}
        rowKey={(p) => p.id}
        loading={list.loading}
        selectable
        selected={selected}
        onSelectChange={setSelected}
        isSelectable={(p) => ['requested', 'approved', 'processing'].includes(p.status)}
        empty="No payouts in this queue."
      />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}
      <MarkPaidModal payout={paying} onClose={() => setPaying(null)} onDone={replace} />
    </>
  );
}

function GiftCards() {
  const toast = useToast();
  const inv = useAsync(() => api.get<{ inventory: GiftInventoryRow[]; brands: Record<string, string> | unknown[] }>('/admin/gift-cards'), []);
  const [csv, setCsv] = useState('');
  const [brand, setBrand] = useState('');
  const [value, setValue] = useState('');
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<{ imported: number; duplicates: number; invalid: number } | null>(null);
  const brands = asObject<string>(inv.data?.brands);
  const rows = inv.data?.inventory || [];

  // Pivot: brand × face value → counts per status
  const pivot = new Map<string, { brand: string; value: number; available: number; reserved: number; used: number; other: number }>();
  rows.forEach((r) => {
    const k = `${r.brand}|${r.face_value_usd}`;
    const e = pivot.get(k) || { brand: r.brand, value: r.face_value_usd, available: 0, reserved: 0, used: 0, other: 0 };
    if (r.status === 'available' || r.status === 'reserved' || r.status === 'used') e[r.status] += r.count;
    else e.other += r.count;
    pivot.set(k, e);
  });

  const readFile = (file: File | undefined) => {
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => setCsv(String(reader.result || ''));
    reader.onerror = () => toast.error('Could not read the file.');
    reader.readAsText(file);
  };
  const submit = async () => {
    setBusy(true);
    setResult(null);
    try {
      const body: Record<string, unknown> = { csv };
      if (brand) body.brand = brand;
      if (value) body.face_value_usd = parseFloat(value);
      const r = await api.post<{ imported: number; duplicates: number; invalid: number }>('/admin/gift-cards/import', body);
      setResult(r);
      toast.success(`Imported ${r.imported} codes.`);
      if (r.imported) setCsv('');
      inv.reload();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  const lines = csv.split(/\r?\n/).filter((l) => l.trim()).length;

  return (
    <div className="sow-grid sow-grid--2">
      <Card title="Inventory" actions={<button className="sow-btn sow-btn--xs" onClick={inv.reload}>Refresh</button>}>
        <ErrorBox error={inv.error} onRetry={inv.reload} />
        <table className="sow-table sow-table--compact">
          <thead>
            <tr>
              <th>Brand</th>
              <th className="is-right">Face value</th>
              <th className="is-right">Available</th>
              <th className="is-right">Reserved</th>
              <th className="is-right">Used</th>
            </tr>
          </thead>
          <tbody>
            {pivot.size === 0 && (
              <tr>
                <td colSpan={5} className="sow-table__empty">
                  {inv.loading ? 'Loading…' : 'No codes uploaded yet.'}
                </td>
              </tr>
            )}
            {[...pivot.values()].map((e) => (
              <tr key={`${e.brand}|${e.value}`}>
                <td>
                  {brands[e.brand] || e.brand} <span className="sow-muted sow-small">{e.brand}</span>
                </td>
                <td className="is-right">{money(e.value)}</td>
                <td className="is-right">{e.available ? <Badge tone={e.available < 5 ? 'amber' : 'green'}>{int(e.available)}</Badge> : <Badge tone="red">0</Badge>}</td>
                <td className="is-right">{int(e.reserved)}</td>
                <td className="is-right">{int(e.used + e.other)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>
      <Card title="Import codes">
        <p className="sow-muted sow-small">
          One code per line as <code>brand,face_value_usd,code</code> (an optional <code>brand,…</code> header row is skipped). Or choose a default brand and value below and paste bare codes. Brand keys:{' '}
          {Object.keys(brands).map((b) => (
            <code key={b}>{b} </code>
          ))}
        </p>
        <Field label="CSV" hint={`${lines} line${lines === 1 ? '' : 's'}`}>
          <textarea rows={8} className="sow-mono" value={csv} onChange={(e) => setCsv(e.target.value)} placeholder={'amazon_us,10,AAAA-BBBB-CCCC\namazon_us,25,DDDD-EEEE-FFFF'} />
        </Field>
        <div className="sow-form-grid">
          <Field label="Or read a file">
            <input type="file" accept=".csv,.txt,text/csv,text/plain" onChange={(e) => readFile(e.target.files?.[0])} />
          </Field>
          <Field label="Default brand (bare codes)">
            <select value={brand} onChange={(e) => setBrand(e.target.value)}>
              <option value="">—</option>
              {Object.entries(brands).map(([k, l]) => (
                <option key={k} value={k}>
                  {l}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Default face value (USD)">
            <input type="number" step="0.01" min="0" value={value} onChange={(e) => setValue(e.target.value)} />
          </Field>
        </div>
        <div className="sow-row">
          <button className="sow-btn sow-btn--primary" disabled={busy || !csv.trim()} onClick={submit}>
            {busy ? 'Importing…' : 'Import'}
          </button>
          {result && (
            <span>
              <Badge tone="green">{result.imported} imported</Badge> <Badge tone="amber">{result.duplicates} duplicates</Badge> <Badge tone={result.invalid ? 'red' : 'grey'}>{result.invalid} invalid</Badge>
            </span>
          )}
        </div>
      </Card>
    </div>
  );
}

export function PayoutsPage() {
  const [tab, setTab] = useState('queue');
  return (
    <div className="sow-page">
      <PageHeader title="Payouts" subtitle="Approve, reject and fulfil withdrawal requests; manage gift card stock." />
      <Tabs
        tabs={[
          { key: 'queue', label: 'Payout queue' },
          { key: 'giftcards', label: 'Gift cards' },
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'queue' ? <Queue /> : <GiftCards />}
    </div>
  );
}
