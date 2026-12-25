import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { Ticket, TicketDetail } from '../types';
import { dt, money, money4, relAge, parseMysql } from '../format';
import { Alert, Badge, Card, ErrorBox, Field, KV, PageHeader, Spinner, StatusBadge } from '../components/ui';
import { JsonView } from '../components/JsonView';
import { Modal } from '../components/Modal';
import { TaskPayoutPanel } from '../components/TaskPayoutPanel';
import { useToast } from '../components/Toast';
import { useDialogs } from '../components/Dialogs';
import { CATEGORY_TONES } from './Tickets';

type Action = 'grant' | 'reject' | 'close' | null;

function ResolveModal({ action, ticket, onClose, onDone }: { action: Action; ticket: Ticket | null; onClose: () => void; onDone: (t: Ticket) => void }) {
  const toast = useToast();
  const [amount, setAmount] = useState('');
  const [response, setResponse] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (action) {
      setAmount(ticket?.amount_claimed_usd != null ? String(ticket.amount_claimed_usd) : '');
      setResponse('');
    }
  }, [action, ticket]);
  if (!ticket) return null;
  const amt = parseFloat(amount);
  const valid = action === 'close' || (response.trim() !== '' && (action !== 'grant' || (Number.isFinite(amt) && amt > 0)));
  const submit = async () => {
    setBusy(true);
    try {
      const path = action === 'grant' ? 'grant-reward' : action === 'reject' ? 'reject' : 'close';
      const body = action === 'grant' ? { amount_usd: amt, response: response.trim() } : { response: response.trim() };
      const t = await api.post<Ticket>(`/admin/tickets/${ticket.id}/${path}`, body);
      toast.success(action === 'grant' ? `Granted ${money(amt)} and notified the user.` : action === 'reject' ? 'Ticket rejected.' : 'Ticket closed.');
      onDone(t);
      onClose();
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };
  const title = action === 'grant' ? 'Grant reward' : action === 'reject' ? 'Reject ticket' : 'Close ticket';
  return (
    <Modal
      open={!!action}
      onClose={onClose}
      title={`${title} #${ticket.id}`}
      footer={
        <>
          <button className="sow-btn" onClick={onClose}>
            Cancel
          </button>
          <button className={`sow-btn ${action === 'reject' ? 'sow-btn--danger' : 'sow-btn--primary'}`} disabled={!valid || busy} onClick={submit}>
            {title}
          </button>
        </>
      }
    >
      {action === 'grant' && (
        <Field label="Amount (USD)" required hint="Pre-filled with the claimed amount. Creates an adjustment transaction and credits the balance.">
          <input type="number" step="0.01" min="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} autoFocus />
        </Field>
      )}
      <Field label={action === 'close' ? 'Response (optional)' : 'Response to the user'} required={action !== 'close'} hint={action === 'close' ? 'For duplicates / spam. No money moves.' : 'Emailed to the user and shown in their ticket list.'}>
        <textarea rows={5} value={response} onChange={(e) => setResponse(e.target.value)} autoFocus={action !== 'grant'} />
      </Field>
    </Modal>
  );
}

export function TicketDetailPage() {
  const { id } = useParams();
  const toast = useToast();
  const { confirm } = useDialogs();
  const res = useAsync(() => api.get<TicketDetail>(`/admin/tickets/${id}`), [id]);
  const [action, setAction] = useState<Action>(null);
  const d = res.data;
  const t = d?.ticket;
  const s = d?.user_snapshot;
  const tx = d?.transaction;
  const isOpen = !!t && ['open', 'in_review'].includes(t.status);

  const startReview = async () => {
    if (!t || !(await confirm({ title: 'Start review?', message: 'Marks the ticket as in review so other admins know you are handling it.', confirmLabel: 'Start review' }))) return;
    try {
      await api.post(`/admin/tickets/${t.id}/review`);
      toast.success('Ticket is now in review.');
      res.reload();
    } catch (e) {
      toast.error(e);
    }
  };

  const created = parseMysql(t?.created_at);
  const ageH = created ? Math.max(0, Math.floor((Date.now() - created.getTime()) / 3600000)) : 0;

  return (
    <div className="sow-page">
      <PageHeader
        back={<Link to="/tickets">← Tickets</Link>}
        title={t ? `#${t.id} · ${t.subject}` : 'Ticket'}
        subtitle={
          t && (
            <span className="sow-row sow-row--wrap">
              <StatusBadge status={t.status} />
              <Badge tone={CATEGORY_TONES[t.category] || 'grey'}>{t.category.replace(/_/g, ' ')}</Badge>
              <span className={ageH > 48 && isOpen ? 'sow-text-bad sow-strong' : ''}>age {relAge(ageH)}</span>
            </span>
          )
        }
        actions={
          t && (
            <>
              {t.status === 'open' && (
                <button className="sow-btn" onClick={startReview}>
                  Start review
                </button>
              )}
              {!d?.requested_tasks.length && (
                <button className="sow-btn sow-btn--primary" disabled={!isOpen} onClick={() => setAction('grant')}>
                  Grant reward
                </button>
              )}
              <button className="sow-btn sow-btn--danger" disabled={!isOpen} onClick={() => setAction('reject')}>
                Reject
              </button>
              <button className="sow-btn" disabled={!isOpen} onClick={() => setAction('close')}>
                Close
              </button>
            </>
          )
        }
      />
      <ErrorBox error={res.error} onRetry={res.reload} />
      {res.loading && !d && <Spinner />}
      {s?.repeat_claimer_warning && (
        <Alert tone="warning">
          <strong>Repeat claimer:</strong> this user had {s.prior_grants_30d} rewards granted via tickets in the last 30 days ({money(s.prior_granted_usd)} total granted). Verify carefully.
        </Alert>
      )}
      {t && isOpen && d?.task_payouts && t.user_id && (
        <Card title={`Task payouts · ${d.task_payouts.offer_name}`}>
          <TaskPayoutPanel key={t.id} userId={t.user_id} ticketId={t.id} data={d.task_payouts} onPaid={() => res.reload()} />
        </Card>
      )}
      {t && (
        <div className="sow-grid sow-grid--2">
          <Card title="Ticket">
            <KV
              items={[
                ['Subject', t.subject],
                ['Category', t.category],
                ['Claimed amount', money(t.amount_claimed_usd)],
                ['Network / campaign', t.network ? `${t.network}${t.network_campaign_id ? ' #' + t.network_campaign_id : ''}` : null],
                ['Created', dt(t.created_at)],
                ['Status', <StatusBadge status={t.status} />],
                ['Resolved', dt(t.resolved_at)],
                ['Granted', t.granted_reward_usd != null ? money(t.granted_reward_usd) + (t.granted_tx_id ? ` (tx #${t.granted_tx_id})` : '') : null],
              ]}
            />
            {!!d?.requested_tasks.length && (
              <>
                <h4>Requested tasks</h4>
                <KV items={d.requested_tasks.map((r) => [r.name, <><StatusBadge status={r.status} /> {money4(r.reward_usd)}</>])} />
              </>
            )}
            {t.message && (
              <>
                <h4>Message</h4>
                <p className="sow-message">{t.message}</p>
              </>
            )}
            {t.admin_response && (
              <>
                <h4>Admin response</h4>
                <p className="sow-message sow-message--admin">{t.admin_response}</p>
              </>
            )}
          </Card>
          <Card title="User fraud snapshot" actions={s && <Link className="sow-btn sow-btn--xs" to={`/users/${s.user_id}`}>Open user</Link>}>
            {s ? (
              <KV
                items={[
                  ['User', <Link to={`/users/${s.user_id}`}>{s.email}</Link>],
                  ['Status', <StatusBadge status={s.status} />],
                  ['Account created', dt(s.created_at)],
                  ['Balance', money4(s.balance)],
                  ['Lifetime earned', money4(s.lifetime_earned)],
                  ['Devices', s.devices],
                  ['Distinct IPs', s.distinct_ips],
                  ['VPN devices', s.vpn_devices > 0 ? <Badge tone="red">{s.vpn_devices}</Badge> : '0'],
                  ['Prior tickets', s.prior_tickets],
                  ['Grants (30 days)', s.prior_grants_30d >= 2 ? <Badge tone="amber">{s.prior_grants_30d}</Badge> : s.prior_grants_30d],
                  ['Total granted via tickets', money(s.prior_granted_usd)],
                  ['Fraud events (30 days, non-info)', s.fraud_events_30d > 0 ? <Badge tone="amber">{s.fraud_events_30d}</Badge> : '0'],
                ]}
              />
            ) : (
              <span className="sow-muted">User not found.</span>
            )}
          </Card>
          <Card title="Claimed transaction">
            {tx ? (
              <>
                <KV
                  items={[
                    ['Transaction', `#${tx.id} · ${tx.network_transaction_id}`],
                    ['Network', tx.network],
                    ['Offer', tx.offer_name || (tx.offer_id ? `#${tx.offer_id}` : null)],
                    ['Payout', money4(tx.payout_usd)],
                    ['Reward', money4(tx.reward_usd)],
                    ['Status', <StatusBadge status={tx.status} />],
                    ['Callback type', tx.callback_type],
                    ['Created', dt(tx.created_at)],
                  ]}
                />
                <h4>raw_payload (excerpt)</h4>
                <JsonView value={tx.raw_payload} maxHeight={260} />
              </>
            ) : (
              <span className="sow-muted">The user did not link a transaction.</span>
            )}
          </Card>
          <Card title={`Click evidence (${d?.click_evidence.length ?? 0})`}>
            {d && d.click_evidence.length ? (
              <table className="sow-table sow-table--compact">
                <thead>
                  <tr>
                    <th>Kind</th>
                    <th>Event</th>
                    <th>When</th>
                    <th>Device</th>
                    <th>IP</th>
                  </tr>
                </thead>
                <tbody>
                  {d.click_evidence.map((e, i) => (
                    <tr key={i}>
                      <td>{e.kind}</td>
                      <td>{e.event}</td>
                      <td>{dt(e.created_at)}</td>
                      <td>{e.device_id ? `#${e.device_id}` : '—'}</td>
                      <td>{e.ip || '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : (
              <span className="sow-muted">{t.network_campaign_id ? 'No clicks recorded for this campaign — the user may never have opened it.' : 'No campaign linked to this ticket.'}</span>
            )}
          </Card>
        </div>
      )}
      <ResolveModal action={action} ticket={t || null} onClose={() => setAction(null)} onDone={() => res.reload()} />
    </div>
  );
}
