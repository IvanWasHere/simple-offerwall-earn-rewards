import { useEffect, useRef, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { Notification } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Avatar, Chevron, Coin, Icon, Wordmark } from '../components/brand';
import { config } from '../config';
import { num, relativeTime, toCoins, usd } from '../lib/format';
import { usePrefs } from '../lib/prefs';
import { playEarnSound } from '../lib/sound';
import { Dropdown } from './Dropdown';

const MAIN = [
  { to: '/', label: 'Earn', end: true },
  { to: '/offers', label: 'Offers', end: false },
  { to: '/surveys', label: 'Surveys', end: false },
  { to: '/withdraw', label: 'Withdraw', end: false },
];
const BONUS = [
  { to: '/leaderboard', label: 'Leaderboard' },
  { to: '/rewards', label: 'Rewards' },
];

const reduceMotion = () => typeof window !== 'undefined' && !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/** Animated coin balance: counts up when it grows (if enabled) and plays the earn sound. */
function BalanceValue({ value }: { value: number }) {
  const { prefs } = usePrefs();
  const [shown, setShown] = useState(value);
  const prev = useRef(value);
  const [bump, setBump] = useState(false);

  useEffect(() => {
    const from = prev.current;
    prev.current = value;
    if (value > from) {
      if (prefs.earn_sound) playEarnSound();
      if (prefs.balance_animation && !reduceMotion()) {
        setBump(true);
        const start = performance.now();
        const dur = 900;
        let raf = 0;
        const step = (t: number) => {
          const k = Math.min(1, (t - start) / dur);
          setShown(Math.round(from + (value - from) * (1 - Math.pow(1 - k, 3))));
          if (k < 1) raf = requestAnimationFrame(step);
          else setBump(false);
        };
        raf = requestAnimationFrame(step);
        return () => cancelAnimationFrame(raf);
      }
    }
    setShown(value);
    return undefined;
  }, [value, prefs.balance_animation, prefs.earn_sound]);

  return <span className={`sow-userpill__bal${bump ? ' is-bump' : ''}`}>{num(shown)}</span>;
}

function Notifications() {
  const [items, setItems] = useState<Notification[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = () => {
    setError(null);
    api<Notification[]>('/me/notifications').then(setItems, (e) => setError(errorMessage(e)));
  };
  return (
    <Dropdown ariaLabel="Notifications" buttonClass="sow-hbtn" label={<Icon name="bell" />} onOpen={load}>
      {() => (
        <div className="sow-notifs">
          <p className="sow-dd__title">Notifications</p>
          {error ? (
            <p className="sow-muted sow-small">{error}</p>
          ) : items === null ? (
            <p className="sow-muted sow-small">Loading…</p>
          ) : items.length === 0 ? (
            <p className="sow-muted sow-small">Nothing new yet. Your earnings and withdrawals will show up here.</p>
          ) : (
            <ul className="sow-notifs__list">
              {items.map((n) => (
                <li key={n.id} className={`sow-notif sow-notif--${n.kind}`}>
                  <span className="sow-notif__title">{n.title}</span>
                  {n.body && <span className="sow-notif__body">{n.body}</span>}
                  <span className="sow-notif__at">
                    {relativeTime(n.at)}
                    {n.status ? ` · ${n.status}` : ''}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </Dropdown>
  );
}

export function Header({ onChat }: { onChat: () => void }) {
  const { me, openAuth, logout } = useAuth();
  const { prefs } = usePrefs();
  const [mobileOpen, setMobileOpen] = useState(false);
  const navigate = useNavigate();
  const loc = useLocation();
  const bonusActive = BONUS.some((b) => loc.pathname.startsWith(b.to));

  useEffect(() => setMobileOpen(false), [loc.pathname]);

  const doLogout = async () => {
    await logout();
    navigate('/');
  };

  const name = me ? me.display_name || me.public_name || me.email : '';

  return (
    <header className="sow-header">
      <div className="sow-header__inner">
        <button type="button" className="sow-hbtn sow-burger" aria-expanded={mobileOpen} aria-controls="sow-mobile-nav" aria-label={mobileOpen ? 'Close menu' : 'Open menu'} onClick={() => setMobileOpen((o) => !o)}>
          <Icon name={mobileOpen ? 'close' : 'menu'} />
        </button>
        <Link to="/" className="sow-brand" aria-label={`${config.siteName} home`}>
          <Wordmark />
        </Link>

        <nav className="sow-mainnav" aria-label="Main">
          {MAIN.map((n) => (
            <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => `sow-mainnav__link${isActive ? ' is-active' : ''}`}>
              {n.label}
            </NavLink>
          ))}
          <Dropdown
            align="left"
            buttonClass={`sow-mainnav__link sow-mainnav__dd${bonusActive ? ' is-active' : ''}`}
            label={
              <>
                Bonus <Chevron size={14} />
              </>
            }
          >
            {(close) =>
              BONUS.map((b) => (
                <Link key={b.to} to={b.to} className="sow-dd__item" onClick={close}>
                  <Icon name={b.to === '/leaderboard' ? 'trophy' : 'gift'} size={16} /> {b.label}
                </Link>
              ))
            }
          </Dropdown>
        </nav>

        <div className="sow-header__right">
          {me ? (
            <>
              <Notifications />
              <Dropdown
                ariaLabel={`Account menu, balance ${num(toCoins(me.balance))} coins`}
                buttonClass="sow-userpill"
                label={
                  <>
                    <Avatar initial={name} color={me.avatar_color} size={28} />
                    <Coin />
                    <BalanceValue value={toCoins(me.balance)} />
                    {prefs.local_currency && <span className="sow-userpill__usd">≈{usd(me.balance)}</span>}
                    <Chevron size={14} />
                  </>
                }
              >
                {(close) => (
                  <>
                    <div className="sow-dd__head">
                      <strong>{name}</strong>
                      <span className="sow-muted sow-small">
                        {num(toCoins(me.balance))} coins = {usd(me.balance)}
                      </span>
                    </div>
                    <Link to="/profile" className="sow-dd__item" onClick={close}>
                      <Icon name="users" size={16} /> Profile
                    </Link>
                    <Link to="/support" className="sow-dd__item" onClick={close}>
                      <Icon name="info" size={16} /> Support
                    </Link>
                    <Link to="/faq" className="sow-dd__item" onClick={close}>
                      <Icon name="info" size={16} /> FAQ
                    </Link>
                    <button
                      type="button"
                      className="sow-dd__item sow-dd__item--danger"
                      onClick={() => {
                        close();
                        doLogout();
                      }}
                    >
                      <Icon name="arrow" size={16} /> Log out
                    </button>
                  </>
                )}
              </Dropdown>
              {config.shoutboxEnabled && (
                <button type="button" className="sow-hbtn" onClick={onChat} aria-label="Open community chat">
                  <Icon name="chat" />
                </button>
              )}
            </>
          ) : (
            <>
              <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={() => openAuth('login')}>
                Log in
              </button>
              <button type="button" className="sow-btn sow-btn--primary sow-btn--sm" onClick={() => openAuth('register')}>
                Sign up
              </button>
            </>
          )}
        </div>
      </div>

      {mobileOpen && (
        <nav id="sow-mobile-nav" className="sow-mobilenav" aria-label="Mobile">
          {[...MAIN, ...BONUS].map((n) => (
            <NavLink key={n.to} to={n.to} end={n.to === '/'} className={({ isActive }) => `sow-mobilenav__link${isActive ? ' is-active' : ''}`}>
              {n.label}
            </NavLink>
          ))}
          {me && (
            <>
              <NavLink to="/profile" className="sow-mobilenav__link">
                Profile
              </NavLink>
              <NavLink to="/support" className="sow-mobilenav__link">
                Support
              </NavLink>
            </>
          )}
          <NavLink to="/faq" className="sow-mobilenav__link">
            FAQ
          </NavLink>
        </nav>
      )}
    </header>
  );
}
