import { useEffect, useState } from 'react';
import { api } from '../../api';
import type { NetworkDetail, PostbackMap, TestPostbackResult } from '../../types';
import { money4 } from '../../format';
import { Alert, Badge, Card, Field, KV } from '../../components/ui';
import { JsonView, parseJson } from '../../components/JsonView';
import { useToast } from '../../components/Toast';
import { cleanMap } from './MappingTab';

const RESULT_TONES: Record<string, 'green' | 'red' | 'amber' | 'blue' | 'grey'> = { DRY_RUN: 'green', OK: 'green', BLOCKED: 'red', INVALID: 'red', USER_NOT_FOUND: 'amber', ALREADY_PROCESSED: 'amber', NO_ORIGINAL_TX: 'amber', VOIDED: 'red', CHARGED_BACK: 'blue' };

export function TestTab({ detail, draft }: { detail: NetworkDetail; draft: PostbackMap | null }) {
  const toast = useToast();
  const [payload, setPayload] = useState('');
  const [useDraft, setUseDraft] = useState(false);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<TestPostbackResult | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const reset = () => setPayload(JSON.stringify(Array.isArray(detail.sample_postback) ? {} : detail.sample_postback, null, 2));
  useEffect(reset, [detail.code]); // eslint-disable-line react-hooks/exhaustive-deps

  const [, parseErr] = parseJson(payload);
  const run = async () => {
    setBusy(true);
    setErr(null);
    setResult(null);
    try {
      // Valid JSON is sent as an object; anything else (e.g. a query string) is sent raw and parsed server-side.
      const body: Record<string, unknown> = { payload: parseErr ? payload : JSON.parse(payload) };
      if (useDraft && draft) body.map = cleanMap(draft);
      setResult(await api.post<TestPostbackResult>(`/admin/networks/${detail.code}/test-postback`, body));
    } catch (e) {
      setErr(e instanceof Error ? e.message : String(e));
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  const r = result?.result;
  const num = (k: string) => (r && typeof r[k] === 'number' ? (r[k] as number) : null);
  const rest = r ? Object.fromEntries(Object.entries(r).filter(([k]) => !['status', 'normalized', 'reward_usd', 'balance_delta', 'pending_delta', 'decision', 'user_id', 'reward_share_pct', 'hold_reason', 'would'].includes(k))) : {};

  return (
    <div className="sow-stack">
      <Alert tone="info">Dry run: the payload goes through the mapper and the full postback pipeline, but no transaction is written. An audit-log entry is.</Alert>
      <Field label="Payload" hint={parseErr ? 'Not JSON — will be sent as a query string (e.g. transaction_id=…&external_identifier=…).' : 'JSON object of incoming params / body.'} wide>
        <textarea rows={12} className="sow-mono sow-code-area" value={payload} onChange={(e) => setPayload(e.target.value)} spellCheck={false} />
      </Field>
      <div className="sow-row sow-row--wrap">
        <button className="sow-btn sow-btn--primary" disabled={busy || !payload.trim()} onClick={run}>
          {busy ? 'Running…' : 'Run test postback'}
        </button>
        <button className="sow-btn" onClick={reset}>
          Reset to sample
        </button>
        <label className="sow-check">
          <input type="checkbox" checked={useDraft} onChange={(e) => setUseDraft(e.target.checked)} /> Use the unsaved mapping from the "Postback mapping" tab
        </label>
      </div>
      {err && <Alert tone="error">{err}</Alert>}
      {result && r && (
        <div className="sow-grid sow-grid--2">
          <Card title="Result">
            <KV
              items={[
                ['Status', <Badge tone={RESULT_TONES[r.status] || 'grey'}>{r.status}</Badge>],
                ['Would', r.would ? String(r.would) : null],
                ['User', r.user_id !== undefined ? `#${String(r.user_id)}` : null],
                ['Reward (USD)', num('reward_usd') !== null ? money4(num('reward_usd')) : null],
                ['Reward share', r.reward_share_pct !== undefined ? `${String(r.reward_share_pct)}%` : null],
                ['Balance delta', num('balance_delta') !== null ? money4(num('balance_delta')) : null],
                ['Pending delta', num('pending_delta') !== null ? money4(num('pending_delta')) : null],
                ['Hold reason', r.hold_reason ? String(r.hold_reason) : null],
                [
                  'Signature',
                  result.signature_valid === null ? <span className="sow-muted">not checked (type none)</span> : result.signature_valid ? <Badge tone="green">valid</Badge> : <Badge tone="red">invalid</Badge>,
                ],
                [
                  'Your IP whitelisted',
                  <span>
                    {result.ip_whitelisted ? <Badge tone="green">yes</Badge> : <Badge tone="amber">no</Badge>} <code>{result.ip}</code>
                  </span>,
                ],
              ]}
            />
            <h4>Fraud decisions</h4>
            <JsonView value={r.decision ?? []} maxHeight={200} />
            {Object.keys(rest).length > 0 && (
              <>
                <h4>Other detail</h4>
                <JsonView value={rest} maxHeight={200} />
              </>
            )}
          </Card>
          <Card title="NormalizedPostback">
            <table className="sow-table sow-table--compact">
              <tbody>
                {Object.entries(result.normalized).map(([k, v]) => (
                  <tr key={k} className={v === null || v === '' ? 'is-dim' : ''}>
                    <td>
                      <code>{k}</code>
                      {detail.required_fields.includes(k) && <em className="sow-req">*</em>}
                    </td>
                    <td className="sow-break">{v === null ? <span className="sow-muted">null</span> : typeof v === 'object' ? JSON.stringify(v) : String(v)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        </div>
      )}
    </div>
  );
}
