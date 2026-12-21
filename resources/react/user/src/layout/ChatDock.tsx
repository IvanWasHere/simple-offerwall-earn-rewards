import { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { Icon, Solid } from '../components/brand';
import { Shoutbox } from '../components/Shoutbox';
import { config } from '../config';
import { LoginGate } from '../pages/LoginGate';

/** Floating corner buttons (support + community chat) and the chat panel above them. */
export function ChatDock({ open, onOpen, onClose }: { open: boolean; onOpen: () => void; onClose: () => void }) {
  const { me } = useAuth();
  const panel = useRef<HTMLElement>(null);
  const toggle = useRef<HTMLButtonElement>(null);
  const shown = open && config.shoutboxEnabled;

  useEffect(() => {
    if (!shown) return;
    const btn = toggle.current;
    panel.current?.focus();
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && !e.defaultPrevented && onClose();
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('keydown', onKey);
      btn?.focus();
    };
  }, [shown, onClose]);

  return (
    <div className="sow-dock">
      {shown && (
        <aside id="sow-chat" ref={panel} className="sow-dock__panel" aria-label="Community chat" tabIndex={-1}>
          {me ? <Shoutbox variant="drawer" /> : <LoginGate title="Community chat" compact />}
        </aside>
      )}
      {!shown && (
        <Link to="/support" className="sow-dock__btn" aria-label="Contact support" title="Contact support">
          <Solid name="headset" size={20} />
        </Link>
      )}
      {config.shoutboxEnabled && (
        <button ref={toggle} type="button" className="sow-dock__btn sow-dock__btn--chat" aria-expanded={shown} aria-controls="sow-chat" aria-label={shown ? 'Close community chat' : 'Open community chat'} onClick={shown ? onClose : onOpen}>
          {shown ? <Icon name="close" size={20} /> : <Solid name="chat" size={22} />}
        </button>
      )}
    </div>
  );
}
