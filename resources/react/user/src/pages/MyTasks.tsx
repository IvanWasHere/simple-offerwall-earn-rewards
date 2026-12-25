import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api/client';
import type { StartedTask, StartedTasks, Ticket } from '../api/types';
import { CoinAmount, Icon, IconBox, PageHead, type SolidName } from '../components/brand';
import { OfferModal, TaskRow } from '../components/cards';
import { TaskPayoutModal } from '../components/TaskPayoutModal';
import { Empty, ErrorBox, Notice, SkeletonRows } from '../components/ui';
import { stripTags } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { useOpenRedirect } from '../lib/useOpen';
import { TasksSwitch } from './Offers';

/** Started tasks with totals and search; also the "Tasks" tab of the profile. */
export function StartedTasksPanel() {
  const { data, error, reload } = useAsync(() => api<StartedTasks>('/me/tasks'), []);
  const { open, openingId, error: openError } = useOpenRedirect();
  const [search, setSearch] = useState('');
  const [request, setRequest] = useState<StartedTask | null>(null);
  const [share, setShare] = useState<StartedTask | null>(null);
  const [created, setCreated] = useState<Ticket | null>(null);
  if (error) return <ErrorBox message={error} onRetry={reload} />;
  if (!data) return <SkeletonRows count={5} />;
  const q = search.trim().toLowerCase();
  const list = data.items.filter((t) => !q || stripTags(t.name).toLowerCase().includes(q));
  const stats: { icon: SolidName; label: string; value: number; plain?: boolean }[] = [
    { icon: 'play', label: 'Started tasks', value: data.items.length, plain: true },
    { icon: 'hourglass', label: 'Pending rewards', value: data.pending_coins },
    { icon: 'gift', label: 'Earned from these tasks', value: data.earned_coins },
  ];
  return (
    <>
      <div className="sow-statrow">
        {stats.map((s) => (
          <div key={s.label} className="sow-panel sow-stat">
            <IconBox name={s.icon} />
            <span>
              <span className="sow-muted sow-small">{s.label}</span>
              {s.plain ? <strong>{s.value}</strong> : <CoinAmount value={s.value} strong />}
            </span>
          </div>
        ))}
      </div>
      {created && (
        <Notice tone="success">
          Payout requested in ticket #{created.id}. We'll email you when it's checked. <Link to="/support">View my tickets</Link>
        </Notice>
      )}
      <section className="sow-panel" aria-labelledby="sow-started">
        <h2 className="sow-panel__title" id="sow-started">
          Started tasks
        </h2>
        <label className="sow-search sow-search--field">
          <Icon name="search" size={17} />
          <span className="sow-sr-only">Search started tasks</span>
          <input type="search" placeholder="Search for a task…" value={search} onChange={(e) => setSearch(e.target.value)} />
        </label>
        {openError && <ErrorBox message={openError} />}
        {list.length === 0 ? (
          <Empty
            title="No tasks found"
            icon="mytasks"
            action={
              !q && (
                <Link to="/offers" className="sow-btn sow-btn--primary">
                  Explore Tasks
                </Link>
              )
            }
          >
            {q ? 'Try another search.' : 'Start a task and it shows up here.'}
          </Empty>
        ) : (
          <ul className="sow-tasklist">
            {list.map((t) => (
              <TaskRow key={String(t.id)} t={t} busy={openingId === t.id} onOpen={(x) => open(x.id, `/offers/${encodeURIComponent(String(x.id))}/open`)} onShare={setShare} onRequest={setRequest} />
            ))}
          </ul>
        )}
      </section>
      {share && <OfferModal o={share} sort="epc" share onClose={() => setShare(null)} />}
      {request && (
        <TaskPayoutModal
          offerId={request.id}
          name={request.name}
          onClose={() => setRequest(null)}
          onCreated={(t) => {
            setCreated(t);
            setRequest(null);
          }}
        />
      )}
    </>
  );
}

export function MyTasksPage() {
  return (
    <div className="sow-page">
      <PageHead title="My Tasks" subtitle="Your current started tasks">
        <TasksSwitch />
      </PageHead>
      <StartedTasksPanel />
    </div>
  );
}
