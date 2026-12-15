import { useEffect, useState } from 'react';
import { api } from '../api/client';
import type { LeaderEntry, Leaderboard } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Avatar, Coin, Icon } from '../components/brand';
import { Empty, ErrorBox, SkeletonRows } from '../components/ui';
import { duration, num } from '../lib/format';
import { useAsync } from '../lib/useAsync';

type Board = 'surveys' | 'offers';
type Period = 'daily' | 'monthly';

function useCountdown(seconds: number | undefined, key: unknown): number {
  const [left, setLeft] = useState(seconds ?? 0);
  useEffect(() => {
    setLeft(seconds ?? 0);
    if (seconds == null) return;
    const start = Date.now();
    const t = window.setInterval(() => setLeft(Math.max(0, seconds - Math.floor((Date.now() - start) / 1000))), 1000);
    return () => window.clearInterval(t);
  }, [seconds, key]);
  return left;
}

function Stat({ value, label, accent }: { value: number; label: string; accent?: boolean }) {
  return (
    <div className={`sow-lbstat${accent ? ' is-accent' : ''}`}>
      <span className="sow-coins">
        <Coin size={14} /> <strong>{num(value)}</strong>
      </span>
      <span className="sow-lbstat__label">{label}</span>
    </div>
  );
}

function Podium({ e, place }: { e: LeaderEntry; place: 1 | 2 | 3 }) {
  return (
    <div className={`sow-podium sow-podium--${place}${e.is_you ? ' is-you' : ''}`}>
      <div className="sow-podium__avatar">
        <Avatar initial={e.initial || e.name} color={e.avatar_color} size={place === 1 ? 64 : 56} />
        <span className="sow-podium__medal" aria-label={`Rank ${place}`}>
          {place}
        </span>
      </div>
      <p className="sow-podium__name">
        {e.name}
        {e.is_you && <span className="sow-pill sow-pill--accent">You</span>}
      </p>
      <div className="sow-podium__stats">
        <Stat value={e.earned_coins} label="Earned" />
        {e.bonus_coins > 0 && <Stat value={e.bonus_coins} label="Bonus" accent />}
      </div>
    </div>
  );
}

export function LeaderboardPage() {
  const { me } = useAuth();
  const [board, setBoard] = useState<Board>('surveys');
  const [period, setPeriod] = useState<Period>('daily');
  const [how, setHow] = useState(false);
  // public endpoint; the client sends the token when logged in so `is_you` / `you` are filled
  const { data, error, loading, reload } = useAsync(() => api<Leaderboard>('/leaderboard', { query: { board, period } }), [board, period, me?.id]);
  const left = useCountdown(data?.resets_in_sec, data?.period_key);

  const entries = data?.entries || [];
  const top = entries.slice(0, 3);
  const rest = entries.slice(3);
  const pools = data?.prize_pool_coins;

  const boardCard = (b: Board, label: string) => (
    <button type="button" className={`sow-lbboard${board === b ? ' is-active' : ''}`} aria-pressed={board === b} onClick={() => setBoard(b)}>
      <span className="sow-lbboard__icon">
        <Icon name={b === 'surveys' ? 'quest' : 'gift'} />
      </span>
      <span className="sow-lbboard__label">{label}</span>
      {data?.prizes_enabled && pools && (
        <span className="sow-lbboard__pool">
          <span className="sow-coins">
            <Coin size={14} /> {num(pools[b])}
          </span>
          <span className="sow-muted sow-small">in prizes {period === 'daily' ? 'today' : 'this month'}</span>
        </span>
      )}
    </button>
  );

  return (
    <div className="sow-page sow-lb">
      <h1 className="sow-page__title sow-center-text">Leaderboard</h1>
      <div className="sow-lbboards">
        {boardCard('surveys', 'Surveys')}
        {boardCard('offers', 'Offers')}
      </div>
      <div className="sow-lbbar">
        <div className="sow-seg" role="tablist" aria-label="Period">
          {(['daily', 'monthly'] as Period[]).map((p) => (
            <button key={p} type="button" role="tab" aria-selected={period === p} className={period === p ? 'is-active' : ''} onClick={() => setPeriod(p)}>
              {p === 'daily' ? 'Daily' : 'Monthly'}
            </button>
          ))}
        </div>
        <div className="sow-lbbar__meta">
          {data && (
            <span>
              <Icon name="clock" size={14} /> Resets in <strong>{duration(left)}</strong>
            </span>
          )}
          <span className="sow-pop">
            <button type="button" className="sow-linkbtn" aria-expanded={how} onClick={() => setHow((h) => !h)}>
              <Icon name="info" size={14} /> How it works
            </button>
            {how && (
              <span className="sow-pop__box" role="note">
                Every coin you earn from {board} during the {period === 'daily' ? 'day' : 'month'} counts toward your rank.
                {data?.prizes_enabled ? ' When the period ends, the top players receive the bonus shown next to their name, credited automatically.' : ''} Bonuses and referral commissions don't count.
              </span>
            )}
          </span>
        </div>
      </div>

      {loading && !data ? (
        <SkeletonRows count={6} />
      ) : error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : entries.length === 0 ? (
        <Empty title="No one on the board yet">Be the first: complete {board === 'surveys' ? 'a survey' : 'an offer'} and claim the top spot.</Empty>
      ) : (
        <>
          <div className="sow-podiums">
            {top[1] && <Podium e={top[1]} place={2} />}
            {top[0] && <Podium e={top[0]} place={1} />}
            {top[2] && <Podium e={top[2]} place={3} />}
          </div>
          {rest.length > 0 && (
            <ol className="sow-lbrows" start={4}>
              {rest.map((e) => (
                <li key={e.rank} className={`sow-lbrow${e.is_you ? ' is-you' : ''}`}>
                  <span className="sow-lbrow__rank">#{e.rank}</span>
                  <Avatar initial={e.initial || e.name} color={e.avatar_color} size={36} />
                  <span className="sow-lbrow__name">
                    {e.name}
                    {e.is_you && <span className="sow-pill sow-pill--accent">You</span>}
                  </span>
                  <span className="sow-lbrow__stats">
                    <Stat value={e.earned_coins} label="Earned" />
                    {e.bonus_coins > 0 && <Stat value={e.bonus_coins} label="Bonus" accent />}
                  </span>
                </li>
              ))}
            </ol>
          )}
        </>
      )}
      {me && data && (
        <div className="sow-lbyou">
          {data.you ? (
            <>
              Your rank: <strong>#{data.you.rank}</strong> with{' '}
              <span className="sow-coins">
                <Coin size={14} /> {num(data.you.earned_coins)}
              </span>
            </>
          ) : (
            <>You're not ranked yet in this period — earn from {board} to join the board.</>
          )}
        </div>
      )}
    </div>
  );
}
