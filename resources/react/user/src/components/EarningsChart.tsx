import { useEffect, useRef, useState, type MouseEvent } from 'react';
import { api } from '../api/client';
import type { ChartData } from '../api/types';
import { config } from '../config';
import { num, parseDate } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Icon } from './brand';
import { ErrorBox } from './ui';

type Range = '30d' | '7d' | '24h';
const H = 280;
const PAD = { l: 44, r: 12, t: 12, b: 28 };

function niceMax(v: number): number {
  if (v <= 0) return 1;
  const p = Math.pow(10, Math.floor(Math.log10(v)));
  const n = v / p;
  return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
}

function label(t: string, bucket: 'hour' | 'day'): string {
  const d = parseDate(bucket === 'hour' ? `${t}:00` : `${t} 00:00:00`);
  if (!d) return t;
  return bucket === 'hour' ? d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

/** Hand-rolled SVG line/bar chart with hover tooltip. `type` limits it to one ledger type (e.g. referral). */
export function EarningsChart({ title = 'Earnings', type = '' }: { title?: string; type?: string }) {
  const [range, setRange] = useState<Range>('7d');
  const [kind, setKind] = useState<'line' | 'bar'>('line');
  const [hover, setHover] = useState<number | null>(null);
  const { data, error, reload } = useAsync(() => api<ChartData>('/me/earnings-chart', { query: { range, type } }), [range, type]);

  // draw at the real pixel width so axis labels keep their size in narrow cards
  const box = useRef<HTMLDivElement>(null);
  const [W, setW] = useState(900);
  useEffect(() => {
    const el = box.current;
    if (!el || typeof ResizeObserver === 'undefined') return;
    const ro = new ResizeObserver(() => el.clientWidth > 0 && setW(el.clientWidth));
    ro.observe(el);
    return () => ro.disconnect();
  }, [error]);

  const pts = data?.points || [];
  const bucket = data?.bucket || 'day';
  const max = niceMax(Math.max(0, ...pts.map((p) => p.coins)));
  const iw = W - PAD.l - PAD.r;
  const ih = H - PAD.t - PAD.b;
  const x = (i: number) => PAD.l + (pts.length <= 1 ? iw / 2 : (i / (pts.length - 1)) * iw);
  const y = (v: number) => PAD.t + ih - (v / max) * ih;
  const bw = pts.length ? Math.max(2, (iw / pts.length) * 0.6) : 0;
  const ticks = [0, 0.25, 0.5, 0.75, 1].map((k) => k * max);
  const every = Math.max(1, Math.ceil(pts.length / Math.max(2, Math.min(7, Math.floor(iw / 70)))));
  const total = pts.reduce((a, p) => a + p.coins, 0);

  const onMove = (e: MouseEvent<SVGSVGElement>) => {
    if (!pts.length) return;
    const r = e.currentTarget.getBoundingClientRect();
    const px = ((e.clientX - r.left) / r.width) * W;
    const i = pts.length <= 1 ? 0 : Math.round(((px - PAD.l) / iw) * (pts.length - 1));
    setHover(Math.max(0, Math.min(pts.length - 1, i)));
  };

  return (
    <section className="sow-panel" aria-labelledby="sow-chart-title">
      <div className="sow-panel__head">
        <div>
          <h2 className="sow-panel__title" id="sow-chart-title">
            {title}
          </h2>
          <p className="sow-muted sow-small">
            <strong>{num(total)}</strong> {config.currencyPlural.toLowerCase()} in the last {range === '30d' ? '30 days' : range === '7d' ? '7 days' : '24 hours'}
          </p>
        </div>
        <div className="sow-chart__ctrls">
          <div className="sow-seg" role="tablist" aria-label="Range">
            {(['30d', '7d', '24h'] as Range[]).map((r) => (
              <button key={r} type="button" role="tab" aria-selected={range === r} className={range === r ? 'is-active' : ''} onClick={() => setRange(r)}>
                {r === '30d' ? '30 days' : r === '7d' ? '7 days' : '24 hours'}
              </button>
            ))}
          </div>
          <button type="button" className={`sow-hbtn sow-hbtn--sm${kind === 'line' ? ' is-active' : ''}`} aria-pressed={kind === 'line'} aria-label="Line chart" onClick={() => setKind('line')}>
            <Icon name="chart" size={16} />
          </button>
          <button type="button" className={`sow-hbtn sow-hbtn--sm${kind === 'bar' ? ' is-active' : ''}`} aria-pressed={kind === 'bar'} aria-label="Bar chart" onClick={() => setKind('bar')}>
            <Icon name="bars" size={16} />
          </button>
        </div>
      </div>
      {error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : (
        <div className="sow-chart" ref={box}>
          <svg viewBox={`0 0 ${W} ${H}`} role="img" aria-label={`Earnings chart: ${num(total)} coins in the selected period`} onMouseMove={onMove} onMouseLeave={() => setHover(null)}>
            {ticks.map((t) => (
              <g key={t}>
                <line x1={PAD.l} x2={W - PAD.r} y1={y(t)} y2={y(t)} className="sow-chart__grid" />
                <text x={PAD.l - 8} y={y(t) + 4} textAnchor="end" className="sow-chart__axis">
                  {num(t, t % 1 ? 2 : 0)}
                </text>
              </g>
            ))}
            {pts.map((p, i) =>
              i % every === 0 || i === pts.length - 1 ? (
                <text key={p.t} x={x(i)} y={H - 8} textAnchor={i === 0 ? 'start' : i === pts.length - 1 ? 'end' : 'middle'} className="sow-chart__axis">
                  {label(p.t, bucket)}
                </text>
              ) : null,
            )}
            {kind === 'line' ? (
              <>
                <path d={`M${pts.map((p, i) => `${x(i)},${y(p.coins)}`).join(' L')} L${x(pts.length - 1)},${y(0)} L${x(0)},${y(0)} Z`} className="sow-chart__area" />
                <path d={`M${pts.map((p, i) => `${x(i)},${y(p.coins)}`).join(' L')}`} className="sow-chart__line" />
              </>
            ) : (
              pts.map((p, i) => <rect key={p.t} x={x(i) - bw / 2} y={y(p.coins)} width={bw} height={Math.max(0, y(0) - y(p.coins))} rx={2} className={`sow-chart__bar${hover === i ? ' is-hover' : ''}`} />)
            )}
            {hover !== null && pts[hover] && (
              <>
                <line x1={x(hover)} x2={x(hover)} y1={PAD.t} y2={y(0)} className="sow-chart__cursor" />
                {kind === 'line' && <circle cx={x(hover)} cy={y(pts[hover].coins)} r={4} className="sow-chart__dot" />}
              </>
            )}
          </svg>
          {hover !== null && pts[hover] && (
            <div className="sow-chart__tip" style={{ left: `${(x(hover) / W) * 100}%` }}>
              <strong>{num(pts[hover].coins)} coins</strong>
              <span>{label(pts[hover].t, bucket)}</span>
            </div>
          )}
        </div>
      )}
    </section>
  );
}
