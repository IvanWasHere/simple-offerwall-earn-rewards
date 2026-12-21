import { useEffect, useState } from 'react';
import { api } from '../api/client';
import type { Provider } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { Chevron, Icon, PageHead, SectionHead } from '../components/brand';
import { SurveyTile } from '../components/cards';
import { Empty, ErrorBox, Notice, SkeletonCards } from '../components/ui';
import { SURVEY_CACHE_TTL_MS } from '../lib/surveyCache';
import { useSurveyList } from '../lib/surveyList';
import { useAsync } from '../lib/useAsync';
import { providerLogos, QualificationBanner, WallsSection } from './Earn';
import { Teaser } from './LoginGate';

const SORTS = [
  { value: 'cr', label: 'Recommended' },
  { value: 'payout', label: 'Highest payout' },
  { value: 'loi', label: 'Shortest' },
];
const PER_PAGE = 20;

function Member() {
  const { me } = useAuth();
  const [sort, setSort] = useState('cr');
  const [page, setPage] = useState(1);
  const surveys = useSurveyList({ sort, num: 50 });
  const { open, openingId, error } = surveys.opener;
  const cachedAt = surveys.data?._cachedAt ?? 0;
  const ageMin = cachedAt ? Math.floor((Date.now() - cachedAt) / 60000) : 0;
  const providers = useAsync(() => api<Provider[]>('/me/providers'), []);

  useEffect(() => setPage(1), [sort]);

  const list = surveys.data?.surveys || [];
  const pages = Math.max(1, Math.ceil(list.length / PER_PAGE));
  const shown = list.slice((page - 1) * PER_PAGE, page * PER_PAGE);
  const logos = providerLogos(providers.data);
  const bonusWalls = (providers.data || []).filter((w) => w.kind === 'surveys' && w.bonus_pct > 0);
  const needsProfile = !!me?.needs_profile || !!surveys.data?.profiler?.missing_profiler;

  return (
    <div className="sow-page">
      <PageHead title="Surveys" subtitle="Explore surveys to complete from all providers" />
      {needsProfile && <QualificationBanner />}
      <section className="sow-band">
      <SectionHead title="All Surveys">
        <label className="sow-select">
          <Icon name="sort" size={14} />
          <span className="sow-sr-only">Sort surveys</span>
          <select value={sort} onChange={(e) => setSort(e.target.value)}>
            {SORTS.map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </select>
        </label>
        <button type="button" className="sow-btn sow-btn--ghost" onClick={surveys.refresh} disabled={surveys.loading} title={`Survey lists are kept for ${SURVEY_CACHE_TTL_MS / 60000} minutes`}>
          <Icon name="refresh" size={14} /> {cachedAt ? (ageMin < 1 ? 'Updated just now' : `Updated ${ageMin} min ago`) : 'Refresh'}
        </button>
      </SectionHead>

      {bonusWalls.length > 0 && (
        <div className="sow-banner sow-banner--orange">
          <span className="sow-banner__icon">
            <Icon name="flame" />
          </span>
          <div className="sow-banner__text">
            <strong>Survey bonus active</strong>
            <span>Earn extra coins on surveys from these partners:</span>
            <span className="sow-chips">
              {bonusWalls.map((w) => (
                <span key={w.code} className="sow-pill sow-pill--glass">
                  {w.name} +{w.bonus_pct}%
                </span>
              ))}
            </span>
          </div>
        </div>
      )}

      {error && <ErrorBox message={error} />}
      {surveys.loading && !surveys.data ? (
        <SkeletonCards count={10} />
      ) : surveys.error ? (
        <ErrorBox message={surveys.error} onRetry={surveys.reload} />
      ) : list.length === 0 ? (
        <div className="sow-panel">
          <Empty title={surveys.data?.errors?.length ? 'Surveys are temporarily unavailable' : 'No surveys available right now'} icon="survey">
            New surveys are added throughout the day.{' '}
            <button type="button" className="sow-link" onClick={surveys.refresh}>
              Refresh
            </button>
          </Empty>
        </div>
      ) : (
        <>
          {(surveys.data?.errors?.length || 0) > 0 && <Notice tone="warning">Some survey partners are temporarily unavailable — the list may be incomplete.</Notice>}
          <div className={`sow-sgrid${surveys.loading ? ' is-loading' : ''}`}>
            {shown.map((s) => (
              <SurveyTile key={s.id} s={s} logo={logos[s.network]} busy={openingId === s.id} onOpen={() => open(s.id, '/surveys/open', undefined, { token: s.open_token }, true)} />
            ))}
          </div>
          {pages > 1 && (
            <nav className="sow-pager2" aria-label="Survey pages">
              <button type="button" className="sow-round-btn" disabled={page <= 1} onClick={() => setPage(page - 1)} aria-label="Previous page">
                <Chevron dir="left" />
              </button>
              <span>
                {page}/{pages}
              </span>
              <button type="button" className="sow-round-btn" disabled={page >= pages} onClick={() => setPage(page + 1)} aria-label="Next page">
                <Chevron dir="right" />
              </button>
            </nav>
          )}
        </>
      )}
      </section>
      <WallsSection title="Survey Walls" subtitle="Each survey wall contains many more surveys to complete" only="Surveys" />
    </div>
  );
}

export function SurveysPage() {
  const { me, booting } = useAuth();
  if (booting) return <SkeletonCards count={10} />;
  if (me) return <Member />;
  return (
    <div className="sow-page">
      <PageHead title="Surveys" subtitle="Share your opinion and get rewarded. New surveys arrive every day." />
      <Teaser kind="surveys" count={10} />
    </div>
  );
}
