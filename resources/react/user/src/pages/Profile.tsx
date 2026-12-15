import { useState, type FormEvent, type ReactNode } from 'react';
import { useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { Achievement, Profile } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Avatar, Icon } from '../components/brand';
import { EarningsChart } from '../components/EarningsChart';
import { PayoutsList, TransactionsTable } from '../components/History';
import { Modal } from '../components/Modal';
import { ReferralsCard } from '../components/Referrals';
import { useToast } from '../components/Toast';
import { ErrorBox, Notice, SkeletonCards, SkeletonRows } from '../components/ui';
import { countries } from '../lib/countries';
import { flag, formatDate, num, timeAgo } from '../lib/format';
import { usePrefs, type Prefs } from '../lib/prefs';
import { useAsync } from '../lib/useAsync';

type Tab = 'general' | 'earnings' | 'withdrawals' | 'achievements';

function Panel({ icon, title, children }: { icon: Parameters<typeof Icon>[0]['name']; title: string; children: ReactNode }) {
  return (
    <section className="sow-panel">
      <div className="sow-panel__head">
        <h2 className="sow-panel__title">
          <Icon name={icon} /> {title}
        </h2>
      </div>
      {children}
    </section>
  );
}

function Toggle({ label, hint, checked, onChange }: { label: string; hint: string; checked: boolean; onChange: (v: boolean) => void }) {
  return (
    <label className="sow-toggle">
      <span>
        <strong>{label}</strong>
        <span className="sow-muted sow-small">{hint}</span>
      </span>
      <input type="checkbox" role="switch" checked={checked} onChange={(e) => onChange(e.target.checked)} />
      <span className="sow-toggle__ui" aria-hidden="true" />
    </label>
  );
}

function SiteSettings() {
  const { prefs, setPrefs } = usePrefs();
  const toast = useToast();
  const save = (patch: Partial<Prefs>) => setPrefs(patch).catch((e) => toast(errorMessage(e), 'error'));
  return (
    <Panel icon="palette" title="Site settings">
      <div className="sow-form">
        <div className="sow-field">
          <label htmlFor="sow-set-lang">Language</label>
          <select id="sow-set-lang" value={prefs.language} onChange={(e) => save({ language: e.target.value })}>
            <option value="en">{flag('GB')} English</option>
          </select>
        </div>
        <Toggle label="Balance animation" hint="Count your balance up whenever you earn." checked={prefs.balance_animation} onChange={(v) => save({ balance_animation: v })} />
        <Toggle label="Earn sound" hint="Play a short sound when coins arrive." checked={prefs.earn_sound} onChange={(v) => save({ earn_sound: v })} />
        <Toggle label="Show local currency" hint="Show the approximate dollar value next to your coin balance." checked={prefs.local_currency} onChange={(v) => save({ local_currency: v })} />
      </div>
    </Panel>
  );
}

function ProfileSettings({ p, onSaved }: { p: Profile; onSaved: (p: Profile) => void }) {
  const { logout, refreshMe } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const [name, setName] = useState(p.display_name || '');
  const [busy, setBusy] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [del, setDel] = useState(false);
  const [pw, setPw] = useState('');
  const [delErr, setDelErr] = useState<string | null>(null);
  const list = countries();

  const update = async (key: string, body: Record<string, unknown>, msg: string) => {
    setBusy(key);
    setErr(null);
    try {
      const res = await api<Profile>('/me/profile', { method: 'PUT', body });
      onSaved(res);
      refreshMe();
      toast(msg);
    } catch (e) {
      setErr(errorMessage(e));
    } finally {
      setBusy(null);
    }
  };

  const submitName = (e: FormEvent) => {
    e.preventDefault();
    if (name.trim().length > 40) return setErr('Display name: maximum 40 characters.');
    update('name', { display_name: name.trim() }, 'Display name updated.');
  };

  const doDelete = async (e: FormEvent) => {
    e.preventDefault();
    setDelErr(null);
    setBusy('delete');
    try {
      await api('/me/delete-account', { method: 'POST', body: { password: pw } });
      setDel(false);
      await logout();
      navigate('/');
    } catch (ex) {
      setDelErr(errorMessage(ex));
    } finally {
      setBusy(null);
    }
  };

  return (
    <Panel icon="gear" title="Profile settings">
      <div className="sow-form">
        <form className="sow-field" onSubmit={submitName}>
          <label htmlFor="sow-set-name">Display name</label>
          <div className="sow-inline-form__row">
            <input id="sow-set-name" type="text" maxLength={40} value={name} onChange={(e) => setName(e.target.value)} placeholder={p.public_name} />
            <button type="submit" className="sow-btn sow-btn--primary" disabled={busy === 'name'}>
              Change
            </button>
          </div>
          <small className="sow-muted">Maximum 40 characters. Shown on the leaderboard, live feed and chat.</small>
        </form>

        <fieldset className="sow-fieldset">
          <legend>Profile visibility</legend>
          <p className="sow-muted sow-small">A private profile hides your name from the leaderboard and live feed.</p>
          <div className="sow-radios">
            {[
              { v: true, l: 'Public' },
              { v: false, l: 'Private' },
            ].map((o) => (
              <label key={o.l} className="sow-radio">
                <input type="radio" name="sow-visibility" checked={!!p.profile_public === o.v} disabled={busy === 'vis'} onChange={() => update('vis', { profile_public: o.v }, `Profile set to ${o.l.toLowerCase()}.`)} />
                <span>{o.l}</span>
              </label>
            ))}
          </div>
        </fieldset>

        <div className="sow-field">
          <label htmlFor="sow-set-country">Country</label>
          <p className="sow-muted sow-small">Shown on your public profile unless it is private.</p>
          <select id="sow-set-country" value={p.country_code || ''} disabled={busy === 'country'} onChange={(e) => update('country', { country_code: e.target.value }, 'Country updated.')}>
            <option value="">Not set</option>
            {list.map((c) => (
              <option key={c.code} value={c.code}>
                {c.flag} {c.name}
              </option>
            ))}
          </select>
        </div>

        {err && <Notice tone="error">{err}</Notice>}

        <div className="sow-row-btns">
          <button
            type="button"
            className="sow-btn sow-btn--ghost"
            onClick={async () => {
              await logout();
              navigate('/');
            }}
          >
            Log out
          </button>
          <button type="button" className="sow-linkbtn sow-neg" onClick={() => setDel(true)}>
            Delete account
          </button>
        </div>
      </div>
      {del && (
        <Modal title="Delete your account?" onClose={() => busy !== 'delete' && setDel(false)}>
          <form className="sow-form" onSubmit={doDelete}>
            <p>This permanently closes your account. Any remaining balance is forfeited and you will be logged out everywhere. This cannot be undone.</p>
            <div className="sow-field">
              <label htmlFor="sow-del-pw">Confirm with your password</label>
              <input id="sow-del-pw" type="password" autoComplete="current-password" value={pw} onChange={(e) => setPw(e.target.value)} />
            </div>
            {delErr && <Notice tone="error">{delErr}</Notice>}
            <div className="sow-modal__actions">
              <button type="button" className="sow-btn sow-btn--ghost" onClick={() => setDel(false)} disabled={busy === 'delete'}>
                Cancel
              </button>
              <button type="submit" className="sow-btn sow-btn--danger" disabled={!pw || busy === 'delete'}>
                {busy === 'delete' ? 'Deleting…' : 'Delete account'}
              </button>
            </div>
          </form>
        </Modal>
      )}
    </Panel>
  );
}

function Achievements() {
  const { data, error, loading, reload } = useAsync(() => api<Achievement[]>('/me/achievements'), []);
  if (loading && !data) return <SkeletonCards count={6} />;
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  return (
    <div className="sow-agrid">
      {(data || []).map((a) => (
        <div key={a.key} className={`sow-ach${a.unlocked ? ' is-unlocked' : ''}`}>
          <span className="sow-ach__badge" aria-hidden="true">
            <Icon name={a.unlocked ? 'trophy' : 'lock'} size={22} />
          </span>
          <strong>{a.title}</strong>
          <span className="sow-muted sow-small">{a.description}</span>
          <div className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={a.target} aria-valuenow={a.progress} aria-label={a.title}>
            <span style={{ width: `${Math.min(100, (a.progress / Math.max(1, a.target)) * 100)}%` }} />
          </div>
          <span className="sow-small">
            {a.unlocked ? 'Unlocked' : `${num(a.progress)} / ${num(a.target)}`}
          </span>
        </div>
      ))}
    </div>
  );
}

export function ProfilePage() {
  const { data, error, loading, reload, setData } = useAsync(() => api<Profile>('/me/profile'), []);
  const [tab, setTab] = useState<Tab>('general');

  if (loading && !data) return <SkeletonRows count={6} />;
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!data) return null;
  const p = data;
  const name = p.display_name || p.public_name || p.email;
  const lvl = p.level;
  const stats: { icon: Parameters<typeof Icon>[0]['name']; value: number; label: string }[] = [
    { icon: 'spark', value: p.stats.total_earnings_coins, label: 'Total earnings' },
    { icon: 'check', value: p.stats.completed_offers, label: 'Completed offers' },
    { icon: 'users', value: p.stats.users_referred, label: 'Users referred' },
    { icon: 'clock', value: p.stats.earnings_30d_coins, label: 'Earnings last 30 days' },
  ];

  return (
    <div className="sow-page">
      <div className="sow-prof-top">
        <section className="sow-panel sow-prof-card">
          <Avatar initial={name} color={p.avatar_color} size={84} badge={p.country_code ? <span title={p.country_code}>{flag(p.country_code)}</span> : undefined} />
          <div className="sow-prof-card__body">
            <h1 className="sow-prof-card__name">
              <span className="sow-lvl" title={`Level ${lvl.level}`}>
                {lvl.level}
              </span>
              {name}
            </h1>
            <p className="sow-muted sow-small">
              Joined {timeAgo(p.created_at)} <span className="sow-online">Online</span>
            </p>
            <div className="sow-xp">
              <div className="sow-xp__labels">
                <span>
                  <strong>{num(lvl.xp)} XP</strong> earned
                </span>
                <span className="sow-muted">{num(lvl.xp_to_next)} XP to level {lvl.level + 1}</span>
              </div>
              <div className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(lvl.progress * 100)} aria-label="Level progress">
                <span style={{ width: `${Math.round(lvl.progress * 100)}%` }} />
              </div>
            </div>
          </div>
        </section>
        <section className="sow-panel sow-prof-stats" aria-label="Your stats">
          {stats.map((s) => (
            <div key={s.label} className="sow-prof-stat">
              <span className="sow-prof-stat__icon">
                <Icon name={s.icon} />
              </span>
              <span>
                <strong>{num(s.value)}</strong>
                <span className="sow-muted sow-small">{s.label}</span>
              </span>
            </div>
          ))}
        </section>
      </div>

      <EarningsChart />

      <div className="sow-tabs" role="tablist" aria-label="Profile sections">
        {(['general', 'earnings', 'withdrawals', 'achievements'] as Tab[]).map((t) => (
          <button key={t} type="button" role="tab" aria-selected={tab === t} className={tab === t ? 'is-active' : ''} onClick={() => setTab(t)}>
            {t.charAt(0).toUpperCase() + t.slice(1)}
          </button>
        ))}
      </div>

      {tab === 'general' && (
        <div className="sow-two-col">
          <Panel icon="info" title="Your info">
            <dl className="sow-info">
              <div>
                <dt>User ID</dt>
                <dd>{p.id}</dd>
              </div>
              <div>
                <dt>Balance</dt>
                <dd>{num(p.balance_coins)} coins</dd>
              </div>
              <div>
                <dt>Referral earnings</dt>
                <dd>{num(p.stats.referral_earnings_coins)} coins</dd>
              </div>
              <div>
                <dt>Date joined</dt>
                <dd>{formatDate(p.created_at)}</dd>
              </div>
              <div className="sow-info__wide">
                <dt>Email</dt>
                <dd>{p.email}</dd>
              </div>
            </dl>
          </Panel>
          <SiteSettings />
          <ProfileSettings p={p} onSaved={(np) => setData(() => np)} />
          <ReferralsCard initial={p.referral} />
        </div>
      )}
      {tab === 'earnings' && <TransactionsTable />}
      {tab === 'withdrawals' && <PayoutsList />}
      {tab === 'achievements' && <Achievements />}
    </div>
  );
}
