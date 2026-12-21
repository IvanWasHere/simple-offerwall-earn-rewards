import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api } from '../api/client';
import type { LeaderEntry, Leaderboard } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { TrophyArt } from '../components/art';
import { Avatar, Coin, Icon, IconBox, PageHead, Seg } from '../components/brand';
import { ErrorBox, Notice, SkeletonRows } from '../components/ui';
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

function Podium({ e, place, prizes }: { e: LeaderEntry; place: 1 | 2 | 3; prizes: boolean }) {
  return (
    <li className={`sow-podium sow-podium--${place}`}>
      <Avatar initial={e.initial || e.name} color={e.avatar_color} size={place === 1 ? 64 : 48} />
      <p className="sow-podium__name">
        {e.name}
        {e.is_you && ' (you)'}
      </p>
      <span className="sow-podium__earned">
        <Coin size={13} /> {num(e.earned_coins)}
      </span>
      <div className="sow-podium__step">
        <span className="sow-podium__medal" aria-label={`Rank ${place}`}>
          {place}
        </span>
        {prizes && (
          <>
            <span className="sow-podium__label">Prize</span>
            <strong>{num(e.bonus_coins)}</strong>
          </>
        )}
      </div>
    </li>
  );
}

function Countdown({ sec }: { sec: number }) {
  const parts: [number, string][] = [
    [Math.floor(sec / 86400), 'Days'],
    [Math.floor((sec % 86400) / 3600), 'Hours'],
    [Math.floor((sec % 3600) / 60), 'Minutes'],
    [sec % 60, 'Seconds'],
  ];
  return (
    <div className="sow-count4" role="timer" aria-label={`Ends in ${duration(sec)}`}>
      <p>Ends in</p>
      <div aria-hidden="true">
        {parts.map(([v, l]) => (
          <span key={l}>
            <strong>{String(v).padStart(2, '0')}</strong>
            {l}
          </span>
        ))}
      </div>
    </div>
  );
}

export function LeaderboardPage() {
  const { me } = useAuth();
  const [params, setParams] = useSearchParams();
  const period: Period = params.get('period') === 'monthly' ? 'monthly' : 'daily';
  const board: Board = params.get('board') === 'offers' ? 'offers' : 'surveys';
  const set = (patch: Record<string, string>) => setParams({ period, board, ...patch }, { replace: true });
  const [how, setHow] = useState(false);
  // public endpoint; the client sends the token when logged in so `is_you` / `you` are filled
  const { data, error, loading, reload } = useAsync(() => api<Leaderboard>('/leaderboard', { query: { board, period } }), [board, period, me?.id]);
  const left = useCountdown(data?.resets_in_sec, `${data?.board}${data?.period_key}`);

  const entries = data?.entries || [];
  const top = entries.slice(0, 3);
  const rest = entries.slice(3);
  const prizes = !!data?.prizes_enabled;
  const what = board === 'surveys' ? 'surveys' : 'tasks';

  return (
    <div className="sow-page">
      <PageHead title="Leaderboard" subtitle={`Earn from tasks and surveys to climb the leaderboard.${prizes ? ' Top earners share the prize pool.' : ''}`}>
        <Seg
          label="Board"
          value={board}
          options={[
            { value: 'surveys', label: 'Surveys' },
            { value: 'offers', label: 'Tasks' },
          ]}
          onChange={(v) => set({ board: v })}
        />
        <Seg
          label="Period"
          value={period}
          options={[
            { value: 'monthly', label: 'Monthly' },
            { value: 'daily', label: 'Daily' },
          ]}
          onChange={(v) => set({ period: v })}
        />
        <button type="button" className="sow-hbtn sow-hbtn--card" aria-expanded={how} aria-label="How it works" onClick={() => setHow((h) => !h)}>
          <Icon name="info" />
        </button>
      </PageHead>
      {how && (
        <Notice>
          Every coin you earn from {what} during the {period === 'daily' ? 'day' : 'month'} counts toward your rank.
          {prizes ? ' When the period ends, the top players receive the prize shown next to their name, credited automatically.' : ''} Bonuses and referral commissions don't count.
        </Notice>
      )}

      {error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !data ? (
        <SkeletonRows count={6} />
      ) : (
        <div className={`sow-racewrap${loading ? ' is-loading' : ''}`}>
          <section className="sow-racehero" aria-label={period === 'daily' ? 'Daily leaderboard' : 'Monthly leaderboard'}>
            <div className="sow-racehero__bar">
              <TrophyArt />
              <div>
                <h2>{period === 'daily' ? 'Daily Leaderboard' : 'Monthly Leaderboard'}</h2>
                <p className="sow-muted">{prizes ? 'Prize pool, shared by the top players' : `Ranked by coins earned from ${what}`}</p>
              </div>
              {prizes && (
                <strong className="sow-racehero__pool">
                  <Coin size={26} /> {num(data.prize_pool_coins[board])}
                </strong>
              )}
            </div>
            <div className="sow-blue sow-racehero__stage">
              {top.length > 0 ? (
                <ol className="sow-podiums">
                  {top.map((e, i) => (
                    <Podium key={e.rank} e={e} place={(i + 1) as 1 | 2 | 3} prizes={prizes} />
                  ))}
                </ol>
              ) : (
                <div className="sow-racehero__empty">
                  <strong>No one on the board yet</strong>
                  <p>Complete {board === 'surveys' ? 'a survey' : 'a task'} and claim the top spot.</p>
                  <Link to={board === 'surveys' ? '/surveys' : '/offers'} className="sow-btn sow-btn--lime">
                    Start Earning Now <Icon name="arrow" size={16} />
                  </Link>
                </div>
              )}
              <Countdown sec={left} />
            </div>
          </section>

          {(rest.length > 0 || me) && (
            <section className="sow-panel sow-panel--flush" aria-labelledby="sow-lb">
              <div className="sow-lbhead">
                <IconBox name="bars" size={34} />
                <h2 className="sow-panel__title" id="sow-lb">
                  Leaderboard
                </h2>
              </div>
              <table className="sow-lbtable">
                <thead>
                  <tr>
                    <th scope="col">Place</th>
                    <th scope="col">User</th>
                    <th scope="col">Total earned</th>
                    {prizes && <th scope="col">Prize</th>}
                  </tr>
                </thead>
                <tbody>
                  {me && (
                    <tr className="is-you">
                      <td>
                        <span className="sow-rank">#{data.you ? data.you.rank : '–'}</span>
                      </td>
                      <td>
                        <span className="sow-lbuser">
                          <Avatar initial={me.display_name || me.public_name || me.email} color={me.avatar_color} size={34} />
                          <span>
                            <strong>Your position</strong>
                            <span className="sow-muted sow-small">{data.you ? `Ranked by coins earned from ${what}` : `Not ranked yet. Earn from ${what} to join.`}</span>
                          </span>
                        </span>
                      </td>
                      <td>{num(data.you?.earned_coins ?? 0)}</td>
                      {prizes && <td>{num(entries.find((e) => e.is_you)?.bonus_coins ?? 0)}</td>}
                    </tr>
                  )}
                  {rest.map((e) => (
                    <tr key={e.rank}>
                      <td>
                        <span className="sow-rank">#{e.rank}</span>
                      </td>
                      <td>
                        <span className="sow-lbuser">
                          <Avatar initial={e.initial || e.name} color={e.avatar_color} size={34} />
                          <strong>
                            {e.name}
                            {e.is_you && ' (you)'}
                          </strong>
                        </span>
                      </td>
                      <td>{num(e.earned_coins)}</td>
                      {prizes && <td>{e.bonus_coins > 0 ? <span className="sow-prize">{num(e.bonus_coins)}</span> : '–'}</td>}
                    </tr>
                  ))}
                </tbody>
              </table>
            </section>
          )}
        </div>
      )}
    </div>
  );
}
