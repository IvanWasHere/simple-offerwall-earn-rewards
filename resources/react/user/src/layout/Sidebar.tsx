import { useEffect, useRef, type ReactNode } from 'react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import { Coin, Icon, Solid, type SolidName } from '../components/brand';
import { config } from '../config';
import { num } from '../lib/format';

interface Item {
  to: string;
  label: string;
  icon: SolidName;
  end?: boolean;
}

const EARN: Item[] = [
  { to: '/', label: 'Home', icon: 'home', end: true },
  { to: '/offers', label: 'Tasks', icon: 'tasks' },
  { to: '/my-tasks', label: 'My Tasks', icon: 'mytasks' },
  { to: '/surveys', label: 'Surveys', icon: 'survey' },
];
const MORE: Item[] = [
  { to: '/rewards', label: 'Rewards', icon: 'gift' },
  { to: '/affiliates', label: 'Affiliates', icon: 'affiliates' },
  { to: '/faq', label: 'Help Center', icon: 'book' },
  { to: '/support', label: 'Support', icon: 'headset' },
];

function Group({ title, children }: { title: string; children: ReactNode }) {
  return (
    <div className="sow-side__group">
      <p className="sow-side__title">{title}</p>
      {children}
    </div>
  );
}

function NavItems({ items }: { items: Item[] }) {
  return items.map((n) => (
    <NavLink key={n.to} to={n.to} end={n.end} className={({ isActive }) => `sow-side__link${isActive ? ' is-active' : ''}`}>
      <Solid name={n.icon} /> {n.label}
    </NavLink>
  ));
}

/** Leaderboard period link; shows the prize pool when prizes are on. */
function Board({ period }: { period: 'daily' | 'monthly' }) {
  const loc = useLocation();
  const pool = config.racePrizes[period];
  const active = loc.pathname === '/leaderboard' && (new URLSearchParams(loc.search).get('period') === 'monthly' ? 'monthly' : 'daily') === period;
  return (
    <Link to={`/leaderboard?period=${period}`} aria-label={`${period === 'daily' ? 'Daily' : 'Monthly'} leaderboard`} className={`sow-side__link${active ? ' is-active' : ''}`} aria-current={active ? 'page' : undefined}>
      <Solid name={period === 'daily' ? 'clock' : 'calendar'} /> {period === 'daily' ? 'Daily' : 'Monthly'}
      {pool > 0 && (
        <span className="sow-side__pool" title="Prize pool">
          <Coin size={12} /> {num(pool)}
        </span>
      )}
    </Link>
  );
}

/** Main navigation. Wide screens: a card next to the page. Small screens: an overlay (`modal`). */
export function Sidebar({ modal, onClose }: { modal: boolean; onClose: () => void }) {
  const ref = useRef<HTMLElement>(null);
  useEffect(() => {
    if (!modal) return;
    const prev = document.activeElement as HTMLElement | null;
    ref.current?.querySelector('button')?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') return onClose();
      if (e.key !== 'Tab') return;
      const items = ref.current?.querySelectorAll<HTMLElement>('a[href], button');
      if (!items?.length) return;
      const edge = e.shiftKey ? items[0] : items[items.length - 1];
      if (document.activeElement === edge) {
        e.preventDefault();
        (e.shiftKey ? items[items.length - 1] : items[0]).focus();
      }
    };
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    document.addEventListener('keydown', onKey);
    return () => {
      document.body.style.overflow = overflow;
      document.removeEventListener('keydown', onKey);
      prev?.focus?.();
    };
  }, [modal, onClose]);

  const panel = (
    <aside id="sow-side" ref={ref} className={`sow-side${modal ? ' sow-side--modal' : ''}`} {...(modal ? { role: 'dialog', 'aria-modal': true, 'aria-label': 'Menu' } : {})}>
      <div className="sow-side__top">
        <button type="button" className="sow-side__close" onClick={onClose} aria-label="Hide menu">
          <Icon name="close" size={16} />
        </button>
        <Link to="/withdraw" className="sow-btn sow-btn--primary sow-side__cta">
          <Solid name="wallet" size={16} /> Wallet
        </Link>
      </div>
      <nav aria-label="Main">
        <Group title="Earn">
          <NavItems items={EARN} />
        </Group>
        <Group title="Leaderboard">
          <Board period="monthly" />
          <Board period="daily" />
        </Group>
        <Group title="More">
          <NavItems items={MORE} />
        </Group>
      </nav>
    </aside>
  );
  return modal ? (
    <div className="sow-side-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      {panel}
    </div>
  ) : (
    panel
  );
}
