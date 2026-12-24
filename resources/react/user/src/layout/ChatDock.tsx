import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { Icon, Solid } from '../components/brand';
import { Shoutbox } from '../components/Shoutbox';
import { config } from '../config';
import { LoginGate } from '../pages/LoginGate';

/**
 * Floating corner buttons (support + community chat) and the chat panel. `docked` (wide screens): the open panel is a
 * column next to the page, which gets narrower. Otherwise it floats above the buttons.
 */
export function ChatDock({ open, docked, onOpen, onClose }: { open: boolean; docked: boolean; onOpen: () => void; onClose: () => void }) {
  const { me } = useAuth();
  const panel = useRef<HTMLElement>(null);
  const toggle = useRef<HTMLButtonElement>(null);
  const shown = open && config.shoutboxEnabled;
  const column = shown && docked;
  const columnRef = useRef(column);
  columnRef.current = column;

  useEffect(() => {
    if (!shown) return;
    panel.current?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || e.defaultPrevented) return;
      // a column is part of the page: Escape in a menu or dialog elsewhere must not close it
      if (columnRef.current && !panel.current?.contains(document.activeElement)) return;
      onClose();
    };
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      toggle.current?.focus(); // the button is back in the page by now
    };
  }, [shown, onClose]);

  return (
    <div className={`sow-dock${column ? ' sow-dock--column' : ''}`}>
      {shown && (
        <aside id="sow-chat" ref={panel} className="sow-dock__panel" aria-label="Community chat" tabIndex={-1}>
          {column && (
            <button type="button" className="sow-dock__close" onClick={onClose} aria-label="Close community chat">
              <Icon name="close" size={16} />
            </button>
          )}
          {me ? <Shoutbox variant="drawer" /> : <LoginGate title="Community chat" compact />}
        </aside>
      )}
      {!shown && (
        <Link to="/support" className="sow-dock__btn" aria-label="Contact support" title="Contact support">
          <Solid name="headset" size={20} />
        </Link>
      )}
      {config.shoutboxEnabled && !column && (
        <button ref={toggle} type="button" className="sow-dock__btn sow-dock__btn--chat" aria-expanded={shown} aria-controls="sow-chat" aria-label={shown ? 'Close community chat' : 'Open community chat'} onClick={shown ? onClose : onOpen}>
          {shown ? <Icon name="close" size={20} /> : <Solid name="chat" size={22} />}
        </button>
      )}
    </div>
  );
}
