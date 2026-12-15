import { useEffect, useState } from 'react';
import { api } from './api';
import { CONFIG, standaloneUrl } from './config';
import { Card, CopyButton, Alert, Badge } from './components/ui';
import { useToast } from './components/Toast';
import { SettingsPage } from './pages/Settings';
import { FallbackKeyBanner } from './Shell';

interface Seeded {
  email: string;
  password: string;
  role: string;
}

function SeededCredentials() {
  const toast = useToast();
  const [items, setItems] = useState<Seeded[]>([]);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    api
      .get<{ items?: Seeded[] }>('/admin/seeded-credentials')
      .then((r) => setItems(Array.isArray(r.items) ? r.items : []))
      .catch(() => setItems([]));
  }, []);
  if (!items.length) return null;
  const dismiss = async () => {
    setBusy(true);
    try {
      await api.post('/admin/seeded-credentials/dismiss');
    } catch {
      /* ignore */
    }
    setBusy(false);
    setItems([]);
    toast.success('Default credentials hidden.');
  };
  return (
    <Card title="Default accounts" actions={<button className="sow-btn sow-btn--sm sow-btn--primary" disabled={busy} onClick={dismiss}>I've saved them — hide</button>}>
      <Alert tone="warning">
        <strong>Shown once — store these passwords now, then change them.</strong>
      </Alert>
      <table className="sow-table sow-table--compact">
        <thead>
          <tr>
            <th>Role</th>
            <th>Email</th>
            <th>Password</th>
          </tr>
        </thead>
        <tbody>
          {items.map((c) => (
            <tr key={c.email}>
              <td>
                <Badge tone={c.role === 'admin' ? 'purple' : 'grey'}>{c.role}</Badge>
              </td>
              <td>
                <span className="sow-row sow-row--tight">
                  <code>{c.email}</code>
                  <CopyButton text={c.email} />
                </span>
              </td>
              <td>
                <span className="sow-row sow-row--tight">
                  <code>{c.password}</code>
                  <CopyButton text={c.password} />
                </span>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Card>
  );
}

/** wp-admin: only the Settings page; the full panel lives at /survey/admin. */
export function SettingsOnlyShell() {
  return (
    <div className="sow-admin sow-admin--wp">
      <div className="sow-page-head sow-wphead">
        <div>
          <h1>SimpleOfferwall settings</h1>
          <p className="sow-subtitle">Users, payouts, networks, tickets and fraud tools are managed in the admin panel.</p>
        </div>
        <a className="sow-btn sow-btn--primary sow-btn--lg" href={standaloneUrl()} target="_blank" rel="noreferrer">
          Open admin panel ↗
        </a>
      </div>
      <FallbackKeyBanner />
      <div className="sow-content sow-stack">
        <SeededCredentials />
        <SettingsPage />
      </div>
      {CONFIG.version && <p className="sow-muted sow-small">v{CONFIG.version}</p>}
    </div>
  );
}
