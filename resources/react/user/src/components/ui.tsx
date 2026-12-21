import type { ReactNode } from 'react';
import { humanize } from '../lib/format';
import { IconBox, type SolidName } from './brand';

export function Spinner({ label = 'Loading' }: { label?: string }) {
  return <span className="sow-spinner" role="status" aria-label={label} />;
}

export function SkeletonCards({ count = 6 }: { count?: number }) {
  return (
    <div className="sow-grid" aria-busy="true" aria-label="Loading">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="sow-card sow-skeleton">
          <div className="sow-skel sow-skel--icon" />
          <div className="sow-skel sow-skel--line" />
          <div className="sow-skel sow-skel--line sow-skel--short" />
        </div>
      ))}
    </div>
  );
}

export function SkeletonRows({ count = 4 }: { count?: number }) {
  return (
    <div aria-busy="true" aria-label="Loading">
      {Array.from({ length: count }, (_, i) => (
        <div key={i} className="sow-skel sow-skel--row" />
      ))}
    </div>
  );
}

export function ErrorBox({ message, onRetry }: { message: string; onRetry?: () => void }) {
  return (
    <div className="sow-alert sow-alert--error" role="alert">
      <span>{message}</span>
      {onRetry && (
        <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={onRetry}>
          Retry
        </button>
      )}
    </div>
  );
}

export function Notice({ children, tone = 'info' }: { children: ReactNode; tone?: 'info' | 'success' | 'warning' | 'error' }) {
  return (
    <div className={`sow-alert sow-alert--${tone}`} role={tone === 'error' ? 'alert' : 'status'}>
      {children}
    </div>
  );
}

export function Empty({ title, icon, action, children }: { title: string; icon?: SolidName; action?: ReactNode; children?: ReactNode }) {
  return (
    <div className="sow-empty">
      {icon && <IconBox name={icon} size={40} />}
      <p className="sow-empty__title">{title}</p>
      {children && <p className="sow-muted">{children}</p>}
      {action}
    </div>
  );
}

const STATUS_TONE: Record<string, string> = {
  pending: 'warning',
  held: 'warning',
  requested: 'warning',
  open: 'info',
  in_review: 'info',
  processing: 'info',
  approved: 'info',
  in_progress: 'info',
  rewarded: 'success',
  confirmed: 'success',
  paid: 'success',
  resolved_granted: 'success',
  reversed: 'danger',
  rejected: 'danger',
  resolved_rejected: 'danger',
  cancelled: 'neutral',
  closed: 'neutral',
  banned: 'danger',
};

const STATUS_LABEL: Record<string, string> = {
  resolved_granted: 'Granted',
  resolved_rejected: 'Rejected',
  in_review: 'In review',
};

export function StatusChip({ status }: { status: string }) {
  const tone = STATUS_TONE[status] || 'neutral';
  return <span className={`sow-chip sow-chip--${tone}`}>{STATUS_LABEL[status] || humanize(status)}</span>;
}

export function Badge({ children, tone = 'neutral' }: { children: ReactNode; tone?: string }) {
  return <span className={`sow-badge sow-badge--${tone}`}>{children}</span>;
}

export function Pager({ page, perPage, total, onPage }: { page: number; perPage: number; total: number; onPage: (p: number) => void }) {
  const pages = Math.max(1, Math.ceil(total / perPage));
  if (pages <= 1) return null;
  return (
    <nav className="sow-pager" aria-label="Pagination">
      <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        Previous
      </button>
      <span className="sow-muted">
        Page {page} of {pages}
      </span>
      <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" disabled={page >= pages} onClick={() => onPage(page + 1)}>
        Next
      </button>
    </nav>
  );
}
