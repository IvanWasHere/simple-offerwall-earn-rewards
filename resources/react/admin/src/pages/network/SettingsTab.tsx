import { useEffect, useRef, useState } from 'react';
import { api } from '../../api';
import type { NetworkDetail, SchemaField } from '../../types';
import { asObject, truthy } from '../../format';

/** Display-only fields every network has (shown under "Portal display"). */
const PORTAL_KEYS = ['logo_url', 'bonus_pct', 'hot', 'category', 'description'];
import { Field, Toggle, Alert } from '../../components/ui';
import { ImagePreview } from '../../components/ImagePreview';
import { MediaPicker } from '../../components/MediaPicker';
import { parseJson } from '../../components/JsonView';
import { useToast } from '../../components/Toast';

type Values = Record<string, string | boolean>;

function initialValues(d: NetworkDetail): { creds: Values; extra: Values } {
  const c = asObject(d.values.credentials);
  const x = asObject(d.values.extra);
  const creds: Values = {};
  const extra: Values = {};
  for (const f of d.schema) {
    const src = f.in === 'credentials' ? c : x;
    const raw = src[f.key];
    const target = f.in === 'credentials' ? creds : extra;
    if (f.type === 'bool') target[f.key] = truthy(raw);
    else if (f.type === 'json') target[f.key] = raw === undefined || raw === null || raw === '' ? '' : typeof raw === 'string' ? raw : JSON.stringify(raw, null, 2);
    else target[f.key] = raw === undefined || raw === null ? '' : String(raw);
  }
  return { creds, extra };
}

function encode(f: SchemaField, v: string | boolean): unknown {
  if (f.type === 'bool') return !!v;
  const s = typeof v === 'string' ? v.trim() : '';
  if (f.type === 'number') return s === '' ? '' : Number(s);
  return s;
}

export function SettingsTab({ detail, onSaved }: { detail: NetworkDetail; onSaved: (d: NetworkDetail) => void }) {
  const toast = useToast();
  const [enabled, setEnabled] = useState(detail.is_enabled);
  const [title, setTitle] = useState(detail.display_name);
  const [publicName, setPublicName] = useState(detail.public_name || '');
  const [picking, setPicking] = useState<SchemaField | null>(null);
  const [share, setShare] = useState('');
  const [sort, setSort] = useState('0');
  const [interval, setIntervalSec] = useState('');
  const [vals, setVals] = useState(() => initialValues(detail));
  const [revealed, setRevealed] = useState<Record<string, { value: string; left: number }>>({});
  const [busy, setBusy] = useState(false);
  const timers = useRef<Record<string, number>>({});

  useEffect(() => {
    setEnabled(detail.is_enabled);
    setTitle(detail.display_name);
    setPublicName(detail.public_name || '');
    setShare(detail.reward_share_pct === null ? '' : String(detail.reward_share_pct));
    setSort(String(detail.sort_order));
    setIntervalSec(detail.catalog_refresh_interval_sec === null ? '' : String(detail.catalog_refresh_interval_sec));
    setVals(initialValues(detail));
  }, [detail]);

  useEffect(
    () => () => {
      Object.values(timers.current).forEach((t) => window.clearInterval(t));
    },
    [],
  );

  const setVal = (f: SchemaField, v: string | boolean) =>
    setVals((s) => (f.in === 'credentials' ? { ...s, creds: { ...s.creds, [f.key]: v } } : { ...s, extra: { ...s.extra, [f.key]: v } }));

  const reveal = async (key: string) => {
    try {
      const r = await api.post<{ key: string; value: string; expires_in: number }>(`/admin/networks/${detail.code}/reveal`, { key });
      const secs = r.expires_in || 30;
      setRevealed((m) => ({ ...m, [key]: { value: r.value, left: secs } }));
      window.clearInterval(timers.current[key]);
      timers.current[key] = window.setInterval(() => {
        setRevealed((m) => {
          const cur = m[key];
          if (!cur) return m;
          if (cur.left <= 1) {
            window.clearInterval(timers.current[key]);
            const n = { ...m };
            delete n[key];
            return n;
          }
          return { ...m, [key]: { ...cur, left: cur.left - 1 } };
        });
      }, 1000);
    } catch (e) {
      toast.error(e);
    }
  };

  const jsonErrors: Record<string, string> = {};
  detail.schema.forEach((f) => {
    if (f.type !== 'json') return;
    const v = (f.in === 'credentials' ? vals.creds : vals.extra)[f.key];
    if (typeof v === 'string' && v.trim() !== '') {
      const [, err] = parseJson(v);
      if (err) jsonErrors[f.key] = err;
    }
  });
  const shareNum = share.trim() === '' ? null : Number(share);
  const shareInvalid = shareNum !== null && (!Number.isFinite(shareNum) || shareNum < 0 || shareNum > 100);
  const titleInvalid = title.trim() === '';
  const intervalInvalid = interval.trim() !== '' && (!Number.isFinite(Number(interval)) || Number(interval) < 300);

  const save = async () => {
    const credentials: Record<string, unknown> = {};
    const extra: Record<string, unknown> = {};
    detail.schema.forEach((f) => {
      if (f.in === 'credentials') credentials[f.key] = encode(f, vals.creds[f.key] ?? '');
      else extra[f.key] = encode(f, vals.extra[f.key] ?? '');
    });
    const body: Record<string, unknown> = { display_name: title.trim(), public_name: publicName.trim(), is_enabled: enabled, reward_share_pct: shareNum, sort_order: Number(sort) || 0, credentials, extra };
    if (detail.integration_mode === 'static_api' && interval.trim() !== '') body.catalog_refresh_interval_sec = Number(interval);
    setBusy(true);
    try {
      const nd = await api.put<NetworkDetail>(`/admin/networks/${detail.code}`, body);
      toast.success('Network settings saved.');
      onSaved(nd);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  const renderField = (f: SchemaField) => {
    const v = (f.in === 'credentials' ? vals.creds : vals.extra)[f.key];
    const label = (
      <>
        {f.label} <span className="sow-muted sow-small">({f.key})</span>
      </>
    );
    switch (f.type) {
      case 'bool':
        return (
          <div key={f.key} className="sow-field">
            <Toggle checked={!!v} onChange={(b) => setVal(f, b)} label={label} />
          </div>
        );
      case 'select':
        return (
          <Field key={f.key} label={label} required={f.required}>
            <select value={String(v ?? '')} onChange={(e) => setVal(f, e.target.value)}>
              <option value="">— default —</option>
              {(f.options || []).map((o) => (
                <option key={o} value={o}>
                  {o}
                </option>
              ))}
            </select>
          </Field>
        );
      case 'json':
        return (
          <Field key={f.key} label={label} required={f.required} wide hint={jsonErrors[f.key] ? <span className="sow-error-text">Invalid JSON: {jsonErrors[f.key]}</span> : 'JSON'}>
            <textarea rows={6} className="sow-mono" value={String(v ?? '')} placeholder={f.placeholder} onChange={(e) => setVal(f, e.target.value)} />
          </Field>
        );
      case 'secret': {
        const r = revealed[f.key];
        return (
          <Field key={f.key} label={label} required={f.required} wide hint="Stored encrypted. The masked value is kept unless you type a new one.">
            <div className="sow-input-group">
              <input type="text" autoComplete="off" className="sow-mono" value={String(v ?? '')} placeholder={f.placeholder} onChange={(e) => setVal(f, e.target.value)} onFocus={(e) => /\*{4,}/.test(e.target.value) && e.target.select()} />
              <button type="button" className="sow-btn" onClick={() => reveal(f.key)} disabled={!v}>
                Reveal
              </button>
            </div>
            {r && (
              <span className="sow-revealed">
                <code>{r.value || '(empty)'}</code> <span className="sow-muted">hides in {r.left}s</span>
              </span>
            )}
          </Field>
        );
      }
      default: {
        return (
          <Field key={f.key} label={label} required={f.required} wide={f.type === 'text'}>
            <div className="sow-input-group">
              {f.key === 'logo_url' && <ImagePreview url={String(v ?? '')} alt="Logo preview" />}
              <input type={f.type === 'number' ? 'number' : 'text'} step="any" value={String(v ?? '')} placeholder={f.placeholder} onChange={(e) => setVal(f, e.target.value)} />
              {f.key === 'logo_url' && (
                <>
                  <button type="button" className="sow-btn" onClick={(e) => (e.preventDefault(), setPicking(f))}>
                    Media library
                  </button>
                  {v && (
                    <button type="button" className="sow-btn sow-btn--ghost" title="Remove image" onClick={(e) => (e.preventDefault(), setVal(f, ''))}>
                      Remove
                    </button>
                  )}
                </>
              )}
            </div>
          </Field>
        );
      }
    }
  };

  const creds = detail.schema.filter((f) => f.in === 'credentials');
  const extras = detail.schema.filter((f) => f.in === 'extra' && !PORTAL_KEYS.includes(f.key));
  const portal = detail.schema.filter((f) => f.in === 'extra' && PORTAL_KEYS.includes(f.key)).sort((a, b) => PORTAL_KEYS.indexOf(a.key) - PORTAL_KEYS.indexOf(b.key));

  return (
    <div>
      {!detail.is_configured && <Alert tone="info">Fill in the required fields (*) before enabling this network.</Alert>}
      <div className="sow-form-grid">
        <Field label="Title" required wide hint="Name of this network in the admin.">
          <input type="text" maxLength={120} value={title} onChange={(e) => setTitle(e.target.value)} className={titleInvalid ? 'is-invalid' : ''} />
        </Field>
        <Field label="Public name" wide hint="Name shown to users: on wall tiles and as “Provider” in the offer details. Empty = the title.">
          <input type="text" maxLength={120} value={publicName} placeholder={title} onChange={(e) => setPublicName(e.target.value)} />
        </Field>
        <div className="sow-field">
          <Toggle checked={enabled} onChange={setEnabled} label="Enabled" />
          <span className="sow-field__hint">Disabled networks are hidden from users and their postback URL answers 410.</span>
        </div>
        <Field label="Reward share %" hint={`Empty = global default (${detail.effective_reward_share_pct}% effective now).`}>
          <input type="number" min={0} max={100} step="0.01" value={share} onChange={(e) => setShare(e.target.value)} className={shareInvalid ? 'is-invalid' : ''} />
        </Field>
        <Field label="Sort order" hint="Card order in the user portal.">
          <input type="number" value={sort} onChange={(e) => setSort(e.target.value)} />
        </Field>
        {detail.integration_mode === 'static_api' && (
          <Field label="Catalog refresh interval (s)" hint="Minimum 300 seconds; default 600.">
            <input type="number" min={300} value={interval} onChange={(e) => setIntervalSec(e.target.value)} className={intervalInvalid ? 'is-invalid' : ''} />
          </Field>
        )}
      </div>
      {creds.length > 0 && (
        <>
          <h4>Credentials</h4>
          <div className="sow-form-grid">{creds.map(renderField)}</div>
        </>
      )}
      {extras.length > 0 && (
        <>
          <h4>Options</h4>
          <div className="sow-form-grid">{extras.map(renderField)}</div>
        </>
      )}
      {portal.length > 0 && (
        <>
          <h4>Portal display</h4>
          <div className="sow-form-grid">{portal.map(renderField)}</div>
        </>
      )}
      <div className="sow-form-actions">
        <button className="sow-btn sow-btn--primary" disabled={busy || titleInvalid || shareInvalid || intervalInvalid || Object.keys(jsonErrors).length > 0} onClick={save}>
          {busy ? 'Saving…' : 'Save settings'}
        </button>
      </div>
      <MediaPicker
        open={!!picking}
        title="Choose the offerwall image"
        onClose={() => setPicking(null)}
        onSelect={(m) => {
          if (picking) setVal(picking, m.url);
          setPicking(null);
        }}
      />
    </div>
  );
}
