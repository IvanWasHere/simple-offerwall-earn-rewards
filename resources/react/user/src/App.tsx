import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation, useNavigate, useParams } from 'react-router-dom';
import { AuthProvider, saveRef, useAuth } from './auth/AuthContext';
import { AuthModal } from './components/AuthModal';
import { ToastProvider } from './components/Toast';
import { Spinner } from './components/ui';
import { config } from './config';
import { ChatDock } from './layout/ChatDock';
import { Footer } from './layout/Footer';
import { Header } from './layout/Header';
import { Sidebar } from './layout/Sidebar';
import { PrefsProvider, usePrefs } from './lib/prefs';
import { useMedia } from './lib/useMedia';
import { AffiliatesPage } from './pages/Affiliates';
import { LoginGate } from './pages/LoginGate';
import { EarnPage } from './pages/Earn';
import { MyTasksPage } from './pages/MyTasks';
import { OffersPage } from './pages/Offers';
import { SurveysPage } from './pages/Surveys';
import { WithdrawPage } from './pages/Withdraw';
import { LeaderboardPage } from './pages/Leaderboard';
import { RewardsPage } from './pages/Rewards';
import { ProfilePage } from './pages/Profile';
import { ProfileQuestionsPage } from './pages/ProfileQuestions';
import { SupportPage } from './pages/Support';
import { FaqPage } from './pages/Faq';

/** Friendly names and addresses of earlier versions. */
const ALIASES: Record<string, string> = {
  '/tasks': '/offers',
  '/wallet': '/withdraw',
  '/races': '/leaderboard',
  '/devices': '/profile/security',
  '/dashboard': '/profile',
  '/dashboard/payout': '/withdraw',
  '/dashboard/support': '/support',
  '/dashboard/devices': '/profile/security',
};

function Protected({ children, title }: { children: ReactNode; title: string }) {
  const { me, booting } = useAuth();
  if (booting) {
    return (
      <div className="sow-center">
        <Spinner />
      </div>
    );
  }
  if (!me) return <LoginGate title={title} />;
  return <>{children}</>;
}

/** /r/:code → remember the referral code and open the signup modal on the home page. */
function RefCapture() {
  const { code } = useParams();
  const { me, openAuth } = useAuth();
  const navigate = useNavigate();
  useEffect(() => {
    if (code && /^[A-Za-z0-9_-]{1,64}$/.test(code)) saveRef(code);
    navigate('/', { replace: true });
    if (!me) openAuth('register');
  }, [code, me, navigate, openAuth]);
  return null;
}

/** /shoutbox opens the chat panel next to the home page. */
function ShoutboxRoute({ onOpen }: { onOpen: () => void }) {
  useEffect(() => {
    onOpen();
  }, [onOpen]);
  return <EarnPage />;
}

/** New page → top of the page; switching profile tabs keeps the position. */
function ScrollToTop() {
  const { pathname } = useLocation();
  const page = pathname.split('/')[1] || '';
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [page]);
  return null;
}

const NAV_KEY = 'sow_nav';

/**
 * Sidebar state: remembered on wide screens; on small screens it is an overlay that starts closed.
 * The docked chat takes 376px, so the sidebar needs that much more room to stay next to the page.
 */
function useNav(chatDocked: boolean) {
  const wide = useMedia(chatDocked ? '(min-width: 1476px)' : '(min-width: 1100px)');
  const { pathname, search } = useLocation();
  const [docked, setDocked] = useState(() => {
    try {
      return localStorage.getItem(NAV_KEY) !== '0';
    } catch {
      return true;
    }
  });
  const [overlay, setOverlay] = useState(false);
  useEffect(() => setOverlay(false), [pathname, search, wide]);
  const set = useCallback(
    (open: boolean) => {
      if (!wide) return setOverlay(open);
      setDocked(open);
      try {
        localStorage.setItem(NAV_KEY, open ? '1' : '0');
      } catch {
        /* storage unavailable */
      }
    },
    [wide],
  );
  const show = useCallback(() => set(true), [set]);
  const hide = useCallback(() => set(false), [set]);
  return { open: wide ? docked : overlay, modal: !wide, show, hide };
}

function Shell() {
  const { prefs } = usePrefs();
  const [chat, setChat] = useState(false);
  const chatFits = useMedia('(min-width: 1200px)');
  const nav = useNav(chat && chatFits && config.shoutboxEnabled);
  const navigate = useNavigate();
  const loc = useLocation();
  const openChat = useCallback(() => setChat(true), []);
  const closeChat = useCallback(() => {
    setChat(false);
    if (loc.pathname === '/shoutbox') navigate('/', { replace: true });
  }, [loc.pathname, navigate]);

  useEffect(() => {
    document.documentElement.style.colorScheme = prefs.theme;
    document.body.dataset.sowTheme = prefs.theme;
  }, [prefs.theme]);

  return (
    <div className="sow-app" data-theme={prefs.theme}>
      <ToastProvider>
        <a className="sow-skip" href="#sow-main">
          Skip to content
        </a>
        <ScrollToTop />
        {nav.open && <Sidebar modal={nav.modal} onClose={nav.hide} />}
        <div className="sow-content">
          <Header navOpen={nav.open && !nav.modal} onNav={nav.show} />
          <main id="sow-main" className="sow-main" tabIndex={-1}>
            <Routes>
              <Route path="/" element={<EarnPage />} />
              <Route path="/offers" element={<OffersPage />} />
              <Route path="/my-tasks" element={<Protected title="My Tasks"><MyTasksPage /></Protected>} />
              <Route path="/surveys" element={<SurveysPage />} />
              <Route path="/leaderboard" element={<LeaderboardPage />} />
              <Route path="/faq" element={<FaqPage />} />
              <Route path="/withdraw" element={<Protected title="Wallet"><WithdrawPage /></Protected>} />
              <Route path="/rewards" element={<Protected title="Rewards"><RewardsPage /></Protected>} />
              <Route path="/affiliates" element={<Protected title="Affiliates"><AffiliatesPage /></Protected>} />
              <Route path="/profile/:tab?" element={<Protected title="Profile"><ProfilePage /></Protected>} />
              <Route path="/profile-questions" element={<Protected title="Your survey profile"><ProfileQuestionsPage /></Protected>} />
              <Route path="/support" element={<Protected title="Support"><SupportPage /></Protected>} />
              <Route path="/shoutbox" element={config.shoutboxEnabled ? <ShoutboxRoute onOpen={openChat} /> : <Navigate to="/" replace />} />
              <Route path="/r/:code" element={<RefCapture />} />
              {Object.entries(ALIASES).map(([from, to]) => (
                <Route key={from} path={from} element={<Navigate to={to} replace />} />
              ))}
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </main>
          <Footer />
        </div>
        <ChatDock open={chat} docked={chatFits} onOpen={openChat} onClose={closeChat} />
        <AuthModal />
      </ToastProvider>
    </div>
  );
}

export function App() {
  return (
    <AuthProvider>
      <PrefsProvider>
        <BrowserRouter basename={config.userBaseUrl}>
          <Shell />
        </BrowserRouter>
      </PrefsProvider>
    </AuthProvider>
  );
}
