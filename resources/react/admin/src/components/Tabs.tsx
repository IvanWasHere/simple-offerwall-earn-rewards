import type { ReactNode } from 'react';

export interface TabDef {
  key: string;
  label: ReactNode;
  count?: number | null;
}

export function Tabs({ tabs, active, onChange, compact }: { tabs: TabDef[]; active: string; onChange: (k: string) => void; compact?: boolean }) {
  return (
    <div className={`sow-tabs${compact ? ' sow-tabs--compact' : ''}`} role="tablist">
      {tabs.map((t) => (
        <button
          key={t.key}
          type="button"
          role="tab"
          aria-selected={active === t.key}
          className={`sow-tab${active === t.key ? ' is-active' : ''}`}
          onClick={() => onChange(t.key)}
        >
          {t.label}
          {t.count !== undefined && t.count !== null && <span className="sow-tab__count">{t.count}</span>}
        </button>
      ))}
    </div>
  );
}
