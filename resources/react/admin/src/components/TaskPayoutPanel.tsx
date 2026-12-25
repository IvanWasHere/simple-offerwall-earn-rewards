import { useState } from 'react';
import { api } from '../api';
import type { OfferTaskPayout, TaskPayouts } from '../types';
import { dt, money, money4 } from '../format';
import { DataTable } from './Table';
import { Badge, Field, StatusBadge } from './ui';
import { useDialogs } from './Dialogs';
import { useToast } from './Toast';

type Key = string | number;

const amountOf = (t: OfferTaskPayout) => (t.reward_usd ? String(t.reward_usd) : '');
/** Requested and not credited by the network meanwhile: ready to pay, so selected from the start. */
const preselected = (d: TaskPayouts, ticketId?: number) => new Set<Key>(d.tasks.filter((t) => t.status === 'requested' && !t.network_credit && (!ticketId || t.ticket_id === ticketId)).map((t) => t.key));

/** Every task of one offer for one user: select any number of them, set the amounts, pay them together. */
export function TaskPayoutPanel({ userId, data, ticketId, onPaid }: { userId: number; data: TaskPayouts; ticketId?: number; onPaid: (d: TaskPayouts) => void }) {
  const toast = useToast();
  const { confirm } = useDialogs();
  const [selected, setSelected] = useState(() => preselected(data, ticketId));
  const [amounts, setAmounts] = useState<Record<string, string>>(() => Object.fromEntries(data.tasks.map((t) => [t.key, amountOf(t)])));
  const [finish, setFinish] = useState(true);
  const [response, setResponse] = useState('');
  const [busy, setBusy] = useState(false);

  const chosen = data.tasks.filter((t) => t.status !== 'paid' && selected.has(t.key)).map((t) => ({ task: t, amount: Number(amounts[t.key]) }));
  const valid = chosen.length > 0 && chosen.every((c) => Number.isFinite(c.amount) && c.amount > 0);
  const total = chosen.reduce((sum, c) => sum + (Number.isFinite(c.amount) ? c.amount : 0), 0);
  const left = ticketId ? data.tasks.filter((t) => t.status === 'requested' && t.ticket_id === ticketId && !selected.has(t.key)).length : 0;
  const plural = (n: number) => `${n} ${n === 1 ? 'task' : 'tasks'}`;

  const pay = async () => {
    const twice = chosen.filter((c) => c.task.network_credit);
    const ok = await confirm({
      title: `Pay ${plural(chosen.length)}?`,
      message: (
        <>
          <p>
            {money4(total)} will be credited to the user's balance and the user is emailed.
            {left > 0 && finish && ` ${left === 1 ? 'The other requested task' : `The ${left} other requested tasks`} will be rejected.`}
          </p>
          {twice.length > 0 && (
            <p className="sow-text-bad">
              The network already sent a reward for {twice.map((c) => `"${c.task.name}"`).join(', ')}. Paying again rewards the user twice.
            </p>
          )}
        </>
      ),
      danger: twice.length > 0,
      confirmLabel: `Pay ${money4(total)}`,
    });
    if (!ok) return;
    setBusy(true);
    try {
      const res = await api.post<TaskPayouts & { paid: number; total_usd: number }>(`/admin/users/${userId}/task-payouts`, {
        network: data.network,
        campaign_id: data.network_offer_id,
        tasks: chosen.map((c) => ({ key: c.task.key, amount_usd: c.amount })),
        ticket_id: ticketId,
        finish: !!ticketId && finish,
        response: response.trim(),
      });
      toast.success(`Paid ${plural(res.paid)}: ${money4(res.total_usd)}.`);
      setSelected(new Set());
      setResponse('');
      onPaid(res);
    } catch (e) {
      toast.error(e);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="sow-taskpay">
      <DataTable<OfferTaskPayout>
        fit
        selectable
        isSelectable={(t) => t.status !== 'paid'}
        selected={selected}
        onSelectChange={setSelected}
        rows={data.tasks}
        rowKey={(t) => t.key}
        empty="This offer is no longer in the catalog."
        columns={[
          { key: 'name', header: 'Task', className: 'sow-wrap', render: (t) => <span className="sow-strong">{t.name}</span> },
          {
            key: 'status',
            header: 'Status',
            render: (t) => (
              <>
                {t.status === 'available' ? !t.network_credit && <span className="sow-muted">not requested</span> : <StatusBadge status={t.status} />}{' '}
                {t.network_credit && (
                  <Badge tone={t.network_credit === 'credited' ? 'blue' : 'amber'} title={`Transaction #${t.transaction_id}`}>
                    {t.network_credit === 'credited' ? 'credited by network' : 'network reward on hold'}
                  </Badge>
                )}
                {t.status === 'paid' && <span className="sow-small sow-muted"> {dt(t.resolved_at)}</span>}
              </>
            ),
          },
          { key: 'reward', header: 'Task reward', align: 'right', render: (t) => (t.reward_usd !== null ? money4(t.reward_usd) : t.network_reward || '—') },
          {
            key: 'amount',
            header: 'Pay (USD)',
            align: 'right',
            render: (t) =>
              t.status === 'paid' ? (
                <strong title={`Transaction #${t.transaction_id}`}>{money4(t.paid_usd)}</strong>
              ) : (
                <input
                  type="number"
                  className="sow-input-sm"
                  min="0"
                  step="any"
                  aria-label={`Amount for ${t.name}`}
                  value={amounts[t.key] ?? ''}
                  onChange={(e) => {
                    const value = e.target.value;
                    setAmounts((a) => ({ ...a, [t.key]: value }));
                    setSelected((s) => new Set(s).add(t.key));
                  }}
                />
              ),
          },
        ]}
      />
      {data.tasks.some((t) => t.status !== 'paid') && (
        <>
          <Field label="Message to the user (optional)" hint="Emailed together with the list of paid tasks.">
            <textarea rows={2} value={response} onChange={(e) => setResponse(e.target.value)} />
          </Field>
          <div className="sow-row sow-row--wrap">
            <button type="button" className="sow-btn sow-btn--primary" disabled={!valid || busy} onClick={pay}>
              {chosen.length ? `Pay ${plural(chosen.length)} · ${money(total)}` : 'Select tasks to pay'}
            </button>
            {chosen.length > 0 && !valid && <span className="sow-text-bad">Enter an amount for every selected task.</span>}
            {left > 0 && (
              <label className="sow-check">
                <input type="checkbox" checked={finish} onChange={(e) => setFinish(e.target.checked)} />
                Reject the {left === 1 ? 'other requested task' : `${left} other requested tasks`} and resolve the ticket
              </label>
            )}
          </div>
        </>
      )}
    </div>
  );
}
