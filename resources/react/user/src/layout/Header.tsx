import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { Me, Notification } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Avatar, Chevron, Coin, Icon, Solid, Wordmark, type SolidName } from '../components/brand';
import { config } from '../config';
import { num, relativeTime, toCoins, usd } from '../lib/format';
import { usePrefs } from '../lib/prefs';
import { playEarnSound } from '../lib/sound';
import { Dropdown } from './Dropdown';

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

  return <span className={`sow-balance__val${bump ? ' is-bump' : ''}`}>{num(shown)}</span>;
}

function Notifications() {
  const [items, setItems] = useState<Notification[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = () => {
    setError(null);
    api<Notification[]>('/me/notifications').then(setItems, (e) => setError(errorMessage(e)));
  };
  return (
    <Dropdown ariaLabel="Notifications" buttonClass="sow-hbtn" label={<Solid name="bell" size={20} />} onOpen={load}>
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

function BalancePill({ me }: { me: Me }) {
  const { prefs } = usePrefs();
  const rows: [string, number][] = [
    ['Available', me.balance],
    ['Pending', me.pending_balance],
    ['Total earned', me.lifetime_earned],
  ];
  return (
    <div className="sow-balance">
      <Dropdown
        align="left"
        ariaLabel={`Balance: ${num(toCoins(me.balance))} ${config.currencyPlural}. Show details`}
        buttonClass="sow-balance__btn"
        label={
          <>
            <Coin size={18} />
            <BalanceValue value={toCoins(me.balance)} />
            {prefs.local_currency && <span className="sow-balance__usd">≈{usd(me.balance)}</span>}
            <Chevron size={14} />
          </>
        }
      >
        {() => (
          <dl className="sow-balance__rows">
            {rows.map(([k, v]) => (
              <div key={k}>
                <dt>{k}</dt>
                <dd>
                  <Coin size={14} /> {num(toCoins(v))} <span className="sow-muted sow-small">{usd(v)}</span>
                </dd>
              </div>
            ))}
          </dl>
        )}
      </Dropdown>
      <Link to="/withdraw" className="sow-btn sow-btn--primary sow-balance__wallet" aria-label="Wallet">
        <Solid name="wallet" size={16} /> <span>Wallet</span>
      </Link>
    </div>
  );
}

const MENU: { to: string; label: string; icon: SolidName }[] = [
  { to: '/profile', label: 'Profile', icon: 'user' },
  { to: '/affiliates', label: 'Affiliates', icon: 'affiliates' },
  { to: '/profile/settings', label: 'Settings', icon: 'gear' },
];

function UserMenu({ me }: { me: Me }) {
  const { logout } = useAuth();
  const { prefs, setPrefs } = usePrefs();
  const navigate = useNavigate();
  const name = me.display_name || me.public_name || me.email;
  const dark = prefs.theme === 'dark';
  return (
    <Dropdown
      ariaLabel={`Account menu for ${name}`}
      buttonClass="sow-userpill"
      label={
        <>
          <Avatar initial={name} color={me.avatar_color} size={34} />
          <span className="sow-userpill__name">{name}</span>
          <Chevron size={14} />
        </>
      }
    >
      {(close) => (
        <>
          <div className="sow-dd__head">
            <Avatar initial={name} color={me.avatar_color} size={40} />
            <span>
              <strong>{name}</strong>
              <span className="sow-muted sow-small">{me.email}</span>
            </span>
          </div>
          {MENU.map((m) => (
            <Link key={m.to} to={m.to} className="sow-dd__item" onClick={close}>
              <Solid name={m.icon} /> {m.label}
            </Link>
          ))}
          <button type="button" role="switch" aria-checked={dark} className="sow-dd__item" onClick={() => setPrefs({ theme: dark ? 'light' : 'dark' }).catch(() => undefined)}>
            <Solid name="moon" /> Dark mode <span className={`sow-switch${dark ? ' is-on' : ''}`} aria-hidden="true" />
          </button>
          <button
            type="button"
            className="sow-dd__item sow-dd__item--danger"
            onClick={async () => {
              close();
              await logout();
              navigate('/');
            }}
          >
            <Icon name="logout" /> Sign Out
          </button>
        </>
      )}
    </Dropdown>
  );
}

export function Header({ navOpen, onNav }: { navOpen: boolean; onNav: () => void }) {
  const { me, booting, openAuth } = useAuth();
  return (
    <header className="sow-header">
      <div className="sow-header__left">
        {!navOpen && (
          <button type="button" className="sow-hbtn" aria-expanded={false} aria-label="Show menu" onClick={onNav}>
            <Icon name="menu" />
          </button>
        )}
        <Link to="/" className="sow-brand" aria-label={`${config.siteName} home`}>
          <Wordmark />
        </Link>
      </div>
      {me && <BalancePill me={me} />}
      <div className="sow-header__right">
        {me ? (
          <>
            <Notifications />
            <UserMenu me={me} />
          </>
        ) : (
          !booting && (
            <>
              <button type="button" className="sow-btn sow-btn--ghost" onClick={() => openAuth('login')}>
                Log in
              </button>
              <button type="button" className="sow-btn sow-btn--primary" onClick={() => openAuth('register')}>
                Sign up
              </button>
            </>
          )
        )}
      </div>
    </header>
  );
}
