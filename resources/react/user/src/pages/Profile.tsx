import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link, Navigate, NavLink, useNavigate, useParams } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { Achievement, Paginated, Payout, Profile, Transaction } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Avatar, CoinAmount, Icon, IconBox, Solid, type SolidName } from '../components/brand';
import { EarningsChart } from '../components/EarningsChart';
import { PayoutsList, RecentTransactions, TransactionsTable } from '../components/History';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { Empty, ErrorBox, Notice, SkeletonCards, SkeletonRows, StatusChip } from '../components/ui';
import { countries } from '../lib/countries';
import { flag, formatDate, humanize, num, parseDate, toCoins } from '../lib/format';
import { usePrefs, type Prefs } from '../lib/prefs';
import { useAsync } from '../lib/useAsync';
import { AffiliateSummary } from './Affiliates';
import { StartedTasksPanel } from './MyTasks';

const TABS: { key: string; label: string; icon: SolidName }[] = [
  { key: '', label: 'Overview', icon: 'grid' },
  { key: 'tasks', label: 'Tasks', icon: 'tasks' },
  { key: 'settings', label: 'Settings', icon: 'gear' },
  { key: 'security', label: 'Security', icon: 'shield' },
  { key: 'transactions', label: 'Transactions', icon: 'bars' },
  { key: 'withdrawals', label: 'Withdrawals', icon: 'card' },
  { key: 'achievements', label: 'Achievements', icon: 'trophy' },
];

function Panel({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="sow-panel">
      <h2 className="sow-panel__title">{title}</h2>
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
    <Panel title="Preferences">
      <div className="sow-form">
        <div className="sow-field">
          <label htmlFor="sow-set-lang">Language</label>
          <select id="sow-set-lang" value={prefs.language} onChange={(e) => save({ language: e.target.value })}>
            <option value="en">{flag('GB')} English</option>
          </select>
        </div>
        <Toggle label="Dark mode" hint="Use dark colours on this portal." checked={prefs.theme === 'dark'} onChange={(v) => save({ theme: v ? 'dark' : 'light' })} />
        <Toggle label="Activity bar" hint="Show a feed of recent earnings at the top of the page." checked={prefs.activity_bar} onChange={(v) => save({ activity_bar: v })} />
        <Toggle label="Balance animation" hint="Count your balance up whenever you earn." checked={prefs.balance_animation} onChange={(v) => save({ balance_animation: v })} />
        <Toggle label="Earn sound" hint="Play a short sound when coins arrive." checked={prefs.earn_sound} onChange={(v) => save({ earn_sound: v })} />
        <Toggle label="Show local currency" hint="Show the approximate dollar value next to your coin balance." checked={prefs.local_currency} onChange={(v) => save({ local_currency: v })} />
      </div>
    </Panel>
  );
}

function AccountSettings({ p, onSaved }: { p: Profile; onSaved: (p: Profile) => void }) {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const [name, setName] = useState(p.display_name || '');
  const [busy, setBusy] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const update = async (key: string, body: Record<string, unknown>, msg: string) => {
    setBusy(key);
    setErr(null);
    try {
      onSaved(await api<Profile>('/me/profile', { method: 'PUT', body }));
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

  return (
    <Panel title="Account">
      <div className="sow-form">
        <form className="sow-field" onSubmit={submitName}>
          <label htmlFor="sow-set-name">Username</label>
          <div className="sow-inline-form__row">
            <input id="sow-set-name" type="text" maxLength={40} value={name} onChange={(e) => setName(e.target.value)} placeholder={p.public_name} />
            <button type="submit" className="sow-btn sow-btn--primary" disabled={busy === 'name'}>
              Save
            </button>
          </div>
          <small className="sow-muted">Maximum 40 characters. Shown on the leaderboard, live feed and chat.</small>
        </form>
        <div className="sow-field">
          <label htmlFor="sow-set-email">Email address</label>
          <input id="sow-set-email" type="email" value={p.email} readOnly />
        </div>
        <div className="sow-field">
          <label htmlFor="sow-set-country">Country</label>
          <select id="sow-set-country" value={p.country_code || ''} disabled={busy === 'country'} onChange={(e) => update('country', { country_code: e.target.value }, 'Country updated.')}>
            <option value="">Not set</option>
            {countries().map((c) => (
              <option key={c.code} value={c.code}>
                {c.flag} {c.name}
              </option>
            ))}
          </select>
        </div>
        <Toggle
          label="Private profile"
          hint="Hides your name from the leaderboard and live feed."
          checked={!p.profile_public}
          onChange={(v) => busy !== 'vis' && update('vis', { profile_public: !v }, `Profile set to ${v ? 'private' : 'public'}.`)}
        />
        {err && <Notice tone="error">{err}</Notice>}
      </div>
    </Panel>
  );
}

function DetailsCard() {
  return (
    <Panel title="Details">
      <div className="sow-setrow">
        <span>
          <strong>Survey profile</strong>
          <span className="sow-muted sow-small">Your answers match you with better surveys</span>
        </span>
        <Link to="/profile-questions" className="sow-btn sow-btn--soft">
          Edit
        </Link>
      </div>
      <div className="sow-setrow">
        <span>
          <strong>Affiliate code</strong>
          <span className="sow-muted sow-small">Customize your code and share your link</span>
        </span>
        <Link to="/affiliates" className="sow-btn sow-btn--soft">
          Change
        </Link>
      </div>
    </Panel>
  );
}

function Security() {
  const { logout } = useAuth();
  const navigate = useNavigate();
  const [del, setDel] = useState(false);
  const [busy, setBusy] = useState(false);
  const [pw, setPw] = useState('');
  const [err, setErr] = useState<string | null>(null);
  const leave = async () => {
    await logout();
    navigate('/');
  };
  const doDelete = async (e: FormEvent) => {
    e.preventDefault();
    setErr(null);
    setBusy(true);
    try {
      await api('/me/delete-account', { method: 'POST', body: { password: pw } });
      setDel(false);
      await leave();
    } catch (ex) {
      setErr(errorMessage(ex));
    } finally {
      setBusy(false);
    }
  };
  return (
    <Panel title="Security">
      <div className="sow-setrow">
        <span>
          <strong>Sign out</strong>
          <span className="sow-muted sow-small">End your session on this device</span>
        </span>
        <button type="button" className="sow-btn sow-btn--soft" onClick={leave}>
          Sign Out
        </button>
      </div>
      <div className="sow-setrow">
        <span>
          <strong>Delete account</strong>
          <span className="sow-muted sow-small">Closes your account for good. Any remaining balance is forfeited.</span>
        </span>
        <button type="button" className="sow-btn sow-btn--danger" onClick={() => setDel(true)}>
          Delete
        </button>
      </div>
      {del && (
        <Modal title="Delete your account?" onClose={() => !busy && setDel(false)}>
          <form className="sow-form" onSubmit={doDelete}>
            <p>This permanently closes your account. Any remaining balance is forfeited and you will be logged out everywhere. This cannot be undone.</p>
            <div className="sow-field">
              <label htmlFor="sow-del-pw">Confirm with your password</label>
              <input id="sow-del-pw" type="password" autoComplete="current-password" value={pw} onChange={(e) => setPw(e.target.value)} />
            </div>
            {err && <Notice tone="error">{err}</Notice>}
            <div className="sow-modal__actions">
              <button type="button" className="sow-btn sow-btn--ghost" onClick={() => setDel(false)} disabled={busy}>
                Cancel
              </button>
              <button type="submit" className="sow-btn sow-btn--danger" disabled={!pw || busy}>
                {busy ? 'Deleting…' : 'Delete account'}
              </button>
            </div>
          </form>
        </Modal>
      )}
    </Panel>
  );
}

function Overview({ p }: { p: Profile }) {
  const tx = useAsync(() => api<Paginated<Transaction>>('/me/transactions', { query: { per_page: 6 } }), []);
  const payouts = useAsync(() => api<Payout[]>('/me/payouts'), []);
  const viewAll = (to: string) => (
    <Link to={to} className="sow-link">
      View All
    </Link>
  );
  return (
    <div className="sow-overview">
      <div className="sow-stack">
        <EarningsChart />
        <section className="sow-panel">
          <div className="sow-panel__head">
            <h2 className="sow-panel__title">Recent activity</h2>
            {viewAll('/profile/transactions')}
          </div>
          {tx.error ? (
            <ErrorBox message={tx.error} onRetry={tx.reload} />
          ) : !tx.data ? (
            <SkeletonRows count={4} />
          ) : tx.data.items.length ? (
            <RecentTransactions items={tx.data.items} />
          ) : (
            <Empty
              title="No completed tasks yet"
              icon="tasks"
              action={
                <Link to="/offers" className="sow-btn sow-btn--primary">
                  Explore Tasks
                </Link>
              }
            >
              Complete a task and its reward shows up here.
            </Empty>
          )}
        </section>
      </div>
      <div className="sow-stack">
        <section className="sow-panel">
          <h2 className="sow-panel__title">Affiliates</h2>
          <p className="sow-muted">Become an affiliate and earn for every referral</p>
          <AffiliateSummary r={p.referral} />
          <Link to="/affiliates" className="sow-btn sow-btn--soft sow-btn--block">
            <Solid name="affiliates" /> Share your code
          </Link>
        </section>
        <section className="sow-panel">
          <div className="sow-panel__head">
            <h2 className="sow-panel__title">Recent withdrawals</h2>
            {viewAll('/profile/withdrawals')}
          </div>
          {payouts.error ? (
            <ErrorBox message={payouts.error} onRetry={payouts.reload} />
          ) : !payouts.data ? (
            <SkeletonRows count={2} />
          ) : payouts.data.length ? (
            <ul className="sow-list">
              {payouts.data.slice(0, 4).map((x) => (
                <li key={x.id} className="sow-list__item">
                  <span className="sow-list__main">
                    <strong>{humanize(x.method)}</strong>
                    <span className="sow-muted sow-small">{formatDate(x.requested_at)}</span>
                  </span>
                  <CoinAmount value={toCoins(x.amount_usd)} strong />
                  <StatusChip status={x.status} />
                </li>
              ))}
            </ul>
          ) : (
            <Empty title="No withdrawals yet" icon="card">
              Cash out your earnings and the withdrawal shows up here.
            </Empty>
          )}
        </section>
      </div>
    </div>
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
            <Solid name={a.unlocked ? 'trophy' : 'lock'} size={22} />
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
  const { tab = '' } = useParams();
  const tabs = useRef<HTMLElement>(null);
  const { data: p, error, reload, setData } = useAsync(() => api<Profile>('/me/profile'), []);

  // the tab strip scrolls sideways on phones: keep the active tab visible
  const ready = !!p;
  useEffect(() => {
    const strip = tabs.current;
    const el = strip?.querySelector<HTMLElement>('.is-active');
    if (strip && el) strip.scrollLeft = el.offsetLeft - strip.offsetLeft - 16;
  }, [tab, ready]);

  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!p) return <SkeletonRows count={6} />;
  if (!TABS.some((t) => t.key === tab)) return <Navigate to="/profile" replace />;
  const name = p.display_name || p.public_name || p.email;
  const lvl = p.level;
  const pct = Math.round(lvl.progress * 100);
  const stats: { icon: SolidName; value: number; label: string }[] = [
    { icon: 'wallet', value: p.stats.total_earnings_coins, label: 'Total earned' },
    { icon: 'bars', value: p.stats.earnings_30d_coins, label: 'Last 30 days' },
    { icon: 'check', value: p.stats.completed_offers, label: 'Completed tasks' },
    { icon: 'affiliates', value: p.stats.users_referred, label: 'Friends referred' },
  ];

  return (
    <div className="sow-page">
      <section className="sow-panel sow-prof">
        <Avatar initial={name} color={p.avatar_color} size={84} />
        <div className="sow-prof__main">
          <h1>{name}</h1>
          <p className="sow-muted">Joined {parseDate(p.created_at)?.toLocaleDateString() ?? ''}</p>
          <div className="sow-chips">
            <span className="sow-pill">
              <strong>ID:</strong> {p.id}
            </span>
            {p.country_code && (
              <span className="sow-pill">
                {flag(p.country_code)} {p.country_code}
              </span>
            )}
            {!p.profile_public && (
              <span className="sow-pill">
                <Solid name="lock" size={12} /> Private
              </span>
            )}
          </div>
        </div>
        <Link to="/rewards" className="sow-prof__level">
          <span>
            <strong>Level Program</strong>
            <span>Level {lvl.level}</span>
          </span>
          <span className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Level progress">
            <span style={{ width: `${pct}%` }} />
          </span>
          <span className="sow-muted sow-small">
            <span>{num(lvl.xp)} XP</span>
            <span>{num(lvl.xp_to_next)} XP to next level</span>
          </span>
        </Link>
      </section>

      {p.stats.total_earnings_coins > 0 ? (
        <div className="sow-statrow sow-statrow--4">
          {stats.map((s) => (
            <div key={s.label} className="sow-panel sow-stat">
              <IconBox name={s.icon} />
              <span>
                <span className="sow-muted sow-small">{s.label}</span>
                <strong>{num(s.value)}</strong>
              </span>
            </div>
          ))}
        </div>
      ) : (
        <section className="sow-panel sow-callout">
          <IconBox name="wallet" size={48} />
          <div className="sow-callout__text">
            <h3>Your earnings will show here</h3>
            <p className="sow-muted">Complete your first task and this is where your totals add up</p>
          </div>
          <Link to="/offers" className="sow-btn sow-btn--primary">
            Start Earning Now <Icon name="arrow" size={16} />
          </Link>
        </section>
      )}

      <nav ref={tabs} className="sow-seg sow-seg--tabs" aria-label="Profile sections">
        {TABS.map((t) => (
          <NavLink key={t.key} to={t.key ? `/profile/${t.key}` : '/profile'} end className={({ isActive }) => (isActive ? 'is-active' : '')}>
            <Solid name={t.icon} size={16} /> {t.label}
          </NavLink>
        ))}
      </nav>

      {tab === '' && <Overview p={p} />}
      {tab === 'tasks' && <StartedTasksPanel />}
      {tab === 'settings' && (
        <div className="sow-two-col">
          <div className="sow-stack">
            <AccountSettings p={p} onSaved={(np) => setData(() => np)} />
            <DetailsCard />
          </div>
          <SiteSettings />
        </div>
      )}
      {tab === 'security' && <Security />}
      {tab === 'transactions' && <TransactionsTable />}
      {tab === 'withdrawals' && (
        <PayoutsList
          title="Withdrawals"
          action={
            <Link to="/withdraw" className="sow-btn sow-btn--primary">
              Withdraw
            </Link>
          }
        />
      )}
      {tab === 'achievements' && <Achievements />}
    </div>
  );
}
