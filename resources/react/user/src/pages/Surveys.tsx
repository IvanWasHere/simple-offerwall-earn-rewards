import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api/client';
import type { Provider } from '../api/types';
import { fetchSurveys, SURVEY_CACHE_TTL_MS } from '../lib/surveyCache';
import { useAuth } from '../auth/AuthContext';
import { Chevron, Icon, SectionHead } from '../components/brand';
import { SurveyTile } from '../components/cards';
import { Empty, ErrorBox, Notice, SkeletonCards } from '../components/ui';
import { useAsync } from '../lib/useAsync';
import { useOpenRedirect } from '../lib/useOpen';
import { providerLogos } from './Earn';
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
  const [nonce, setNonce] = useState(0);
  const forceRef = useRef(false);
  const surveys = useAsync(() => {
    const force = forceRef.current;
    forceRef.current = false;
    return fetchSurveys(me?.id ?? 0, { sort, num: 50 }, force);
  }, [sort, nonce, me?.id]);
  const refresh = () => {
    forceRef.current = true;
    setNonce((n) => n + 1);
  };
  const cachedAt = surveys.data?._cachedAt ?? 0;
  const ageMin = cachedAt ? Math.floor((Date.now() - cachedAt) / 60000) : 0;
  const providers = useAsync(() => api<Provider[]>('/me/providers'), []);
  const { open, openingId, error, openedInTab } = useOpenRedirect();

  // like the ayeT SDK: after a survey was opened in another tab, reload the list when the user returns
  useEffect(() => {
    const onFocus = () => {
      if (openedInTab.current) {
        openedInTab.current = false;
        refresh();
      }
    };
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  });

  useEffect(() => setPage(1), [sort]);

  const list = surveys.data?.surveys || [];
  const pages = Math.max(1, Math.ceil(list.length / PER_PAGE));
  const shown = list.slice((page - 1) * PER_PAGE, page * PER_PAGE);
  const logos = providerLogos(providers.data);
  const bonusWalls = (providers.data || []).filter((w) => w.kind === 'surveys' && w.bonus_pct > 0);
  const needsProfile = !!me?.needs_profile || !!surveys.data?.profiler?.missing_profiler;

  return (
    <div className="sow-page">
      <SectionHead title="Surveys" subtitle="Share your opinion and earn coins. New surveys arrive every day from several research partners.">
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
        <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={refresh} disabled={surveys.loading} title={`Survey lists are kept for ${SURVEY_CACHE_TTL_MS / 60000} minutes`}>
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

      {needsProfile && (
        <div className="sow-banner sow-banner--blue">
          <span className="sow-banner__icon">
            <Icon name="spark" />
          </span>
          <div className="sow-banner__text">
            <strong>Unlock more surveys</strong>
            <span>Complete your survey profile to qualify for more high-paying surveys.</span>
          </div>
          <Link to="/profile-questions" className="sow-btn sow-btn--white">
            Complete profile
          </Link>
        </div>
      )}

      {error && <ErrorBox message={error} />}
      {surveys.loading && !surveys.data ? (
        <SkeletonCards count={10} />
      ) : surveys.error ? (
        <ErrorBox message={surveys.error} onRetry={surveys.reload} />
      ) : list.length === 0 ? (
        <Empty title={surveys.data?.errors?.length ? 'Surveys are temporarily unavailable' : 'No surveys available right now'}>
          New surveys are added throughout the day.{' '}
          <button type="button" className="sow-link" onClick={surveys.reload}>
            Refresh
          </button>
        </Empty>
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
    </div>
  );
}

export function SurveysPage() {
  const { me, booting } = useAuth();
  if (booting) return <SkeletonCards count={10} />;
  if (me) return <Member />;
  return (
    <div className="sow-page">
      <SectionHead title="Surveys" subtitle="Share your opinion and earn coins. New surveys arrive every day from several research partners." />
      <Teaser kind="surveys" count={10} />
    </div>
  );
}
