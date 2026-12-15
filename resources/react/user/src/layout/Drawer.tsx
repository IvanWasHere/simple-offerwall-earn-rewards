import { useEffect, useRef, useState, type ReactNode } from 'react';

/** Wide screens: the chat docks on the right and pushes the page left (nothing is covered). */
export const DOCK_QUERY = '(min-width: 900px)';

function useDocked(): boolean {
  const [docked, setDocked] = useState(() => typeof window !== 'undefined' && window.matchMedia(DOCK_QUERY).matches);
  useEffect(() => {
    const mq = window.matchMedia(DOCK_QUERY);
    const on = () => setDocked(mq.matches);
    mq.addEventListener('change', on);
    return () => mq.removeEventListener('change', on);
  }, []);
  return docked;
}

export function Drawer({ open, onClose, title, children }: { open: boolean; onClose: () => void; title: string; children: ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
  const docked = useDocked();
  useEffect(() => {
    if (!open) return;
    const prev = document.activeElement as HTMLElement | null;
    ref.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose();
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      prev?.focus?.();
    };
  }, [open, onClose]);
  if (!open) return null;
  const panel = (
    <aside
      ref={ref}
      className={`sow-drawer${docked ? ' sow-drawer--docked' : ''}`}
      role={docked ? 'complementary' : 'dialog'}
      aria-modal={docked ? undefined : true}
      aria-label={title}
      tabIndex={-1}
    >
      <button type="button" className="sow-icon-btn sow-drawer__close" onClick={onClose} aria-label="Close chat">
        <span aria-hidden="true">&times;</span>
      </button>
      {children}
    </aside>
  );
  // docked: a side panel next to the page; small screens: modal overlay with a backdrop
  return docked ? (
    panel
  ) : (
    <div className="sow-drawer-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      {panel}
    </div>
  );
}
