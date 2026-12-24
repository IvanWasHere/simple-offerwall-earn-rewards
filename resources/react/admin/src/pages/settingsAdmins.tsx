import { useEffect, useState } from 'react';
import { api } from '../api';
import { useAuth } from '../Auth';
import { standaloneUrl } from '../config';
import { dt } from '../format';
import { useAsync } from '../hooks';
import type { AdminUser, Paginated } from '../types';
import { useDialogs } from '../components/Dialogs';
import { Modal } from '../components/Modal';
import { DataTable, type Column } from '../components/Table';
import { useToast } from '../components/Toast';
import { Badge, Card, CopyButton, ErrorBox, Field, StatusBadge } from '../components/ui';
import { generatePassword } from './userDialogs';

function AddAdminModal({ open, onClose, onDone }: { open: boolean; onClose: () => void; onDone: () => void }) {
  const toast = useToast();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [sendEmail, setSendEmail] = useState(true);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (open) {
      setEmail('');
      setPassword(generatePassword());
      setSendEmail(true);
    }
  }, [open]);
  const submit = async () => {
    setBusy(true);
    try {
      const u = await api.post<AdminUser>('/admin/users', { email: email.trim(), password, role: 'admin', email_credentials: sendEmail });
      toast.success(`Admin ${u.email} added.`);
      onDone();
      onClose();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <Modal
      open={open}
      onClose={onClose}
      title="Add admin"
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || !email.includes('@') || password.length < 8} onClick={submit}>
            {busy ? 'Adding…' : 'Add admin'}
          </button>
        </>
      }
    >
      <div className="sow-form-grid">
        <Field label="Email" required hint="Must not belong to an existing account. To promote a portal user, change their role under Users → Edit." wide>
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoFocus />
        </Field>
        <Field label="Password" required hint="At least 8 characters. Copy it now — it is not shown again." wide>
          <div className="sow-input-group">
            <input type="text" value={password} onChange={(e) => setPassword(e.target.value)} className="sow-mono" />
            <button type="button" className="sow-btn" onClick={() => setPassword(generatePassword())}>
              Generate
            </button>
            <CopyButton text={password} />
          </div>
        </Field>
      </div>
      <label className="sow-check">
        <input type="checkbox" checked={sendEmail} onChange={(e) => setSendEmail(e.target.checked)} /> Email the login details to the new admin
      </label>
    </Modal>
  );
}

/** Settings → Admins: plugin admin accounts. Also shown in wp-admin, so access can be restored from there. */
export function Admins() {
  const toast = useToast();
  const { confirm } = useDialogs();
  const { admin: me } = useAuth();
  const [adding, setAdding] = useState(false);
  const list = useAsync(() => api.get<Paginated<AdminUser>>('/admin/users', { role: 'admin', sort: 'id', dir: 'asc', per_page: 100 }), []);

  const remove = async (u: AdminUser) => {
    const ok = await confirm({
      title: `Remove admin access for ${u.email}?`,
      message: 'They are signed out of the admin panel right away. The account is kept as a normal portal user.',
      confirmLabel: 'Remove access',
      danger: true,
    });
    if (!ok) return;
    try {
      await api.put<AdminUser>(`/admin/users/${u.id}`, { role: 'user' });
      toast.success(`${u.email} is no longer an admin.`);
      list.reload();
    } catch (e) {
      toast.error(e);
    }
  };

  const columns: Column<AdminUser>[] = [
    {
      key: 'email',
      header: 'Email',
      render: (u) => (
        <>
          <strong>{u.email}</strong> {me?.id === u.id && <Badge tone="blue">you</Badge>}
        </>
      ),
    },
    { key: 'status', header: 'Status', render: (u) => <StatusBadge status={u.status} /> },
    { key: 'created', header: 'Added', render: (u) => dt(u.created_at) },
    { key: 'login', header: 'Last login', render: (u) => (u.last_login_at ? dt(u.last_login_at) : 'never') },
    {
      key: 'actions',
      header: '',
      align: 'right',
      render: (u) =>
        me?.id === u.id ? null : (
          <button className="sow-btn sow-btn--xs sow-btn--danger-ghost" onClick={() => remove(u)}>
            Remove access
          </button>
        ),
    },
  ];

  return (
    <Card
      title="Admins"
      actions={
        <button className="sow-btn sow-btn--sm sow-btn--primary" onClick={() => setAdding(true)}>
          + Add admin
        </button>
      }
    >
      <p className="sow-small sow-muted">
        Admins have full access to the admin panel at <a href={standaloneUrl()}>{standaloneUrl()}</a>, including adding and removing other admins. They are separate from WordPress users and cannot log in to the user portal.
      </p>
      <ErrorBox error={list.error} onRetry={list.reload} />
      <DataTable fit columns={columns} rows={list.data?.items || []} rowKey={(u) => u.id} loading={list.loading} empty="No admins yet." />
      <AddAdminModal open={adding} onClose={() => setAdding(false)} onDone={list.reload} />
    </Card>
  );
}
