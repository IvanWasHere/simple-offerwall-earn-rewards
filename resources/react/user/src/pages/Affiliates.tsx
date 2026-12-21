import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import type { Referral } from '../api/types';
import { FriendsArt } from '../components/art';
import { Coin, CoinAmount, IconBox, PageHead, type SolidName } from '../components/brand';
import { EarningsChart } from '../components/EarningsChart';
import { CopyButton, TransactionsTable } from '../components/History';
import { QrCode } from '../components/QrCode';
import { useToast } from '../components/Toast';
import { Empty, ErrorBox, Notice, SkeletonRows } from '../components/ui';
import { config } from '../config';
import { num } from '../lib/format';
import { useAsync } from '../lib/useAsync';

function CodeCard({ r, onChange }: { r: Referral; onChange: (r: Referral) => void }) {
  const toast = useToast();
  const [code, setCode] = useState(r.code);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setErr(null);
    const v = code.trim();
    if (!/^[A-Za-z0-9_-]{4,40}$/.test(v)) return setErr('Use 4–40 letters, digits, dashes or underscores.');
    setBusy(true);
    try {
      const res = await api<Referral>('/me/referral-code', { method: 'PUT', body: { code: v } });
      onChange(res);
      setCode(res.code);
      toast('Affiliate code updated.');
    } catch (ex) {
      setErr(errorMessage(ex));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="sow-panel sow-codecard" aria-labelledby="sow-code-t">
      <div className="sow-codecard__main">
        <div className="sow-iconhead">
          <IconBox name="ticket" />
          <div>
            <h2 id="sow-code-t">Your affiliate code</h2>
            <p className="sow-muted">Choose a unique code. Links with your old code stop working when you change it.</p>
          </div>
        </div>
        <form className="sow-inline-form__row" onSubmit={submit}>
          <input type="text" aria-label="Affiliate code" maxLength={40} value={code} onChange={(e) => setCode(e.target.value)} />
          <button type="submit" className="sow-btn sow-btn--primary" disabled={busy || code.trim() === r.code}>
            {busy ? 'Saving…' : 'Save Code'}
          </button>
        </form>
        {err && <Notice tone="error">{err}</Notice>}
        <div className="sow-ref__link">
          <a href={r.link} className="sow-link sow-ellipsis">
            {r.link}
          </a>
          <CopyButton text={r.link} label="Copy link" />
        </div>
      </div>
      <QrCode text={r.link} label="QR code of your affiliate link" />
    </section>
  );
}

export function AffiliatesPage() {
  const { data: r, error, reload, setData } = useAsync(() => api<Referral>('/me/referrals'), []);
  const stats: { icon: SolidName; label: string; value: string }[] = r
    ? [
        { icon: 'affiliates', label: 'Affiliated users', value: num(r.users_referred) },
        { icon: 'crown', label: 'Your commission', value: `${r.commission_pct}%` },
        { icon: 'gift', label: 'Welcome bonus for friends', value: num(r.welcome_coins) },
        { icon: 'bars', label: 'Average per friend', value: num(r.users_referred ? Math.round(r.total_earned_coins / r.users_referred) : 0) },
      ]
    : [];
  return (
    <div className="sow-page">
      <PageHead title="Affiliates" subtitle="Become an affiliate and earn for every referral" />
      {error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !r ? (
        <SkeletonRows count={6} />
      ) : (
        <>
          <section className="sow-blue sow-affbanner">
            <div>
              <p className="sow-eyebrow">Earn {r.commission_pct}% commission</p>
              <h2>Become a {config.siteName} affiliate</h2>
              <p>
                Get {r.commission_pct}% of everything your friends earn from tasks and surveys
                {r.welcome_coins > 0 ? `. They start with a ${num(r.welcome_coins)} coin welcome bonus.` : '.'}
              </p>
            </div>
            <FriendsArt />
          </section>
          <CodeCard r={r} onChange={(x) => setData(() => x)} />
          <div className="sow-affstats">
            <section className="sow-blue sow-affstats__total" aria-label="Lifetime revenue">
              <p>Lifetime revenue</p>
              <p className="sow-wcard__value">
                <Coin size={30} /> {num(r.total_earned_coins)}
              </p>
              <p>Commissions are added to your balance automatically.</p>
            </section>
            {stats.map((s) => (
              <div key={s.label} className="sow-panel sow-affstat">
                <IconBox name={s.icon} />
                <span className="sow-muted">{s.label}</span>
                <strong>{s.value}</strong>
              </div>
            ))}
          </div>
          <EarningsChart title="Revenue Overview" type="referral" />
          <TransactionsTable
            title="Commissions"
            fixedType="referral"
            empty={
              <Empty title="No commissions yet" icon="affiliates">
                Share your link. When a friend earns, your commission shows up here.
              </Empty>
            }
          />
        </>
      )}
    </div>
  );
}

/** Overview card on the profile page. */
export function AffiliateSummary({ r }: { r: Referral }) {
  return (
    <dl className="sow-kv">
      <div>
        <dt>Friends affiliated</dt>
        <dd>{num(r.users_referred)}</dd>
      </div>
      <div>
        <dt>Earn commission</dt>
        <dd>{r.commission_pct}%</dd>
      </div>
      <div>
        <dt>Lifetime revenue</dt>
        <dd>
          <CoinAmount value={r.total_earned_coins} strong />
        </dd>
      </div>
    </dl>
  );
}
