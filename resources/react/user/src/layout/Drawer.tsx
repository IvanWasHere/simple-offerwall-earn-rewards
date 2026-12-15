import { useEffect, useRef, type ReactNode } from 'react';

export function Drawer({ open, onClose, title, children }: { open: boolean; onClose: () => void; title: string; children: ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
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
  return (
    <div className="sow-drawer-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <aside ref={ref} className="sow-drawer" role="dialog" aria-modal="true" aria-label={title} tabIndex={-1}>
        <button type="button" className="sow-icon-btn sow-drawer__close" onClick={onClose} aria-label="Close chat">
          <span aria-hidden="true">&times;</span>
        </button>
        {children}
      </aside>
    </div>
  );
}
