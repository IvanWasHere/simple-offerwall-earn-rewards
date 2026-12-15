import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useLocation, useNavigate, useParams } from 'react-router-dom';
import { AuthProvider, saveRef, useAuth } from './auth/AuthContext';
import { AuthModal } from './components/AuthModal';
import { Shoutbox } from './components/Shoutbox';
import { ToastProvider } from './components/Toast';
import { Spinner } from './components/ui';
import { config } from './config';
import { Drawer } from './layout/Drawer';
import { Footer } from './layout/Footer';
import { Header } from './layout/Header';
import { PrefsProvider } from './lib/prefs';
import { LoginGate } from './pages/LoginGate';
import { EarnPage } from './pages/Earn';
import { OffersPage } from './pages/Offers';
import { SurveysPage } from './pages/Surveys';
import { WithdrawPage } from './pages/Withdraw';
import { LeaderboardPage } from './pages/Leaderboard';
import { RewardsPage } from './pages/Rewards';
import { ProfilePage } from './pages/Profile';
import { ProfileQuestionsPage } from './pages/ProfileQuestions';
import { SupportPage } from './pages/Support';
import { FaqPage } from './pages/Faq';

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

/** /shoutbox opens the chat drawer over the Earn page. */
function ShoutboxRoute({ onOpen }: { onOpen: () => void }) {
  useEffect(() => {
    onOpen();
  }, [onOpen]);
  return <EarnPage />;
}

function ScrollToTop() {
  const { pathname } = useLocation();
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [pathname]);
  return null;
}

function Shell() {
  const { me } = useAuth();
  const [chat, setChat] = useState(false);
  const navigate = useNavigate();
  const loc = useLocation();
  const openChat = useCallback(() => setChat(true), []);
  const closeChat = useCallback(() => {
    setChat(false);
    if (loc.pathname === '/shoutbox') navigate('/', { replace: true });
  }, [loc.pathname, navigate]);

  useEffect(() => {
    document.documentElement.style.colorScheme = 'light';
  }, []);

  return (
    <div className={`sow-app${chat && config.shoutboxEnabled ? ' has-chat' : ''}`} data-theme="light">
      <ToastProvider>
        <a className="sow-skip" href="#sow-main">
          Skip to content
        </a>
        <ScrollToTop />
        <Header onChat={openChat} />
        <main id="sow-main" className="sow-main" tabIndex={-1}>
          <Routes>
            <Route path="/" element={<EarnPage />} />
            <Route path="/offers" element={<OffersPage />} />
            <Route path="/surveys" element={<SurveysPage />} />
            <Route path="/leaderboard" element={<LeaderboardPage />} />
            <Route path="/faq" element={<FaqPage />} />
            <Route path="/withdraw" element={<Protected title="Withdraw"><WithdrawPage /></Protected>} />
            <Route path="/rewards" element={<Protected title="Rewards"><RewardsPage /></Protected>} />
            <Route path="/profile" element={<Protected title="Profile"><ProfilePage /></Protected>} />
            <Route path="/profile-questions" element={<Protected title="Your survey profile"><ProfileQuestionsPage /></Protected>} />
            <Route path="/support" element={<Protected title="Support"><SupportPage /></Protected>} />
            <Route path="/devices" element={<Navigate to="/profile" replace />} />
            <Route path="/shoutbox" element={config.shoutboxEnabled ? <ShoutboxRoute onOpen={openChat} /> : <Navigate to="/" replace />} />
            <Route path="/r/:code" element={<RefCapture />} />
            <Route path="/dashboard" element={<Navigate to="/profile" replace />} />
            <Route path="/dashboard/payout" element={<Navigate to="/withdraw" replace />} />
            <Route path="/dashboard/support" element={<Navigate to="/support" replace />} />
            <Route path="/dashboard/devices" element={<Navigate to="/profile" replace />} />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </main>
        <Footer />
        <AuthModal />
        {config.shoutboxEnabled && (
          <Drawer open={chat} onClose={closeChat} title="Community chat">
            {me ? <Shoutbox variant="drawer" /> : <LoginGate title="Community chat" compact />}
          </Drawer>
        )}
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
