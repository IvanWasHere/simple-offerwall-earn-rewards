import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage } from '../api';
import type { ShoutMessage, ShoutboxSettings } from '../types';
import { dt } from '../format';
import { useAsync, useDebounced } from '../hooks';
import { Badge, Card, ErrorBox, Field, PageHeader, Spinner, Toggle } from '../components/ui';
import { useToast } from '../components/Toast';
import { MuteModal } from './userDialogs';

function SettingsForm() {
  const toast = useToast();
  const res = useAsync(() => api.get<ShoutboxSettings>('/admin/shoutbox/settings'), []);
  const [f, setF] = useState<ShoutboxSettings | null>(null);
  const [prof, setProf] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (res.data) {
      setF(res.data);
      setProf((res.data.shoutbox_profanity_list || []).join('\n'));
    }
  }, [res.data]);
  if (!f) return res.error ? <ErrorBox error={res.error} onRetry={res.reload} /> : <Spinner />;
  const set = <K extends keyof ShoutboxSettings>(k: K, v: ShoutboxSettings[K]) => setF((s) => (s ? { ...s, [k]: v } : s));
  const errs: string[] = [];
  if (!(f.shoutbox_min_days >= 0 && f.shoutbox_min_days <= 365)) errs.push('Min account age must be 0–365 days.');
  if (!(f.shoutbox_min_lifetime_earned_usd >= 0)) errs.push('Min earnings must be ≥ 0.');
  if (!(f.shoutbox_rate_per_hour >= 1 && f.shoutbox_rate_per_hour <= 100)) errs.push('Rate must be 1–100 per hour.');
  if (!(f.shoutbox_max_length >= 1 && f.shoutbox_max_length <= 280)) errs.push('Max length must be 1–280.');
  const save = async () => {
    setBusy(true);
    try {
      const r = await api.put<ShoutboxSettings>('/admin/shoutbox/settings', { ...f, shoutbox_profanity_list: prof });
      res.setData(r);
      toast.success('Shoutbox settings saved.');
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  const num = (v: string) => (v === '' ? NaN : Number(v));
  return (
    <Card title="Settings">
      <div className="sow-stack">
        <Toggle checked={f.shoutbox_enabled} onChange={(v) => set('shoutbox_enabled', v)} label="Shoutbox enabled" />
        <Field label="Min. account age (days)" hint="0–365">
          <input type="number" min={0} max={365} value={Number.isNaN(f.shoutbox_min_days) ? '' : f.shoutbox_min_days} onChange={(e) => set('shoutbox_min_days', num(e.target.value))} />
        </Field>
        <Field label="Min. lifetime earnings (USD)" hint="≥ 0">
          <input type="number" min={0} step="0.01" value={Number.isNaN(f.shoutbox_min_lifetime_earned_usd) ? '' : f.shoutbox_min_lifetime_earned_usd} onChange={(e) => set('shoutbox_min_lifetime_earned_usd', num(e.target.value))} />
        </Field>
        <Field label="Posts per user per hour" hint="1–100">
          <input type="number" min={1} max={100} value={Number.isNaN(f.shoutbox_rate_per_hour) ? '' : f.shoutbox_rate_per_hour} onChange={(e) => set('shoutbox_rate_per_hour', num(e.target.value))} />
        </Field>
        <Field label="Max message length" hint="1–280 characters">
          <input type="number" min={1} max={280} value={Number.isNaN(f.shoutbox_max_length) ? '' : f.shoutbox_max_length} onChange={(e) => set('shoutbox_max_length', num(e.target.value))} />
        </Field>
        <Toggle checked={f.shoutbox_block_urls} onChange={(v) => set('shoutbox_block_urls', v)} label="Block messages containing URLs" />
        <Field label="Prohibited words" hint="One word or phrase per line (or comma separated). Matching is case-insensitive and whole-word; each match is shown as “xxx”.">
          <textarea rows={6} value={prof} onChange={(e) => setProf(e.target.value)} />
        </Field>
        {errs.length > 0 && <div className="sow-error-text sow-small">{errs.join(' ')}</div>}
        <button className="sow-btn sow-btn--primary" disabled={busy || errs.length > 0} onClick={save}>
          {busy ? 'Saving…' : 'Save settings'}
        </button>
      </div>
    </Card>
  );
}

export function ShoutboxPage() {
  const toast = useToast();
  const [messages, setMessages] = useState<ShoutMessage[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [hasMore, setHasMore] = useState(true);
  const [userId, setUserId] = useState('');
  const [includeHidden, setIncludeHidden] = useState(true);
  const [muting, setMuting] = useState<ShoutMessage | null>(null);
  const uid = useDebounced(userId);
  const LIMIT = 50;

  const load = async (before?: number) => {
    setLoading(true);
    setError(null);
    try {
      const r = await api.get<{ messages: ShoutMessage[] }>('/admin/shoutbox', { before, user_id: uid, include_hidden: includeHidden ? 1 : 0, limit: LIMIT });
      setMessages((m) => (before ? [...m, ...r.messages] : r.messages));
      setHasMore(r.messages.length >= LIMIT);
    } catch (e) {
      setError(errorMessage(e));
    } finally {
      setLoading(false);
    }
  };
  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [uid, includeHidden]);

  const setHidden = async (m: ShoutMessage, hide: boolean) => {
    try {
      await api.post(`/admin/shoutbox/${m.id}/${hide ? 'hide' : 'unhide'}`);
      setMessages((l) => (includeHidden || !hide ? l.map((x) => (x.id === m.id ? { ...x, is_hidden: hide, hidden_at: hide ? 'now' : null } : x)) : l.filter((x) => x.id !== m.id)));
      toast.success(hide ? 'Message hidden.' : 'Message restored.');
    } catch (e) {
      toast.error(e);
    }
  };

  return (
    <div className="sow-page">
      <PageHeader title="Shoutbox moderation" subtitle="Public chat with earned posting privileges. Hidden messages stay in the database and audit log." />
      <div className="sow-grid sow-grid--sidebar">
        <div>
          <div className="sow-toolbar">
            <input type="number" className="sow-input-sm" placeholder="User ID" value={userId} onChange={(e) => setUserId(e.target.value)} />
            <label className="sow-check">
              <input type="checkbox" checked={includeHidden} onChange={(e) => setIncludeHidden(e.target.checked)} /> Include hidden
            </label>
            <button className="sow-btn sow-btn--sm" onClick={() => load()}>
              Refresh
            </button>
          </div>
          <ErrorBox error={error} onRetry={() => load()} />
          <div className="sow-feed">
            {messages.length === 0 && !loading && <div className="sow-empty">No messages.</div>}
            {messages.map((m) => (
              <div key={m.id} className={`sow-msg${m.is_hidden ? ' is-hidden' : ''}`}>
                <span className="sow-msg__avatar" style={{ background: /^(#[0-9a-f]{3,8}|hsl\(\d{1,3}, ?\d{1,3}%, ?\d{1,3}%\))$/i.test(m.sender_color) ? m.sender_color : undefined }} aria-hidden="true">
                  {(m.sender_name || m.email || '?').charAt(0).toUpperCase()}
                </span>
                <div className="sow-msg__body">
                  <div className="sow-msg__meta">
                    <Link to={`/users/${m.user_id}`} className="sow-strong">
                      {m.sender_name || `User #${m.user_id}`}
                    </Link>
                    <span className="sow-muted">{m.email || `#${m.user_id}`}</span>
                    <span className="sow-muted">· {dt(m.created_at)}</span>
                    {m.is_hidden && <Badge tone="red">hidden{m.hidden_by ? ` by #${m.hidden_by}` : ''}</Badge>}
                  </div>
                  <div className="sow-msg__text">{m.message}</div>
                </div>
                <div className="sow-msg__actions">
                  {m.is_hidden ? (
                    <button className="sow-btn sow-btn--xs" onClick={() => setHidden(m, false)}>
                      Unhide
                    </button>
                  ) : (
                    <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => setHidden(m, true)}>
                      Hide
                    </button>
                  )}
                  <button className="sow-btn sow-btn--xs" onClick={() => setMuting(m)}>
                    Mute user
                  </button>
                </div>
              </div>
            ))}
            {loading && <Spinner />}
            {!loading && hasMore && messages.length > 0 && (
              <button className="sow-btn sow-btn--block" onClick={() => load(messages[messages.length - 1].id)}>
                Load older
              </button>
            )}
          </div>
        </div>
        <SettingsForm />
      </div>
      <MuteModal userId={muting?.user_id ?? null} label={muting?.email || undefined} open={!!muting} onClose={() => setMuting(null)} />
    </div>
  );
}
