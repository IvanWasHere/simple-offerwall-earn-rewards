import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAsync, useDebounced } from '../hooks';
import type { AuditRow, FraudEvent, FraudRule, Paginated, WhitelistRow } from '../types';
import { dt, truthy } from '../format';
import { DataTable, Pagination, type Column } from '../components/Table';
import { Alert, Badge, Card, ErrorBox, Field, PageHeader, StatusBadge, Toggle } from '../components/ui';
import { Tabs } from '../components/Tabs';
import { Modal } from '../components/Modal';
import { JsonView, parseJson } from '../components/JsonView';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

const SCOPES = ['signup', 'login', 'postback', 'payout', 'ticket'];
const ACTIONS = ['block', 'flag', 'review', 'void'];
const ACTION_TONES: Record<string, 'red' | 'amber' | 'blue' | 'purple'> = { block: 'red', void: 'purple', review: 'amber', flag: 'blue' };
const OPS = ['==', '!=', '>', '>=', '<', '<=', 'in', 'not_in', 'contains'];

const SAMPLE_CONTEXT: Record<string, unknown> = {
  signup: { country_code: 'US', ip_is_vpn: false, duplicate_fp_30d: false, duplicate_ip_30d: false },
  login: { country_code: 'US', ip_is_vpn: false },
  postback: { user: { pending_today_usd: 12.5, lifetime_earned: 40, country_code: 'US' }, device: { is_banned: false }, ip_is_vpn: false },
  payout: { user: { age_days: 3, country_code: 'RU', lifetime_earned: 120 } },
  ticket: { user: { tickets_granted_last_30d: 2 } },
};

/** Light client-side validation of the §8.4 expression tree (server re-validates). */
function validateExpr(e: unknown, path = 'expression'): string | null {
  if (!e || typeof e !== 'object' || Array.isArray(e)) return `${path} must be an object`;
  const o = e as Record<string, unknown>;
  for (const k of ['and', 'or'] as const) {
    if (k in o) {
      if (!Array.isArray(o[k]) || !(o[k] as unknown[]).length) return `${path}.${k} must be a non-empty array`;
      for (let i = 0; i < (o[k] as unknown[]).length; i++) {
        const err = validateExpr((o[k] as unknown[])[i], `${path}.${k}[${i}]`);
        if (err) return err;
      }
      return null;
    }
  }
  if ('not' in o) return validateExpr(o.not, `${path}.not`);
  if (typeof o.field !== 'string' || !o.field) return `${path}.field is required`;
  if (typeof o.op !== 'string' || !OPS.includes(o.op)) return `${path}.op must be one of ${OPS.join(' ')}`;
  return null;
}

function describe(e: unknown): string {
  if (!e || typeof e !== 'object') return String(e);
  const o = e as Record<string, unknown>;
  if (Array.isArray(o.and)) return '(' + o.and.map(describe).join(' AND ') + ')';
  if (Array.isArray(o.or)) return '(' + o.or.map(describe).join(' OR ') + ')';
  if ('not' in o) return 'NOT ' + describe(o.not);
  return `${String(o.field)} ${String(o.op)} ${JSON.stringify(o.value)}`;
}

function RuleEditor({ rule, onClose, onSaved }: { rule: FraudRule | 'new' | null; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const [name, setName] = useState('');
  const [scope, setScope] = useState('signup');
  const [action, setAction] = useState('flag');
  const [enabled, setEnabled] = useState(true);
  const [expr, setExpr] = useState('');
  const [ctx, setCtx] = useState('');
  const [testResult, setTestResult] = useState<boolean | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (!rule) return;
    if (rule === 'new') {
      setName('');
      setScope('signup');
      setAction('flag');
      setEnabled(true);
      setExpr(JSON.stringify({ field: 'country_code', op: '==', value: 'XX' }, null, 2));
      setCtx(JSON.stringify(SAMPLE_CONTEXT.signup, null, 2));
    } else {
      setName(rule.name);
      setScope(rule.scope);
      setAction(rule.action);
      setEnabled(truthy(rule.is_enabled));
      setExpr(JSON.stringify(rule.expression, null, 2));
      setCtx(JSON.stringify(SAMPLE_CONTEXT[rule.scope] || {}, null, 2));
    }
    setTestResult(null);
  }, [rule]);
  if (!rule) return null;
  const [exprVal, exprErr] = parseJson(expr);
  const exprInvalid = exprErr || validateExpr(exprVal);
  const [ctxVal, ctxErr] = parseJson(ctx);

  const test = async () => {
    try {
      const r = await api.post<{ matches: boolean }>('/admin/fraud/rules/test', { expression: exprVal, context: ctxVal });
      setTestResult(r.matches);
    } catch (e) {
      toast.error(e);
    }
  };
  const save = async () => {
    setBusy(true);
    try {
      const body = { name: name.trim(), scope, action, is_enabled: enabled, expression: exprVal };
      if (rule === 'new') await api.post('/admin/fraud/rules', body);
      else await api.put(`/admin/fraud/rules/${rule.id}`, body);
      toast.success('Rule saved.');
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
      size="lg"
      onClose={onClose}
      title={rule === 'new' ? 'New fraud rule' : `Edit rule #${rule.id}`}
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || !name.trim() || !!exprInvalid} onClick={save}>
            Save rule
          </button>
        </>
      }
    >
      <div className="sow-form-grid">
        <Field label="Name" required wide>
          <input type="text" maxLength={120} value={name} onChange={(e) => setName(e.target.value)} autoFocus />
        </Field>
        <Field label="Scope">
          <select
            value={scope}
            onChange={(e) => {
              setScope(e.target.value);
              setCtx(JSON.stringify(SAMPLE_CONTEXT[e.target.value] || {}, null, 2));
            }}
          >
            {SCOPES.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </Field>
        <Field label="Action">
          <select value={action} onChange={(e) => setAction(e.target.value)}>
            {ACTIONS.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </Field>
        <div className="sow-field">
          <Toggle checked={enabled} onChange={setEnabled} label="Enabled" />
        </div>
      </div>
      <div className="sow-grid sow-grid--2">
        <Field label="Expression (JSON)" hint={exprInvalid ? <span className="sow-error-text">{exprInvalid}</span> : <span>Valid · {describe(exprVal)}</span>} wide>
          <textarea rows={12} className={`sow-mono sow-code-area${exprInvalid ? ' is-invalid' : ''}`} value={expr} onChange={(e) => (setExpr(e.target.value), setTestResult(null))} spellCheck={false} />
        </Field>
        <Field label="Test against sample context (JSON)" hint={ctxErr ? <span className="sow-error-text">{ctxErr}</span> : 'Dot-paths like user.age_days read nested keys.'} wide>
          <textarea rows={12} className="sow-mono sow-code-area" value={ctx} onChange={(e) => (setCtx(e.target.value), setTestResult(null))} spellCheck={false} />
        </Field>
      </div>
      <p className="sow-small sow-muted">
        Leaves: <code>{'{"field","op","value"}'}</code> with ops {OPS.join(' ')}; combine with <code>{'{"and":[…]}'}</code> / <code>{'{"or":[…]}'}</code>.
      </p>
      <div className="sow-row">
        <button className="sow-btn" disabled={!!exprInvalid || !!ctxErr} onClick={test}>
          Test
        </button>
        {testResult !== null && (testResult ? <Badge tone="red">matches — action "{action}" would apply</Badge> : <Badge tone="green">no match</Badge>)}
      </div>
    </Modal>
  );
}

function Rules() {
  const toast = useToast();
  const { confirm } = useDialogs();
  const rules = useAsync(() => api.get<FraudRule[]>('/admin/fraud/rules'), []);
  const [editing, setEditing] = useState<FraudRule | 'new' | null>(null);

  const toggle = async (r: FraudRule, v: boolean) => {
    try {
      const nr = await api.put<FraudRule>(`/admin/fraud/rules/${r.id}`, { is_enabled: v });
      rules.setData((l) => (l ? l.map((x) => (String(x.id) === String(r.id) ? nr : x)) : l));
    } catch (e) {
      toast.error(e);
    }
  };
  const del = async (r: FraudRule) => {
    if (!(await confirm({ title: `Delete rule "${r.name}"?`, message: 'This cannot be undone. Consider disabling it instead.', danger: true, confirmLabel: 'Delete' }))) return;
    try {
      await api.del(`/admin/fraud/rules/${r.id}`);
      toast.success('Rule deleted.');
      rules.reload();
    } catch (e) {
      toast.error(e);
    }
  };

  const columns: Column<FraudRule>[] = [
    { key: 'on', header: 'On', render: (r) => <Toggle checked={truthy(r.is_enabled)} onChange={(v) => toggle(r, v)} /> },
    { key: 'name', header: 'Name', render: (r) => <span className="sow-strong">{r.name}</span> },
    { key: 'scope', header: 'Scope', render: (r) => <Badge>{r.scope}</Badge> },
    { key: 'action', header: 'Action', render: (r) => <Badge tone={ACTION_TONES[r.action] || 'grey'}>{r.action}</Badge> },
    { key: 'expr', header: 'Expression', className: 'sow-wrap', render: (r) => <code className="sow-small">{describe(r.expression)}</code> },
    { key: 'upd', header: 'Updated', render: (r) => dt(r.updated_at) },
    {
      key: 'act',
      header: '',
      render: (r) => (
        <div className="sow-row sow-row--tight">
          <button className="sow-btn sow-btn--xs" onClick={() => setEditing(r)}>
            Edit
          </button>
          <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => del(r)}>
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
          + New rule
        </button>
        <span className="sow-muted sow-small">Rules are evaluated per scope; the strongest matching action wins. Global switch: Settings → Fraud.</span>
      </div>
      <ErrorBox error={rules.error} onRetry={rules.reload} />
      <DataTable columns={columns} rows={rules.data || []} rowKey={(r) => String(r.id)} loading={rules.loading} onRowClick={setEditing} empty="No rules." />
      <RuleEditor rule={editing} onClose={() => setEditing(null)} onSaved={rules.reload} />
    </>
  );
}

const EVENT_TYPES = [
  'signup_blocked', 'login_blocked', 'duplicate_fp', 'duplicate_ip', 'vpn_detected', 'velocity_breach', 'chargeback', 'manual_ban', 'manual_unban',
  'postback_ip_blocked', 'postback_signature_failed', 'postback_blocked', 'postback_unknown_user', 'postback_unmapped_chargeback', 'unexpected_device',
  'negative_balance', 'rule_match', 'shoutbox_rate_limited', 'shoutbox_muted', 'manual_credit', 'payout_blocked', 'ticket_flagged',
];

function Events() {
  const [f, setF] = useState({ event_type: '', severity: '', user_id: '', ip: '', hide_info: true });
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(50);
  const [open, setOpen] = useState<Set<string>>(new Set());
  const q = useDebounced(f);
  const list = useAsync(() => api.get<Paginated<FraudEvent>>('/admin/fraud/events', { ...q, page, per_page: perPage }), [JSON.stringify(q), page, perPage]);
  const set = (k: keyof typeof f, v: string | boolean) => (setF((s) => ({ ...s, [k]: v })), setPage(1));
  const columns: Column<FraudEvent>[] = [
    { key: 'at', header: 'When', render: (e) => dt(e.created_at) },
    { key: 'type', header: 'Event', render: (e) => <code>{e.event_type}</code> },
    { key: 'sev', header: 'Severity', render: (e) => <StatusBadge status={e.severity} /> },
    { key: 'user', header: 'User', render: (e) => (e.user_id ? <Link to={`/users/${e.user_id}`}>#{String(e.user_id)}</Link> : '—') },
    { key: 'ip', header: 'IP', render: (e) => (e.ip ? <button className="sow-linkbtn" onClick={() => set('ip', e.ip || '')}>{e.ip}</button> : '—') },
    { key: 'rule', header: 'Rule', render: (e) => (e.rule_id ? `#${e.rule_id}` : '—') },
    {
      key: 'detail',
      header: 'Detail',
      render: (e) =>
        e.detail ? (
          <button className="sow-btn sow-btn--xs" onClick={() => setOpen((s) => { const n = new Set(s); const k = String(e.id); if (n.has(k)) n.delete(k); else n.add(k); return n; })}>
            {open.has(String(e.id)) ? 'Hide' : 'JSON'}
          </button>
        ) : (
          '—'
        ),
    },
  ];
  return (
    <>
      <div className="sow-toolbar">
        <select value={f.event_type} onChange={(e) => set('event_type', e.target.value)} aria-label="Event type">
          <option value="">All event types</option>
          {EVENT_TYPES.map((t) => (
            <option key={t}>{t}</option>
          ))}
        </select>
        <select value={f.severity} onChange={(e) => set('severity', e.target.value)} aria-label="Severity">
          <option value="">All severities</option>
          <option value="info">info</option>
          <option value="warning">warning</option>
          <option value="critical">critical</option>
        </select>
        <input type="number" className="sow-input-sm" placeholder="User ID" value={f.user_id} onChange={(e) => set('user_id', e.target.value)} />
        <input type="text" className="sow-input-sm" placeholder="IP" value={f.ip} onChange={(e) => set('ip', e.target.value)} />
        <label className="sow-check">
          <input type="checkbox" checked={f.hide_info} onChange={(e) => set('hide_info', e.target.checked)} /> Hide info
        </label>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable columns={columns} rows={list.data?.items || []} rowKey={(e) => String(e.id)} loading={list.loading} expanded={(e) => (open.has(String(e.id)) ? <JsonView value={e.detail} maxHeight={260} /> : null)} empty="No events." />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}
    </>
  );
}

function Whitelist() {
  const toast = useToast();
  const list = useAsync(() => api.get<WhitelistRow[]>('/admin/fraud/whitelist-ips'), []);
  const [busy, setBusy] = useState('');
  const refresh = async (network?: string) => {
    setBusy(network || '*');
    try {
      const r = await api.post<Record<string, { ok: boolean; ips: string[]; message?: string }>>('/admin/fraud/refresh-whitelist', {}, network ? { network } : undefined);
      const ok = Object.entries(r).filter(([, v]) => v.ok).map(([k]) => k);
      const no = Object.entries(r).filter(([, v]) => !v.ok).map(([k]) => k);
      if (ok.length) toast.success(`Refreshed: ${ok.join(', ')}`);
      if (no.length) toast.info(`No refresh source / kept current list: ${no.join(', ')}`);
      list.reload();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  return (
    <>
      <div className="sow-toolbar">
        <button className="sow-btn" disabled={!!busy} onClick={() => refresh()}>
          {busy === '*' ? 'Refreshing…' : 'Refresh all'}
        </button>
        <span className="sow-muted sow-small">Postbacks from IPs outside a network's list are rejected (unless a signature is enforced and the list is empty).</span>
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <div className="sow-grid sow-grid--2">
        {(list.data || []).map((w) => (
          <Card
            key={w.network}
            title={
              <span>
                {w.display_name} <code className="sow-small">{w.network}</code>
              </span>
            }
            actions={
              <>
                <Link className="sow-btn sow-btn--xs" to={`/networks/${w.network}`}>
                  Edit
                </Link>
                <button className="sow-btn sow-btn--xs" disabled={!!busy} onClick={() => refresh(w.network)}>
                  {busy === w.network ? '…' : 'Refresh'}
                </button>
              </>
            }
          >
            <p className="sow-small sow-muted">
              {w.custom ? <Badge tone="purple">custom list</Badge> : <Badge>adapter default</Badge>} refreshed {dt(w.refreshed_at)}
            </p>
            {w.ips.length ? (
              <div className="sow-iplist">
                {w.ips.map((ip) => (
                  <code key={ip}>{ip}</code>
                ))}
              </div>
            ) : (
              <span className="sow-muted">No IPs (signature-only).</span>
            )}
          </Card>
        ))}
      </div>
    </>
  );
}

function Audit() {
  const [f, setF] = useState({ action: '', target_type: '', target_id: '' });
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(50);
  const [open, setOpen] = useState<Set<string>>(new Set());
  const q = useDebounced(f);
  const list = useAsync(() => api.get<Paginated<AuditRow>>('/admin/audit-log', { ...q, page, per_page: perPage }), [JSON.stringify(q), page, perPage]);
  const set = (k: keyof typeof f, v: string) => (setF((s) => ({ ...s, [k]: v })), setPage(1));
  const columns: Column<AuditRow>[] = [
    { key: 'at', header: 'When', render: (a) => dt(a.created_at) },
    { key: 'actor', header: 'Actor', render: (a) => `${a.actor_type}${a.actor_id ? ' #' + a.actor_id : ''}` },
    { key: 'action', header: 'Action', render: (a) => <button className="sow-linkbtn" onClick={() => set('action', a.action)}><code>{a.action}</code></button> },
    {
      key: 'target',
      header: 'Target',
      render: (a) =>
        a.target_type ? (
          a.target_type === 'user' && a.target_id ? (
            <Link to={`/users/${a.target_id}`}>user #{String(a.target_id)}</Link>
          ) : (
            `${a.target_type}${a.target_id ? ' #' + a.target_id : ''}`
          )
        ) : (
          '—'
        ),
    },
    {
      key: 'detail',
      header: 'Detail',
      render: (a) =>
        a.detail ? (
          <button className="sow-btn sow-btn--xs" onClick={() => setOpen((s) => { const n = new Set(s); const k = String(a.id); if (n.has(k)) n.delete(k); else n.add(k); return n; })}>
            {open.has(String(a.id)) ? 'Hide' : 'JSON'}
          </button>
        ) : (
          '—'
        ),
    },
  ];
  return (
    <>
      <div className="sow-toolbar">
        <input type="text" placeholder="Action (exact, e.g. user_blocked)" value={f.action} onChange={(e) => set('action', e.target.value)} />
        <select value={f.target_type} onChange={(e) => set('target_type', e.target.value)} aria-label="Target type">
          <option value="">All targets</option>
          {['user', 'transaction', 'payout', 'provider', 'fraud_rule', 'settings', 'ticket', 'shoutbox', 'daily_stats'].map((t) => (
            <option key={t}>{t}</option>
          ))}
        </select>
        <input type="number" className="sow-input-sm" placeholder="Target ID" value={f.target_id} disabled={!f.target_type} onChange={(e) => set('target_id', e.target.value)} />
      </div>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable columns={columns} rows={list.data?.items || []} rowKey={(a) => String(a.id)} loading={list.loading} expanded={(a) => (open.has(String(a.id)) ? <JsonView value={a.detail} maxHeight={260} /> : null)} empty="No audit entries." />
      {list.data && <Pagination page={page} perPage={perPage} total={list.data.total} onPage={setPage} onPerPage={(n) => (setPerPage(n), setPage(1))} />}
    </>
  );
}

export function FraudPage() {
  const [tab, setTab] = useState('rules');
  return (
    <div className="sow-page">
      <PageHeader title="Fraud" subtitle="Rules engine (§8.4), fraud event log, postback IP whitelists and the admin audit log." />
      <Alert tone="info">
        Seeded rules cover VPN signups, duplicate fingerprints/IPs, high pending USD, banned devices, young accounts, blacklisted countries and repeat ticket claimers.
      </Alert>
      <Tabs
        tabs={[
          { key: 'rules', label: 'Rules' },
          { key: 'events', label: 'Events' },
          { key: 'whitelist', label: 'Whitelist IPs' },
          { key: 'audit', label: 'Audit log' },
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'rules' && <Rules />}
      {tab === 'events' && <Events />}
      {tab === 'whitelist' && <Whitelist />}
      {tab === 'audit' && <Audit />}
    </div>
  );
}
