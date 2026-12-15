import type { PeriodCard } from '../types';
import { signedPct } from '../format';
import { MiniBars } from './charts';

const PERIOD_LABEL: Record<string, string> = { today: 'Today', yesterday: 'Yesterday', '7d': 'Last 7 days', '30d': 'Last 30 days' };
const PERIOD_VS: Record<string, string> = { today: 'vs yesterday', yesterday: 'vs day before', '7d': 'vs prior 7 days', '30d': 'vs prior 30 days' };

/** Period card (§14.5): big number, delta %, arrow, mini bar series. */
export function StatCard({ card, format, label, error }: { card: PeriodCard | null; format: (v: number) => string; label?: string; error?: string | null }) {
  if (!card) {
    return (
      <div className="sow-stat sow-stat--loading">
        <div className="sow-stat__label">{label || '…'}</div>
        <div className="sow-stat__value">{error ? <span className="sow-error-text">{error}</span> : <span className="sow-skeleton" />}</div>
      </div>
    );
  }
  const arrow = card.direction === 'more' ? '▲' : card.direction === 'less' ? '▼' : '■';
  return (
    <div className="sow-stat">
      <div className="sow-stat__label">{label || PERIOD_LABEL[card.period] || card.period}</div>
      <div className="sow-stat__value">{format(card.count)}</div>
      <div className={`sow-stat__delta is-${card.direction}`} title={`Previous: ${format(card.previous_count)}`}>
        <span aria-hidden="true">{arrow}</span> {card.direction === 'same' ? '0.0%' : signedPct(card.delta_pct)}{' '}
        <span className="sow-muted">{PERIOD_VS[card.period] || ''} ({format(card.previous_count)})</span>
      </div>
      {card.series.length > 1 && <MiniBars values={card.series} format={format} />}
    </div>
  );
}

export function Counter({ label, value, hint, tone, to }: { label: string; value: string | number; hint?: string; tone?: 'warn' | 'bad' | 'good'; to?: string }) {
  const body = (
    <>
      <div className="sow-counter__label">{label}</div>
      <div className="sow-counter__value">{value}</div>
      {hint && <div className="sow-counter__hint">{hint}</div>}
    </>
  );
  return to ? (
    <a href={to} className={`sow-counter${tone ? ' is-' + tone : ''}`}>
      {body}
    </a>
  ) : (
    <div className={`sow-counter${tone ? ' is-' + tone : ''}`}>{body}</div>
  );
}
