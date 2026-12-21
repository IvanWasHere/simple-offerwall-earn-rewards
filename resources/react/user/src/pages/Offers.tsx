import { useMemo, useState, type ReactNode } from 'react';
import { NavLink, useSearchParams } from 'react-router-dom';
import { api } from '../api/client';
import type { Offer, OffersResponse } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Carousel, Chevron, Icon, PageHead, SectionHead, Seg, Solid } from '../components/brand';
import { FeaturedOffer, OfferCard, OfferModal } from '../components/cards';
import { Empty, ErrorBox, SkeletonCards } from '../components/ui';
import { humanize, num, stripTags } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Teaser } from './LoginGate';

const SORTS = [
  { value: 'epc', label: 'Popularity' },
  { value: 'reward_usd', label: 'Highest reward' },
  { value: 'conversion_time', label: 'Fastest' },
];
const LIMIT = 100; // API maximum
const STEP = 28;

type Device = '' | 'android' | 'ios' | 'desktop';
const DEVICES: { value: Device; label: ReactNode; title: string }[] = [
  { value: '', label: 'All', title: 'All devices' },
  { value: 'android', label: <Solid name="android" />, title: 'Android' },
  { value: 'ios', label: <Solid name="apple" />, title: 'iOS' },
  { value: 'desktop', label: <Solid name="desktop" />, title: 'Desktop' },
];

/** An offer without platforms runs everywhere; anything that is not Android or iOS counts as desktop. */
function runsOn(o: Offer, device: Device): boolean {
  if (!device || !o.platforms?.length) return true;
  return o.platforms.some((p) => {
    const l = String(p).toLowerCase();
    const kind = l === 'android' ? 'android' : ['ios', 'iphone', 'ipad'].includes(l) ? 'ios' : 'desktop';
    return kind === device || (l === 'mobile' && device !== 'desktop');
  });
}

export function TasksSwitch() {
  const cls = ({ isActive }: { isActive: boolean }) => (isActive ? 'is-active' : '');
  return (
    <nav className="sow-seg" aria-label="Tasks">
      <NavLink to="/offers" className={cls}>
        Tasks
      </NavLink>
      <NavLink to="/my-tasks" className={cls}>
        My Tasks
      </NavLink>
    </nav>
  );
}

const options = (list: (string | null)[]) => Array.from(new Set(list.filter((x): x is string => !!x))).sort();

function Member() {
  const [params, setParams] = useSearchParams();
  const network = params.get('network') || '';
  const [category, setCategory] = useState('');
  const [sort, setSort] = useState('epc');
  const [device, setDevice] = useState<Device>('');
  const [search, setSearch] = useState('');
  const [limit, setLimit] = useState(STEP);
  const [offer, setOffer] = useState<{ o: Offer; sort: string } | null>(null);

  // the unfiltered list feeds the featured row and the filter options; only a real filter costs a second request
  const base = useAsync(() => api<OffersResponse>('/offers', { query: { sort: 'epc', num: LIMIT } }), []);
  const isFiltered = sort !== 'epc' || !!network || !!category;
  const filtered = useAsync(() => api<OffersResponse>('/offers', { query: { sort, num: LIMIT, network, category } }), [sort, network, category], isFiltered);
  const all = isFiltered ? filtered : base;

  const baseList = base.data?.offers || [];
  const categories = useMemo(() => options((base.data?.offers || []).map((o) => o.category)), [base.data]);
  const networks = useMemo(() => options([...(base.data?.offers || []).map((o) => o.network), network]), [base.data, network]);
  const q = search.trim().toLowerCase();
  const list = (all.data?.offers || []).filter((o) => runsOn(o, device) && (!q || stripTags(o.name).toLowerCase().includes(q)));
  const capped = (all.data?.offers.length || 0) >= LIMIT && list.length === all.data?.offers.length;

  const setNetwork = (v: string) => {
    const next = new URLSearchParams(params);
    if (v) next.set('network', v);
    else next.delete('network');
    setParams(next, { replace: true });
    setLimit(STEP);
  };

  return (
    <div className="sow-page">
      <PageHead title="Tasks" subtitle="Explore tasks to complete from all providers">
        <TasksSwitch />
      </PageHead>

      {baseList.length > 0 && (
        <Carousel id="sow-off-featured" title="Featured Tasks" subtitle="The best-performing tasks available in your country">
          {baseList.slice(0, 8).map((o) => (
            <FeaturedOffer key={String(o.id)} o={o} onOpen={(x) => setOffer({ o: x, sort: 'epc' })} />
          ))}
        </Carousel>
      )}

      <section className="sow-band">
        <SectionHead title="All Tasks">
          {all.data && (
            <span className="sow-muted" aria-live="polite">
              {num(list.length)}
              {capped ? '+' : ''} {list.length === 1 ? 'task' : 'tasks'}
            </span>
          )}
        </SectionHead>
        <div className="sow-filters">
          <label className="sow-search">
            <Icon name="search" size={17} />
            <span className="sow-sr-only">Search tasks</span>
            <input type="search" placeholder="Search for a task…" value={search} onChange={(e) => setSearch(e.target.value)} />
          </label>
          <Seg label="Device" value={device} options={DEVICES} onChange={setDevice} />
          {categories.length > 1 && (
            <label className="sow-select">
              <Icon name="filter" size={16} />
              <span className="sow-sr-only">Category</span>
              <select
                value={category}
                onChange={(e) => {
                  setCategory(e.target.value);
                  setLimit(STEP);
                }}
              >
                <option value="">Categories</option>
                {categories.map((c) => (
                  <option key={c} value={c}>
                    {humanize(c)}
                  </option>
                ))}
              </select>
            </label>
          )}
          {(networks.length > 1 || network) && (
            <label className="sow-select">
              <Solid name="grid" size={16} />
              <span className="sow-sr-only">Provider</span>
              <select value={network} onChange={(e) => setNetwork(e.target.value)}>
                <option value="">Providers</option>
                {networks.map((n) => (
                  <option key={n} value={n}>
                    {humanize(n)}
                  </option>
                ))}
              </select>
            </label>
          )}
          <label className="sow-select">
            <Solid name="flame" size={16} />
            <span className="sow-sr-only">Sort tasks</span>
            <select value={sort} onChange={(e) => setSort(e.target.value)}>
              {SORTS.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </select>
          </label>
        </div>
        {all.error ? (
          <ErrorBox message={all.error} onRetry={all.reload} />
        ) : !all.data ? (
          <SkeletonCards count={12} />
        ) : list.length === 0 ? (
          <div className="sow-panel">
            <Empty title="No tasks match right now" icon="tasks">
              Try another filter, or check back later: tasks refresh throughout the day.
            </Empty>
          </div>
        ) : (
          <div className={`sow-ogrid${all.loading ? ' is-loading' : ''}`}>
            {list.slice(0, limit).map((o) => (
              <OfferCard key={String(o.id)} o={o} onOpen={(x) => setOffer({ o: x, sort })} />
            ))}
          </div>
        )}
        {list.length > limit && (
          <button type="button" className="sow-btn sow-btn--more" onClick={() => setLimit((l) => l + STEP)}>
            <Chevron size={14} /> Show More
          </button>
        )}
      </section>
      {offer && <OfferModal o={offer.o} sort={offer.sort} onClose={() => setOffer(null)} />}
    </div>
  );
}

export function OffersPage() {
  const { me, booting } = useAuth();
  if (booting) return <SkeletonCards count={8} />;
  if (me) return <Member />;
  return (
    <div className="sow-page">
      <PageHead title="Tasks" subtitle="Install apps, play games and sign up for services. Every completed task pays." />
      <Teaser kind="offers" count={12} />
    </div>
  );
}
