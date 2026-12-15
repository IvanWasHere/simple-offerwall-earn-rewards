import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import type { Referral } from '../api/types';
import { num } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Icon } from './brand';
import { CopyButton } from './History';
import { QrCode } from './QrCode';
import { useToast } from './Toast';
import { ErrorBox, Notice, SkeletonRows } from './ui';

export function ReferralsCard({ initial }: { initial?: Referral }) {
  const fetched = useAsync(() => api<Referral>('/me/referrals'), [], !initial);
  const [override, setOverride] = useState<Referral | null>(null);
  const r = override || initial || fetched.data;
  const [code, setCode] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const toast = useToast();

  const change = async (e: FormEvent) => {
    e.preventDefault();
    setErr(null);
    const v = (code ?? r?.code ?? '').trim();
    if (!/^[A-Za-z0-9_-]{4,40}$/.test(v)) return setErr('Use 4–40 letters, digits, dashes or underscores.');
    setBusy(true);
    try {
      const res = await api<Referral>('/me/referral-code', { method: 'PUT', body: { code: v } });
      setOverride(res);
      setCode(null);
      toast('Referral link updated.');
    } catch (ex) {
      setErr(errorMessage(ex));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="sow-panel" aria-labelledby="sow-ref-title">
      <div className="sow-panel__head">
        <h2 className="sow-panel__title" id="sow-ref-title">
          <Icon name="users" /> Referrals
        </h2>
      </div>
      {!r ? (
        fetched.error ? <ErrorBox message={fetched.error} onRetry={fetched.reload} /> : <SkeletonRows count={3} />
      ) : (
        <div className="sow-ref">
          <h3 className="sow-ref__title">Invite friends, earn together</h3>
          <p className="sow-muted">
            You get <strong>{r.commission_pct}%</strong> of everything your friends earn from offers and surveys
            {r.welcome_coins > 0 ? (
              <>
                , and they start with a <strong>{num(r.welcome_coins)} coin</strong> welcome bonus
              </>
            ) : null}
            .
          </p>
          <div className="sow-ref__link">
            <span className="sow-muted">Your link:</span>
            <a href={r.link} className="sow-link sow-ellipsis">
              {r.link}
            </a>
            <CopyButton text={r.link} label="Copy link" />
          </div>
          <QrCode text={r.link} label="QR code of your referral link" />
          <form className="sow-inline-form" onSubmit={change}>
            <label htmlFor="sow-ref-code">Customize your link</label>
            <div className="sow-inline-form__row">
              <input id="sow-ref-code" type="text" maxLength={40} value={code ?? r.code} onChange={(e) => setCode(e.target.value)} />
              <button type="submit" className="sow-btn sow-btn--primary" disabled={busy}>
                {busy ? 'Saving…' : 'Change'}
              </button>
            </div>
          </form>
          {err && <Notice tone="error">{err}</Notice>}
          <p className="sow-small">
            Users referred: <strong>{num(r.users_referred)}</strong> · Total referral earnings: <strong>{num(r.total_earned_coins)} coins</strong>
          </p>
        </div>
      )}
    </section>
  );
}
