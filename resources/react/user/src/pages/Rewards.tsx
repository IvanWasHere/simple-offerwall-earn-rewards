import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import type { DailyBonus, Quest, Quests } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Coin, Icon } from '../components/brand';
import { QuestCard } from '../components/cards';
import { ReferralsCard } from '../components/Referrals';
import { useToast } from '../components/Toast';
import { ErrorBox, Notice, SkeletonRows } from '../components/ui';
import { duration, num } from '../lib/format';
import { useAsync } from '../lib/useAsync';

/** CSS/SVG flame with the streak number. */
function Flame({ streak, lit }: { streak: number; lit: boolean }) {
  return (
    <div className={`sow-flame${lit ? ' is-lit' : ''}`}>
      <svg viewBox="0 0 120 150" width="110" height="138" aria-hidden="true">
        <defs>
          <linearGradient id="sow-fl-a" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stopColor={lit ? '#ffd25e' : '#9aa3b8'} />
            <stop offset="1" stopColor={lit ? '#ff5a1f' : '#4b546b'} />
          </linearGradient>
        </defs>
        <path d="M60 4C66 34 100 52 100 96c0 28-18 50-40 50S20 124 20 96c0-22 10-34 18-44 2 14 8 22 16 24-6-26 0-50 6-72z" fill="url(#sow-fl-a)" />
        <path d="M60 70c4 16 22 24 22 44 0 14-10 24-22 24s-22-10-22-24c0-14 10-20 14-30 2 8 6 12 8 12-2-10-2-18 0-26z" fill={lit ? '#fff3c4' : '#c9cfdd'} opacity=".85" />
      </svg>
      <span className="sow-flame__num">{streak}</span>
      <span className="sow-flame__label">day streak</span>
    </div>
  );
}

function DailyBonusCard() {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const { data, error, loading, reload, setData } = useAsync(() => api<DailyBonus>('/me/daily-bonus'), []);
  const [busy, setBusy] = useState(false);
  const [claimErr, setClaimErr] = useState<string | null>(null);

  const claim = async () => {
    setBusy(true);
    setClaimErr(null);
    try {
      const res = await api<DailyBonus>('/me/daily-bonus/claim', { method: 'POST' });
      setData(() => res);
      toast(`+${num(res.claimed_coins ?? 0)} coins added to your balance!`);
      refreshMe();
    } catch (e) {
      setClaimErr(errorMessage(e));
    } finally {
      setBusy(false);
    }
  };

  if (loading && !data) return <SkeletonRows count={4} />;
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!data) return null;
  if (!data.enabled) return <Notice>The daily bonus is currently paused.</Notice>;

  const curDay = data.claimed_today ? data.streak : data.next_day;
  const maxMult = data.steps.length ? data.steps[data.steps.length - 1].multiplier : 1;
  const reason = data.claimed_today
    ? `Already claimed today — come back in ${duration(data.next_reset_in_sec)}.`
    : !data.eligible
      ? `Earn at least ${num(data.min_earned_coins_30d)} coins in 30 days to unlock the daily bonus (${num(data.earned_coins_30d)} so far).`
      : '';
  const maxLevel = Math.max(100, ...data.levels.map((l) => l.level));
  const pos = (lvl: number) => `${Math.min(100, (lvl / maxLevel) * 100)}%`;

  return (
    <>
      <div className="sow-daily">
        <Flame streak={data.streak} lit={data.streak > 0} />
        <div className="sow-daily__text">
          <h3>{data.streak > 0 ? 'Keep your streak going' : 'Start your streak'}</h3>
          <p className="sow-muted">
            Claim every day to grow your multiplier up to {maxMult}x, then keep it for as long as your streak lasts. Miss a day and it starts over.
          </p>
          <button type="button" className="sow-btn sow-btn--primary sow-claim" disabled={busy || data.claimed_today || !data.eligible} onClick={claim}>
            {busy ? 'Claiming…' : data.claimed_today ? 'Claimed' : 'Claim'}
            <span className="sow-coins">
              <Coin size={15} /> {num(data.next_claim_coins)}
            </span>
          </button>
          {reason && <p className="sow-muted sow-small">{reason}</p>}
          {claimErr && <Notice tone="error">{claimErr}</Notice>}
        </div>
        <div className="sow-nextclaim">
          <span className="sow-nextclaim__label">Next claim</span>
          <span className="sow-nextclaim__value">
            <Coin size={26} /> {num(data.next_claim_coins)}
          </span>
          <span className="sow-muted sow-small">
            {num(data.base_coins)} base × <span className="sow-pill sow-pill--accent">{data.multiplier}x</span>
          </span>
        </div>
      </div>

      <div className="sow-subhead">
        <h3>Streak multiplier</h3>
        <span className="sow-muted sow-small">
          Reach day {data.steps.length} to earn {maxMult}x every day
        </span>
      </div>
      <ol className="sow-stepper">
        {data.steps.map((s) => {
          const state = s.day < curDay || (s.day === curDay && data.claimed_today) ? 'done' : s.day === curDay ? 'current' : 'locked';
          return (
            <li key={s.day} className={`sow-step sow-step--${state}`}>
              <span className="sow-step__dot" aria-hidden="true">
                {s.last ? <Icon name="crown" size={14} /> : state === 'locked' ? <Icon name="lock" size={13} /> : s.day}
              </span>
              <strong>{s.multiplier}x</strong>
              <span className="sow-step__day">
                Day {s.day}
                {s.last ? '+' : ''}
              </span>
              <span className="sow-coins sow-small">
                <Coin size={12} /> {num(s.coins)}
              </span>
            </li>
          );
        })}
      </ol>

      {data.levels.length > 0 && (
        <>
          <div className="sow-subhead">
            <h3>Base bonus by level</h3>
          </div>
          <div className="sow-levelbar">
            <div className="sow-levelbar__labels">
              <span>Level {data.levels[0].level}</span>
              <span>Level {maxLevel}</span>
            </div>
            <div className="sow-levelbar__track">
              <span className="sow-levelbar__fill" style={{ width: pos(data.level.level) }} />
              <span className="sow-levelbar__marker" style={{ left: pos(data.level.level) }} title={`You are level ${data.level.level}`} />
            </div>
            <div className="sow-levelbar__ticks">
              {data.levels.map((l) => (
                <span key={l.level} style={{ left: pos(l.level) }} className={data.level.level >= l.level ? 'is-reached' : ''} title={`Level ${l.level}+`}>
                  <Coin size={12} /> {num(l.coins)}
                </span>
              ))}
            </div>
            <p className="sow-muted sow-small">You are level {data.level.level} — the higher your level, the bigger your base daily bonus.</p>
          </div>
        </>
      )}
    </>
  );
}

function QuestsCard() {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const { data, error, loading, reload, setData } = useAsync(() => api<Quests>('/me/quests'), []);
  const [busyKey, setBusyKey] = useState<string | null>(null);
  const [claimErr, setClaimErr] = useState<string | null>(null);

  const claim = async (q: Quest) => {
    setBusyKey(q.key);
    setClaimErr(null);
    try {
      const res = await api<Quests>(`/me/quests/${encodeURIComponent(q.key)}/claim`, { method: 'POST' });
      setData(() => res);
      toast(`+${num(res.claimed_coins ?? q.reward_coins)} coins — quest complete!`);
      refreshMe();
    } catch (e) {
      setClaimErr(errorMessage(e));
    } finally {
      setBusyKey(null);
    }
  };

  if (loading && !data) return <SkeletonRows count={4} />;
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!data) return null;
  if (!data.enabled) return <Notice>Quests are currently paused.</Notice>;

  const group = (title: string, list: Quest[], resetIn?: number) =>
    list.length > 0 && (
      <>
        <div className="sow-subhead">
          <h3>{title}</h3>
          {resetIn != null && (
            <span className="sow-muted sow-small">
              <Icon name="clock" size={13} /> New quests in {duration(resetIn)}
            </span>
          )}
        </div>
        <div className="sow-qgrid">
          {list.map((q) => (
            <QuestCard key={q.key} q={q} onClaim={claim} busy={busyKey === q.key} />
          ))}
        </div>
      </>
    );

  return (
    <>
      {claimErr && <Notice tone="error">{claimErr}</Notice>}
      {group('Daily quests', data.daily, data.resets.daily)}
      {group('Weekly quests', data.weekly, data.resets.weekly)}
      {!data.daily.length && !data.weekly.length && <p className="sow-muted">No quests right now — check back tomorrow.</p>}
    </>
  );
}

function BonusCodeCard() {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    if (!code.trim()) return;
    setBusy(true);
    setErr(null);
    try {
      const res = await api<{ ok: boolean; reward_coins: number }>('/me/bonus-code', { method: 'POST', body: { code: code.trim() } });
      toast(`Code redeemed: +${num(res.reward_coins)} coins!`);
      setCode('');
      refreshMe();
    } catch (ex) {
      setErr(errorMessage(ex));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="sow-panel" aria-labelledby="sow-bc-title">
      <div className="sow-panel__head">
        <h2 className="sow-panel__title" id="sow-bc-title">
          <Icon name="gift" /> Bonus code
        </h2>
      </div>
      <p className="sow-muted">Got a bonus code from a promotion or event? Enter it here to add the coins to your balance.</p>
      <form className="sow-inline-form__row" onSubmit={submit}>
        <label htmlFor="sow-bonus-code" className="sow-sr-only">
          Bonus code
        </label>
        <input id="sow-bonus-code" type="text" placeholder="Enter bonus code" autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} />
        <button type="submit" className="sow-btn sow-btn--primary" disabled={busy || !code.trim()}>
          {busy ? 'Checking…' : 'Claim'}
        </button>
      </form>
      {err && <Notice tone="error">{err}</Notice>}
    </section>
  );
}

export function RewardsPage() {
  return (
    <div className="sow-page">
      <h1 className="sow-page__title sow-center-text">Rewards</h1>
      <section className="sow-panel" aria-labelledby="sow-daily-title">
        <div className="sow-panel__head">
          <h2 className="sow-panel__title" id="sow-daily-title">
            <Icon name="gift" /> Daily bonus
          </h2>
        </div>
        <DailyBonusCard />
      </section>
      <section className="sow-panel" aria-labelledby="sow-quests-title">
        <div className="sow-panel__head sow-panel__head--stack">
          <h2 className="sow-panel__title" id="sow-quests-title">
            <Icon name="quest" /> Quests
          </h2>
          <p className="sow-muted sow-small">Personal goals that pay bonus coins. Daily quests refresh every day, weekly quests every Monday.</p>
        </div>
        <QuestsCard />
      </section>
      <div className="sow-two-col">
        <BonusCodeCard />
        <ReferralsCard />
      </div>
    </div>
  );
}
