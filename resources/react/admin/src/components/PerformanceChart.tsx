import { useEffect, useLayoutEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { api, errorMessage } from '../api';
import { int, money } from '../format';

/**
 * Dashboard "Performance" chart: every daily counter from /admin/stats/timeseries, drawn as two
 * small multiples on one shared time axis (Activity = counts, Money = USD — never a dual axis),
 * with a synced crosshair + tooltip, legend chips that double as range totals and toggles,
 * a range picker and a table view.
 */

type Row = Record<string, number | string> & { day: string };
interface Timeseries {
  from: string;
  to: string;
  previous_from: string;
  previous_to: string;
  days: Row[];
  totals: Record<string, number>;
  previous_totals: Record<string, number>;
}

interface Series {
  key: string;
  label: string;
  color: string; // categorical slot, fixed per entity — never re-assigned when toggling
}

const SLOTS = ['var(--sow-viz-1)', 'var(--sow-viz-2)', 'var(--sow-viz-3)', 'var(--sow-viz-4)', 'var(--sow-viz-5)'];

const ACTIVITY: Series[] = [
  { key: 'signups', label: 'Signups', color: SLOTS[0] },
  { key: 'clicks', label: 'Clicks', color: SLOTS[1] },
  { key: 'conversions', label: 'Conversions', color: SLOTS[2] },
  { key: 'chargebacks', label: 'Chargebacks', color: SLOTS[3] },
  { key: 'logins', label: 'Logins', color: SLOTS[4] },
];

const MONEY: Series[] = [
  { key: 'payout_usd', label: 'Network revenue', color: SLOTS[0] },
  { key: 'reward_usd', label: 'User earnings', color: SLOTS[1] },
  { key: 'margin_usd', label: 'Margin', color: SLOTS[2] },
  { key: 'payout_paid_usd', label: 'Payouts paid', color: SLOTS[3] },
];

const RANGES = [
  { days: 7, label: '7D' },
  { days: 30, label: '30D' },
  { days: 90, label: '90D' },
  { days: 180, label: '6M' },
  { days: 365, label: '1Y' },
];

const fmtDay = (d: string, withYear = false) => {
  const dt = new Date(d + 'T00:00:00');
  return dt.toLocaleDateString(undefined, withYear ? { day: 'numeric', month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' });
};

/** "Nice" ticks covering [min, max] (always includes 0). */
function niceTicks(min: number, max: number, count = 4): number[] {
  min = Math.min(0, min);
  max = Math.max(0, max);
  if (max === min) max = min + 1;
  const raw = (max - min) / count;
  const mag = Math.pow(10, Math.floor(Math.log10(raw)));
  const step = [1, 2, 2.5, 5, 10].map((m) => m * mag).find((s) => s >= raw) ?? raw;
  const lo = Math.floor(min / step) * step;
  const hi = Math.ceil(max / step) * step;
  const ticks: number[] = [];
  for (let v = lo; v <= hi + step / 2; v += step) ticks.push(Math.round(v * 1e6) / 1e6);
  return ticks;
}

function useWidth<T extends HTMLElement>(): [React.RefObject<T>, number] {
  const ref = useRef<T>(null);
  const [w, setW] = useState(800);
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    const ro = new ResizeObserver(([e]) => setW(Math.max(280, Math.floor(e.contentRect.width))));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  return [ref, w];
}

function Delta({ now, prev, invert }: { now: number; prev: number; invert?: boolean }) {
  if (prev === 0 && now === 0) return <span className="sow-perf__delta is-same">— 0%</span>;
  if (prev === 0) return <span className={'sow-perf__delta ' + ((now > 0) !== !!invert ? 'is-good' : 'is-bad')} title="nothing in the previous period">{now > 0 ? '▲' : '▼'} new</span>;
  const pct = ((now - prev) / Math.abs(prev)) * 100;
  if (Math.abs(pct) < 0.05) return <span className="sow-perf__delta is-same">— 0%</span>;
  const up = pct > 0;
  const good = invert ? !up : up;
  return (
    <span className={'sow-perf__delta ' + (good ? 'is-good' : 'is-bad')} title="vs previous period">
      {up ? '▲' : '▼'} {Math.abs(pct).toFixed(1)}%
    </span>
  );
}

interface PanelProps {
  title: string;
  unit: 'count' | 'usd';
  series: Series[];
  data: Timeseries;
  hidden: Set<string>;
  onToggle: (key: string) => void;
  hover: number | null;
  setHover: (i: number | null) => void;
  invertKeys?: string[];
}

function Panel({ title, unit, series, data, hidden, onToggle, hover, setHover, invertKeys = [] }: PanelProps) {
  const [wrapRef, width] = useWidth<HTMLDivElement>();
  const fmt = unit === 'usd' ? (v: number) => money(v) : (v: number) => int(v);
  const fmtAxis = unit === 'usd' ? (v: number) => (v < 0 ? '-' : '') + (Math.abs(v) >= 1000 ? '$' + (Math.abs(v) / 1000).toFixed(1) + 'k' : '$' + (Number.isInteger(v) ? Math.abs(v) : Math.abs(v).toFixed(2))) : (v: number) => (Math.abs(v) >= 1000 ? (v / 1000).toFixed(1) + 'k' : String(v));
  const rows = data.days;
  const n = rows.length;
  const visible = series.filter((s) => !hidden.has(s.key));

  const H = 220;
  const M = { top: 12, right: 16, bottom: 26, left: 52 };
  const iw = Math.max(10, width - M.left - M.right);
  const ih = H - M.top - M.bottom;

  const values = visible.flatMap((s) => rows.map((r) => Number(r[s.key]) || 0));
  const ticks = niceTicks(values.length ? Math.min(...values) : 0, values.length ? Math.max(...values) : 1);
  const yMin = ticks[0];
  const yMax = ticks[ticks.length - 1];
  const x = (i: number) => M.left + (n <= 1 ? iw / 2 : (i / (n - 1)) * iw);
  const y = (v: number) => M.top + ih - ((v - yMin) / (yMax - yMin || 1)) * ih;

  const xTickEvery = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(iw / 90))));
  const xTicks = rows.map((r, i) => ({ i, day: r.day })).filter(({ i }) => i % xTickEvery === 0 || i === n - 1).filter((t, idx, arr) => !(idx === arr.length - 2 && arr[arr.length - 1].i - t.i < xTickEvery / 2));

  const path = (key: string) => rows.map((r, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(Number(r[key]) || 0).toFixed(1)}`).join('');
  const allZero = values.every((v) => v === 0);

  const indexFromEvent = (e: PointerEvent<SVGRectElement>) => {
    const rect = (e.currentTarget as SVGRectElement).getBoundingClientRect();
    const px = e.clientX - rect.left;
    return Math.max(0, Math.min(n - 1, Math.round((px / rect.width) * (n - 1))));
  };
  const onKey = (e: KeyboardEvent<SVGRectElement>) => {
    if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
      e.preventDefault();
      const cur = hover ?? (e.key === 'ArrowLeft' ? n : -1);
      setHover(Math.max(0, Math.min(n - 1, cur + (e.key === 'ArrowLeft' ? -1 : 1))));
    } else if (e.key === 'Escape') setHover(null);
  };

  const h = hover !== null && hover < n ? hover : null;
  const tipLeft = h !== null ? x(h) : 0;
  const tipOnLeft = h !== null && tipLeft > width * 0.6;

  return (
    <div className="sow-perf__panel">
      <div className="sow-perf__panel-head">
        <h3>{title}</h3>
        <span className="sow-perf__unit">{unit === 'usd' ? 'USD per day' : 'events per day'}</span>
      </div>
      <div className="sow-perf__legend" role="group" aria-label={`${title} series`}>
        {series.map((s) => {
          const off = hidden.has(s.key);
          const total = data.totals[s.key] ?? 0;
          return (
            <button key={s.key} type="button" className={'sow-perf__chip' + (off ? ' is-off' : '')} aria-pressed={!off} onClick={() => onToggle(s.key)} title={off ? 'Show series' : 'Hide series'}>
              <span className="sow-perf__swatch" style={{ background: off ? 'transparent' : s.color, borderColor: s.color }} />
              <span className="sow-perf__chip-label">{s.label}</span>
              <strong className="sow-perf__chip-value">{fmt(total)}</strong>
              <Delta now={total} prev={data.previous_totals[s.key] ?? 0} invert={invertKeys.includes(s.key)} />
            </button>
          );
        })}
      </div>
      <div className="sow-perf__plot" ref={wrapRef}>
        <svg width={width} height={H} role="img" aria-label={`${title} chart, ${fmtDay(data.from)} to ${fmtDay(data.to)}`}>
          {ticks.map((t) => (
            <g key={t}>
              <line x1={M.left} x2={M.left + iw} y1={y(t)} y2={y(t)} className={t === 0 ? 'sow-perf__zero' : 'sow-perf__grid'} />
              <text x={M.left - 8} y={y(t)} dy="0.32em" textAnchor="end" className="sow-perf__axis">
                {fmtAxis(t)}
              </text>
            </g>
          ))}
          {xTicks.map((t) => (
            <text key={t.i} x={x(t.i)} y={H - 6} textAnchor={t.i === 0 ? 'start' : t.i === n - 1 ? 'end' : 'middle'} className="sow-perf__axis">
              {fmtDay(t.day)}
            </text>
          ))}
          {visible.map((s) => (
            <path key={s.key} d={path(s.key)} fill="none" stroke={s.color} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" />
          ))}
          {h !== null && (
            <g>
              <line x1={x(h)} x2={x(h)} y1={M.top} y2={M.top + ih} className="sow-perf__crosshair" />
              {visible.map((s) => (
                <circle key={s.key} cx={x(h)} cy={y(Number(rows[h][s.key]) || 0)} r={4} fill={s.color} stroke="var(--sow-surface)" strokeWidth={2} />
              ))}
            </g>
          )}
          <rect
            x={M.left}
            y={M.top}
            width={iw}
            height={ih}
            fill="transparent"
            tabIndex={0}
            aria-label={`${title}: use left and right arrow keys to read daily values`}
            onPointerMove={(e) => setHover(indexFromEvent(e))}
            onPointerDown={(e) => setHover(indexFromEvent(e))}
            onPointerLeave={() => setHover(null)}
            onKeyDown={onKey}
            onBlur={() => setHover(null)}
            style={{ cursor: 'crosshair', outline: 'none' }}
          />
        </svg>
        {allZero && <div className="sow-perf__empty">No {unit === 'usd' ? 'money movement' : 'activity'} in this range</div>}
        {h !== null && visible.length > 0 && (
          <div className={'sow-perf__tip' + (tipOnLeft ? ' is-left' : '')} style={{ left: tipLeft, top: M.top }} role="status" aria-live="polite">
            <div className="sow-perf__tip-day">{fmtDay(rows[h].day, true)}</div>
            {visible.map((s) => (
              <div key={s.key} className="sow-perf__tip-row">
                <span className="sow-perf__swatch" style={{ background: s.color, borderColor: s.color }} />
                <strong>{fmt(Number(rows[h][s.key]) || 0)}</strong>
                <span>{s.label}</span>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

function TableView({ data }: { data: Timeseries }) {
  const cols = [...ACTIVITY, ...MONEY];
  const rows = [...data.days].reverse();
  return (
    <div className="sow-perf__table-wrap">
      <table className="sow-table sow-perf__table">
        <thead>
          <tr>
            <th>Day</th>
            {cols.map((c) => (
              <th key={c.key} className="is-num">
                {c.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          <tr className="sow-perf__totals">
            <td>Total</td>
            {cols.map((c) => (
              <td key={c.key} className="is-num">
                {MONEY.includes(c) ? money(data.totals[c.key] ?? 0) : int(data.totals[c.key] ?? 0)}
              </td>
            ))}
          </tr>
          {rows.map((r) => (
            <tr key={r.day}>
              <td>{fmtDay(r.day, true)}</td>
              {cols.map((c) => (
                <td key={c.key} className="is-num">
                  {MONEY.includes(c) ? money(Number(r[c.key]) || 0) : int(Number(r[c.key]) || 0)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

const HIDDEN_KEY = 'ow_earn_reward_perf_hidden';

export function PerformanceChart({ reloadKey = 0 }: { reloadKey?: number }) {
  const [days, setDays] = useState(30);
  const [view, setView] = useState<'chart' | 'table'>('chart');
  const [data, setData] = useState<Timeseries | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [hover, setHover] = useState<number | null>(null);
  const [hidden, setHidden] = useState<Set<string>>(() => {
    try {
      return new Set<string>(JSON.parse(localStorage.getItem(HIDDEN_KEY) || '["logins"]'));
    } catch {
      return new Set(['logins']);
    }
  });

  useEffect(() => {
    let alive = true;
    setLoading(true);
    setError(null);
    api
      .get<Timeseries>('/admin/stats/timeseries', { days })
      .then((d) => alive && (setData(d), setHover(null)))
      .catch((e) => alive && setError(errorMessage(e)))
      .finally(() => alive && setLoading(false));
    return () => {
      alive = false;
    };
  }, [days, reloadKey]);

  const toggle = (key: string) =>
    setHidden((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      try {
        localStorage.setItem(HIDDEN_KEY, JSON.stringify([...next]));
      } catch {
        /* ignore */
      }
      return next;
    });

  const rangeLabel = useMemo(() => (data ? `${fmtDay(data.from, true)} – ${fmtDay(data.to, true)} · compared with ${fmtDay(data.previous_from)} – ${fmtDay(data.previous_to, true)}` : ''), [data]);

  return (
    <section className="sow-card sow-perf" aria-busy={loading}>
      <div className="sow-perf__head">
        <div>
          <h2 className="sow-perf__title">Performance</h2>
          <div className="sow-perf__range-label">{rangeLabel || ' '}</div>
        </div>
        <div className="sow-perf__controls">
          <div className="sow-segmented" role="group" aria-label="Date range">
            {RANGES.map((r) => (
              <button key={r.days} type="button" className={'' + (days === r.days ? ' is-active' : '')} aria-pressed={days === r.days} onClick={() => setDays(r.days)}>
                {r.label}
              </button>
            ))}
          </div>
          <div className="sow-segmented" role="group" aria-label="View">
            <button type="button" className={'' + (view === 'chart' ? ' is-active' : '')} aria-pressed={view === 'chart'} onClick={() => setView('chart')}>
              Chart
            </button>
            <button type="button" className={'' + (view === 'table' ? ' is-active' : '')} aria-pressed={view === 'table'} onClick={() => setView('table')}>
              Table
            </button>
          </div>
        </div>
      </div>
      {error && <div className="sow-perf__error">Could not load performance data: {error}</div>}
      {!data && !error && <div className="sow-perf__skeleton" />}
      {data && view === 'chart' && (
        <div className={'sow-perf__panels' + (loading ? ' is-loading' : '')}>
          <Panel title="Activity" unit="count" series={ACTIVITY} data={data} hidden={hidden} onToggle={toggle} hover={hover} setHover={setHover} invertKeys={['chargebacks']} />
          <Panel title="Money" unit="usd" series={MONEY} data={data} hidden={hidden} onToggle={toggle} hover={hover} setHover={setHover} invertKeys={['reward_usd', 'payout_paid_usd']} />
        </div>
      )}
      {data && view === 'table' && <TableView data={data} />}
    </section>
  );
}
