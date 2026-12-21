import { useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { DailyBonus, Quest, Quests } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { BadgeArt, CalendarArt, FlameArt, GiftArt, PeopleArt, TicketArt } from '../components/art';
import { Carousel, Coin, Icon, PageHead, SectionHead, Solid } from '../components/brand';
import { QuestCard } from '../components/cards';
import { PromoCodeForm } from '../components/claims';
import { Modal } from '../components/Modal';
import { useToast } from '../components/Toast';
import { ErrorBox, Notice, SkeletonCards, SkeletonRows } from '../components/ui';
import { config } from '../config';
import { duration, num } from '../lib/format';
import { buildTiers, tierWindow, type Tier } from '../lib/tiers';
import { useAsync } from '../lib/useAsync';

const coinsWord = () => config.currencyPlural.toLowerCase();

function LevelBanner({ d, tiers }: { d: DailyBonus; tiers: Tier[] }) {
  const lvl = d.level;
  const current = tiers.reduce((best, t, i) => (t.unlocked ? i : best), 0);
  return (
    <section className="sow-blue sow-lvlbanner" aria-label="Your level">
      <div className="sow-lvlbanner__main">
        <div className="sow-lvlbanner__head">
          <BadgeArt tier={current} />
          <div>
            <h2>Level {lvl.level}</h2>
            <p>
              {num(lvl.xp_to_next)} XP to level {lvl.level + 1}. You earn 1 XP for every coin.
            </p>
          </div>
        </div>
        <ol className="sow-lvlbanner__tiers">
          {tierWindow(tiers).map((t) => (
            <li key={t.level}>
              <span className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(t.progress * 100)} aria-label={`Progress to level ${t.level}`}>
                <span style={{ width: `${t.progress * 100}%` }} />
              </span>
              <span className="sow-lvlbanner__tier">
                <BadgeArt tier={tiers.indexOf(t)} muted={!t.unlocked} />
                <span>
                  Level {t.level}
                  <strong>{num(t.coins)} / day</strong>
                </span>
              </span>
            </li>
          ))}
        </ol>
      </div>
      <div className="sow-lvlbanner__art">
        <GiftArt />
      </div>
    </section>
  );
}

function BonusCard({ tone, art, title, note, top, children }: { tone: string; art: ReactNode; title: string; note: ReactNode; top?: ReactNode; children: ReactNode }) {
  return (
    <div className={`sow-bonuscard sow-bonuscard--${tone}`}>
      {top}
      {art}
      <h3>{title}</h3>
      <p>{note}</p>
      {children}
    </div>
  );
}

function StreakCard({ d, busy, onClaim }: { d: DailyBonus; busy: boolean; onClaim: () => void }) {
  const day = d.claimed_today ? d.streak : d.next_day;
  const shown = d.steps.slice(0, 7);
  const missing = Math.max(0, d.min_earned_coins_30d - d.earned_coins_30d);
  return (
    <BonusCard
      tone="orange"
      art={<FlameArt lit={d.streak > 0 || d.eligible} />}
      title="Daily streak"
      note={
        !d.enabled ? (
          'Paused right now'
        ) : d.claimed_today ? (
          `Next claim in ${duration(d.next_reset_in_sec)}`
        ) : (
          <>
            Day {day} · {d.multiplier}x bonus
          </>
        )
      }
      top={
        <ol className="sow-days" aria-label={`Day ${day} of your streak`}>
          {shown.map((s) => {
            const done = s.day < day || (s.day === day && d.claimed_today);
            return (
              <li key={s.day} className={done ? 'is-done' : s.day === day ? 'is-now' : ''} title={`Day ${s.day}: ${s.multiplier}x, ${num(s.coins)} ${coinsWord()}`}>
                {done ? <Solid name="flame" size={11} /> : s.day}
              </li>
            );
          })}
        </ol>
      }
    >
      {d.enabled && d.eligible && !d.claimed_today ? (
        <button type="button" className="sow-btn sow-btn--primary" onClick={onClaim} disabled={busy}>
          {busy ? 'Claiming…' : `Claim ${num(d.next_claim_coins)}`}
        </button>
      ) : d.enabled && !d.claimed_today ? (
        <Link to="/offers" className="sow-bonuscard__btn" title={`Earn at least ${num(d.min_earned_coins_30d)} ${coinsWord()} in 30 days to unlock the daily bonus`}>
          Earn {num(missing)} more
        </Link>
      ) : (
        <span className="sow-bonuscard__btn">{d.claimed_today ? 'Claimed today' : 'Unavailable'}</span>
      )}
    </BonusCard>
  );
}

function QuestSummary({ title, list, resetIn, tone, art }: { title: string; list: Quest[]; resetIn?: number; tone: string; art: ReactNode }) {
  const done = list.filter((q) => q.completed).length;
  const claimable = list.filter((q) => q.completed && !q.claimed).length;
  return (
    <BonusCard tone={tone} art={art} title={title} note={list.length ? `${done} of ${list.length} completed` : 'Nothing right now'}>
      <a href="#sow-missions" className="sow-bonuscard__btn">
        {claimable > 0 ? `Claim ${claimable} reward${claimable === 1 ? '' : 's'}` : resetIn != null && list.length > 0 && done === list.length ? `New in ${duration(resetIn)}` : 'View missions'}
      </a>
    </BonusCard>
  );
}

function TierCard({ t, index, d }: { t: Tier; index: number; d: DailyBonus }) {
  const max = d.steps.length ? d.steps[d.steps.length - 1] : null;
  return (
    <article className={`sow-tier sow-tier--${index % 6}`}>
      <BadgeArt tier={index} />
      <h3>Level {t.level}</h3>
      <p className="sow-muted sow-small">{t.unlocked ? 'Unlocked' : `${num(t.xpLeft)} XP more to unlock`}</p>
      <p className="sow-tier__row">
        <span>Daily bonus</span>
        <strong>
          <Coin size={15} /> {num(t.coins)}
        </strong>
      </p>
      {max && (
        <p className="sow-tier__perk">
          <Solid name={t.unlocked ? 'check' : 'lock'} size={16} /> Up to {num(Math.round(t.coins * max.multiplier))} a day from day {max.day}
        </p>
      )}
      <span className={`sow-tier__state${t.unlocked ? ' is-on' : ''}`}>
        {t.unlocked ? (
          <>
            <Icon name="check" size={15} /> Unlocked
          </>
        ) : (
          <>
            <Solid name="lock" size={14} /> Locked
          </>
        )}
      </span>
    </article>
  );
}

export function RewardsPage() {
  const { refreshMe } = useAuth();
  const toast = useToast();
  const daily = useAsync(() => api<DailyBonus>('/me/daily-bonus'), []);
  const quests = useAsync(() => api<Quests>('/me/quests'), []);
  const [busy, setBusy] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [promo, setPromo] = useState(false);

  const run = async (key: string, fn: () => Promise<number>) => {
    setBusy(key);
    setErr(null);
    try {
      toast(`+${num(await fn())} ${coinsWord()} added to your balance!`);
      refreshMe();
    } catch (e) {
      setErr(errorMessage(e));
    } finally {
      setBusy(null);
    }
  };
  const claimDaily = () =>
    run('daily', async () => {
      const res = await api<DailyBonus>('/me/daily-bonus/claim', { method: 'POST' });
      daily.setData(() => res);
      return res.claimed_coins ?? 0;
    });
  const claimQuest = (q: Quest) =>
    run(q.key, async () => {
      const res = await api<Quests>(`/me/quests/${encodeURIComponent(q.key)}/claim`, { method: 'POST' });
      quests.setData(() => res);
      return res.claimed_coins ?? q.reward_coins;
    });

  const d = daily.data;
  const tiers = d ? buildTiers(d.levels, d.level) : [];
  const q = quests.data;
  const missions = q?.enabled ? [...q.daily.map((x) => ({ x, label: 'Daily' })), ...q.weekly.map((x) => ({ x, label: 'Weekly' }))] : [];
  const completed = missions.filter((m) => m.x.completed).length;

  return (
    <div className="sow-page">
      <PageHead title="Rewards" subtitle="Level up by earning and enjoy even more benefits" />
      {err && <Notice tone="error">{err}</Notice>}
      {daily.error ? <ErrorBox message={daily.error} onRetry={daily.reload} /> : !d ? <SkeletonRows count={3} /> : <LevelBanner d={d} tiers={tiers} />}

      <section className="sow-band">
        <SectionHead title="Your bonuses" />
        <div className="sow-bonusgrid">
          {d && <StreakCard d={d} busy={busy === 'daily'} onClaim={claimDaily} />}
          {q?.enabled && (
            <>
              <QuestSummary title="Daily missions" list={q.daily} resetIn={q.resets.daily} tone="blue" art={<CalendarArt />} />
              <QuestSummary title="Weekly missions" list={q.weekly} resetIn={q.resets.weekly} tone="gold" art={<GiftArt />} />
            </>
          )}
          <BonusCard tone="green" art={<PeopleArt />} title="Invite friends" note="Earn from what they make">
            <Link to="/affiliates" className="sow-bonuscard__btn">
              Get your link
            </Link>
          </BonusCard>
          <BonusCard tone="red" art={<TicketArt />} title="Promo code" note="Got a code?">
            <button type="button" className="sow-bonuscard__btn" onClick={() => setPromo(true)}>
              Redeem
            </button>
          </BonusCard>
        </div>
      </section>

      {d && tiers.length > 0 && (
        <section className="sow-band">
          <SectionHead title="Level Program" subtitle="The higher your level, the bigger your daily bonus" />
          <div className="sow-tiergrid">
            {tiers.map((t, i) => (
              <TierCard key={t.level} t={t} index={i} d={d} />
            ))}
          </div>
        </section>
      )}

      <div id="sow-missions">
        {quests.error ? (
          <ErrorBox message={quests.error} onRetry={quests.reload} />
        ) : !q ? (
          <SkeletonCards count={4} />
        ) : !q.enabled ? null : missions.length === 0 ? (
          <Notice>No missions right now. Check back tomorrow.</Notice>
        ) : (
          <Carousel id="sow-missions-t" title="Missions" subtitle={`${completed} of ${missions.length} completed. Daily missions refresh every day, weekly missions every Monday.`}>
            {missions.map(({ x, label }) => (
              <QuestCard key={x.key} q={x} label={label} onClaim={claimQuest} busy={busy === x.key} />
            ))}
          </Carousel>
        )}
      </div>

      {promo && (
        <Modal title="Redeem a promo code" onClose={() => setPromo(false)}>
          <PromoCodeForm autoFocus onDone={() => setPromo(false)} />
        </Modal>
      )}
    </div>
  );
}
