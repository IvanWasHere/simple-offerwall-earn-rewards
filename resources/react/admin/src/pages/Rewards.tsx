import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import { dt, int, toNum, truthy, type Num } from '../format';
import { DataTable, type Column } from '../components/Table';
import { Badge, ErrorBox, Field, PageHeader, Toggle } from '../components/ui';
import { Tabs } from '../components/Tabs';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

export interface BonusCode {
  id: Num;
  code: string;
  reward_coins: Num;
  max_uses: Num;
  uses: Num;
  min_lifetime_coins: Num;
  expires_at: string | null;
  is_active: Num | boolean;
  note: string | null;
  created_at: string;
}

interface LeaderboardPayout {
  id: Num;
  board: string;
  period: string;
  period_key: string;
  rank_pos: Num;
  user_id: Num;
  email: string | null;
  earned_coins: Num;
  bonus_coins: Num;
  created_at: string;
}

const CODE_RE = /^[A-Za-z0-9_-]{3,40}$/;

function CodeDialog({ code, onClose, onSaved }: { code: BonusCode | 'new' | null; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const [f, setF] = useState({ code: '', reward_coins: '', max_uses: '', min_lifetime_coins: '', expires_at: '', note: '' });
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (!code) return;
    if (code === 'new') setF({ code: '', reward_coins: '', max_uses: '', min_lifetime_coins: '', expires_at: '', note: '' });
    else
      setF({
        code: code.code,
        reward_coins: String(code.reward_coins ?? ''),
        max_uses: code.max_uses === null || code.max_uses === undefined ? '' : String(code.max_uses),
        min_lifetime_coins: code.min_lifetime_coins ? String(code.min_lifetime_coins) : '',
        expires_at: code.expires_at ? code.expires_at.slice(0, 16) : '',
        note: code.note || '',
      });
  }, [code]);
  if (!code) return null;
  const isNew = code === 'new';
  const set = (k: keyof typeof f, v: string) => setF((s) => ({ ...s, [k]: v }));
  const reward = parseInt(f.reward_coins, 10);
  const expiresOk = f.expires_at.trim() === '' || /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/.test(f.expires_at.trim());
  const valid = (!isNew || CODE_RE.test(f.code.trim())) && reward > 0 && expiresOk;
  const save = async () => {
    const body: Record<string, unknown> = {
      reward_coins: reward,
      max_uses: f.max_uses.trim() === '' ? null : parseInt(f.max_uses, 10),
      min_lifetime_coins: f.min_lifetime_coins.trim() === '' ? 0 : parseInt(f.min_lifetime_coins, 10),
      expires_at: f.expires_at.trim() === '' ? null : f.expires_at.trim().replace('T', ' '),
      note: f.note.trim(),
    };
    if (isNew) body.code = f.code.trim().toUpperCase();
    setBusy(true);
    try {
      if (isNew) await api.post('/admin/bonus-codes', body);
      else await api.put(`/admin/bonus-codes/${code.id}`, body);
      toast.success(isNew ? 'Bonus code created.' : 'Bonus code saved.');
      onSaved();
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
      title={isNew ? 'New bonus code' : `Edit ${code.code}`}
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || !valid} onClick={save}>
            Save
          </button>
        </>
      }
    >
      <div className="sow-form-grid">
        <Field label="Code" required={isNew} hint={isNew ? '3–40 letters, digits, - or _. Stored upper-case.' : 'The code cannot be changed.'}>
          <input type="text" className="sow-mono" value={f.code} disabled={!isNew} onChange={(e) => set('code', e.target.value.toUpperCase())} autoFocus={isNew} />
        </Field>
        <Field label="Reward (coins)" required>
          <input type="number" min={1} step={1} value={f.reward_coins} onChange={(e) => set('reward_coins', e.target.value)} />
        </Field>
        <Field label="Max uses" hint="Empty = unlimited">
          <input type="number" min={1} step={1} value={f.max_uses} onChange={(e) => set('max_uses', e.target.value)} />
        </Field>
        <Field label="Min. lifetime coins" hint="User must have earned at least this many coins">
          <input type="number" min={0} step={1} value={f.min_lifetime_coins} onChange={(e) => set('min_lifetime_coins', e.target.value)} />
        </Field>
        <Field label="Expires at" hint={expiresOk ? 'YYYY-MM-DD HH:MM — empty = never' : <span className="sow-error-text">Use YYYY-MM-DD HH:MM</span>}>
          <input type="text" className={`sow-mono${expiresOk ? '' : ' is-invalid'}`} placeholder="2026-12-31 23:59" value={f.expires_at} onChange={(e) => set('expires_at', e.target.value)} />
        </Field>
        <Field label="Internal note" wide>
          <input type="text" maxLength={191} value={f.note} onChange={(e) => set('note', e.target.value)} />
        </Field>
      </div>
    </Modal>
  );
}

function BonusCodes() {
  const toast = useToast();
  const { confirm } = useDialogs();
  const list = useAsync(() => api.get<{ items: BonusCode[] }>('/admin/bonus-codes'), []);
  const [editing, setEditing] = useState<BonusCode | 'new' | null>(null);

  const toggle = async (c: BonusCode, v: boolean) => {
    try {
      const nc = await api.put<BonusCode>(`/admin/bonus-codes/${c.id}`, { is_active: v });
      list.setData((d) => (d ? { items: d.items.map((x) => (String(x.id) === String(c.id) ? nc : x)) } : d));
    } catch (e) {
      toast.error(e);
    }
  };
  const del = async (c: BonusCode) => {
    if (!(await confirm({ title: `Delete code ${c.code}?`, message: 'Users can no longer redeem it. This cannot be undone; consider deactivating it instead.', danger: true, confirmLabel: 'Delete' }))) return;
    try {
      await api.del(`/admin/bonus-codes/${c.id}`);
      toast.success('Bonus code deleted.');
      list.reload();
    } catch (e) {
      toast.error(e);
    }
  };

  const columns: Column<BonusCode>[] = [
    { key: 'on', header: 'Active', render: (c) => <Toggle checked={truthy(c.is_active)} onChange={(v) => toggle(c, v)} /> },
    { key: 'code', header: 'Code', render: (c) => <code className="sow-strong">{c.code}</code> },
    { key: 'reward', header: 'Reward', align: 'right', render: (c) => `${int(c.reward_coins)} coins` },
    {
      key: 'uses',
      header: 'Uses',
      align: 'right',
      render: (c) => {
        const max = c.max_uses === null || c.max_uses === undefined || c.max_uses === '' ? null : toNum(c.max_uses);
        const used = toNum(c.uses);
        return <span className={max !== null && used >= max ? 'sow-text-bad' : ''}>{int(used)} / {max === null ? '∞' : int(max)}</span>;
      },
    },
    { key: 'min', header: 'Min. lifetime', align: 'right', render: (c) => (toNum(c.min_lifetime_coins) ? `${int(c.min_lifetime_coins)} coins` : <span className="sow-muted">—</span>) },
    {
      key: 'exp',
      header: 'Expires',
      render: (c) => {
        if (!c.expires_at) return <span className="sow-muted">never</span>;
        const past = new Date(c.expires_at.replace(' ', 'T')).getTime() < Date.now();
        return past ? <Badge tone="red">expired {dt(c.expires_at)}</Badge> : dt(c.expires_at);
      },
    },
    { key: 'note', header: 'Note', className: 'sow-wrap', render: (c) => <span className="sow-small">{c.note || '—'}</span> },
    { key: 'created', header: 'Created', render: (c) => dt(c.created_at) },
    {
      key: 'act',
      header: '',
      className: 'sow-actions-cell',
      render: (c) => (
        <div className="sow-row sow-row--tight">
          <button className="sow-btn sow-btn--xs" onClick={() => setEditing(c)}>
            Edit
          </button>
          <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => del(c)}>
            Delete
          </button>
        </div>
      ),
    },
  ];
  return (
    <>
      <div className="sow-toolbar">
        <button className="sow-btn sow-btn--primary" onClick={() => setEditing('new')}>
          + New bonus code
        </button>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable columns={columns} rows={list.data?.items || []} rowKey={(c) => String(c.id)} loading={list.loading} empty="No bonus codes yet." />
      <CodeDialog code={editing} onClose={() => setEditing(null)} onSaved={list.reload} />
    </>
  );
}

function LeaderboardHistory() {
  const list = useAsync(() => api.get<{ items: LeaderboardPayout[] }>('/admin/leaderboard-payouts'), []);
  const columns: Column<LeaderboardPayout>[] = [
    { key: 'at', header: 'Paid', render: (r) => dt(r.created_at) },
    { key: 'board', header: 'Board', render: (r) => <Badge tone={r.board === 'surveys' ? 'purple' : 'blue'}>{r.board}</Badge> },
    { key: 'period', header: 'Period', render: (r) => <span>{r.period} <code className="sow-small">{r.period_key}</code></span> },
    { key: 'rank', header: 'Rank', align: 'right', render: (r) => `#${r.rank_pos}` },
    { key: 'user', header: 'User', render: (r) => (r.user_id ? <Link to={`/users/${r.user_id}`}>{r.email || `#${r.user_id}`}</Link> : '—') },
    { key: 'earned', header: 'Earned in period', align: 'right', render: (r) => `${int(r.earned_coins)} coins` },
    { key: 'bonus', header: 'Prize', align: 'right', render: (r) => <strong>{int(r.bonus_coins)} coins</strong> },
  ];
  return (
    <>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable columns={columns} rows={list.data?.items || []} rowKey={(r) => String(r.id)} loading={list.loading} empty="No leaderboard prizes paid yet." />
      <p className="sow-small sow-muted">Showing the latest 300 payouts. Prize amounts are configured in Settings → Rewards &amp; engagement.</p>
    </>
  );
}

export function RewardsPage() {
  const [tab, setTab] = useState('codes');
  return (
    <div className="sow-page">
      <PageHeader title="Rewards" subtitle="Bonus codes users can redeem in the portal, and the history of leaderboard prizes." />
      <Tabs
        tabs={[
          { key: 'codes', label: 'Bonus codes' },
          { key: 'leaderboard', label: 'Leaderboard prizes history' },
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'codes' ? <BonusCodes /> : <LeaderboardHistory />}
    </div>
  );
}
