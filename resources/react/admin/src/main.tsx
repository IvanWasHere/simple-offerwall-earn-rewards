import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { CONFIG } from './config';
import './styles.css';

const PAGES = ['dashboard', 'users', 'tickets', 'campaigns', 'transactions', 'payouts', 'networks', 'fraud', 'rewards', 'shoutbox', 'settings'];

function boot() {
  const el = document.getElementById('sow-admin-root');
  if (!el) return;
  // Initial route comes from OW_EARN_REWARD_ADMIN.page (or data-page) when there is no hash yet.
  const page = (el.getAttribute('data-page') || CONFIG.page || 'dashboard').toLowerCase();
  const hash = window.location.hash;
  if (!CONFIG.settingsOnly && (!hash || hash === '#' || hash === '#/') && PAGES.includes(page) && page !== 'dashboard') {
    window.history.replaceState(null, '', '#/' + page);
  }
  el.textContent = '';
  createRoot(el).render(
    <StrictMode>
      <App />
    </StrictMode>,
  );
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
