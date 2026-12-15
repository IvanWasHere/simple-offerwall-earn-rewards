import { useRef, useState, type ReactNode } from 'react';
import { config } from '../config';
import { isSafeUrl, num } from '../lib/format';

/** Small gold coin glyph. */
export function Coin({ size = 16 }: { size?: number }) {
  return (
    <svg className="sow-coin" width={size} height={size} viewBox="0 0 20 20" aria-hidden="true" focusable="false">
      <circle cx="10" cy="10" r="9.5" fill="#f2a900" />
      <circle cx="10" cy="10" r="7.2" fill="#ffc83d" stroke="#e09400" strokeWidth="1" />
      <path d="M10 5.6v8.8M12.4 7.4c-.5-.7-1.4-1-2.4-1-1.3 0-2.3.6-2.3 1.6 0 2.3 4.8 1.2 4.8 3.6 0 1-1 1.7-2.5 1.7-1.1 0-2-.4-2.6-1.1" fill="none" stroke="#b36f00" strokeWidth="1.3" strokeLinecap="round" />
    </svg>
  );
}

export function CoinAmount({ value, className = '', strong }: { value: number; className?: string; strong?: boolean }) {
  return (
    <span className={`sow-coins ${className}`}>
      <Coin />
      {strong ? <strong>{num(value)}</strong> : <span>{num(value)}</span>}
    </span>
  );
}

/** Site wordmark: coin glyph + SOW_CONFIG.siteName (never a third-party identity). */
export function Wordmark({ compact }: { compact?: boolean }) {
  return (
    <span className="sow-wordmark">
      <Coin size={compact ? 22 : 28} />
      <span className="sow-wordmark__text">{config.siteName}</span>
    </span>
  );
}

export function Avatar({ initial, color, size = 36, badge }: { initial: string; color?: string; size?: number; badge?: ReactNode }) {
  return (
    <span className="sow-avatar" style={{ width: size, height: size, background: color || 'var(--sow-primary)', fontSize: Math.round(size * 0.42) }} aria-hidden="true">
      {(initial || '?').charAt(0).toUpperCase()}
      {badge && <span className="sow-avatar__badge">{badge}</span>}
    </span>
  );
}

/** API-provided logo, or a clean bold-name tile. */
export function LogoOrName({ url, name, className = '' }: { url?: string | null; name: string; className?: string }) {
  const [broken, setBroken] = useState(false);
  if (isSafeUrl(url) && !broken) {
    return <img className={`sow-logo-img ${className}`} src={url} alt={name} loading="lazy" referrerPolicy="no-referrer" onError={() => setBroken(true)} />;
  }
  return <span className={`sow-logo-name ${className}`}>{name}</span>;
}

export function SectionHead({ title, subtitle, children, id }: { title: string; subtitle?: string; children?: ReactNode; id?: string }) {
  return (
    <div className="sow-shead">
      <div>
        <h2 className="sow-shead__title" id={id}>
          {title}
        </h2>
        {subtitle && <p className="sow-shead__sub">{subtitle}</p>}
      </div>
      {children && <div className="sow-shead__aside">{children}</div>}
    </div>
  );
}

/** Horizontal scroller with prev/next buttons. */
export function Carousel({ title, subtitle, children, id }: { title: string; subtitle?: string; children: ReactNode; id: string }) {
  const ref = useRef<HTMLDivElement>(null);
  const scroll = (dir: number) => {
    const el = ref.current;
    if (el) el.scrollBy({ left: dir * Math.max(240, el.clientWidth * 0.8), behavior: 'smooth' });
  };
  return (
    <section className="sow-band" aria-labelledby={id}>
      <SectionHead title={title} subtitle={subtitle} id={id}>
        <div className="sow-arrows">
          <button type="button" className="sow-round-btn" onClick={() => scroll(-1)} aria-label={`Scroll ${title} left`}>
            <Chevron dir="left" />
          </button>
          <button type="button" className="sow-round-btn" onClick={() => scroll(1)} aria-label={`Scroll ${title} right`}>
            <Chevron dir="right" />
          </button>
        </div>
      </SectionHead>
      <div className="sow-carousel" ref={ref}>
        {children}
      </div>
    </section>
  );
}

export function Chevron({ dir = 'down', size = 16 }: { dir?: 'left' | 'right' | 'down' | 'up'; size?: number }) {
  const rot = { down: 0, left: 90, up: 180, right: 270 }[dir];
  return (
    <svg width={size} height={size} viewBox="0 0 16 16" aria-hidden="true" style={{ transform: `rotate(${rot}deg)` }}>
      <path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

type IconName = 'bell' | 'chat' | 'clock' | 'gift' | 'quest' | 'users' | 'info' | 'palette' | 'gear' | 'trophy' | 'flame' | 'lock' | 'crown' | 'check' | 'copy' | 'search' | 'sort' | 'device' | 'sun' | 'moon' | 'spark' | 'chart' | 'bars' | 'arrow' | 'star' | 'menu' | 'close' | 'phone' | 'desktop' | 'refresh';

const PATHS: Record<IconName, string> = {
  refresh: 'M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6',
  bell: 'M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10.3 21a1.9 1.9 0 0 0 3.4 0',
  chat: 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1.1-4.6A8 8 0 1 1 21 12z',
  clock: 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
  gift: 'M3 11h18v10H3zM2 7h20v4H2zM12 7v14M12 7S10.5 3 8 3a2 2 0 0 0 0 4M12 7s1.5-4 4-4a2 2 0 0 1 0 4',
  quest: 'M9 4h10v16H5V8zM9 4v4H5M9 12h6M9 16h6',
  users: 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM21 20v-1a4 4 0 0 0-3-3.9M15 4.1a3.5 3.5 0 0 1 0 6.8',
  info: 'M12 16v-5M12 8h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
  palette: 'M12 21a9 9 0 1 1 9-9c0 2.5-2 3-3.5 3H15a2 2 0 0 0-1.5 3.3A1.7 1.7 0 0 1 12 21zM7.5 11h.01M10 7h.01M15 7.5h.01',
  gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 3 14H3a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 4.6 9a1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 2.9-1.2V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0 1.2 2.9H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
  trophy: 'M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0zM17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3',
  flame: 'M12 22c4 0 7-2.7 7-7 0-4.5-4-7-5-11-2 2-3 4-3 6-1.5-1-2-2.5-2-4C6 8 5 11 5 15c0 4.3 3 7 7 7z',
  lock: 'M6 11h12v10H6zM8 11V8a4 4 0 0 1 8 0v3',
  crown: 'M3 8l4 4 5-7 5 7 4-4-2 11H5z',
  check: 'M5 12l5 5 9-10',
  copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
  search: 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM21 21l-5-5',
  sort: 'M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4',
  device: 'M4 5h16v11H4zM8 20h8M12 16v4',
  sun: 'M12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4',
  moon: 'M21 12.8A9 9 0 1 1 11.2 3 7 7 0 0 0 21 12.8z',
  spark: 'M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z',
  chart: 'M3 17l6-6 4 4 8-8M15 7h6v6',
  bars: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
  arrow: 'M5 12h14M13 6l6 6-6 6',
  star: 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
  menu: 'M3 6h18M3 12h18M3 18h18',
  close: 'M6 6l12 12M18 6L6 18',
  phone: 'M7 2h10v20H7zM11 18h2',
  desktop: 'M3 4h18v12H3zM8 20h8M12 16v4',
};

export function Icon({ name, size = 18, filled, className = '' }: { name: IconName; size?: number; filled?: boolean; className?: string }) {
  return (
    <svg className={`sow-icon ${className}`} width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d={PATHS[name]} fill={filled ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
