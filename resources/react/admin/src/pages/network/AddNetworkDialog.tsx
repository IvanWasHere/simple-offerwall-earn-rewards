import { useEffect, useMemo, useState } from 'react';
import { api } from '../../api';
import type { NetworkSummary } from '../../types';
import { Modal } from '../../components/Modal';
import { Field } from '../../components/ui';
import { useToast } from '../../components/Toast';

interface AdapterInfo {
  key: string;
  name: string;
  mode: string;
  is_api: boolean;
  generic: boolean;
}

const TYPES: { value: string; label: string; hint: string }[] = [
  { value: 'survey_api', label: 'Survey API', hint: 'Surveys fetched live per user and shown as native cards.' },
  { value: 'offerwall_api', label: 'Offerwall API', hint: 'Offers fetched per user, saved as campaigns, shown as native cards.' },
  { value: 'static_api', label: 'Static API', hint: 'Offer catalog downloaded on a schedule, saved as campaigns, targeted by us.' },
  { value: 'iframe', label: 'Offerwall (iframe)', hint: 'Hosted offerwall embedded in the portal. Pick a preset, or Custom for any other wall.' },
  { value: 'redirect', label: 'Offerwall (link)', hint: 'Hosted offerwall opened in a new tab. Pick a preset, or Custom for any other wall.' },
];

const slug = (s: string) =>
  s
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 40);

/** "Add network": API types pick the adapter that parses that API's JSON; offerwalls don't need one. */
export function AddNetworkDialog({ open, onClose, onCreated }: { open: boolean; onClose: () => void; onCreated: (n: NetworkSummary) => void }) {
  const toast = useToast();
  const [adapters, setAdapters] = useState<AdapterInfo[]>([]);
  const [type, setType] = useState('survey_api');
  const [adapter, setAdapter] = useState('');
  const [preset, setPreset] = useState('');
  const [name, setName] = useState('');
  const [code, setCode] = useState('');
  const [codeTouched, setCodeTouched] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    if (!open) return;
    setType('survey_api');
    setPreset('');
    setName('');
    setCode('');
    setCodeTouched(false);
    setError('');
    api
      .get<AdapterInfo[]>('/admin/network-adapters')
      .then(setAdapters)
      .catch((e) => setError(String(e?.message || e)));
  }, [open]);

  const isWall = type === 'iframe' || type === 'redirect';
  const choices = useMemo(() => adapters.filter((a) => a.is_api && a.mode === type), [adapters, type]);
  // offerwall presets: wall adapters with a built-in URL template + postback mapping (TimeWall, Lootably, …)
  const presets = useMemo(() => adapters.filter((a) => !a.is_api && !a.generic), [adapters]);
  const choosePreset = (key: string) => {
    setPreset(key);
    const p = presets.find((x) => x.key === key);
    if (p && !name.trim()) setName(p.name);
  };
  useEffect(() => {
    if (!isWall) setAdapter((cur) => (choices.some((c) => c.key === cur) ? cur : choices[0]?.key || ''));
  }, [choices, isWall]);
  useEffect(() => {
    if (!codeTouched) setCode(slug(name));
  }, [name, codeTouched]);

  const codeValid = /^[a-z0-9_]{2,40}$/.test(code) && !['admin', 'bonus', 'referral'].includes(code);
  const canSubmit = !busy && name.trim() !== '' && codeValid && (isWall || adapter !== '');

  const submit = async () => {
    setBusy(true);
    setError('');
    try {
      const n = await api.post<NetworkSummary>('/admin/networks', { type, adapter: isWall ? preset || undefined : adapter, name: name.trim(), code });
      toast.success(`Network "${n.display_name}" created. Configure it, then enable it.`);
      onCreated(n);
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Add network"
      footer={
        <>
          <button className="sow-btn" onClick={onClose} disabled={busy}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" onClick={submit} disabled={!canSubmit}>
            {busy ? 'Creating…' : 'Create network'}
          </button>
        </>
      }
    >
      <div className="sow-form-grid sow-form-grid--1">
        <Field label="Type" required hint={TYPES.find((t) => t.value === type)?.hint}>
          <select value={type} onChange={(e) => setType(e.target.value)}>
            {TYPES.map((t) => (
              <option key={t.value} value={t.value}>
                {t.label}
              </option>
            ))}
          </select>
        </Field>
        {!isWall && (
          <Field label="Adapter" required hint="The adapter knows this API's request parameters and JSON response structure, so offers/surveys parse correctly. You can add several networks with the same adapter (e.g. one per adslot).">
            {choices.length ? (
              <select value={adapter} onChange={(e) => setAdapter(e.target.value)}>
                {choices.map((a) => (
                  <option key={a.key} value={a.key}>
                    {a.name} ({a.key})
                  </option>
                ))}
              </select>
            ) : (
              <span className="sow-muted">No adapter is registered for this API type yet.</span>
            )}
          </Field>
        )}
        {isWall && (
          <Field
            label="Preset"
            hint={
              preset
                ? 'URL template, postback mapping and security are preset: enter your IDs on the Settings tab, then copy the postback URL to the network.'
                : 'Custom works with any offerwall: you set its URL template and postback mapping yourself.'
            }
          >
            <select value={preset} onChange={(e) => choosePreset(e.target.value)}>
              <option value="">Custom (any offerwall)</option>
              {presets.map((a) => (
                <option key={a.key} value={a.key}>
                  {a.name}
                </option>
              ))}
            </select>
          </Field>
        )}
        <Field label="Name" required hint="Shown to users (wall tiles, ticker, cards).">
          <input value={name} onChange={(e) => setName(e.target.value)} maxLength={120} placeholder={isWall ? 'e.g. TimeWall' : 'e.g. ayeT Surveys'} autoFocus />
        </Field>
        <Field label="Code" required hint="Lowercase letters, digits, underscores. Used in transactions and stats; can't be changed later.">
          <input
            value={code}
            onChange={(e) => {
              setCodeTouched(true);
              setCode(e.target.value.toLowerCase());
            }}
            maxLength={40}
            className={code && !codeValid ? 'is-invalid' : undefined}
          />
        </Field>
      </div>
      {error && <div className="sow-alert sow-alert--error"><div className="sow-alert__body">{error}</div></div>}
    </Modal>
  );
}
