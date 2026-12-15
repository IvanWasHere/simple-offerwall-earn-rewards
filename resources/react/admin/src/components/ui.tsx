import { useState, type ReactNode } from 'react';
import type { Indicator } from '../types';

export type Tone = 'green' | 'red' | 'amber' | 'grey' | 'blue' | 'purple';

export function Badge({ tone = 'grey', children, title }: { tone?: Tone; children: ReactNode; title?: string }) {
  return (
    <span className={`sow-badge sow-badge--${tone}`} title={title}>
      {children}
    </span>
  );
}

const STATUS_TONES: Record<string, Tone> = {
  active: 'green',
  banned: 'red',
  locked: 'amber',
  confirmed: 'green',
  pending: 'amber',
  held: 'purple',
  failed: 'red',
  reversed: 'grey',
  requested: 'amber',
  approved: 'blue',
  processing: 'purple',
  paid: 'green',
  rejected: 'red',
  open: 'amber',
  in_review: 'blue',
  resolved_granted: 'green',
  resolved_rejected: 'red',
  closed: 'grey',
  live: 'green',
  configured: 'blue',
  not_configured: 'grey',
  ok: 'green',
  blocked: 'red',
  available: 'green',
  reserved: 'amber',
  used: 'grey',
  info: 'grey',
  warning: 'amber',
  critical: 'red',
  credit: 'green',
  chargeback: 'red',
  adjustment: 'blue',
};

export function RoleChip({ role }: { role: string | null | undefined }) {
  if (!role) return null;
  return role === 'admin' ? (
    <Badge tone="purple" title="Plugin administrator">
      admin
    </Badge>
  ) : (
    <Badge tone="grey">{role}</Badge>
  );
}

export function StatusBadge({ status }: { status: string | null | undefined }) {
  if (!status) return <span className="sow-muted">—</span>;
  return <Badge tone={STATUS_TONES[status] || 'grey'}>{status.replace(/_/g, ' ')}</Badge>;
}

/** H/M/L chip (§14.7): reward_usd is a cost, so "high" is red there; green for clicks / payout_usd. */
export function IndicatorChip({ value, metric, title }: { value: Indicator | undefined; metric: string; title?: string }) {
  if (!value) return <span className="sow-muted" title={title || 'Not enough history'}>—</span>;
  const tone: Tone = value === 'high' ? (metric === 'reward_usd' ? 'red' : 'green') : value === 'medium' ? 'amber' : 'grey';
  return (
    <span className={`sow-chip sow-chip--${tone}`} title={title || `${metric}: ${value}`}>
      {value[0].toUpperCase()}
    </span>
  );
}

export function CopyButton({ text, label = 'Copy' }: { text: string | null | undefined; label?: string }) {
  const [done, setDone] = useState(false);
  if (!text) return null;
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
    }
    setDone(true);
    setTimeout(() => setDone(false), 1500);
  };
  return (
    <button type="button" className="sow-btn sow-btn--xs" onClick={copy} title={`Copy ${text}`}>
      {done ? 'Copied' : label}
    </button>
  );
}

export function Field({ label, hint, required, children, wide }: { label: ReactNode; hint?: ReactNode; required?: boolean; children: ReactNode; wide?: boolean }) {
  return (
    <label className={`sow-field${wide ? ' sow-field--wide' : ''}`}>
      <span className="sow-field__label">
        {label}
        {required && <em className="sow-req">*</em>}
      </span>
      {children}
      {hint && <span className="sow-field__hint">{hint}</span>}
    </label>
  );
}

export function Toggle({ checked, onChange, label, disabled }: { checked: boolean; onChange: (v: boolean) => void; label?: ReactNode; disabled?: boolean }) {
  return (
    <label className={`sow-toggle${disabled ? ' is-disabled' : ''}`}>
      <input type="checkbox" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
      <span className="sow-toggle__track" aria-hidden="true">
        <span className="sow-toggle__thumb" />
      </span>
      {label && <span className="sow-toggle__label">{label}</span>}
    </label>
  );
}

export function Spinner({ label = 'Loading…' }: { label?: string }) {
  return (
    <div className="sow-loading">
      <span className="sow-spinner" aria-hidden="true" />
      {label}
    </div>
  );
}

export function ErrorBox({ error, onRetry }: { error: string | null; onRetry?: () => void }) {
  if (!error) return null;
  return (
    <div className="sow-alert sow-alert--error">
      <span>{error}</span>
      {onRetry && (
        <button type="button" className="sow-btn sow-btn--xs" onClick={onRetry}>
          Retry
        </button>
      )}
    </div>
  );
}

export function Alert({ tone = 'info', children, onDismiss }: { tone?: 'info' | 'warning' | 'error' | 'success'; children: ReactNode; onDismiss?: () => void }) {
  return (
    <div className={`sow-alert sow-alert--${tone}`}>
      <div className="sow-alert__body">{children}</div>
      {onDismiss && (
        <button type="button" className="sow-icon-btn" aria-label="Dismiss" onClick={onDismiss}>
          ×
        </button>
      )}
    </div>
  );
}

export function Card({ title, actions, children, className }: { title?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={`sow-card${className ? ' ' + className : ''}`}>
      {(title || actions) && (
        <div className="sow-card__head">
          {title && <h3>{title}</h3>}
          {actions && <div className="sow-row">{actions}</div>}
        </div>
      )}
      <div className="sow-card__body">{children}</div>
    </section>
  );
}

export function PageHeader({ title, subtitle, actions, back }: { title: ReactNode; subtitle?: ReactNode; actions?: ReactNode; back?: ReactNode }) {
  return (
    <div className="sow-page-head">
      <div>
        {back && <div className="sow-back">{back}</div>}
        <h1>{title}</h1>
        {subtitle && <p className="sow-subtitle">{subtitle}</p>}
      </div>
      {actions && <div className="sow-row sow-row--wrap">{actions}</div>}
    </div>
  );
}

export function KV({ items }: { items: [ReactNode, ReactNode][] }) {
  return (
    <dl className="sow-kv">
      {items.map(([k, v], i) => (
        <div key={i} className="sow-kv__row">
          <dt>{k}</dt>
          <dd>{v === null || v === undefined || v === '' ? <span className="sow-muted">—</span> : v}</dd>
        </div>
      ))}
    </dl>
  );
}

export function Empty({ children = 'Nothing here yet.' }: { children?: ReactNode }) {
  return <div className="sow-empty">{children}</div>;
}
