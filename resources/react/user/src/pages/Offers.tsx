import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { api } from '../api/client';
import type { Offer, OffersResponse } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Carousel, Icon, SectionHead } from '../components/brand';
import { OfferModal, OfferTile } from '../components/cards';
import { Empty, ErrorBox, SkeletonCards } from '../components/ui';
import { humanize, platformLabel } from '../lib/format';
import { useAsync } from '../lib/useAsync';
import { Teaser } from './LoginGate';

const SORTS = [
  { value: 'epc', label: 'Recommended' },
  { value: 'reward_usd', label: 'Highest reward' },
  { value: 'conversion_time', label: 'Fastest' },
];

function Member() {
  const [params, setParams] = useSearchParams();
  const network = params.get('network') || '';
  const [sort, setSort] = useState('epc');
  const [device, setDevice] = useState('');
  const [offer, setOffer] = useState<{ o: Offer; sort: string } | null>(null);
  const featured = useAsync(() => api<OffersResponse>('/offers', { query: { sort: 'epc', num: 12 } }), []);
  const all = useAsync(() => api<OffersResponse>('/offers', { query: { sort, num: 100, network } }), [sort, network]);

  const platforms = useMemo(() => {
    const set = new Set<string>();
    (all.data?.offers || []).forEach((o) => (o.platforms || []).forEach((p) => p && set.add(String(p).toLowerCase())));
    return Array.from(set).sort();
  }, [all.data]);
  const list = (all.data?.offers || []).filter((o) => !device || (o.platforms || []).map((p) => String(p).toLowerCase()).includes(device));

  return (
    <div className="sow-page">
      {featured.loading && !featured.data ? (
        <SkeletonCards count={6} />
      ) : featured.data && featured.data.offers.length > 0 ? (
        <Carousel id="sow-off-featured" title="Featured offers" subtitle="The best-performing offers available in your country right now.">
          {featured.data.offers.map((o) => (
            <OfferTile key={String(o.id)} o={o} onOpen={(x) => setOffer({ o: x, sort: 'epc' })} />
          ))}
        </Carousel>
      ) : null}

      <section className="sow-band">
        <SectionHead title="All offers" subtitle="Our complete catalog of offers, in one place.">
          <div className="sow-toolbar">
            {network && (
              <button
                type="button"
                className="sow-pill sow-pill--btn"
                onClick={() => {
                  params.delete('network');
                  setParams(params);
                }}
                aria-label={`Remove filter: ${humanize(network)}`}
              >
                {humanize(network)} <Icon name="close" size={12} />
              </button>
            )}
            <label className="sow-select">
              <Icon name="sort" size={14} />
              <span className="sow-sr-only">Sort offers</span>
              <select value={sort} onChange={(e) => setSort(e.target.value)}>
                {SORTS.map((s) => (
                  <option key={s.value} value={s.value}>
                    {s.label}
                  </option>
                ))}
              </select>
            </label>
            {platforms.length > 1 && (
              <label className="sow-select">
                <Icon name="device" size={14} />
                <span className="sow-sr-only">Device</span>
                <select value={device} onChange={(e) => setDevice(e.target.value)}>
                  <option value="">All devices</option>
                  {platforms.map((p) => (
                    <option key={p} value={p}>
                      {platformLabel(p)}
                    </option>
                  ))}
                </select>
              </label>
            )}
          </div>
        </SectionHead>
        {all.loading && !all.data ? (
          <SkeletonCards count={12} />
        ) : all.error ? (
          <ErrorBox message={all.error} onRetry={all.reload} />
        ) : list.length === 0 ? (
          <Empty title="No offers match right now">Try another device filter, or check back later — offers refresh throughout the day.</Empty>
        ) : (
          <div className={`sow-ogrid${all.loading ? ' is-loading' : ''}`}>
            {list.map((o) => (
              <OfferTile key={String(o.id)} o={o} onOpen={(x) => setOffer({ o: x, sort })} />
            ))}
          </div>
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
      <section className="sow-band">
        <SectionHead title="Offers" subtitle="Install apps, play games and sign up for services — every completed offer pays coins." />
        <Teaser kind="offers" count={12} />
      </section>
    </div>
  );
}
