import { useEffect, useState } from 'react';
import { api } from '../../api';
import type { NetworkDetail, NetworkSummary } from '../../types';
import { dt } from '../../format';
import { Alert, Card, CopyButton, Field } from '../../components/ui';
import { useToast } from '../../components/Toast';
import { useDialogs } from '../../components/Dialogs';

/** Appendix C.3 callback URL template for ayeT-Studios placements. */
const AYET_PARAMS: [string, string][] = [
  ['transaction_id', 'transaction_id'],
  ['external_identifier', 'external_identifier'],
  ['payout_usd', 'payout_usd'],
  ['currency_amount', 'currency_amount'],
  ['currency_identifier', 'currency_identifier'],
  ['is_chargeback', 'is_chargeback'],
  ['chargeback_reason', 'chargeback_reason'],
  ['chargeback_date', 'chargeback_date'],
  ['callback_type', 'callback_type'],
  ['callback_ts', 'callback_ts'],
  ['click_date', 'click_date'],
  ['offer_id', 'offer_id'],
  ['offer_name', 'offer_name_sanitized'],
  ['adslot_id', 'adslot_id'],
  ['sub_id', 'sub_id'],
  ['placement_identifier', 'placement_identifier'],
  ['ip', 'ip'],
  ['device_uuid', 'device_uuid'],
  ['device_make', 'device_make'],
  ['device_model', 'device_model'],
  ['advertising_id', 'advertising_id'],
  ['custom_1', 'custom_1'],
  ['custom_2', 'custom_2'],
  ['custom_3', 'custom_3'],
  ['custom_4', 'custom_4'],
  ['custom_5', 'custom_5'],
];

export function ayetCallbackTemplate(postbackUrl: string): string {
  const qs = AYET_PARAMS.map(([k, macro]) => `${k}={${macro}}`).join('&');
  return postbackUrl + (postbackUrl.includes('?') ? '&' : '?') + qs;
}

export function PostbackTab({ detail, onSaved, reload }: { detail: NetworkDetail; onSaved: (d: NetworkDetail) => void; reload: () => void }) {
  const toast = useToast();
  const { confirm } = useDialogs();
  const [ips, setIps] = useState('');
  const [busy, setBusy] = useState('');
  useEffect(() => setIps((detail.ip_whitelist_custom || []).join('\n')), [detail]);

  const regenerate = async () => {
    const ok = await confirm({
      title: 'Regenerate provider hash?',
      message: (
        <>
          The postback URL changes immediately and the old URL starts answering <strong>410 Gone</strong>. You must paste the new URL into the <strong>{detail.display_name}</strong> dashboard, otherwise conversions are lost.
        </>
      ),
      danger: true,
      confirmLabel: 'Regenerate hash',
    });
    if (!ok) return;
    setBusy('hash');
    try {
      const s = await api.post<NetworkSummary>(`/admin/networks/${detail.code}/regenerate-hash`);
      toast.success(`New hash ${s.provider_hash}. Update the URL in the network dashboard.`);
      onSaved({ ...detail, ...s });
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const saveIps = async () => {
    setBusy('ips');
    try {
      const nd = await api.put<NetworkDetail>(`/admin/networks/${detail.code}`, { ip_whitelist: ips });
      toast.success(nd.ip_whitelist_custom ? `Whitelist saved (${nd.ip_whitelist_custom.length} IPs).` : 'Custom whitelist cleared; the adapter default applies.');
      onSaved(nd);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const refresh = async () => {
    setBusy('refresh');
    try {
      const r = await api.post<{ ok: boolean; ips: string[]; message?: string }>(`/admin/networks/${detail.code}/refresh-whitelist`);
      if (r.ok) toast.success(`Whitelist refreshed: ${r.ips.length} IPs.`);
      else toast.info(r.message || 'Nothing refreshed.');
      reload();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };

  const isAyet = (detail.adapter || detail.code).startsWith('ayetstudios');
  const tpl = ayetCallbackTemplate(detail.postback_url);

  return (
    <div className="sow-stack">
      <Card title="Postback URL">
        <div className="sow-input-group">
          <input type="text" readOnly value={detail.postback_url} className="sow-mono" onFocus={(e) => e.target.select()} />
          <CopyButton text={detail.postback_url} />
          <button className="sow-btn sow-btn--danger-ghost" disabled={!!busy} onClick={regenerate}>
            Regenerate hash
          </button>
        </div>
        <p className="sow-muted sow-small">
          Provider hash <code>{detail.provider_hash}</code>. The hash only makes the URL unguessable; IP whitelist and signature are the real verification.
        </p>
      </Card>

      {isAyet && (
        <Card title="ayeT-Studios callback URL template" actions={<CopyButton text={tpl} label="Copy template" />}>
          <p className="sow-small">
            Paste this into the placement's conversion callback URL in the ayeT-Studios publisher dashboard. The same URL handles conversions and chargebacks (ayeT sets <code>is_chargeback</code> and the <code>r-</code> prefix).
          </p>
          <pre className="sow-json sow-break">{tpl}</pre>
        </Card>
      )}

      {detail.callback_url_template && (
        <Card title="Callback URL template" actions={<CopyButton text={detail.callback_url_template} label="Copy template" />}>
          <p className="sow-small">
            Paste this as the callback URL in the {detail.adapter_name || detail.display_name} dashboard, exactly as shown. The network fills in the placeholders; the mapping expects these parameter names.
          </p>
          <pre className="sow-json sow-break">{detail.callback_url_template}</pre>
        </Card>
      )}

      <Card
        title="IP whitelist"
        actions={
          <button className="sow-btn sow-btn--sm" disabled={!!busy} onClick={refresh}>
            {busy === 'refresh' ? 'Refreshing…' : 'Refresh now'}
          </button>
        }
      >
        <p className="sow-muted sow-small">
          Effective list ({detail.ip_whitelist.length}) — last refreshed {dt(detail.ip_whitelist_refreshed_at)}:{' '}
          {detail.ip_whitelist.length ? detail.ip_whitelist.map((ip) => <code key={ip}>{ip} </code>) : <em>empty — postbacks are only accepted when the mapping enforces a signature.</em>}
        </p>
        {!detail.ip_whitelist_custom && <Alert tone="info">No custom list saved: the adapter's default list is used.</Alert>}
        <Field label="Custom whitelist" hint="One IP per line (or comma separated). Invalid entries are dropped. Empty = use the adapter default." wide>
          <textarea rows={6} className="sow-mono" value={ips} onChange={(e) => setIps(e.target.value)} />
        </Field>
        <button className="sow-btn sow-btn--primary" disabled={!!busy} onClick={saveIps}>
          Save whitelist
        </button>
      </Card>
    </div>
  );
}
