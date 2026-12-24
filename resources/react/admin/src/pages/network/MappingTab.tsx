import { useEffect, useState } from 'react';
import { api } from '../../api';
import type { FieldSpec, NetworkDetail, PostbackMap } from '../../types';
import { isPlainObject } from '../../format';
import { Alert, Badge, Card, Field } from '../../components/ui';
import { parseJson } from '../../components/JsonView';
import { useToast } from '../../components/Toast';
import { useDialogs } from '../../components/Dialogs';

type Cast = '' | 'int' | 'float' | 'bool' | 'crc32';
interface Row {
  source: string;
  cast: Cast;
  optional: boolean;
  hasDefault: boolean;
  def: unknown;
}

export function cloneMap(m: PostbackMap | null | undefined): PostbackMap {
  const base: PostbackMap = m && isPlainObject(m) ? JSON.parse(JSON.stringify(m)) : { transport: 'get_query', fields: {} };
  if (!isPlainObject(base.fields)) base.fields = {};
  return base;
}

function specToRow(spec: FieldSpec | undefined): Row {
  if (spec === undefined) return { source: '', cast: '', optional: false, hasDefault: false, def: undefined };
  if (typeof spec === 'string') return { source: spec, cast: '', optional: false, hasDefault: false, def: undefined };
  return {
    source: spec.json ?? spec.param ?? '',
    cast: (spec.cast as Cast) || '',
    optional: !!spec.optional,
    hasDefault: Object.prototype.hasOwnProperty.call(spec, 'default'),
    def: spec.default,
  };
}

function rowToSpec(r: Row, transport: string): FieldSpec | undefined {
  if (!r.source && !r.cast && !r.optional && !r.hasDefault) return undefined;
  const useJson = transport === 'post_json';
  if (!r.cast && !r.optional && !r.hasDefault && !useJson) return r.source;
  const o: Exclude<FieldSpec, string> = useJson ? { json: r.source } : { param: r.source };
  if (r.cast) o.cast = r.cast;
  if (r.optional) o.optional = true;
  if (r.hasDefault) o.default = r.def;
  return o;
}

/** Drop rows with no source and empty optional sections before sending. */
export function cleanMap(m: PostbackMap): PostbackMap {
  const out = cloneMap(m);
  const fields: Record<string, FieldSpec> = {};
  for (const [k, spec] of Object.entries(out.fields)) {
    const r = specToRow(spec);
    if (r.source.trim() === '') continue;
    r.source = r.source.trim();
    const s = rowToSpec(r, out.transport);
    if (s !== undefined) fields[k] = s;
  }
  out.fields = fields;
  if (out.chargeback) {
    const cb = { ...out.chargeback };
    if (Array.isArray(cb.true_values)) cb.true_values = cb.true_values.map((v) => String(v).trim()).filter(Boolean);
    for (const k of ['field', 'prefix', 'reason_field', 'date_field'] as const) if (cb[k] === '') delete cb[k];
    if (cb.true_values && !cb.true_values.length) delete cb.true_values;
    if (cb.value_map && !Object.keys(cb.value_map).length) delete cb.value_map;
    out.chargeback = cb;
  }
  if (out.signature) {
    const sg = { ...out.signature };
    if (Array.isArray(sg.include)) sg.include = sg.include.map((v) => String(v).trim()).filter(Boolean);
    if (sg.type !== 'param_hash') out.signature = { type: 'none' };
    else {
      if (sg.include && !sg.include.length) delete sg.include;
      if (sg.secret_ref === '') delete sg.secret_ref;
      out.signature = sg;
    }
  }
  return out;
}

/** Mirror of PostbackParamMapper::validateMap(). */
export function validateMap(m: unknown, canonical: string[], required: string[]): string[] {
  const errors: string[] = [];
  if (!isPlainObject(m)) return ['map must be a JSON object'];
  const map = m as PostbackMap;
  if (!['get_query', 'post_form', 'post_json'].includes(String(map.transport))) errors.push('transport must be get_query, post_form or post_json');
  if (!isPlainObject(map.fields)) return [...errors, 'fields must be an object'];
  for (const [k, spec] of Object.entries(map.fields)) {
    if (!canonical.includes(k)) errors.push(`unknown canonical field '${k}'`);
    if (typeof spec !== 'string' && !(isPlainObject(spec) && (spec.param !== undefined || spec.json !== undefined))) errors.push(`field '${k}' needs a param name or json path`);
    if (isPlainObject(spec) && spec.cast !== undefined && !['int', 'float', 'bool', 'crc32'].includes(String(spec.cast))) errors.push(`field '${k}' has an unknown cast`);
  }
  for (const r of required) if (!(r in map.fields)) errors.push(`required field '${r}' is not mapped`);
  const cb = map.chargeback;
  if (cb && isPlainObject(cb) && Object.keys(cb).length && !['bool_field', 'value_map', 'prefix', 'negative', 'none'].includes(String(cb.mode))) errors.push('chargeback.mode must be bool_field, value_map, prefix, negative or none');
  const sg = map.signature || { type: 'none' };
  if (!['none', 'param_hash'].includes(String(sg.type ?? 'none'))) errors.push('signature.type must be none or param_hash');
  else if (sg.type === 'param_hash') {
    if (!sg.param) errors.push('signature.param is required');
    if (!['hmac_sha256', 'hmac_sha1', 'sha256', 'sha1', 'md5'].includes(String(sg.algorithm ?? 'hmac_sha256'))) errors.push('signature.algorithm must be hmac_sha256, hmac_sha1, sha256, sha1 or md5');
  }
  return errors;
}

/** Comma-separated list input that keeps its own text while typing. */
function ListInput({ value, onChange, placeholder }: { value: string[] | undefined; onChange: (v: string[]) => void; placeholder?: string }) {
  const joined = (value || []).join(', ');
  const [text, setText] = useState(joined);
  useEffect(() => {
    const parsed = text.split(',').map((s) => s.trim()).filter(Boolean).join(', ');
    if (parsed !== joined) setText(joined);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [joined]);
  return (
    <input
      type="text"
      value={text}
      placeholder={placeholder}
      onChange={(e) => {
        setText(e.target.value);
        onChange(e.target.value.split(',').map((s) => s.trim()).filter(Boolean));
      }}
    />
  );
}

export function MappingTab({ detail, draft, setDraft, onSaved }: { detail: NetworkDetail; draft: PostbackMap; setDraft: (m: PostbackMap) => void; onSaved: (d: NetworkDetail) => void }) {
  const toast = useToast();
  const { confirm } = useDialogs();
  const [view, setView] = useState<'form' | 'json'>('form');
  const [jsonText, setJsonText] = useState('');
  const [busy, setBusy] = useState(false);

  const transport = draft.transport;
  const cb = draft.chargeback || {};
  const sg = draft.signature || { type: 'none' };
  const ack = draft.ack || {};
  const cleaned = cleanMap(draft);
  const errors = validateMap(cleaned, detail.canonical_fields, detail.required_fields);
  const effective = detail.postback_param_map ?? detail.default_postback_map;
  const dirty = JSON.stringify(cleaned) !== JSON.stringify(effective ? cleanMap(effective) : null);
  const isCustom = detail.postback_param_map !== null;
  const secretKeys = detail.schema.filter((f) => f.in === 'credentials').map((f) => f.key);

  const update = (fn: (m: PostbackMap) => void) => {
    const m = cloneMap(draft);
    fn(m);
    setDraft(m);
  };
  const setRow = (field: string, patch: Partial<Row>) =>
    update((m) => {
      const r = { ...specToRow(m.fields[field]), ...patch };
      const s = rowToSpec(r, m.transport);
      if (s === undefined) delete m.fields[field];
      else m.fields[field] = s;
    });
  const setTransport = (t: string) =>
    update((m) => {
      m.transport = t;
      for (const k of Object.keys(m.fields)) {
        const s = rowToSpec(specToRow(m.fields[k]), t);
        if (s === undefined) delete m.fields[k];
        else m.fields[k] = s;
      }
    });
  const setCb = (patch: Record<string, unknown>) => update((m) => (m.chargeback = { ...(m.chargeback || {}), ...patch }));
  const setSg = (patch: Record<string, unknown>) => update((m) => (m.signature = { ...(m.signature || { type: 'none' }), ...patch }));
  const setAck = (patch: Record<string, unknown>) => update((m) => (m.ack = { ...(m.ack || {}), ...patch }));

  const vmEntries = Object.entries(cb.value_map || {});
  const setVm = (entries: [string, boolean][]) => setCb({ value_map: Object.fromEntries(entries) });

  const openJson = () => {
    setJsonText(JSON.stringify(cleaned, null, 2));
    setView('json');
  };
  const [jsonParsed, jsonErr] = view === 'json' ? parseJson(jsonText) : [null, null];
  const jsonValidation = view === 'json' && !jsonErr ? validateMap(jsonParsed, detail.canonical_fields, detail.required_fields) : [];
  const applyJson = () => {
    if (jsonErr || !isPlainObject(jsonParsed)) return;
    setDraft(cloneMap(jsonParsed as PostbackMap));
    setView('form');
  };

  const save = async () => {
    let map = cleaned;
    if (view === 'json') {
      if (jsonErr || !isPlainObject(jsonParsed)) return;
      map = cleanMap(jsonParsed as PostbackMap);
    }
    setBusy(true);
    try {
      const nd = await api.put<NetworkDetail>(`/admin/networks/${detail.code}`, { postback_param_map: map });
      toast.success('Postback mapping saved.');
      onSaved(nd);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  const reset = async () => {
    if (!(await confirm({ title: 'Reset to adapter default?', message: 'The custom mapping is deleted and the adapter default map applies to new postbacks.', danger: true, confirmLabel: 'Reset' }))) return;
    setBusy(true);
    try {
      const nd = await api.put<NetworkDetail>(`/admin/networks/${detail.code}`, { postback_param_map: null });
      toast.success('Mapping reset to the adapter default.');
      onSaved(nd);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  const srcLabel = transport === 'post_json' ? 'JSON dot-path' : 'Incoming param';

  return (
    <div className="sow-stack">
      <div className="sow-row sow-row--wrap sow-row--between">
        <span className="sow-row sow-row--tight">
          {isCustom ? <Badge tone="purple">custom map</Badge> : <Badge>adapter default</Badge>}
          {dirty && <Badge tone="amber">unsaved changes</Badge>}
        </span>
        <span className="sow-row sow-row--tight">
          <button className={`sow-btn sow-btn--sm${view === 'form' ? ' is-active' : ''}`} onClick={() => setView('form')}>
            Form
          </button>
          <button className={`sow-btn sow-btn--sm${view === 'json' ? ' is-active' : ''}`} onClick={openJson}>
            Raw JSON
          </button>
        </span>
      </div>

      {view === 'json' ? (
        <Card title="Raw JSON">
          <textarea rows={24} className="sow-mono sow-code-area" value={jsonText} onChange={(e) => setJsonText(e.target.value)} spellCheck={false} />
          {jsonErr ? <Alert tone="error">Invalid JSON: {jsonErr}</Alert> : jsonValidation.length > 0 && <Alert tone="warning">{jsonValidation.join(' · ')}</Alert>}
          <div className="sow-row">
            <button className="sow-btn" disabled={!!jsonErr} onClick={applyJson}>
              Apply to form
            </button>
          </div>
        </Card>
      ) : (
        <>
          <Card title="Fields">
            <div className="sow-form-grid">
              <Field label="Transport">
                <select value={transport} onChange={(e) => setTransport(e.target.value)}>
                  <option value="get_query">get_query (query string)</option>
                  <option value="post_form">post_form (form body)</option>
                  <option value="post_json">post_json (JSON body, dot-paths)</option>
                </select>
              </Field>
            </div>
            <div className="sow-table-wrap">
              <table className="sow-table sow-table--compact sow-maptable">
                <thead>
                  <tr>
                    <th>Canonical field</th>
                    <th>{srcLabel}</th>
                    <th>Cast</th>
                    <th>Optional</th>
                  </tr>
                </thead>
                <tbody>
                  {detail.canonical_fields.map((f) => {
                    const r = specToRow(draft.fields[f]);
                    const req = detail.required_fields.includes(f);
                    return (
                      <tr key={f} className={req && !r.source ? 'is-invalid' : r.source ? '' : 'is-dim'}>
                        <td>
                          <code>{f}</code>
                          {req && <em className="sow-req" title="Required">*</em>}
                        </td>
                        <td>
                          <input type="text" value={r.source} placeholder={req ? 'required' : '—'} onChange={(e) => setRow(f, { source: e.target.value })} />
                          {r.hasDefault && <span className="sow-muted sow-small"> default: {JSON.stringify(r.def)}</span>}
                        </td>
                        <td>
                          <select value={r.cast} onChange={(e) => setRow(f, { cast: e.target.value as Cast })}>
                            <option value="">none</option>
                            <option value="int">int</option>
                            <option value="float">float</option>
                            <option value="bool">bool</option>
                            <option value="crc32">crc32 (text id → number)</option>
                          </select>
                        </td>
                        <td className="is-center">
                          <input type="checkbox" checked={r.optional} onChange={(e) => setRow(f, { optional: e.target.checked })} aria-label={`${f} optional`} />
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </Card>

          <Card title="Chargeback detection">
            <div className="sow-form-grid">
              <Field label="Mode">
                <select value={String(cb.mode || 'none')} onChange={(e) => setCb({ mode: e.target.value })}>
                  <option value="none">none</option>
                  <option value="bool_field">bool_field — a 1/0 param</option>
                  <option value="value_map">value_map — a type param mapped to true/false</option>
                  <option value="prefix">prefix — transaction id prefix only</option>
                  <option value="negative">negative — negative amount, matched by user, offer and amount</option>
                </select>
              </Field>
              {(cb.mode === 'bool_field' || cb.mode === 'value_map') && (
                <Field label="Field (incoming param)">
                  <input type="text" value={cb.field || ''} onChange={(e) => setCb({ field: e.target.value })} />
                </Field>
              )}
              {cb.mode === 'bool_field' && (
                <Field label="True values" hint="Comma separated">
                  <ListInput value={cb.true_values} onChange={(v) => setCb({ true_values: v })} placeholder="1, true" />
                </Field>
              )}
              {cb.mode && cb.mode !== 'none' && (
                <Field label="Transaction id prefix" hint={cb.mode === 'prefix' ? 'Required for prefix mode' : 'Optional; combined with the mode above (e.g. r-)'}>
                  <input type="text" value={cb.prefix || ''} onChange={(e) => setCb({ prefix: e.target.value })} placeholder="r-" />
                </Field>
              )}
              {cb.mode && cb.mode !== 'none' && (
                <>
                  <Field label="Reason field">
                    <input type="text" value={cb.reason_field || ''} onChange={(e) => setCb({ reason_field: e.target.value })} />
                  </Field>
                  <Field label="Date field">
                    <input type="text" value={cb.date_field || ''} onChange={(e) => setCb({ date_field: e.target.value })} />
                  </Field>
                </>
              )}
            </div>
            {cb.mode === 'value_map' && (
              <div className="sow-vm">
                <div className="sow-field__label">Value map</div>
                {vmEntries.map(([k, v], i) => (
                  <div key={i} className="sow-row">
                    <input type="text" value={k} placeholder="value" onChange={(e) => setVm(vmEntries.map((en, j) => (j === i ? [e.target.value, en[1]] : en)))} />
                    <span>→</span>
                    <select value={v ? 'true' : 'false'} onChange={(e) => setVm(vmEntries.map((en, j) => (j === i ? [en[0], e.target.value === 'true'] : en)))}>
                      <option value="true">chargeback</option>
                      <option value="false">conversion</option>
                    </select>
                    <button className="sow-btn sow-btn--xs" onClick={() => setVm(vmEntries.filter((_, j) => j !== i))}>
                      Remove
                    </button>
                  </div>
                ))}
                <button className="sow-btn sow-btn--xs" onClick={() => setVm([...vmEntries, ['', false]])}>
                  + Add value
                </button>
              </div>
            )}
          </Card>

          <Card title="Signature">
            <div className="sow-form-grid">
              <Field label="Type">
                <select value={String(sg.type || 'none')} onChange={(e) => setSg({ type: e.target.value })}>
                  <option value="none">none (IP whitelist only)</option>
                  <option value="param_hash">param_hash</option>
                </select>
              </Field>
              {sg.type === 'param_hash' && (
                <>
                  <Field label="Hash param" required>
                    <input type="text" value={sg.param || ''} onChange={(e) => setSg({ param: e.target.value })} placeholder="hash" />
                  </Field>
                  <Field label="Algorithm">
                    <select value={String(sg.algorithm || 'hmac_sha256')} onChange={(e) => setSg({ algorithm: e.target.value })}>
                      <option value="hmac_sha256">hmac_sha256</option>
                      <option value="hmac_sha1">hmac_sha1</option>
                      <option value="sha256">sha256</option>
                      <option value="sha1">sha1</option>
                      <option value="md5">md5</option>
                    </select>
                  </Field>
                  <Field label="Secret (credential key)">
                    <input type="text" list={`sow-secret-${detail.code}`} value={sg.secret_ref || ''} onChange={(e) => setSg({ secret_ref: e.target.value })} />
                    <datalist id={`sow-secret-${detail.code}`}>
                      {secretKeys.map((k) => (
                        <option key={k} value={k} />
                      ))}
                    </datalist>
                  </Field>
                  <Field label="Signed fields, in order" hint="Canonical field names, comma separated" wide>
                    <ListInput value={sg.include} onChange={(v) => setSg({ include: v })} placeholder="network_transaction_id, external_identifier, payout_usd" />
                  </Field>
                </>
              )}
            </div>
          </Card>

          <Card title="Acknowledgement">
            <div className="sow-form-grid">
              <Field label="HTTP status">
                <input type="number" value={ack.status ?? 200} onChange={(e) => setAck({ status: e.target.value === '' ? 200 : Number(e.target.value) })} />
              </Field>
              <Field label="Body">
                <input type="text" value={ack.body ?? 'OK'} onChange={(e) => setAck({ body: e.target.value })} />
              </Field>
              <Field label="Content type (optional)">
                <input type="text" value={ack.content_type ?? ''} placeholder="text/plain" onChange={(e) => setAck({ content_type: e.target.value || undefined })} />
              </Field>
            </div>
          </Card>
        </>
      )}

      {view === 'form' && errors.length > 0 && <Alert tone="warning">{errors.join(' · ')}</Alert>}
      <div className="sow-form-actions">
        <button className="sow-btn sow-btn--primary" disabled={busy || (view === 'form' ? errors.length > 0 : !!jsonErr || jsonValidation.length > 0)} onClick={save}>
          {busy ? 'Saving…' : 'Save mapping'}
        </button>
        <button className="sow-btn" disabled={busy || !dirty} onClick={() => setDraft(cloneMap(effective))}>
          Discard changes
        </button>
        <button className="sow-btn sow-btn--danger-ghost" disabled={busy || !isCustom} onClick={reset}>
          Reset to adapter default
        </button>
      </div>
    </div>
  );
}
