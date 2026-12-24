import { useEffect, useState } from 'react';
import { api } from '../api';
import { CONFIG } from '../config';
import type { AdminUser } from '../types';
import { money } from '../format';
import { Modal } from '../components/Modal';
import { Field } from '../components/ui';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';

export function generatePassword(len = 14): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%*';
  const buf = new Uint32Array(len);
  crypto.getRandomValues(buf);
  return Array.from(buf, (n) => chars[n % chars.length]).join('');
}

/** Grant reward / clawback dialog (§14.6). */
export function GrantRewardModal({ user, open, onClose, onDone }: { user: AdminUser | null; open: boolean; onClose: () => void; onDone: (u: AdminUser) => void }) {
  const toast = useToast();
  const [amount, setAmount] = useState('');
  const [reason, setReason] = useState('');
  const [allowNeg, setAllowNeg] = useState(false);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (open) {
      setAmount('');
      setReason('');
      setAllowNeg(false);
    }
  }, [open]);
  const n = parseFloat(amount);
  const valid = Number.isFinite(n) && n !== 0 && reason.trim() !== '';
  const submit = async () => {
    if (!user || !valid) return;
    setBusy(true);
    try {
      const r = await api.post<{ transaction_id: number; user: AdminUser }>(`/admin/users/${user.id}/grant-reward`, { amount_usd: n, reason: reason.trim(), allow_negative: allowNeg });
      toast.success(`${n < 0 ? 'Clawed back' : 'Granted'} ${money(Math.abs(n))}. New balance: ${money(r.user.balance)} (tx #${r.transaction_id}).`);
      onDone(r.user);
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
      title={user ? `Grant reward — ${user.email}` : 'Grant reward'}
      size="sm"
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className={`sow-btn ${n < 0 ? 'sow-btn--danger' : 'sow-btn--primary'}`} disabled={!valid || busy} onClick={submit}>
            {n < 0 ? 'Claw back' : 'Grant reward'}
          </button>
        </>
      }
    >
      {user && <p className="sow-muted">Current balance {money(user.balance)} · pending {money(user.pending_balance)}</p>}
      <Field label="Amount (USD)" required hint="Negative amount = clawback (creates an outgoing adjustment).">
        <input type="number" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} autoFocus />
      </Field>
      <Field label="Reason" required hint="Stored in the audit log and the transaction.">
        <textarea rows={3} value={reason} onChange={(e) => setReason(e.target.value)} />
      </Field>
      {n < 0 && (
        <label className="sow-check">
          <input type="checkbox" checked={allowNeg} onChange={(e) => setAllowNeg(e.target.checked)} /> Allow the balance to go negative
        </label>
      )}
    </Modal>
  );
}

/** Create user dialog (§14.6). Password is generated client-side so the admin can see it. */
export function CreateUserModal({ open, onClose, onDone }: { open: boolean; onClose: () => void; onDone: (u: AdminUser) => void }) {
  const toast = useToast();
  const [f, setF] = useState({ email: '', password: '', role: 'user', country_code: '', payout_method: 'paypal', note: '', email_credentials: true });
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (open) setF({ email: '', password: generatePassword(), role: 'user', country_code: '', payout_method: 'paypal', note: '', email_credentials: true });
  }, [open]);
  const set = (k: keyof typeof f, v: string | boolean) => setF((s) => ({ ...s, [k]: v }));
  const submit = async () => {
    setBusy(true);
    try {
      const u = await api.post<AdminUser>('/admin/users', { ...f, country_code: f.country_code.trim().toUpperCase() || undefined, note: f.note.trim() || undefined });
      toast.success(`User ${u.email} created (${u.external_identifier}).`);
      onDone(u);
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
      title="Create user"
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || !f.email.includes('@') || f.password.length < 8} onClick={submit}>
            Create user
          </button>
        </>
      }
    >
      <div className="sow-form-grid">
        <Field label="Email" required wide>
          <input type="email" value={f.email} onChange={(e) => set('email', e.target.value)} autoFocus />
        </Field>
        <Field label="Password" required hint="At least 8 characters. Copy it now — it is not shown again." wide>
          <div className="sow-input-group">
            <input type="text" value={f.password} onChange={(e) => set('password', e.target.value)} className="sow-mono" />
            <button type="button" className="sow-btn" onClick={() => set('password', generatePassword())}>
              Generate
            </button>
          </div>
        </Field>
        <Field label="Role" hint={f.role === 'admin' ? `Admins can log in to the admin panel at ${CONFIG.adminBaseUrl}.` : undefined}>
          <select value={f.role} onChange={(e) => set('role', e.target.value)}>
            <option value="user">User</option>
            <option value="admin">Admin</option>
          </select>
        </Field>
        <Field label="Country (ISO2)">
          <input type="text" maxLength={2} value={f.country_code} onChange={(e) => set('country_code', e.target.value.toUpperCase())} placeholder="US" />
        </Field>
        <Field label="Payout method">
          <select value={f.payout_method} onChange={(e) => set('payout_method', e.target.value)}>
            <option value="paypal">PayPal</option>
            <option value="giftcard">Gift card</option>
            <option value="crypto">Crypto</option>
          </select>
        </Field>
        <Field label="Internal note" wide>
          <input type="text" maxLength={255} value={f.note} onChange={(e) => set('note', e.target.value)} />
        </Field>
      </div>
      <label className="sow-check">
        <input type="checkbox" checked={f.email_credentials} onChange={(e) => set('email_credentials', e.target.checked)} /> Email the credentials to the user
      </label>
    </Modal>
  );
}

/** Mute in shoutbox for N days (0 lifts the mute). */
export function MuteModal({ userId, label, open, onClose, onDone }: { userId: number | null; label?: string; open: boolean; onClose: () => void; onDone?: (u: AdminUser) => void }) {
  const toast = useToast();
  const [days, setDays] = useState('7');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (open) setDays('7');
  }, [open]);
  const n = parseInt(days, 10);
  const valid = Number.isInteger(n) && n >= 0 && n <= 365;
  const submit = async () => {
    if (!userId || !valid) return;
    setBusy(true);
    try {
      const u = await api.post<AdminUser>(`/admin/users/${userId}/mute-shoutbox`, { days: n });
      toast.success(n === 0 ? 'Mute lifted.' : `Muted until ${u.shoutbox_muted_until}.`);
      onDone?.(u);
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
      size="sm"
      title={`Mute in shoutbox${label ? ' — ' + label : ''}`}
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={!valid || busy} onClick={submit}>
            {n === 0 ? 'Lift mute' : 'Mute'}
          </button>
        </>
      }
    >
      <Field label="Days (0–365)" hint="0 lifts an existing mute.">
        <input type="number" min={0} max={365} value={days} onChange={(e) => setDays(e.target.value)} autoFocus />
      </Field>
      <div className="sow-row">
        {[1, 7, 30, 365, 0].map((d) => (
          <button key={d} type="button" className="sow-btn sow-btn--xs" onClick={() => setDays(String(d))}>
            {d === 0 ? 'Unmute' : `${d}d`}
          </button>
        ))}
      </div>
    </Modal>
  );
}

/** Edit profile fields via PUT /admin/users/{id}. */
export function EditUserModal({ user, open, onClose, onDone }: { user: AdminUser | null; open: boolean; onClose: () => void; onDone: (u: AdminUser) => void }) {
  const toast = useToast();
  const [f, setF] = useState({ email: '', password: '', role: 'user', country_code: '', payout_method: 'paypal', payout_address: '', admin_note: '' });
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (open && user)
      setF({
        email: user.email,
        password: '',
        role: user.role || 'user',
        country_code: user.country_code || '',
        payout_method: user.payout_method || 'paypal',
        payout_address: user.payout_address || '',
        admin_note: user.admin_note || '',
      });
  }, [open, user]);
  const set = (k: keyof typeof f, v: string) => setF((s) => ({ ...s, [k]: v }));
  const submit = async () => {
    if (!user) return;
    const body: Record<string, unknown> = {};
    if (f.email !== user.email) body.email = f.email.trim();
    if (f.password) body.password = f.password;
    if (f.role !== (user.role || 'user')) body.role = f.role;
    if (f.country_code !== (user.country_code || '')) body.country_code = f.country_code.trim().toUpperCase();
    if (f.payout_method !== (user.payout_method || 'paypal')) body.payout_method = f.payout_method;
    if (f.payout_address !== (user.payout_address || '')) body.payout_address = f.payout_address.trim() || null;
    if (f.admin_note !== (user.admin_note || '')) body.admin_note = f.admin_note.trim() || null;
    if (!Object.keys(body).length) {
      onClose();
      return;
    }
    setBusy(true);
    try {
      const u = await api.put<AdminUser>(`/admin/users/${user.id}`, body);
      toast.success('User updated.');
      onDone(u);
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
      title="Edit user"
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className="sow-btn sow-btn--primary" disabled={busy || (f.password !== '' && f.password.length < 8)} onClick={submit}>
            Save
          </button>
        </>
      }
    >
      <div className="sow-form-grid">
        <Field label="Email" wide>
          <input type="email" value={f.email} onChange={(e) => set('email', e.target.value)} />
        </Field>
        <Field label="New password" hint="Leave empty to keep the current password (min. 8 chars)." wide>
          <div className="sow-input-group">
            <input type="text" value={f.password} onChange={(e) => set('password', e.target.value)} className="sow-mono" />
            <button type="button" className="sow-btn" onClick={() => set('password', generatePassword())}>
              Generate
            </button>
          </div>
        </Field>
        <Field label="Role">
          <select value={f.role} onChange={(e) => set('role', e.target.value)}>
            <option value="user">User</option>
            <option value="admin">Admin</option>
          </select>
        </Field>
        <Field label="Country (ISO2)">
          <input type="text" maxLength={2} value={f.country_code} onChange={(e) => set('country_code', e.target.value.toUpperCase())} />
        </Field>
        <Field label="Payout method">
          <select value={f.payout_method} onChange={(e) => set('payout_method', e.target.value)}>
            <option value="paypal">PayPal</option>
            <option value="giftcard">Gift card</option>
            <option value="crypto">Crypto</option>
          </select>
        </Field>
        <Field label="Payout address" wide>
          <input type="text" maxLength={255} value={f.payout_address} onChange={(e) => set('payout_address', e.target.value)} />
        </Field>
        <Field label="Internal note" wide>
          <input type="text" maxLength={255} value={f.admin_note} onChange={(e) => set('admin_note', e.target.value)} />
        </Field>
      </div>
    </Modal>
  );
}

/** Block (with required reason) / unblock flow via PUT {status, reason}. */
export function useBlockUser() {
  const { prompt, confirm } = useDialogs();
  const toast = useToast();
  return async (user: AdminUser): Promise<AdminUser | null> => {
    try {
      if (user.status === 'active') {
        const reason = await prompt({
          title: `Block ${user.email}`,
          message: 'The user is banned and all their sessions are revoked. This is logged in the audit log and as a fraud event.',
          label: 'Reason',
          required: true,
          multiline: true,
          danger: true,
          confirmLabel: 'Block user',
        });
        if (reason === null) return null;
        const u = await api.put<AdminUser>(`/admin/users/${user.id}`, { status: 'banned', reason });
        toast.success(`${u.email} blocked.`);
        return u;
      }
      const ok = await confirm({ title: `Unblock ${user.email}?`, message: user.ban_reason ? `Ban reason: ${user.ban_reason}` : undefined, confirmLabel: 'Unblock' });
      if (!ok) return null;
      const u = await api.put<AdminUser>(`/admin/users/${user.id}`, { status: 'active', reason: 'unblocked by admin' });
      toast.success(`${u.email} unblocked.`);
      return u;
    } catch (e) {
      toast.error(e);
      return null;
    }
  };
}
