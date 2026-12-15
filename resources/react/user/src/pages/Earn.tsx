import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api/client';
import type { Offer, OffersResponse, Quests, Wall, Provider } from '../api/types';
import { fetchSurveys } from '../lib/surveyCache';
import { useAuth } from '../auth/AuthContext';
import { Carousel, Icon, SectionHead } from '../components/brand';
import { OfferModal, OfferTile, QuestCard, SurveyTile, WallTile, useWallAction } from '../components/cards';
import { ErrorBox, SkeletonCards } from '../components/ui';
import { useAsync } from '../lib/useAsync';
import { useOpenRedirect } from '../lib/useOpen';
import { Hero, Teaser } from './LoginGate';

/** Logos for survey / offer cards, keyed by provider code. */
export function providerLogos(list: { code: string; name: string; logo_url: string }[] | undefined): Record<string, { url: string; name: string }> {
  const out: Record<string, { url: string; name: string }> = {};
  (list || []).forEach((w) => {
    if (w.logo_url) out[w.code] = { url: w.logo_url, name: w.name };
  });
  return out;
}

function Anonymous() {
  return (
    <div className="sow-page">
      <Hero />
      <section className="sow-band">
        <SectionHead title="Featured offers" subtitle="Hand-picked apps and games with the best payouts this week." />
        <Teaser kind="offers" count={6} />
      </section>
      <section className="sow-band">
        <SectionHead title="Top surveys" subtitle="Short surveys from leading research partners." />
        <Teaser kind="surveys" count={5} />
      </section>
    </div>
  );
}

function Member() {
  const { me } = useAuth();
  const offers = useAsync(() => api<OffersResponse>('/offers', { query: { sort: 'epc', num: 12 } }), []);
  const walls = useAsync(() => api<Wall[]>('/me/walls'), []);
  const providers = useAsync(() => api<Provider[]>('/me/providers'), []);
  const [surveyNonce, setSurveyNonce] = useState(0);
  const forceSurveys = useRef(false);
  const surveys = useAsync(() => {
    const force = forceSurveys.current;
    forceSurveys.current = false;
    return fetchSurveys(me?.id ?? 0, { num: 12 }, force);
  }, [me?.id, surveyNonce]);
  const quests = useAsync(() => api<Quests>('/me/quests'), []);
  const [offer, setOffer] = useState<Offer | null>(null);
  const wallAction = useWallAction();
  const surveyOpen = useOpenRedirect();
  useEffect(() => {
    const onFocus = () => {
      if (surveyOpen.openedInTab.current) {
        surveyOpen.openedInTab.current = false;
        forceSurveys.current = true;
        setSurveyNonce((n) => n + 1);
      }
    };
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  });

  const allWalls = walls.data || [];
  const hot = allWalls.filter((w) => w.hot);
  const hotWalls = (hot.length ? hot : allWalls).slice(0, 4);
  const logos = providerLogos(providers.data);
  const featured = offers.data?.offers || [];
  const topSurveys = surveys.data?.surveys || [];
  const dailyQuests = (quests.data?.daily || []).slice(0, 3);

  return (
    <div className="sow-page">
      {me?.needs_profile && (
        <div className="sow-banner sow-banner--blue">
          <span className="sow-banner__icon">
            <Icon name="spark" />
          </span>
          <div className="sow-banner__text">
            <strong>Unlock more surveys</strong>
            <span>Answer a few profile questions so we can match you with better-paying surveys.</span>
          </div>
          <Link to="/profile-questions" className="sow-btn sow-btn--white">
            Complete profile
          </Link>
        </div>
      )}

      {offers.loading && !offers.data ? (
        <SkeletonCards count={6} />
      ) : offers.error ? (
        <ErrorBox message={offers.error} onRetry={offers.reload} />
      ) : featured.length > 0 ? (
        <Carousel id="sow-featured" title="Featured offers" subtitle="The best-performing offers available in your country right now.">
          {featured.map((o) => (
            <OfferTile key={String(o.id)} o={o} onOpen={setOffer} />
          ))}
        </Carousel>
      ) : null}

      {hotWalls.length > 0 && (
        <section className="sow-band sow-band--alt">
          <SectionHead title="Hot walls" subtitle="Our most popular partner walls right now." id="sow-hot" />
          <div className="sow-wgrid">
            {hotWalls.map((w) => (
              <WallTile key={w.code} w={w} onOpen={wallAction.run} />
            ))}
          </div>
        </section>
      )}

      {surveys.loading && !surveys.data ? (
        <SkeletonCards count={6} />
      ) : surveys.error ? (
        <ErrorBox message={surveys.error} onRetry={surveys.reload} />
      ) : topSurveys.length > 0 ? (
        <Carousel id="sow-topsurveys" title="Top surveys" subtitle="Quick surveys from leading research partners.">
          {topSurveys.map((s) => (
            <SurveyTile key={s.id} s={s} logo={logos[s.network]} busy={surveyOpen.openingId === s.id} onOpen={() => surveyOpen.open(s.id, '/surveys/open', undefined, { token: s.open_token }, true)} />
          ))}
        </Carousel>
      ) : null}
      {surveyOpen.error && <ErrorBox message={surveyOpen.error} />}

      {quests.data?.enabled && dailyQuests.length > 0 && (
        <section className="sow-band">
          <SectionHead title="Your quests" subtitle="Hit these goals for bonus coins on top of your earnings.">
            <Link to="/rewards" className="sow-link">
              View all quests <Icon name="arrow" size={14} />
            </Link>
          </SectionHead>
          <div className="sow-qgrid">
            {dailyQuests.map((q) => (
              <QuestCard key={q.key} q={q} />
            ))}
          </div>
        </section>
      )}

      {/* only hosted offerwalls are walls; hide the section when none are enabled */}
      {(walls.error || (walls.loading && !walls.data) || allWalls.length > 0) && (
        <section className="sow-band sow-band--alt">
          <SectionHead title="All walls" subtitle="Every partner wall in one place." id="sow-allwalls" />
          {walls.loading && !walls.data ? (
            <SkeletonCards count={4} />
          ) : walls.error ? (
            <ErrorBox message={walls.error} onRetry={walls.reload} />
          ) : (
            <div className="sow-wgrid">
              {allWalls.map((w) => (
                <WallTile key={w.code} w={w} onOpen={wallAction.run} />
              ))}
            </div>
          )}
        </section>
      )}

      {offer && <OfferModal o={offer} sort="epc" onClose={() => setOffer(null)} />}
      {wallAction.modal}
    </div>
  );
}

export function EarnPage() {
  const { me, booting } = useAuth();
  if (booting) return <SkeletonCards count={6} />;
  return me ? <Member /> : <Anonymous />;
}
