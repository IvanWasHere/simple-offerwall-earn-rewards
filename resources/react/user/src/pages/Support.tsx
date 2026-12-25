import { useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { api, errorMessage } from '../api/client';
import type { Paginated, Ticket, Transaction } from '../api/types';
import { PageHead } from '../components/brand';
import { Modal } from '../components/Modal';
import { Empty, ErrorBox, Notice, Pager, SkeletonRows, StatusChip } from '../components/ui';
import { coins, formatDate, humanize, usd } from '../lib/format';
import { useAsync } from '../lib/useAsync';

const CATEGORIES = [
  { value: 'missing_reward', label: 'Missing reward (completed but not credited)' },
  { value: 'payout', label: 'Payout' },
  { value: 'account', label: 'Account' },
  { value: 'other', label: 'Other' },
];

function categoryLabel(c: string): string {
  return c === 'missing_reward' ? 'Missing reward' : humanize(c);
}

function TicketForm({ onCreated }: { onCreated: (t: Ticket) => void }) {
  const [category, setCategory] = useState('missing_reward');
  const [subject, setSubject] = useState('');
  const [message, setMessage] = useState('');
  const [txId, setTxId] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const txs = useAsync(() => api<Paginated<Transaction>>('/me/transactions', { query: { per_page: 50 } }), []);
  const tx = txs.data?.items.find((t) => String(t.id) === txId);

  const pickTx = (id: string) => {
    setTxId(id);
    const t = txs.data?.items.find((x) => String(x.id) === id);
    if (t && !subject.trim()) setSubject(`Issue with ${t.offer_name || humanize(t.type)}`);
  };

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    if (!subject.trim()) return setError('Please enter a subject.');
    if (message.trim().length < 10) return setError('Please describe the problem (at least 10 characters).');
    setBusy(true);
    try {
      const body: Record<string, unknown> = { category, subject: subject.trim(), message: message.trim() };
      if (tx) {
        body.transaction_id = tx.id;
        if (tx.network) body.network = tx.network;
        if (tx.offer_id) body.network_campaign_id = tx.offer_id;
        body.amount_claimed_usd = Math.abs(tx.reward_usd);
      }
      const t = await api<Ticket>('/me/tickets', { method: 'POST', body });
      onCreated(t);
      setSubject('');
      setMessage('');
      setTxId('');
    } catch (err) {
      setError(errorMessage(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="sow-panel sow-form" onSubmit={submit} noValidate aria-labelledby="sow-ticket-form-title">
      <h2 id="sow-ticket-form-title" className="sow-panel__title">
        Open a ticket
      </h2>
      <div className="sow-field">
        <label htmlFor="sow-t-cat">Category</label>
        <select id="sow-t-cat" value={category} onChange={(e) => setCategory(e.target.value)}>
          {CATEGORIES.map((c) => (
            <option key={c.value} value={c.value}>
              {c.label}
            </option>
          ))}
        </select>
        {category === 'missing_reward' && (
          <small className="sow-muted">
            Missing the reward for a task you completed? <Link to="/my-tasks">Request it from My Tasks</Link>.
          </small>
        )}
      </div>
      <div className="sow-field">
        <label htmlFor="sow-t-tx">Related earnings entry (optional)</label>
        <select id="sow-t-tx" value={txId} onChange={(e) => pickTx(e.target.value)} disabled={txs.loading}>
          <option value="">{txs.loading ? 'Loading…' : 'None'}</option>
          {(txs.data?.items || []).map((t) => (
            <option key={t.id} value={t.id}>
              {formatDate(t.created_at)} — {t.offer_name || humanize(t.type)} — {usd(t.reward_usd)} ({humanize(t.status)})
            </option>
          ))}
        </select>
        {tx && (
          <small className="sow-muted">
            We'll attach transaction #{tx.id}
            {tx.network ? `, ${humanize(tx.network)}` : ''}
            {tx.offer_id ? `, offer ${tx.offer_id}` : ''} and a claimed amount of {usd(Math.abs(tx.reward_usd))}.
          </small>
        )}
      </div>
      <div className="sow-field">
        <label htmlFor="sow-t-subject">Subject</label>
        <input id="sow-t-subject" type="text" maxLength={191} value={subject} onChange={(e) => setSubject(e.target.value)} />
      </div>
      <div className="sow-field">
        <label htmlFor="sow-t-msg">Message</label>
        <textarea id="sow-t-msg" rows={5} maxLength={5000} value={message} onChange={(e) => setMessage(e.target.value)} placeholder="What happened? Include the offer name, when you completed it and anything else that helps." />
        <small className="sow-muted">{message.length}/5000</small>
      </div>
      {error && <Notice tone="error">{error}</Notice>}
      <button type="submit" className="sow-btn sow-btn--primary" disabled={busy}>
        {busy ? 'Sending…' : 'Submit ticket'}
      </button>
    </form>
  );
}

function TicketDetail({ id, onClose }: { id: number; onClose: () => void }) {
  const { data, error, loading } = useAsync(() => api<Ticket>(`/me/tickets/${id}`), [id]);
  return (
    <Modal title={data ? data.subject : `Ticket #${id}`} onClose={onClose} size="md">
      {loading ? (
        <SkeletonRows count={3} />
      ) : error ? (
        <ErrorBox message={error} />
      ) : data ? (
        <div className="sow-ticket-detail">
          <p className="sow-ticket-detail__meta">
            <StatusChip status={data.status} /> <span className="sow-muted">{categoryLabel(data.category)} · opened {formatDate(data.created_at)}</span>
          </p>
          {data.message && <p className="sow-pre">{data.message}</p>}
          {!!data.tasks?.length && (
            <ul className="sow-tasks">
              {data.tasks.map((t) => (
                <li key={t.key}>
                  <span>{t.name}</span>
                  <span className="sow-tasks__reward">
                    {t.reward_usd ? `${coins(t.reward_usd)} ` : ''}
                    <StatusChip status={t.status} />
                  </span>
                </li>
              ))}
            </ul>
          )}
          {data.amount_claimed_usd != null && <p className="sow-muted sow-small">Claimed amount: {usd(data.amount_claimed_usd)}</p>}
          {data.granted_reward_usd != null && <Notice tone="success">{usd(data.granted_reward_usd)} was credited to your balance.</Notice>}
          {data.admin_response && (
            <div className="sow-response">
              <strong>Response from support</strong>
              {data.resolved_at && <span className="sow-muted sow-small"> · {formatDate(data.resolved_at)}</span>}
              <p className="sow-pre">{data.admin_response}</p>
            </div>
          )}
        </div>
      ) : null}
    </Modal>
  );
}

export function SupportPage() {
  const [page, setPage] = useState(1);
  const [created, setCreated] = useState<Ticket | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);
  const tickets = useAsync(() => api<Paginated<Ticket>>('/me/tickets', { query: { page, per_page: 10 } }), [page]);

  return (
    <div className="sow-page">
      <PageHead title="Support" subtitle="Completed a task but didn't get credited? Let us know and we'll look into it. Please allow up to 48 hours for a response." />
      {created && <Notice tone="success">Ticket #{created.id} created. We'll email you when there's an update.</Notice>}
      <div className="sow-two-col">
        <TicketForm
          onCreated={(t) => {
            setCreated(t);
            if (page !== 1) setPage(1);
            else tickets.reload();
          }}
        />
        <section className="sow-panel" aria-labelledby="sow-my-tickets">
          <h2 id="sow-my-tickets" className="sow-panel__title">
            My tickets
          </h2>
          {tickets.loading && !tickets.data ? (
            <SkeletonRows count={3} />
          ) : tickets.error ? (
            <ErrorBox message={tickets.error} onRetry={tickets.reload} />
          ) : !tickets.data || tickets.data.items.length === 0 ? (
            <Empty title="No tickets yet" icon="headset" />
          ) : (
            <>
              <ul className="sow-list">
                {tickets.data.items.map((t) => (
                  <li key={t.id} className="sow-list__item">
                    <button type="button" className="sow-ticket-row" onClick={() => setOpenId(t.id)}>
                      <span className="sow-ticket-row__main">
                        <strong>{t.subject}</strong>
                        <span className="sow-muted sow-small">
                          #{t.id} · {categoryLabel(t.category)} · {formatDate(t.created_at)}
                        </span>
                        {t.granted_reward_usd != null && <span className="sow-small sow-pos">Credited {usd(t.granted_reward_usd)}</span>}
                        {t.admin_response && <span className="sow-small sow-ticket-row__resp">{t.admin_response}</span>}
                      </span>
                      <StatusChip status={t.status} />
                    </button>
                  </li>
                ))}
              </ul>
              <Pager page={tickets.data.page} perPage={tickets.data.per_page} total={tickets.data.total} onPage={setPage} />
            </>
          )}
        </section>
      </div>
      {openId !== null && <TicketDetail id={openId} onClose={() => setOpenId(null)} />}
    </div>
  );
}
