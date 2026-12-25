import { useState, type ReactNode } from 'react';
import { NavLink } from 'react-router-dom';
import { CONFIG, wpAdminPageUrl } from './config';
import { useAuth } from './Auth';
import { Alert } from './components/ui';

export interface Section {
  key: string;
  path: string;
  label: string;
  wpSlug: string;
  icon: string;
}

export const SECTIONS: Section[] = [
  { key: 'dashboard', path: '/', label: 'Dashboard', wpSlug: 'simple-offerwall', icon: '◧' },
  { key: 'users', path: '/users', label: 'Users', wpSlug: 'simpleofferwall_users', icon: '◉' },
  { key: 'tickets', path: '/tickets', label: 'Tickets', wpSlug: 'simpleofferwall_tickets', icon: '✉' },
  { key: 'campaigns', path: '/campaigns', label: 'Campaigns', wpSlug: 'simpleofferwall_campaigns', icon: '◔' },
  { key: 'transactions', path: '/transactions', label: 'Transactions', wpSlug: 'simpleofferwall_transactions', icon: '⇄' },
  { key: 'payouts', path: '/payouts', label: 'Payouts', wpSlug: 'simpleofferwall_payouts', icon: '$' },
  { key: 'offers', path: '/offers', label: 'Offers', wpSlug: 'simpleofferwall_offers', icon: '◇' },
  { key: 'networks', path: '/networks', label: 'Networks', wpSlug: 'simpleofferwall_networks', icon: '⌘' },
  { key: 'fraud', path: '/fraud', label: 'Fraud', wpSlug: 'simpleofferwall_fraud', icon: '⚑' },
  { key: 'rewards', path: '/rewards', label: 'Rewards', wpSlug: 'simpleofferwall_rewards', icon: '★' },
  { key: 'shoutbox', path: '/shoutbox', label: 'Shoutbox', wpSlug: 'simpleofferwall_shoutbox', icon: '☰' },
  { key: 'settings', path: '/settings', label: 'Settings', wpSlug: 'simpleofferwall_settings', icon: '⚙' },
];

const DISMISS_KEY = 'ow_earn_reward_admin_fallback_key_dismissed';

export function FallbackKeyBanner() {
  const [hidden, setHidden] = useState(() => {
    try {
      return window.localStorage.getItem(DISMISS_KEY) === '1';
    } catch {
      return false;
    }
  });
  if (!CONFIG.usingFallbackKey || hidden) return null;
  return (
    <Alert
      tone="warning"
      onDismiss={() => {
        try {
          window.localStorage.setItem(DISMISS_KEY, '1');
        } catch {
          /* ignore */
        }
        setHidden(true);
      }}
    >
      <strong>Encryption key stored in the database.</strong> Network credentials and other secrets are encrypted with a fallback key kept in
      wp_options. For better protection define <code>OW_EARN_REWARD_ENCRYPTION_KEY</code> in <code>wp-config.php</code> (then re-save secrets).
    </Alert>
  );
}

export function Shell({ children }: { children: ReactNode }) {
  const [navOpen, setNavOpen] = useState(false);
  const { admin, logout } = useAuth();
  if (CONFIG.standalone) {
    return (
      <div className="sow-admin sow-admin--standalone">
        <aside className={`sow-sidebar${navOpen ? ' is-open' : ''}`}>
          <div className="sow-brand">
            <span className="sow-brand__logo">S</span>
            <span>
              SimpleOfferwall
              <small>Admin</small>
            </span>
          </div>
          <nav className="sow-nav" onClick={() => setNavOpen(false)}>
            {SECTIONS.map((s) => (
              <NavLink key={s.key} to={s.path} end={s.path === '/'} className={({ isActive }) => `sow-nav__link${isActive ? ' is-active' : ''}`}>
                <span className="sow-nav__icon" aria-hidden="true">
                  {s.icon}
                </span>
                {s.label}
              </NavLink>
            ))}
          </nav>
          <div className="sow-sidebar__foot">
            {admin && (
              <div className="sow-whoami">
                <span className="sow-whoami__email" title={admin.email}>
                  {admin.email}
                </span>
                <button type="button" className="sow-btn sow-btn--xs sow-btn--dark" onClick={logout}>
                  Log out
                </button>
              </div>
            )}
            {CONFIG.authMode === 'wp' && <a href={wpAdminPageUrl('simple-offerwall')}>← WordPress admin</a>}
            <a href={CONFIG.siteUrl}>View site</a>
            {CONFIG.version && <span className="sow-muted">v{CONFIG.version}</span>}
          </div>
        </aside>
        <div className="sow-main">
          <header className="sow-topbar">
            <button type="button" className="sow-icon-btn sow-burger" aria-label="Menu" onClick={() => setNavOpen((o) => !o)}>
              ☰
            </button>
            <span className="sow-topbar__title">SimpleOfferwall</span>
            {admin && (
              <button type="button" className="sow-btn sow-btn--xs sow-btn--dark sow-topbar__logout" onClick={logout}>
                Log out
              </button>
            )}
          </header>
          <div className="sow-content">
            <FallbackKeyBanner />
            {children}
          </div>
        </div>
      </div>
    );
  }
  return (
    <div className="sow-admin sow-admin--wp">
      <div className="sow-wpbar">
        <nav className="sow-wptabs">
          {SECTIONS.map((s) => (
            <NavLink key={s.key} to={s.path} end={s.path === '/'} className={({ isActive }) => `sow-wptab${isActive ? ' is-active' : ''}`}>
              {s.label}
            </NavLink>
          ))}
        </nav>
      </div>
      <FallbackKeyBanner />
      <div className="sow-content">{children}</div>
    </div>
  );
}
