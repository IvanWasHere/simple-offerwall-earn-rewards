import { useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api/client';
import type { Offer, OffersResponse, Profile, Provider, Wall } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { HeroArt } from '../components/art';
import { Chevron, Coin, CoinAmount, Icon, IconBox, SectionHead, Seg, Solid } from '../components/brand';
import { OfferCard, OfferModal, SurveyTile, WallTile, useWallAction } from '../components/cards';
import { Empty, ErrorBox, SkeletonCards } from '../components/ui';
import { num, toCoins } from '../lib/format';
import { useSurveyList } from '../lib/surveyList';
import { useAsync } from '../lib/useAsync';
import { Hero, Teaser } from './LoginGate';

/** Logos for survey / offer cards, keyed by provider code. */
export function providerLogos(list: { code: string; name: string; logo_url: string }[] | undefined): Record<string, { url: string; name: string }> {
  const out: Record<string, { url: string; name: string }> = {};
  (list || []).forEach((w) => {
    if (w.logo_url) out[w.code] = { url: w.logo_url, name: w.name };
  });
  return out;
}

export function QualificationBanner() {
  return (
    <div className="sow-panel sow-callout">
      <IconBox name="survey" size={48} />
      <div className="sow-callout__text">
        <h3>
          Qualification{' '}
          <span className="sow-pill">
            <Icon name="clock" size={13} /> 1 minute
          </span>
        </h3>
        <p className="sow-muted">Tell the survey providers a few things about you and they match surveys to you.</p>
      </div>
      <Link to="/profile-questions" className="sow-btn sow-btn--primary">
        Get Started <Icon name="arrow" size={16} />
      </Link>
    </div>
  );
}

const WALLS_SHOWN = 12;

/** Offerwalls with a category filter; hidden when no wall is enabled. */
export function WallsSection({ title, subtitle, only }: { title: string; subtitle: string; only?: string }) {
  const walls = useAsync(() => api<Wall[]>('/me/walls'), []);
  const action = useWallAction();
  const [cat, setCat] = useState('');
  const [all, setAll] = useState(false);
  const list = (walls.data || []).filter((w) => !only || w.category === only);
  const cats = Array.from(new Set(list.map((w) => w.category).filter(Boolean)));
  const filtered = list.filter((w) => !cat || w.category === cat).sort((a, b) => Number(b.hot) - Number(a.hot));
  const shown = all ? filtered : filtered.slice(0, WALLS_SHOWN);
  if (walls.data && list.length === 0) return null;
  return (
    <section className="sow-band">
      <SectionHead title={title} subtitle={subtitle}>
        {cats.length > 1 && <Seg label="Wall category" value={cat} options={[{ value: '', label: 'All' }, ...cats.map((c) => ({ value: c, label: c }))]} onChange={setCat} />}
      </SectionHead>
      {walls.error ? (
        <ErrorBox message={walls.error} onRetry={walls.reload} />
      ) : !walls.data ? (
        <SkeletonCards count={6} />
      ) : (
        <div className="sow-wgrid">
          {shown.map((w) => (
            <WallTile key={w.code} w={w} onOpen={action.run} />
          ))}
        </div>
      )}
      {filtered.length > shown.length && (
        <button type="button" className="sow-btn sow-btn--more" onClick={() => setAll(true)}>
          <Chevron size={14} /> View all {filtered.length} walls
        </button>
      )}
      {action.modal}
    </section>
  );
}

function Welcome() {
  const { me } = useAuth();
  const profile = useAsync(() => api<Profile>('/me/profile'), [me?.balance]);
  if (!me) return null;
  const lvl = profile.data?.level;
  return (
    <div className="sow-welcome">
      <section className="sow-blue sow-welcome__hero" aria-label="Your account">
        <div className="sow-welcome__body">
          <h1 className="sow-welcome__title">
            Welcome back, <strong>{me.display_name || me.public_name || me.email}</strong>
          </h1>
          <dl className="sow-welcome__stats">
            <div>
              <dt>Balance</dt>
              <dd>
                <Coin size={26} /> {num(toCoins(me.balance))}
              </dd>
            </div>
            <div>
              <dt>Total earned</dt>
              <dd className="is-small">{num(toCoins(me.lifetime_earned))}</dd>
            </div>
          </dl>
          <div className="sow-welcome__cta">
            <Link to="/offers" className="sow-btn sow-btn--lime">
              Start Earning Now <Icon name="arrow" size={16} />
            </Link>
            <Link to="/withdraw" className="sow-btn sow-btn--glass">
              <Solid name="wallet" size={16} /> Withdraw
            </Link>
          </div>
        </div>
        <HeroArt />
      </section>
      <div className="sow-welcome__side">
        <Link to="/rewards" className="sow-panel sow-minicard">
          <span className="sow-minicard__top">
            <IconBox name="crown" tone="neutral" />
            <span>
              <span className="sow-muted sow-small">Level program</span>
              <strong>{lvl ? `Level ${lvl.level}` : '—'}</strong>
            </span>
            <Chevron dir="right" />
          </span>
          <span className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round((lvl?.progress ?? 0) * 100)} aria-label="Level progress">
            <span style={{ width: `${Math.round((lvl?.progress ?? 0) * 100)}%` }} />
          </span>
          <span className="sow-minicard__foot sow-small">
            <span className="sow-muted">{lvl ? `${num(lvl.xp_to_next)} XP to next level` : 'Loading…'}</span>
            {lvl && <strong>Level {lvl.level + 1}</strong>}
          </span>
        </Link>
        <Link to="/my-tasks" className="sow-panel sow-minicard">
          <span className="sow-minicard__top">
            <IconBox name="hourglass" tone="gold" />
            <span>
              <span className="sow-muted sow-small">Pending rewards</span>
              <CoinAmount value={toCoins(me.pending_balance)} strong />
            </span>
            <Chevron dir="right" />
          </span>
          <span className="sow-muted sow-small">{me.pending_balance > 0 ? 'Added to your balance once the partner confirms them' : 'Start a task and it shows up here'}</span>
        </Link>
      </div>
    </div>
  );
}

function Member() {
  const { me } = useAuth();
  const offers = useAsync(() => api<OffersResponse>('/offers', { query: { sort: 'epc', num: 12 } }), []);
  const providers = useAsync(() => api<Provider[]>('/me/providers'), []);
  const surveys = useSurveyList({ num: 12 });
  const [offer, setOffer] = useState<Offer | null>(null);
  const logos = providerLogos(providers.data);
  const featured = offers.data?.offers || [];
  const top = (surveys.data?.surveys || []).slice(0, 6);

  return (
    <div className="sow-page">
      <Welcome />

      {(offers.loading || offers.error || featured.length > 0) && (
        <section className="sow-band">
          <SectionHead title="Recommended for you" subtitle="Popular with members right now">
            <Link to="/offers" className="sow-link">
              View All
            </Link>
          </SectionHead>
          {offers.error ? (
            <ErrorBox message={offers.error} onRetry={offers.reload} />
          ) : !offers.data ? (
            <SkeletonCards count={6} />
          ) : (
            <div className="sow-ogrid sow-ogrid--home">
              {featured.slice(0, 12).map((o) => (
                <OfferCard key={String(o.id)} o={o} onOpen={setOffer} />
              ))}
            </div>
          )}
        </section>
      )}

      <section className="sow-band">
        <SectionHead title="Featured Surveys" subtitle="Surveys matched to your profile">
          <Link to="/surveys" className="sow-link">
            View All
          </Link>
        </SectionHead>
        {me?.needs_profile && <QualificationBanner />}
        {surveys.opener.error && <ErrorBox message={surveys.opener.error} />}
        {surveys.error ? (
          <ErrorBox message={surveys.error} onRetry={surveys.reload} />
        ) : !surveys.data ? (
          <SkeletonCards count={6} />
        ) : top.length > 0 ? (
          <div className="sow-sgrid sow-ogrid--home">
            {top.map((s) => (
              <SurveyTile key={s.id} s={s} logo={logos[s.network]} busy={surveys.opener.openingId === s.id} onOpen={() => surveys.opener.open(s.id, '/surveys/open', undefined, { token: s.open_token }, true)} />
            ))}
          </div>
        ) : (
          !me?.needs_profile && (
            <div className="sow-panel">
              <Empty title="No surveys available right now" icon="survey">
                New surveys are added throughout the day.
              </Empty>
            </div>
          )
        )}
      </section>

      <WallsSection title="Walls" subtitle="Partner walls with thousands of tasks to complete" />
      {offer && <OfferModal o={offer} sort="epc" onClose={() => setOffer(null)} />}
    </div>
  );
}

function Anonymous() {
  return (
    <div className="sow-page">
      <Hero />
      <section className="sow-band">
        <SectionHead title="Featured tasks" subtitle="Apps and games with the best payouts" />
        <Teaser kind="offers" count={6} />
      </section>
      <section className="sow-band">
        <SectionHead title="Top surveys" subtitle="Short surveys from research partners" />
        <Teaser kind="surveys" count={6} />
      </section>
    </div>
  );
}

export function EarnPage() {
  const { me, booting } = useAuth();
  if (booting) return <SkeletonCards count={6} />;
  return me ? <Member /> : <Anonymous />;
}
