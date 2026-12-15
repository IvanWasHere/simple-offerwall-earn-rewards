import { HashRouter, Navigate, Route, Routes } from 'react-router-dom';
import { Shell } from './Shell';
import { AuthGate } from './Auth';
import { CONFIG } from './config';
import { SettingsOnlyShell } from './SettingsOnly';
import { ToastProvider } from './components/Toast';
import { DialogProvider } from './components/Dialogs';
import { Dashboard } from './pages/Dashboard';
import { UsersPage } from './pages/Users';
import { UserDetailPage } from './pages/UserDetail';
import { TicketsPage } from './pages/Tickets';
import { TicketDetailPage } from './pages/TicketDetail';
import { CampaignsPage } from './pages/Campaigns';
import { CampaignDetailPage } from './pages/CampaignDetail';
import { TransactionsPage } from './pages/Transactions';
import { PayoutsPage } from './pages/Payouts';
import { NetworksPage } from './pages/Networks';
import { OffersPage } from './pages/Offers';
import { FraudPage } from './pages/Fraud';
import { ShoutboxPage } from './pages/Shoutbox';
import { RewardsPage } from './pages/Rewards';
import { SettingsPage } from './pages/Settings';

export function App() {
  if (CONFIG.settingsOnly) {
    return (
      <HashRouter>
        <ToastProvider>
          <DialogProvider>
            <SettingsOnlyShell />
          </DialogProvider>
        </ToastProvider>
      </HashRouter>
    );
  }
  return (
    <AuthGate>
    <HashRouter>
      <ToastProvider>
        <DialogProvider>
          <Shell>
            <Routes>
              <Route path="/" element={<Dashboard />} />
              <Route path="/dashboard" element={<Navigate to="/" replace />} />
              <Route path="/users" element={<UsersPage />} />
              <Route path="/users/:id" element={<UserDetailPage />} />
              <Route path="/tickets" element={<TicketsPage />} />
              <Route path="/tickets/:id" element={<TicketDetailPage />} />
              <Route path="/campaigns" element={<CampaignsPage />} />
              <Route path="/campaigns/:network/:id" element={<CampaignDetailPage />} />
              <Route path="/transactions" element={<TransactionsPage />} />
              <Route path="/payouts" element={<PayoutsPage />} />
              <Route path="/offers" element={<OffersPage />} />
              <Route path="/networks" element={<NetworksPage />} />
              <Route path="/networks/:code" element={<NetworksPage />} />
              <Route path="/fraud" element={<FraudPage />} />
              <Route path="/rewards" element={<RewardsPage />} />
              <Route path="/shoutbox" element={<ShoutboxPage />} />
              <Route path="/settings" element={<SettingsPage />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </Shell>
        </DialogProvider>
      </ToastProvider>
    </HashRouter>
    </AuthGate>
  );
}
