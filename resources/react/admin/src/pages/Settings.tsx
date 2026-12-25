import { useEffect, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { FooterLinkCfg, PayoutMethodCfg, SettingsData, Theme, FaqItemCfg } from '../types';
import { asObject, safeUrl } from '../format';
import { CONFIG, standaloneUrl } from '../config';
import { Admins } from './settingsAdmins';
import { ENGAGEMENT_KEYS, Engagement, cleanEngagementValue, validateQuests } from './settingsEngagement';
import { Alert, Badge, Card, CopyButton, ErrorBox, Field, PageHeader, Spinner, Toggle } from '../components/ui';
import { Tabs } from '../components/Tabs';
import { Wysiwyg } from '../components/Wysiwyg';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

type Setter = (k: string, v: unknown) => void;

const numVal = (v: unknown) => (v === '' || v === null || v === undefined ? '' : String(v));
const toNumOrEmpty = (s: string): number | '' => (s === '' ? '' : Number(s));

function NumField({ label, k, d, set, min, max, step, hint }: { label: ReactNode; k: string; d: SettingsData; set: Setter; min?: number; max?: number; step?: string; hint?: ReactNode }) {
  const v = d[k];
  const n = typeof v === 'number' ? v : NaN;
  const invalid = v === '' || (min !== undefined && n < min) || (max !== undefined && n > max);
  return (
    <Field label={label} hint={hint ?? (min !== undefined || max !== undefined ? `${min ?? ''}–${max ?? ''}` : undefined)}>
      <input type="number" min={min} max={max} step={step || 'any'} className={invalid ? 'is-invalid' : ''} value={numVal(v)} onChange={(e) => set(k, toNumOrEmpty(e.target.value))} />
    </Field>
  );
}

function TextField({ label, k, d, set, hint, placeholder, disabled, mono }: { label: ReactNode; k: string; d: SettingsData; set: Setter; hint?: ReactNode; placeholder?: string; disabled?: boolean; mono?: boolean }) {
  return (
    <Field label={label} hint={hint}>
      <input type="text" className={mono ? 'sow-mono' : ''} value={String(d[k] ?? '')} placeholder={placeholder} disabled={disabled} onChange={(e) => set(k, e.target.value)} />
    </Field>
  );
}

function SecretField({ label, k, d, set, hint }: { label: ReactNode; k: string; d: SettingsData; set: Setter; hint?: ReactNode }) {
  return (
    <Field label={label} hint={hint || 'Stored encrypted. Leave the masked value to keep the current secret.'}>
      <input type="text" autoComplete="off" className="sow-mono" value={String(d[k] ?? '')} onFocus={(e) => /\*{4,}/.test(e.target.value) && e.target.select()} onChange={(e) => set(k, e.target.value)} />
    </Field>
  );
}

/** Key → label editor for gift_card_brands / crypto_currencies. */
function KeyLabelEditor({ value, onChange, keyPlaceholder }: { value: Record<string, string>; onChange: (v: Record<string, string>) => void; keyPlaceholder: string }) {
  const entries = Object.entries(value);
  const emit = (e: [string, string][]) => onChange(Object.fromEntries(e));
  return (
    <div className="sow-kl">
      {entries.map(([k, l], i) => (
        <div key={i} className="sow-row">
          <input type="text" className="sow-mono" value={k} placeholder={keyPlaceholder} onChange={(ev) => emit(entries.map((en, j) => (j === i ? [ev.target.value, en[1]] : en)))} />
          <input type="text" value={l} placeholder="Label" onChange={(ev) => emit(entries.map((en, j) => (j === i ? [en[0], ev.target.value] : en)))} />
          <button className="sow-btn sow-btn--xs" onClick={() => emit(entries.filter((_, j) => j !== i))}>
            Remove
          </button>
        </div>
      ))}
      <button className="sow-btn sow-btn--xs" onClick={() => emit([...entries, ['', '']])}>
        + Add
      </button>
    </div>
  );
}

function NumberMapEditor({ value, onChange, allowAdd, labels }: { value: Record<string, number | ''>; onChange: (v: Record<string, number | ''>) => void; allowAdd?: boolean; labels?: Record<string, string> }) {
  const entries = Object.entries(value);
  const emit = (e: [string, number | ''][]) => onChange(Object.fromEntries(e));
  return (
    <div className="sow-form-grid">
      {entries.map(([k, v], i) => (
        <Field key={i} label={allowAdd ? <input type="text" className="sow-mono sow-input-label" value={k} onChange={(ev) => emit(entries.map((en, j) => (j === i ? [ev.target.value, en[1]] : en)))} /> : labels?.[k] ? <span title={k}>{labels[k]}</span> : <code>{k}</code>}>
          <div className="sow-input-group">
            <input type="number" min={0} value={numVal(v)} onChange={(ev) => emit(entries.map((en, j) => (j === i ? [en[0], toNumOrEmpty(ev.target.value)] : en)))} />
            {allowAdd && (
              <button className="sow-btn sow-btn--xs" onClick={() => emit(entries.filter((_, j) => j !== i))}>
                ×
              </button>
            )}
          </div>
        </Field>
      ))}
      {allowAdd && (
        <div className="sow-field">
          <button className="sow-btn sow-btn--xs" onClick={() => emit([...entries, ['', 7]])}>
            + Add callback type
          </button>
        </div>
      )}
    </div>
  );
}

/** Same rule as Settings::sanitizeLinkUrl() on the server: http(s), mailto, tel or a site path like /terms. */
const isFooterUrl = (u: string) => /^(https?:\/\/\S+|mailto:\S+|tel:\S+|\/(?![\/\\])\S*)$/i.test(u.trim());

function FooterLinksEditor({ value, onChange }: { value: FooterLinkCfg[]; onChange: (v: FooterLinkCfg[]) => void }) {
  const patch = (i: number, p: Partial<FooterLinkCfg>) => onChange(value.map((l, j) => (j === i ? { ...l, ...p } : l)));
  const move = (i: number, by: number) => {
    const next = [...value];
    [next[i], next[i + by]] = [next[i + by], next[i]];
    onChange(next);
  };
  return (
    <div className="sow-kl">
      {value.map((l, i) => {
        const badUrl = l.url.trim() !== '' && !isFooterUrl(l.url);
        return (
          <div key={i} className="sow-row">
            <input type="text" value={l.label} maxLength={60} placeholder="Label, e.g. Terms of Service" onChange={(e) => patch(i, { label: e.target.value })} />
            <input type="text" className={`sow-mono${badUrl ? ' is-invalid' : ''}`} value={l.url} placeholder="/terms or https://…" title={badUrl ? 'Use https://…, mailto:, tel: or a path starting with /' : undefined} onChange={(e) => patch(i, { url: e.target.value })} />
            <Toggle checked={!!l.new_tab} onChange={(v) => patch(i, { new_tab: v })} label="New tab" />
            <button className="sow-btn sow-btn--xs" disabled={i === 0} onClick={() => move(i, -1)} aria-label="Move up">
              ↑
            </button>
            <button className="sow-btn sow-btn--xs" disabled={i === value.length - 1} onClick={() => move(i, 1)} aria-label="Move down">
              ↓
            </button>
            <button className="sow-btn sow-btn--xs" onClick={() => onChange(value.filter((_, j) => j !== i))}>
              Remove
            </button>
          </div>
        );
      })}
      <button className="sow-btn sow-btn--xs" disabled={value.length >= 20} onClick={() => onChange([...value, { label: '', url: '', new_tab: false }])}>
        + Add link
      </button>
    </div>
  );
}

const FAQ_MAX = 50;
const FAQ_ANSWER_MAX = 3000;

function FaqEditor({ value, onChange }: { value: FaqItemCfg[]; onChange: (v: FaqItemCfg[]) => void }) {
  const patch = (i: number, p: Partial<FaqItemCfg>) => onChange(value.map((f, j) => (j === i ? { ...f, ...p } : f)));
  const move = (i: number, by: number) => {
    const next = [...value];
    [next[i], next[i + by]] = [next[i + by], next[i]];
    onChange(next);
  };
  return (
    <div className="sow-faqed">
      {value.length === 0 && <p className="sow-muted">No questions. The help center shows a short note and a link to support instead.</p>}
      {value.map((f, i) => {
        const incomplete = (f.question.trim() === '') !== (f.answer.trim() === '');
        return (
          <div key={i} className={`sow-faqed__item${incomplete ? ' is-invalid' : ''}`}>
            <div className="sow-faqed__head">
              <span className="sow-faqed__num">{i + 1}</span>
              <input type="text" value={f.question} maxLength={200} placeholder="Question, e.g. How do withdrawals work?" aria-label={`Question ${i + 1}`} onChange={(e) => patch(i, { question: e.target.value })} />
              <button className="sow-btn sow-btn--xs" disabled={i === 0} onClick={() => move(i, -1)} aria-label={`Move question ${i + 1} up`}>
                ↑
              </button>
              <button className="sow-btn sow-btn--xs" disabled={i === value.length - 1} onClick={() => move(i, 1)} aria-label={`Move question ${i + 1} down`}>
                ↓
              </button>
              <button className="sow-btn sow-btn--xs" onClick={() => onChange(value.filter((_, j) => j !== i))} aria-label={`Remove question ${i + 1}`}>
                Remove
              </button>
            </div>
            <textarea rows={3} value={f.answer} maxLength={FAQ_ANSWER_MAX} placeholder="Answer" aria-label={`Answer ${i + 1}`} onChange={(e) => patch(i, { answer: e.target.value })} />
            <div className="sow-faqed__foot sow-small sow-muted">
              {incomplete && <span className="sow-error-text">A question needs both a question and an answer.</span>}
              <span>
                {f.answer.length}/{FAQ_ANSWER_MAX}
              </span>
            </div>
          </div>
        );
      })}
      <button className="sow-btn sow-btn--xs" disabled={value.length >= FAQ_MAX} onClick={() => onChange([...value, { question: '', answer: '' }])}>
        + Add question
      </button>
    </div>
  );
}

function Faq({ d, set }: { d: SettingsData; set: Setter }) {
  return (
    <div className="sow-stack">
      <Card title="Help center questions">
        <p className="sow-small sow-muted">
          The questions and answers on the user portal's Help Center page, in this order. Answers are plain text: line breaks are kept, and basic HTML is allowed (<code>&lt;a href=&quot;…&quot;&gt;</code>, <code>&lt;strong&gt;</code>, <code>&lt;em&gt;</code>, lists). Write <code>{'{currency}'}</code> for your coin name (
          {d.currency_name_plural || 'Coins'}) and <code>{'{rate}'}</code> for the exchange rate (e.g. “{d.usd_to_currency_rate || 100} {(d.currency_name_plural || 'coins').toLowerCase()} = $1.00”). Up to {FAQ_MAX} questions.
        </p>
        <FaqEditor value={Array.isArray(d.faq_items) ? d.faq_items : []} onChange={(v) => set('faq_items', v)} />
      </Card>
    </div>
  );
}

function General({ d, set }: { d: SettingsData; set: Setter }) {
  const locked = d._meta.prefix_locked;
  return (
    <div className="sow-stack">
      <Card title="Endpoints">
        <div className="sow-form-grid">
          <TextField label="User portal endpoint" k="user_endpoint" d={d} set={set} mono hint="Default: /surveys. The old address stops working after you save." />
          <TextField label="Admin endpoint" k="admin_endpoint" d={d} set={set} mono hint="Default: /survey/admin. The old address stops working after you save." />
        </div>
      </Card>
      <Card title="Currency & rewards">
        <div className="sow-form-grid">
          <TextField label="Currency code" k="currency" d={d} set={set} />
          <TextField label="Coin name (singular)" k="currency_name_singular" d={d} set={set} />
          <TextField label="Coin name (plural)" k="currency_name_plural" d={d} set={set} />
          <NumField label="1 USD = N coins" k="usd_to_currency_rate" d={d} set={set} min={0.0001} max={1000000} hint="Display only; the ledger is USD." />
          <NumField label="Default reward share %" k="reward_share_pct" d={d} set={set} min={0} max={100} hint="Used when a network has no override." />
          <NumField label="Min payout (USD)" k="min_payout_usd" d={d} set={set} min={0} max={100000} />
          <NumField label="Max payout (USD)" k="max_payout_usd" d={d} set={set} min={0} max={100000} />
        </div>
      </Card>
      <Card title="Hold periods">
        <div className="sow-form-grid">
          <NumField label="Default hold days" k="payout_hold_days" d={d} set={set} min={0} step="1" hint="Pending credits are confirmed after N days." />
        </div>
        <h4>Hold days per callback type</h4>
        <NumberMapEditor allowAdd value={asObject<number | ''>(d.hold_days_by_callback_type)} onChange={(v) => set('hold_days_by_callback_type', v)} />
      </Card>
      <Card title="Sessions & network">
        <div className="sow-form-grid">
          <NumField label="Session lifetime (days)" k="session_days" d={d} set={set} min={1} max={365} step="1" />
          <div className="sow-field">
            <Toggle checked={!!d.remember_me_enabled} onChange={(v) => set('remember_me_enabled', v)} label="Enable “remember me” on login" />
          </div>
          <Field label="Trusted proxy header" hint="Only set this when the site is behind that proxy; otherwise clients can spoof their IP.">
            <select value={d.trusted_proxy_header} onChange={(e) => set('trusted_proxy_header', e.target.value)}>
              <option value="">REMOTE_ADDR only (no proxy)</option>
              <option value="HTTP_X_FORWARDED_FOR">HTTP_X_FORWARDED_FOR</option>
              <option value="HTTP_CF_CONNECTING_IP">HTTP_CF_CONNECTING_IP (Cloudflare)</option>
              <option value="HTTP_X_REAL_IP">HTTP_X_REAL_IP</option>
            </select>
          </Field>
        </div>
      </Card>
      <Card title="Footer text">
        <p className="sow-small sow-muted">The block on the left of the user portal footer: your logo, a short description, contact details… Leave it empty to show the default logo and tagline.</p>
        <Wysiwyg id="sow-footer-brand" value={String(d.footer_brand_html ?? '')} onChange={(v) => set('footer_brand_html', v)} />
      </Card>
      <Card title="Footer links">
        <p className="sow-small sow-muted">The only links in the user portal footer, e.g. your Terms of Service, Privacy Policy or social profiles. With no links, the footer shows just your logo and copyright. Rows without a label or a valid URL are not saved.</p>
        <div className="sow-form-grid">
          <TextField label="Column heading" k="footer_links_title" d={d} set={set} placeholder="Legal" hint="Leave empty for no heading." />
        </div>
        <FooterLinksEditor value={Array.isArray(d.footer_links) ? d.footer_links : []} onChange={(v) => set('footer_links', v)} />
      </Card>
      <Card title="External identifier">
        {locked && <Alert tone="warning">The prefix is locked because transactions exist: changing it would break attribution of conversions networks already know about.</Alert>}
        <div className="sow-form-grid">
          <Field label="external_identifier prefix" hint="Exactly 5 letters or digits (default sowpl). User ids become <prefix>-<id>.">
            <input type="text" maxLength={5} className="sow-mono" disabled={locked} value={d.external_identifier_prefix} onChange={(e) => set('external_identifier_prefix', e.target.value.toLowerCase())} />
          </Field>
        </div>
      </Card>
    </div>
  );
}

function Payouts({ d, set }: { d: SettingsData; set: Setter }) {
  const methods = asObject<PayoutMethodCfg>(d.payout_methods);
  const setMethod = (m: string, patch: Partial<Record<keyof PayoutMethodCfg, unknown>>) => set('payout_methods', { ...methods, [m]: { ...methods[m], ...patch } });
  return (
    <div className="sow-stack">
      <Card title="Payout methods">
        <table className="sow-table sow-table--compact">
          <thead>
            <tr>
              <th>Method</th>
              <th>Enabled</th>
              <th>Fee %</th>
              <th>Min USD</th>
              <th>Max USD</th>
            </tr>
          </thead>
          <tbody>
            {Object.entries(methods).map(([m, c]) => (
              <tr key={m}>
                <td>
                  <code>{m}</code>
                </td>
                <td>
                  <Toggle checked={!!c.enabled} onChange={(v) => setMethod(m, { enabled: v })} />
                </td>
                {(['fee_pct', 'min', 'max'] as const).map((k) => (
                  <td key={k}>
                    <input type="number" min={0} step="any" className="sow-input-sm" value={numVal(c[k])} onChange={(e) => setMethod(m, { [k]: toNumOrEmpty(e.target.value) })} />
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
        <div className="sow-form-grid">
          <NumField label="Min account age for payouts (days)" k="payout_min_account_age_days" d={d} set={set} min={0} step="1" />
        </div>
      </Card>
      <div className="sow-grid sow-grid--2">
        <Card title="Gift card brands">
          <KeyLabelEditor value={asObject<string>(d.gift_card_brands)} onChange={(v) => set('gift_card_brands', v)} keyPlaceholder="amazon_us" />
          <p className="sow-small sow-muted">The key is used in gift card CSV imports.</p>
        </Card>
        <Card title="Crypto currencies">
          <KeyLabelEditor value={asObject<string>(d.crypto_currencies)} onChange={(v) => set('crypto_currencies', v)} keyPlaceholder="USDT-TRC20" />
        </Card>
      </div>
      <Card title="PayPal Payouts API (optional)">
        <div className="sow-form-grid">
          <div className="sow-field">
            <Toggle checked={!!d.paypal_api_enabled} onChange={(v) => set('paypal_api_enabled', v)} label="Use the PayPal Payouts API" />
          </div>
          <div className="sow-field">
            <Toggle checked={!!d.paypal_sandbox} onChange={(v) => set('paypal_sandbox', v)} label="Sandbox mode" />
          </div>
          <TextField label="Client id" k="paypal_client_id" d={d} set={set} mono />
          <SecretField label="Secret" k="paypal_secret" d={d} set={set} />
        </div>
      </Card>
    </div>
  );
}

const VELOCITY_LABELS: Record<string, string> = {
  signups_per_ip_hour: 'Sign-ups per IP per hour',
  login_devices_per_day: 'Login devices per day',
  survey_opens_per_hour: 'Survey opens per hour',
  survey_opens_per_day: 'Survey opens per day',
  pending_usd_per_day: 'Pending USD per day',
  pending_usd_lifetime_review: 'Lifetime pending USD before review',
  payout_requests_per_day: 'Payout requests per day',
  tickets_per_hour: 'Support tickets per hour',
  tickets_per_day: 'Support tickets per day',
  tickets_per_campaign_day: 'Support tickets per offer per day',
};

function Fraud({ d, set }: { d: SettingsData; set: Setter }) {
  const [countries, setCountries] = useState((d.vpn_block_countries || []).join(', '));
  useEffect(() => setCountries((d.vpn_block_countries || []).join(', ')), [d.vpn_block_countries]);
  return (
    <div className="sow-stack">
      <Card
        title="Rules & VPN"
        actions={
          CONFIG.settingsOnly ? (
            <a className="sow-btn sow-btn--xs" href={standaloneUrl() + '#/fraud'} target="_blank" rel="noreferrer">
              Open fraud rules ↗
            </a>
          ) : (
            <Link className="sow-btn sow-btn--xs" to="/fraud">
              Open fraud rules →
            </Link>
          )
        }
      >
        <div className="sow-form-grid">
          <div className="sow-field">
            <Toggle checked={!!d.fraud_rules_enabled} onChange={(v) => set('fraud_rules_enabled', v)} label="Fraud rules engine enabled" />
          </div>
          <div className="sow-field">
            <Toggle checked={!!d.country_detection_enabled} onChange={(v) => set('country_detection_enabled', v)} label="Set users' country from their IP" />
          </div>
          <div className="sow-field">
            <Toggle checked={!!d.vpn_detection_enabled} onChange={(v) => set('vpn_detection_enabled', v)} label="VPN / proxy detection" />
          </div>
          <Field label="Block VPN users from countries" hint="ISO2 codes, comma separated; * = everywhere.">
            <input
              type="text"
              value={countries}
              onChange={(e) => {
                setCountries(e.target.value);
                set('vpn_block_countries', e.target.value.split(/[\s,]+/).map((s) => s.trim().toUpperCase()).filter(Boolean));
              }}
            />
          </Field>
          <Field label="IP lookup provider">
            <select value={d.vpn_provider} onChange={(e) => set('vpn_provider', e.target.value)}>
              <option value="ipapi">ipapi.co (free)</option>
              <option value="ipinfo">ipinfo.io</option>
            </select>
          </Field>
          {d.vpn_provider === 'ipinfo' && <SecretField label="ipinfo token" k="ipinfo_token" d={d} set={set} />}
        </div>
      </Card>
      <Card title="Velocity limits">
        <p className="sow-small sow-muted">Per user. 0 = no limit.</p>
        <NumberMapEditor value={asObject<number | ''>(d.velocity)} onChange={(v) => set('velocity', v)} labels={VELOCITY_LABELS} />
      </Card>
    </div>
  );
}

function Integrations({ d, set }: { d: SettingsData; set: Setter }) {
  return (
    <div className="sow-stack">
      <Card title="reCAPTCHA v3">
        <div className="sow-form-grid">
          <TextField label="Site key" k="recaptcha_site_key" d={d} set={set} mono />
          <SecretField label="Secret key" k="recaptcha_secret_key" d={d} set={set} />
          <NumField label="Score threshold" k="recaptcha_threshold" d={d} set={set} min={0} max={1} step="0.05" hint="0–1; lower scores are rejected." />
        </div>
      </Card>
      <Card title="Email">
        <div className="sow-form-grid">
          <Field label="Admin / support email">
            <input type="email" value={d.admin_email || ''} onChange={(e) => set('admin_email', e.target.value)} />
          </Field>
        </div>
        <p className="sow-small sow-muted">Emails are sent with wp_mail(); configure an SMTP plugin for reliable delivery.</p>
      </Card>
    </div>
  );
}

const THEME_SOURCE: Record<string, string> = { plugin: 'Built-in', wp_theme: 'WordPress theme', filter: 'Add-on' };

function Themes() {
  const toast = useToast();
  const themes = useAsync(() => api.get<Theme[]>('/admin/themes'), []);
  const [busy, setBusy] = useState('');
  const activate = async (t: Theme) => {
    setBusy(t.slug);
    try {
      await api.put('/admin/active-theme', { slug: t.slug });
      toast.success(`Theme “${t.name}” activated.`);
      themes.setData((l) => (l ? l.map((x) => ({ ...x, active: x.slug === t.slug })) : l));
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy('');
    }
  };
  const list = themes.data || [];
  const usable = list.filter((t) => t.compatible !== false);
  const broken = list.filter((t) => t.compatible === false);
  return (
    <>
      <p className="sow-small sow-muted">
        The theme renders the user dashboard. Besides the built-in theme, any WordPress theme in <code>wp-content/themes</code> whose <code>style.css</code> has a{' '}
        <code>SimpleOfferwall Theme: 1</code> header and a <code>simpleofferwall.php</code> template is listed here. It does not need to be the site&rsquo;s active WordPress theme. See{' '}
        <code>theme-docs.md</code> in the plugin folder to build one.
      </p>
      <ErrorBox error={themes.error} onRetry={themes.reload} />
      {themes.loading && !themes.data && <Spinner />}
      <div className="sow-themes">
        {usable.map((t) => (
          <div key={t.slug} className={`sow-theme${t.active ? ' is-active' : ''}`}>
            <div className="sow-theme__shot">{safeUrl(t.screenshot) ? <img src={safeUrl(t.screenshot)} alt={`${t.name} screenshot`} loading="lazy" /> : <span className="sow-muted">No screenshot</span>}</div>
            <div className="sow-theme__body">
              <div className="sow-row sow-row--between">
                <strong>{t.name}</strong>
                {t.active ? <Badge tone="green">active</Badge> : <Badge>{THEME_SOURCE[t.source] || t.source}</Badge>}
              </div>
              <p className="sow-small sow-muted">{t.description}</p>
              <div className="sow-small sow-muted">
                {[t.version && `v${t.version}`, t.author && `by ${t.author}`].filter(Boolean).join(' · ')}
              </div>
              <code className="sow-small">{t.slug}</code>
            </div>
            <button className="sow-btn sow-btn--primary sow-btn--block" disabled={t.active || !!busy} onClick={() => activate(t)}>
              {t.active ? 'Active' : busy === t.slug ? 'Activating…' : 'Activate'}
            </button>
          </div>
        ))}
      </div>
      {broken.length > 0 && (
        <>
          <h3 style={{ marginTop: 24 }}>
            Not compatible
          </h3>
          <p className="sow-small sow-muted">These WordPress themes declare SimpleOfferwall support but cannot be used yet.</p>
          <div className="sow-themes">
            {broken.map((t) => (
              <div key={t.slug} className="sow-theme is-broken">
                <div className="sow-theme__body">
                  <div className="sow-row sow-row--between">
                    <strong>{t.name}</strong>
                    <Badge tone="red">incompatible</Badge>
                  </div>
                  <ul className="sow-small">
                    {t.issues.map((i) => (
                      <li key={i}>{i}</li>
                    ))}
                  </ul>
                  <code className="sow-small">{t.slug}</code>
                </div>
              </div>
            ))}
          </div>
        </>
      )}
    </>
  );
}

function Danger({ armed, onChange }: { armed: boolean; onChange: (a: boolean) => void }) {
  const toast = useToast();
  const { prompt, confirm } = useDialogs();
  const arm = async () => {
    const v = await prompt({
      title: 'Delete all data on uninstall?',
      message: 'When the plugin is deleted from WordPress, every SimpleOfferwall table (users, transactions, payouts…) and option will be dropped. This cannot be undone.',
      label: 'Type DELETE to confirm',
      mustEqual: 'DELETE',
      danger: true,
      confirmLabel: 'Arm data deletion',
    });
    if (v === null) return;
    try {
      const r = await api.post<{ armed: boolean }>('/admin/danger-zone', { arm: true, confirm: v });
      onChange(r.armed);
      toast.success('Data deletion on uninstall is armed.');
    } catch (e) {
      toast.error(e);
    }
  };
  const disarm = async () => {
    if (!(await confirm({ title: 'Disarm data deletion?', message: 'Data will be kept when the plugin is uninstalled.', confirmLabel: 'Disarm' }))) return;
    try {
      const r = await api.post<{ armed: boolean }>('/admin/danger-zone', { arm: false });
      onChange(r.armed);
      toast.success('Data will be kept on uninstall.');
    } catch (e) {
      toast.error(e);
    }
  };
  return (
    <Card title="Danger zone" className="sow-card--danger">
      <p>
        Uninstall behaviour: {armed ? <Badge tone="red">all data will be DELETED</Badge> : <Badge tone="green">data is kept</Badge>}
      </p>
      <p className="sow-small sow-muted">By default uninstalling keeps every table so a reinstall picks up where you left off.</p>
      {armed ? (
        <button className="sow-btn" onClick={disarm}>
          Disarm (keep data)
        </button>
      ) : (
        <button className="sow-btn sow-btn--danger" onClick={arm}>
          Delete all data on uninstall…
        </button>
      )}
    </Card>
  );
}

const TABS = [
  { key: 'general', label: 'General' },
  { key: 'admins', label: 'Admins' },
  { key: 'payouts', label: 'Payouts' },
  { key: 'fraud', label: 'Fraud' },
  { key: 'integrations', label: 'Integrations' },
  { key: 'engagement', label: 'Rewards & engagement' },
  { key: 'faq', label: 'FAQ' },
  { key: 'themes', label: 'Themes' },
  { key: 'danger', label: 'Danger zone' },
];

export function SettingsPage() {
  const toast = useToast();
  const res = useAsync(() => api.get<SettingsData>('/admin/settings'), []);
  const [draft, setDraft] = useState<SettingsData | null>(null);
  const [dirty, setDirty] = useState<Set<string>>(new Set());
  const [tab, setTab] = useState('general');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (res.data) {
      setDraft(res.data);
      setDirty(new Set());
    }
  }, [res.data]);

  const set: Setter = (k, v) => {
    setDraft((d) => (d ? { ...d, [k]: v } : d));
    setDirty((s) => new Set(s).add(k));
  };

  const save = async () => {
    if (!draft || !res.data) return;
    const body: Record<string, unknown> = {};
    dirty.forEach((k) => {
      let v = draft[k];
      if (k === 'gift_card_brands' || k === 'crypto_currencies') v = Object.fromEntries(Object.entries(asObject<string>(v)).filter(([kk]) => kk.trim() !== '').map(([kk, l]) => [kk.trim(), l]));
      if (ENGAGEMENT_KEYS.includes(k)) v = cleanEngagementValue(k, v);
      if (k === 'hold_days_by_callback_type') v = Object.fromEntries(Object.entries(asObject<number | ''>(v)).filter(([kk]) => kk.trim() !== '').map(([kk, n]) => [kk.trim(), n === '' ? 0 : n]));
      if (k === 'faq_items') v = (Array.isArray(v) ? (v as FaqItemCfg[]) : []).map((f) => ({ question: f.question.trim(), answer: f.answer.trim() })).filter((f) => f.question !== '' || f.answer !== '');
      if (k === 'footer_links') v = (Array.isArray(v) ? (v as FooterLinkCfg[]) : []).map((l) => ({ ...l, label: l.label.trim(), url: l.url.trim() })).filter((l) => l.label !== '' || l.url !== '');
      body[k] = v;
    });
    if (dirty.has('faq_items') && (draft.faq_items || []).some((f) => (f.question.trim() === '') !== (f.answer.trim() === ''))) {
      setTab('faq');
      toast.error('Fix the FAQ first: every question needs both a question and an answer.');
      return;
    }
    if (dirty.has('footer_links')) {
      const bad = (draft.footer_links || []).filter((l) => (l.label.trim() || l.url.trim()) && (!l.label.trim() || !isFooterUrl(l.url)));
      if (bad.length) {
        toast.error('Fix the footer links first: every link needs a label and a URL starting with https://, mailto:, tel: or /.');
        return;
      }
    }
    if (dirty.has('quests')) {
      const qe = validateQuests(draft.quests);
      if (qe.length) {
        toast.error('Fix the quests first: ' + qe.join(' · '));
        return;
      }
    }
    setBusy(true);
    try {
      const saved = await api.put<SettingsData>('/admin/settings', body);
      const merged = { ...saved, _meta: { ...draft._meta, ...(saved._meta || {}) } } as SettingsData;
      res.setData(merged);
      toast.success(`Saved ${dirty.size} setting${dirty.size === 1 ? '' : 's'}.`);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  const meta = draft?._meta;
  const savable = !['admins', 'themes', 'danger'].includes(tab);

  return (
    <div className="sow-page">
      <PageHeader
        title="Settings"
        subtitle={
          meta && (
            <span className="sow-stack sow-stack--tight">
              <span className="sow-row sow-row--tight">
                User portal: <a href={meta.user_url} target="_blank" rel="noreferrer">{meta.user_url}</a> <CopyButton text={meta.user_url} />
              </span>
              <span className="sow-row sow-row--tight">
                Standalone admin: <a href={meta.admin_url}>{meta.admin_url}</a> <CopyButton text={meta.admin_url} />
              </span>
            </span>
          )
        }
        actions={
          savable && (
            <>
              {dirty.size > 0 && <Badge tone="amber">{dirty.size} unsaved</Badge>}
              <button className="sow-btn" disabled={busy || dirty.size === 0} onClick={() => res.data && (setDraft(res.data), setDirty(new Set()))}>
                Discard
              </button>
              <button className="sow-btn sow-btn--primary" disabled={busy || dirty.size === 0} onClick={save}>
                {busy ? 'Saving…' : 'Save changes'}
              </button>
            </>
          )
        }
      />
      <ErrorBox error={res.error} onRetry={res.reload} />
      {meta?.using_fallback_key && (
        <Alert tone="warning">
          Secrets are encrypted with a key stored in the database. Define <code>OW_EARN_REWARD_ENCRYPTION_KEY</code> in wp-config.php for stronger protection.
        </Alert>
      )}
      {!draft && res.loading && <Spinner />}
      {draft && (
        <>
          <Tabs tabs={TABS} active={tab} onChange={setTab} />
          <div className="sow-tabpane">
            {tab === 'general' && <General d={draft} set={set} />}
            {tab === 'admins' && <Admins />}
            {tab === 'payouts' && <Payouts d={draft} set={set} />}
            {tab === 'fraud' && <Fraud d={draft} set={set} />}
            {tab === 'integrations' && <Integrations d={draft} set={set} />}
            {tab === 'engagement' && <Engagement d={draft} set={set} />}
            {tab === 'faq' && <Faq d={draft} set={set} />}
            {tab === 'themes' && <Themes />}
            {tab === 'danger' && meta && (
              <Danger
                armed={meta.delete_on_uninstall_armed}
                onChange={(a) => {
                  setDraft((d) => (d ? { ...d, _meta: { ...d._meta, delete_on_uninstall_armed: a } } : d));
                }}
              />
            )}
          </div>
          {savable && dirty.size > 0 && (
            <div className="sow-savebar">
              <span>
                {dirty.size} unsaved change{dirty.size === 1 ? '' : 's'}: <code className="sow-small">{[...dirty].join(', ')}</code>
              </span>
              <button className="sow-btn sow-btn--primary" disabled={busy} onClick={save}>
                {busy ? 'Saving…' : 'Save changes'}
              </button>
            </div>
          )}
        </>
      )}
    </div>
  );
}
