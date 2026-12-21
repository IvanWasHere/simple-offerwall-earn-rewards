/* Original vector illustrations. Gradient ids are unique per drawing (useId), so several can share a page. */
import { useId, type ReactNode } from 'react';

function Svg({ box, className = '', children }: { box: string; className?: string; children: ReactNode }) {
  return (
    <svg className={`sow-art ${className}`} viewBox={box} aria-hidden="true" focusable="false">
      {children}
    </svg>
  );
}

function Grad({ id, from, to }: { id: string; from: string; to: string }) {
  return (
    <linearGradient id={id} x1="0" y1="0" x2="0.300" y2="1">
      <stop offset="0" stopColor={from} />
      <stop offset="1" stopColor={to} />
    </linearGradient>
  );
}

function CoinShape({ x, y, r, fill, rim = '#d98200' }: { x: number; y: number; r: number; fill: string; rim?: string }) {
  return (
    <g transform={`translate(${x} ${y})`}>
      <circle cy={r * 0.1} r={r} fill={rim} />
      <circle r={r} fill={fill} />
      <circle r={r * 0.74} fill="none" stroke="#fff" strokeOpacity=".55" strokeWidth={r * 0.08} />
      <path d={`M0 ${-r * 0.42} L${r * 0.12} ${-r * 0.13} L${r * 0.43} ${-r * 0.1} L${r * 0.2} ${r * 0.12} L${r * 0.27} ${r * 0.42} L0 ${r * 0.26} L${-r * 0.27} ${r * 0.42} L${-r * 0.2} ${r * 0.12} L${-r * 0.43} ${-r * 0.1} L${-r * 0.12} ${-r * 0.13}Z`} fill="#fff" fillOpacity=".9" />
    </g>
  );
}

/** Phone paying out coins: home and landing hero. */
export function HeroArt() {
  const id = useId();
  const g = (n: string) => `url(#${id}${n})`;
  return (
    <Svg box="0 0 360 300" className="sow-art--hero">
      <defs>
        <Grad id={`${id}a`} from="#ffe071" to="#ffab1a" />
        <Grad id={`${id}b`} from="#ffffff" to="#dfe8ff" />
        <Grad id={`${id}c`} from="#5c86ff" to="#2346d8" />
        <Grad id={`${id}d`} from="#e2ff72" to="#b4ea1f" />
      </defs>
      <ellipse cx="190" cy="296" rx="150" ry="22" fill="#0b2fae" opacity=".28" />
      <g transform="rotate(-9 190 160)">
        <rect x="118" y="28" width="148" height="272" rx="26" fill="#0f1b52" />
        <rect x="126" y="36" width="132" height="256" rx="19" fill={g('b')} />
        <rect x="170" y="43" width="44" height="9" rx="4.500" fill="#0f1b52" />
        <rect x="140" y="66" width="104" height="62" rx="13" fill={g('c')} />
        <rect x="152" y="80" width="38" height="6" rx="3" fill="#fff" opacity=".6" />
        <rect x="152" y="94" width="66" height="13" rx="6" fill="#fff" />
        {[0, 1, 2].map((i) => (
          <g key={i} transform={`translate(140 ${142 + i * 42})`}>
            <rect width="104" height="33" rx="10" fill="#fff" />
            <rect x="7" y="6.500" width="20" height="20" rx="6" fill={['#ff8a5c', '#36c98f', '#8b6cf6'][i]} />
            <rect x="34" y="9" width={[38, 30, 42][i]} height="5" rx="2.500" fill="#1c2754" opacity=".75" />
            <rect x="34" y="19" width={[24, 34, 22][i]} height="4" rx="2" fill="#1c2754" opacity=".25" />
            <rect x="82" y="13" width="15" height="7" rx="3.500" fill="#3d63f5" />
          </g>
        ))}
      </g>
      <CoinShape x={84} y={222} r={42} fill={g('a')} />
      <CoinShape x={296} y={250} r={34} fill={g('a')} />
      <CoinShape x={300} y={96} r={24} fill={g('a')} />
      <CoinShape x={72} y={106} r={17} fill={g('a')} />
      <path d="M322 40l5 13 13 5-13 5-5 13-5-13-13-5 13-5z" fill={g('d')} />
      <path d="M40 50l4 10 10 4-10 4-4 10-4-10-10-4 10-4z" fill={g('d')} />
      <path d="M46 160l3 8 8 3-8 3-3 8-3-8-8-3 8-3z" fill="#fff" opacity=".9" />
    </Svg>
  );
}

/** Two linked avatars with coins: affiliate banner. */
export function FriendsArt() {
  const id = useId();
  const g = (n: string) => `url(#${id}${n})`;
  const person = (x: number, y: number, s: number, fill: string) => (
    <g transform={`translate(${x} ${y}) scale(${s})`}>
      <circle r="62" fill="#fff" opacity=".18" />
      <circle r="52" fill="#fff" />
      <circle cy="-13" r="18" fill={fill} />
      <path d="M-33 33a33 27 0 0 1 66 0 52 52 0 0 1-66 0z" fill={fill} />
    </g>
  );
  return (
    <Svg box="0 0 340 200" className="sow-art--wide">
      <defs>
        <Grad id={`${id}a`} from="#ffe071" to="#ffab1a" />
        <Grad id={`${id}b`} from="#5c86ff" to="#2346d8" />
        <Grad id={`${id}c`} from="#c1f04a" to="#6cc51d" />
      </defs>
      <path d="M95 118C130 30 210 30 246 92" fill="none" stroke="#fff" strokeOpacity=".65" strokeWidth="4" strokeDasharray="2 11" strokeLinecap="round" />
      {person(95, 118, 1.1, g('b'))}
      {person(246, 112, 0.92, g('c'))}
      <CoinShape x={171} y={52} r={24} fill={g('a')} />
      <CoinShape x={172} y={166} r={17} fill={g('a')} />
      <CoinShape x={312} y={42} r={14} fill={g('a')} />
      <path d="M26 30l4 11 11 4-11 4-4 11-4-11-11-4 11-4z" fill="#e2ff72" />
      <path d="M316 150l3 8 8 3-8 3-3 8-3-8-8-3 8-3z" fill="#fff" />
    </Svg>
  );
}

export function TrophyArt({ className = '' }: { className?: string }) {
  const id = useId();
  return (
    <Svg box="0 0 100 100" className={className}>
      <defs>
        <Grad id={`${id}a`} from="#ffe27a" to="#f59a0b" />
        <Grad id={`${id}b`} from="#ffc94a" to="#d97a00" />
      </defs>
      <path d="M26 22H10c0 20 8 30 22 32M74 22h16c0 20-8 30-22 32" fill="none" stroke={`url(#${id}b)`} strokeWidth="7" strokeLinecap="round" />
      <path d="M24 10h52v22c0 20-10 32-26 32S24 52 24 32z" fill={`url(#${id}a)`} />
      <path d="M32 14h7v20c0 9 2 15 5 20-8-4-12-12-12-22z" fill="#fff" opacity=".45" />
      <path d="M45 62h10v14H45z" fill={`url(#${id}b)`} />
      <rect x="32" y="75" width="36" height="14" rx="5" fill={`url(#${id}a)`} />
      <path d="M50 20l4 9 10 1-7 7 2 10-9-5-9 5 2-10-7-7 10-1z" fill="#fff" opacity=".85" />
    </Svg>
  );
}

export function FlameArt({ lit = true }: { lit?: boolean }) {
  const id = useId();
  return (
    <Svg box="0 0 100 100">
      <defs>
        <Grad id={`${id}a`} from={lit ? '#ffb347' : '#c9ced9'} to={lit ? '#f2371f' : '#8a92a5'} />
        <Grad id={`${id}b`} from={lit ? '#fff0a8' : '#eef0f5'} to={lit ? '#ffb020' : '#c3c9d6'} />
      </defs>
      <path d="M53 4c3 20 29 32 29 58 0 20-14 34-32 34S18 82 18 62c0-15 8-24 14-31 1 9 5 15 11 16-3-17 1-32 10-43z" fill={`url(#${id}a)`} />
      <path d="M51 47c3 12 16 17 16 31 0 10-7 17-17 17s-17-7-17-17c0-9 6-14 10-20 1 5 4 8 7 9-1-7-1-13 1-20z" fill={`url(#${id}b)`} />
    </Svg>
  );
}

export function GiftArt() {
  const id = useId();
  return (
    <Svg box="0 0 100 100">
      <defs>
        <Grad id={`${id}a`} from="#ffb24d" to="#f07a10" />
        <Grad id={`${id}b`} from="#ffe9a3" to="#ffcb45" />
      </defs>
      <path d="M50 32C42 8 16 10 20 25c2 8 18 8 30 7zM50 32c8-24 34-22 30-7-2 8-18 8-30 7z" fill={`url(#${id}b)`} />
      <rect x="16" y="46" width="68" height="46" rx="7" fill={`url(#${id}a)`} />
      <rect x="10" y="30" width="80" height="20" rx="6" fill={`url(#${id}a)`} />
      <path d="M10 46h80v3a5 5 0 0 1-5 4H15a5 5 0 0 1-5-4z" fill="#b95400" opacity=".25" />
      <path d="M42 30h16v62H42z" fill={`url(#${id}b)`} />
    </Svg>
  );
}

export function CalendarArt() {
  const id = useId();
  return (
    <Svg box="0 0 100 100">
      <defs>
        <Grad id={`${id}a`} from="#63d8ff" to="#1c7ff0" />
        <Grad id={`${id}b`} from="#ffffff" to="#d8ebff" />
      </defs>
      <rect x="12" y="18" width="76" height="72" rx="15" fill={`url(#${id}a)`} />
      <rect x="20" y="40" width="60" height="42" rx="8" fill={`url(#${id}b)`} />
      <rect x="28" y="9" width="9" height="20" rx="4.500" fill="#1450b8" />
      <rect x="63" y="9" width="9" height="20" rx="4.500" fill="#1450b8" />
      <path d="M37 61l9 9 18-18" fill="none" stroke="#1c7ff0" strokeWidth="8" strokeLinecap="round" strokeLinejoin="round" />
    </Svg>
  );
}

export function PeopleArt() {
  const id = useId();
  return (
    <Svg box="0 0 100 100">
      <defs>
        <Grad id={`${id}a`} from="#5ff0ae" to="#0a9d63" />
        <Grad id={`${id}b`} from="#b6ffd9" to="#36c98f" />
      </defs>
      <circle cx="66" cy="32" r="15" fill={`url(#${id}b)`} />
      <path d="M40 86c0-20 9-34 26-34s27 14 27 34z" fill={`url(#${id}b)`} />
      <circle cx="38" cy="36" r="18" fill={`url(#${id}a)`} />
      <path d="M6 92c0-22 12-35 32-35s32 13 32 35z" fill={`url(#${id}a)`} />
    </Svg>
  );
}

export function TicketArt() {
  const id = useId();
  const d = 'M8 0h72a8 8 0 0 1 8 8v9a9 9 0 0 0 0 18v9a8 8 0 0 1-8 8H8a8 8 0 0 1-8-8v-9a9 9 0 0 0 0-18V8a8 8 0 0 1 8-8z';
  return (
    <Svg box="0 0 100 100">
      <defs>
        <Grad id={`${id}a`} from="#ffd062" to="#f0900c" />
        <Grad id={`${id}b`} from="#6a8dff" to="#2a4fe0" />
      </defs>
      <path d={d} transform="translate(17 10) rotate(12) scale(.86)" fill={`url(#${id}b)`} />
      <path d={d} transform="translate(5 46) rotate(-13) scale(.98)" fill={`url(#${id}a)`} />
      <g transform="translate(5 46) rotate(-13) scale(.98)">
        <path d="M62 7v38" stroke="#a85800" strokeOpacity=".5" strokeWidth="3" strokeDasharray="5 5" />
        <path d="M33 11l4.500 9.500 10 1.300-7.300 7 1.800 10-9-5-9 5 1.800-10-7.300-7 10-1.300z" fill="#fff" />
      </g>
    </Svg>
  );
}

const TIER_COLORS: [string, string, string][] = [
  ['#e6eaf2', '#8f9bb3', '#5d6880'],
  ['#ffe89a', '#f0a51a', '#a8650a'],
  ['#b9f7ff', '#22b8d9', '#0d7592'],
  ['#e9b8ff', '#a23be0', '#5f1691'],
  ['#ffc2d2', '#ee4270', '#99173c'],
  ['#c2ffdc', '#22b573', '#0c6e43'],
];

/** Level badge; the shape gains sides with each tier. */
export function BadgeArt({ tier, muted }: { tier: number; muted?: boolean }) {
  const id = useId();
  const [light, main, dark] = TIER_COLORS[tier % TIER_COLORS.length];
  const sides = 3 + (tier % 4);
  const poly = (r: number, cy = 52) =>
    Array.from({ length: sides }, (_, i) => {
      const a = -Math.PI / 2 + (i * 2 * Math.PI) / sides;
      return `${(50 + r * Math.cos(a)).toFixed(1)},${(cy + r * Math.sin(a)).toFixed(1)}`;
    }).join(' ');
  return (
    <Svg box="0 0 100 100" className={muted ? 'is-muted' : ''}>
      <defs>
        <Grad id={`${id}a`} from={light} to={main} />
        <Grad id={`${id}b`} from={main} to={dark} />
      </defs>
      <polygon points={poly(38)} fill={dark} stroke={dark} strokeWidth="13" strokeLinejoin="round" />
      <polygon points={poly(38)} fill={`url(#${id}a)`} stroke={light} strokeWidth="5" strokeLinejoin="round" />
      <polygon points={poly(23)} fill={`url(#${id}b)`} stroke={main} strokeWidth="3" strokeLinejoin="round" />
      <polygon points={poly(10)} fill={light} strokeLinejoin="round" />
    </Svg>
  );
}
