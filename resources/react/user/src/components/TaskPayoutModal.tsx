import { useState, type FormEvent } from 'react';
import { api, errorMessage } from '../api/client';
import type { OfferTask, OfferTasks, Ticket } from '../api/types';
import { num, stripTags } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { CoinAmount } from './brand';
import { Modal } from './Modal';
import { ErrorBox, Notice, SkeletonRows, StatusChip } from './ui';

const STATUS: Partial<Record<OfferTask['status'], string>> = { requested: 'requested', paid: 'paid', credited: 'rewarded', credit_pending: 'pending', rejected: 'rejected' };

/** Pick the completed tasks of a started offer and ask support to pay them. */
export function TaskPayoutModal({ offerId, name, onClose, onCreated }: { offerId: number | string; name: string; onClose: () => void; onCreated: (t: Ticket) => void }) {
  const { data, error, reload } = useAsync(() => api<OfferTasks>(`/me/tasks/${encodeURIComponent(String(offerId))}`), [offerId]);
  const [picked, setPicked] = useState<string[]>([]);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState<string | null>(null);
  const open = (data?.tasks || []).filter((t) => t.requestable);
  const selected = open.filter((t) => picked.includes(t.key));
  const total = selected.reduce((sum, t) => sum + (t.coins || 0), 0);
  const toggle = (key: string) => setPicked((p) => (p.includes(key) ? p.filter((k) => k !== key) : [...p, key]));

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setFailed(null);
    try {
      onCreated(await api<Ticket>('/me/tickets', { method: 'POST', body: { offer_id: offerId, tasks: selected.map((t) => t.key), message: message.trim() } }));
    } catch (err) {
      setFailed(errorMessage(err));
      setBusy(false);
    }
  };

  return (
    <Modal title="Request task payout" onClose={onClose} size="md">
      {error ? (
        <ErrorBox message={error} onRetry={reload} />
      ) : !data ? (
        <SkeletonRows count={3} />
      ) : (
        <form className="sow-form" onSubmit={submit}>
          <p className="sow-muted">
            Select the tasks you completed in <strong>{stripTags(name)}</strong> but were not rewarded for. We check them and credit your balance.
          </p>
          {open.length > 1 && (
            <label className="sow-check">
              <input type="checkbox" checked={selected.length === open.length} onChange={(e) => setPicked(e.target.checked ? open.map((t) => t.key) : [])} />
              Select all
            </label>
          )}
          <ul className="sow-taskpick">
            {data.tasks.map((t) => (
              <li key={t.key}>
                <label className={t.requestable ? '' : 'is-disabled'}>
                  <input type="checkbox" disabled={!t.requestable} checked={t.requestable && picked.includes(t.key)} onChange={() => toggle(t.key)} />
                  <span className="sow-taskpick__name">{t.name}</span>
                  {STATUS[t.status] && <StatusChip status={STATUS[t.status]!} />}
                  <span className="sow-taskpick__reward">{t.coins === 0 ? <span className="sow-muted">No reward</span> : t.coins !== null ? <CoinAmount value={t.coins} /> : t.network_reward}</span>
                </label>
              </li>
            ))}
          </ul>
          {open.length === 0 ? (
            <Notice tone="info">There is nothing to request: every task was already requested or rewarded.</Notice>
          ) : (
            <>
              <div className="sow-field">
                <label htmlFor="sow-tp-msg">Details (optional)</label>
                <textarea id="sow-tp-msg" rows={3} maxLength={5000} value={message} onChange={(e) => setMessage(e.target.value)} placeholder="When did you complete the tasks? Your in-game name or player ID helps us check faster." />
              </div>
              {failed && <Notice tone="error">{failed}</Notice>}
              <button type="submit" className="sow-btn sow-btn--primary sow-btn--block" disabled={busy || selected.length === 0}>
                {busy ? 'Sending…' : selected.length === 0 ? 'Select a task' : `Request ${selected.length} ${selected.length === 1 ? 'task' : 'tasks'}${total > 0 ? ` (${num(total)} coins)` : ''}`}
              </button>
            </>
          )}
        </form>
      )}
    </Modal>
  );
}
