import { useRef, useState, type ReactNode } from 'react';
import { config } from '../config';
import { isSafeUrl, num, splitBrand } from '../lib/format';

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

/** Two-tone site wordmark from SOW_CONFIG.siteName. */
export function Wordmark() {
  const [head, accent] = splitBrand(config.siteName);
  return (
    <span className="sow-wordmark">
      <span className="sow-wordmark__text">
        {head}
        {accent && <em>{accent}</em>}
      </span>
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

type IconName = 'bell' | 'chat' | 'clock' | 'gift' | 'quest' | 'users' | 'info' | 'palette' | 'gear' | 'trophy' | 'flame' | 'lock' | 'crown' | 'check' | 'copy' | 'search' | 'sort' | 'device' | 'sun' | 'moon' | 'spark' | 'chart' | 'bars' | 'arrow' | 'star' | 'menu' | 'close' | 'phone' | 'desktop' | 'refresh' | 'swap' | 'logout' | 'filter' | 'in' | 'out' | 'download';

const PATHS: Record<IconName, string> = {
  swap: 'M20 8H4M8 4L4 8l4 4M4 16h16M16 12l4 4-4 4',
  logout: 'M14 4H5v16h9M10 12h11M17 8l4 4-4 4',
  filter: 'M3 5h18l-7 8v6l-4 2v-8z',
  in: 'M17 7L7 17M7 9v8h8',
  out: 'M7 17L17 7M9 7h8v8',
  download: 'M12 4v11M8 11l4 4 4-4M4 16v4h16v-4',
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

export type SolidName =
  | 'home' | 'tasks' | 'mytasks' | 'survey' | 'gift' | 'affiliates' | 'book' | 'headset' | 'wallet' | 'bell' | 'user' | 'gear' | 'shield' | 'grid' | 'card'
  | 'trophy' | 'calendar' | 'clock' | 'moon' | 'hourglass' | 'play' | 'ticket' | 'crown' | 'chat' | 'flame' | 'lock' | 'check' | 'android' | 'apple' | 'desktop' | 'bars';

const SOLID: Record<SolidName, string> = {
  home: 'M12 2.500 2 11h3v9.500h14V11h3zM9 14.500h6v2H9z',
  tasks: 'M5 3h14v18H5zM8 6.500h3v3H8zM13 7h3v1.800h-3zM8 12h8v1.700H8zM8 15.700h8v1.700H8z',
  mytasks: 'M8 3h13v13h-3V6H8zM3 8h13v13H3zM8.600 18l5.300-5.300-1.400-1.400-3.900 3.900-1.700-1.700-1.400 1.400z',
  survey: 'M9 2h6v2h4.500v17h-15V4H9zM8 9v2h2V9zM12 9v2h4V9zM8 14v2h2v-2zM12 14v2h4v-2z',
  gift: 'M12 6C10.700 3 6 2.500 6 5.300c0 .6.200 1.200.500 1.700H3v4h8V7h2v4h8V7h-3.500c.300-.500.500-1.100.500-1.700C18 2.500 13.300 3 12 6zM4 13h7v8H4zM13 13h7v8h-7z',
  affiliates: 'M9 11.500a4.200 4.200 0 1 0 0-8.400 4.200 4.200 0 0 0 0 8.400zM1.500 20.500c0-4.200 3-7 7.500-7s7.500 2.800 7.500 7zM15.800 11.400a4 4 0 1 0 0-8 6.200 6.200 0 0 1 0 8zM18.500 20.500h4c0-3.700-2-6.300-5.300-6.900a9 9 0 0 1 1.300 6.900z',
  book: 'M2.500 4H9c1.200 0 2.200.700 2.500 1.700V20c-.600-.700-1.500-1-2.500-1H2.500zM21.500 4H15c-1.200 0-2.200.700-2.500 1.700V20c.600-.700 1.500-1 2.500-1h6.500z',
  headset: 'M12 2.500A9.500 9.500 0 0 0 2.500 12v6A2.500 2.500 0 0 0 5 20.500h3.500V12h-4a7.500 7.500 0 0 1 15 0h-4v8.500H13v2h6a2.500 2.500 0 0 0 2.500-2.500v-8A9.500 9.500 0 0 0 12 2.500z',
  wallet: 'M4 4.500h14.500v3H6V9h15.500v11.500H4A1.500 1.500 0 0 1 2.500 19V6A1.500 1.500 0 0 1 4 4.500zM15.500 13v3.500h3.500V13z',
  bell: 'M12 2a7 7 0 0 0-7 7v5l-2 3v1.200h18V17l-2-3V9a7 7 0 0 0-7-7zM9.200 20h5.600a2.800 2.800 0 0 1-5.600 0z',
  user: 'M12 11.500a4.700 4.700 0 1 0 0-9.400 4.700 4.700 0 0 0 0 9.400zM4 21.500V19c0-3 3-5.500 8-5.500s8 2.500 8 5.500v2.500z',
  gear: 'M10 2h4l.600 2.700 1.900 1.100 2.600-.900 2 3.500-2 1.800v3.600l2 1.800-2 3.500-2.600-.900-1.900 1.100L14 22h-4l-.600-2.700-1.900-1.100-2.600.900-2-3.500 2-1.800v-3.600l-2-1.800 2-3.500 2.600.900 1.900-1.100zM12 8.700a3.300 3.300 0 1 0 0 6.600 3.300 3.300 0 0 0 0-6.600z',
  shield: 'M12 2l8.500 3v6c0 5-3.500 9-8.500 11-5-2-8.500-6-8.500-11V5zM10.500 7.500v3.500l.500 5h2l.500-5V7.500z',
  grid: 'M3 3h8v10H3zM13 3h8v6h-8zM13 11h8v10h-8zM3 15h8v6H3z',
  card: 'M3 5h18v4H3zM3 11h18v8.500H3z',
  trophy: 'M7 3h10v2h4v3a4 4 0 0 1-4.200 4 5 5 0 0 1-3.800 2.900V18h3v3H8v-3h3v-3.100A5 5 0 0 1 7.200 12 4 4 0 0 1 3 8V5h4zM5 7v1a2 2 0 0 0 2 2V7zM19 7h-2v3a2 2 0 0 0 2-2z',
  calendar: 'M7 2h2v2h6V2h2v2h3.500v17h-17V4H7zM5.500 9v10h13V9zM7.500 11h3v3h-3z',
  clock: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM11 6.500v6.100l4.300 2.600 1-1.700-3.300-2V6.500z',
  moon: 'M21 14.500A9 9 0 0 1 9.500 3 9.200 9.200 0 1 0 21 14.500z',
  hourglass: 'M5.500 2h13v2.500H17V7l-3.800 5 3.800 5v2.500h1.500V22h-13v-2.500H7V17l3.800-5L7 7V4.500H5.500z',
  play: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM10 7.800l6.500 4.200-6.500 4.200z',
  ticket: 'M2.500 5h19v4.800a2.300 2.300 0 0 0 0 4.400V19h-19v-4.800a2.300 2.300 0 0 0 0-4.400zM14 7.500v2h2v-2zM14 11v2h2v-2zM14 14.500v2h2v-2z',
  crown: 'M2.500 7l5 3.500L12 4l4.500 6.500 5-3.500-2 12.500h-15z',
  chat: 'M12 3a9 9 0 0 0-7.800 13.500L3 21l4.700-1.100A9 9 0 1 0 12 3zM7.500 12h9a4.500 4.500 0 0 1-9 0z',
  flame: 'M12 22c4.300 0 7.500-2.800 7.500-7.300C19.500 10 15 7.500 14 2c-2.500 2-4 4.500-4 7-1.500-1-2-2.500-2-4C5.700 8 4.500 11 4.500 14.700 4.500 19.200 7.700 22 12 22z',
  lock: 'M12 2a5 5 0 0 0-5 5v3H4.500v12h15V10H17V7a5 5 0 0 0-5-5zM9 7a3 3 0 0 1 6 0v3H9zM11 14v4h2v-4z',
  check: 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM10.700 16.300l6.200-6.200-1.500-1.500-4.700 4.700-2.100-2.100-1.500 1.500z',
  android: 'M6.500 3.500l1.700 2.300A7 7 0 0 0 5 11.500h14a7 7 0 0 0-3.200-5.700l1.700-2.300-1-.700L14.700 5.200a8 8 0 0 0-5.400 0L7.500 2.800zM8.500 8.300h1.500v1.500H8.500zM14 8.300h1.500v1.500H14zM5 13h14v8H5z',
  apple: 'M12.152 6.896c-.948 0-2.415-1.078-3.960-1.040-2.040.027-3.910 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.090 1.013 1.454 2.208 3.090 3.792 3.039 1.520-.065 2.090-.987 3.935-.987 1.831 0 2.350.987 3.960.948 1.637-.026 2.676-1.480 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.220-4.857-.026-3.040 2.480-4.494 2.597-4.559-1.429-2.090-3.623-2.324-4.390-2.376-2-.156-3.675 1.090-4.610 1.090zM15.530 3.830c.843-1.012 1.400-2.427 1.245-3.830-1.207.052-2.662.805-3.532 1.818-.780.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.560-1.702z',
  desktop: 'M2.500 3.500h19V17H14v2h3v2H7v-2h3v-2H2.500z',
  bars: 'M4 10h4v10H4zM10 4h4v16h-4zM16 13h4v7h-4z',
};

/** Filled icons (navigation, stat tiles). Holes are cut with the even-odd rule. */
export function Solid({ name, size = 18, className = '' }: { name: SolidName; size?: number; className?: string }) {
  return (
    <svg className={`sow-icon ${className}`} width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d={SOLID[name]} fill="currentColor" fillRule="evenodd" />
    </svg>
  );
}

/** Tinted rounded square with an icon. */
export function IconBox({ name, tone = 'primary', size = 44 }: { name: SolidName; tone?: 'primary' | 'neutral' | 'gold'; size?: number }) {
  return (
    <span className={`sow-ibox sow-ibox--${tone}`} style={{ width: size, height: size }} aria-hidden="true">
      <Solid name={name} size={Math.round(size * 0.46)} />
    </span>
  );
}

export function PageHead({ title, subtitle, children }: { title: string; subtitle?: ReactNode; children?: ReactNode }) {
  return (
    <div className="sow-phead">
      <div>
        <h1 className="sow-page__title">{title}</h1>
        {subtitle && <p className="sow-shead__sub">{subtitle}</p>}
      </div>
      {children && <div className="sow-shead__aside">{children}</div>}
    </div>
  );
}

/** Segmented filter control. */
export function Seg<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: ReactNode; title?: string }[]; onChange: (v: T) => void }) {
  return (
    <div className="sow-seg" role="group" aria-label={label}>
      {options.map((o) => (
        <button key={o.value} type="button" className={value === o.value ? 'is-active' : ''} aria-pressed={value === o.value} title={o.title} aria-label={o.title} onClick={() => onChange(o.value)}>
          {o.label}
        </button>
      ))}
    </div>
  );
}
