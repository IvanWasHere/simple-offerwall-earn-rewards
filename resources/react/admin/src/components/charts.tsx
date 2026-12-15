import { useRef, useState } from 'react';

/**
 * Hand-rolled SVG charts (no chart library). Single-series, one accent hue (--sow-series),
 * 2px lines, recessive axes, hover tooltips.
 */

type Fmt = (v: number) => string;
const defaultFmt: Fmt = (v) => (Math.round(v * 100) / 100).toLocaleString('en-US');

function extent(values: number[]): [number, number] {
  if (!values.length) return [0, 1];
  let min = Math.min(0, ...values);
  let max = Math.max(...values);
  if (max === min) max = min + 1;
  return [min, max];
}

/** ~120×36 sparkline (§14.7). */
export function Sparkline({ values, width = 120, height = 36, labels, format = defaultFmt, title }: { values: number[]; width?: number; height?: number; labels?: string[]; format?: Fmt; title?: string }) {
  const [hover, setHover] = useState<number | null>(null);
  const pad = 3;
  const [min, max] = extent(values);
  const n = values.length;
  const x = (i: number) => (n <= 1 ? width / 2 : pad + (i * (width - pad * 2)) / (n - 1));
  const y = (v: number) => height - pad - ((v - min) / (max - min)) * (height - pad * 2);
  const d = values.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(' ');
  const last = n - 1;
  const hi = hover ?? last;
  return (
    <span className="sow-spark">
      <svg
        width={width}
        height={height}
        viewBox={`0 0 ${width} ${height}`}
        role="img"
        aria-label={title || 'Sparkline'}
        onMouseLeave={() => setHover(null)}
        onMouseMove={(e) => {
          if (n === 0) return;
          const r = (e.currentTarget as SVGSVGElement).getBoundingClientRect();
          const rel = ((e.clientX - r.left) / r.width) * width;
          setHover(Math.max(0, Math.min(n - 1, Math.round(((rel - pad) / (width - pad * 2)) * (n - 1)))));
        }}
      >
        <line x1={0} x2={width} y1={y(0)} y2={y(0)} className="sow-chart-base" />
        {n > 0 && <path d={d} className="sow-chart-line" />}
        {n > 0 && <circle cx={x(hi)} cy={y(values[hi])} r={hover !== null ? 3 : 2.5} className="sow-chart-dot" />}
      </svg>
      {hover !== null && n > 0 && (
        <span className="sow-spark__tip">
          {labels?.[hover] ? labels[hover] + ': ' : ''}
          {format(values[hover])}
        </span>
      )}
    </span>
  );
}

/** Mini bar series used inside stat cards (§14.5). */
export function MiniBars({ values, width = 140, height = 32, labels, format = defaultFmt }: { values: number[]; width?: number; height?: number; labels?: string[]; format?: Fmt }) {
  const n = Math.max(1, values.length);
  const gap = n > 20 ? 1 : 2;
  const bw = Math.max(1, (width - gap * (n - 1)) / n);
  const max = Math.max(1e-9, ...values.map((v) => Math.abs(v)));
  return (
    <svg width={width} height={height} viewBox={`0 0 ${width} ${height}`} className="sow-minibars" role="img" aria-label="Daily values">
      <line x1={0} x2={width} y1={height - 0.5} y2={height - 0.5} className="sow-chart-base" />
      {values.map((v, i) => {
        const h = v === 0 ? 1.5 : Math.max(2, (Math.abs(v) / max) * (height - 2));
        return (
          <rect key={i} x={i * (bw + gap)} y={height - h} width={bw} height={h} rx={Math.min(2, bw / 2)} className={v === 0 ? 'sow-bar sow-bar--zero' : 'sow-bar'}>
            <title>{(labels?.[i] ? labels[i] + ': ' : '') + format(v)}</title>
          </rect>
        );
      })}
    </svg>
  );
}

/** Small line chart with a y-axis max label, first/last day labels and a hover crosshair. */
export function LineChart({ points, height = 120, format = defaultFmt, title }: { points: { day: string; value: number }[]; height?: number; format?: Fmt; title: string }) {
  const ref = useRef<SVGSVGElement>(null);
  const [hover, setHover] = useState<number | null>(null);
  const width = 360;
  const padL = 4;
  const padR = 4;
  const padT = 14;
  const padB = 18;
  const values = points.map((p) => p.value);
  const [min, max] = extent(values);
  const n = points.length;
  const x = (i: number) => (n <= 1 ? width / 2 : padL + (i * (width - padL - padR)) / (n - 1));
  const y = (v: number) => padT + (1 - (v - min) / (max - min)) * (height - padT - padB);
  const d = points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.value).toFixed(1)}`).join(' ');
  const area = n > 1 ? `${d} L${x(n - 1).toFixed(1)},${y(Math.max(min, 0))} L${x(0).toFixed(1)},${y(Math.max(min, 0))} Z` : '';
  const total = values.reduce((a, b) => a + b, 0);
  return (
    <div className="sow-linechart">
      <div className="sow-linechart__head">
        <span>{title}</span>
        <strong>{hover !== null && points[hover] ? `${points[hover].day}: ${format(points[hover].value)}` : `${format(total)} total`}</strong>
      </div>
      <svg
        ref={ref}
        viewBox={`0 0 ${width} ${height}`}
        preserveAspectRatio="none"
        width="100%"
        height={height}
        role="img"
        aria-label={title}
        onMouseLeave={() => setHover(null)}
        onMouseMove={(e) => {
          if (!ref.current || n === 0) return;
          const r = ref.current.getBoundingClientRect();
          const rel = ((e.clientX - r.left) / r.width) * width;
          setHover(Math.max(0, Math.min(n - 1, Math.round(((rel - padL) / (width - padL - padR)) * (n - 1)))));
        }}
      >
        <line x1={0} x2={width} y1={padT} y2={padT} className="sow-chart-grid" />
        <line x1={0} x2={width} y1={y(Math.max(min, 0))} y2={y(Math.max(min, 0))} className="sow-chart-base" />
        {area && <path d={area} className="sow-chart-area" />}
        {n > 0 && <path d={d} className="sow-chart-line" vectorEffect="non-scaling-stroke" />}
        {hover !== null && n > 0 && (
          <>
            <line x1={x(hover)} x2={x(hover)} y1={padT} y2={height - padB} className="sow-chart-cross" vectorEffect="non-scaling-stroke" />
            <circle cx={x(hover)} cy={y(values[hover])} r={3.5} className="sow-chart-dot" />
          </>
        )}
      </svg>
      <div className="sow-linechart__axis">
        <span>{points[0]?.day || ''}</span>
        <span>max {format(Math.max(0, ...values))}</span>
        <span>{points[n - 1]?.day || ''}</span>
      </div>
    </div>
  );
}

/** Horizontal bar chart (e.g. by-network breakdown). Labels and values in text ink. */
export function BarChart({ data, format = defaultFmt, title }: { data: { label: string; value: number }[]; format?: Fmt; title?: string }) {
  const max = Math.max(1e-9, ...data.map((d) => Math.abs(d.value)));
  if (!data.length) return <div className="sow-muted">No data for this range.</div>;
  return (
    <div className="sow-barchart" role="img" aria-label={title || 'Bar chart'}>
      {data.map((d) => (
        <div key={d.label} className="sow-barchart__row" title={`${d.label}: ${format(d.value)}`}>
          <span className="sow-barchart__label">{d.label}</span>
          <svg className="sow-barchart__track" viewBox="0 0 100 10" preserveAspectRatio="none" height={12}>
            <rect x={0} y={0} width={Math.max(0.5, (Math.abs(d.value) / max) * 100)} height={10} rx={1.5} className={d.value < 0 ? 'sow-bar sow-bar--neg' : 'sow-bar'} />
          </svg>
          <span className="sow-barchart__value">{format(d.value)}</span>
        </div>
      ))}
    </div>
  );
}
