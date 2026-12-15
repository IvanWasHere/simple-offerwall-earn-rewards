import { useEffect, type ReactNode } from 'react';
import { createPortal } from 'react-dom';

function useEscape(open: boolean, onClose: () => void) {
  useEffect(() => {
    if (!open) return;
    const h = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', h);
    return () => window.removeEventListener('keydown', h);
  }, [open, onClose]);
}

/** Portals render inside a .sow-admin wrapper so the scoped CSS still applies. */
function Portal({ children }: { children: ReactNode }) {
  return createPortal(<div className="sow-admin sow-portal">{children}</div>, document.body);
}

export function Modal(props: {
  open: boolean;
  title: ReactNode;
  onClose: () => void;
  children: ReactNode;
  footer?: ReactNode;
  size?: 'sm' | 'md' | 'lg';
}) {
  useEscape(props.open, props.onClose);
  if (!props.open) return null;
  return (
    <Portal>
      <div className="sow-overlay" onMouseDown={(e) => e.target === e.currentTarget && props.onClose()}>
        <div className={`sow-modal sow-modal--${props.size || 'md'}`} role="dialog" aria-modal="true">
          <div className="sow-modal__head">
            <h2>{props.title}</h2>
            <button type="button" className="sow-icon-btn" aria-label="Close" onClick={props.onClose}>
              ×
            </button>
          </div>
          <div className="sow-modal__body">{props.children}</div>
          {props.footer && <div className="sow-modal__foot">{props.footer}</div>}
        </div>
      </div>
    </Portal>
  );
}

export function Drawer(props: { open: boolean; title: ReactNode; onClose: () => void; children: ReactNode; actions?: ReactNode; width?: number }) {
  useEscape(props.open, props.onClose);
  if (!props.open) return null;
  return (
    <Portal>
      <div className="sow-overlay sow-overlay--drawer" onMouseDown={(e) => e.target === e.currentTarget && props.onClose()}>
        <aside className="sow-drawer" style={{ width: `min(${props.width || 820}px, 100vw)` }} role="dialog" aria-modal="true">
          <div className="sow-drawer__head">
            <h2>{props.title}</h2>
            <div className="sow-row">
              {props.actions}
              <button type="button" className="sow-icon-btn" aria-label="Close" onClick={props.onClose}>
                ×
              </button>
            </div>
          </div>
          <div className="sow-drawer__body">{props.children}</div>
        </aside>
      </div>
    </Portal>
  );
}
