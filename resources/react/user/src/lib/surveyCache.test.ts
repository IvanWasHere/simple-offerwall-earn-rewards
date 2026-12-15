import { beforeEach, describe, expect, it } from 'vitest';
import { pruneSurveyCache, readSurveyCache, SURVEY_CACHE_TTL_MS, writeSurveyCache } from './surveyCache';
import type { SurveysResponse } from '../api/types';

const resp = (expires: string): SurveysResponse =>
  ({
    filters: {},
    surveywall: {},
    profiler: { missing_profiler: false, missing_profiler_qualifications: 0 },
    surveys: [{ id: 'ayetstudios:1', network: 'ayetstudios', network_survey_id: 1, reward_usd: 0.2, reward_coins: 20, reward_display: '20 Coins', cpi: 3, loi_minutes: 5, category: null, category_icon_svg: null, category_icon_gif: null, remaining_completes: null, is_new: false, cr: null, rating_average: null, rating_count: null, missing_qualifications: 0, open_token: 't', expires_at: expires }],
    errors: [],
  }) as unknown as SurveysResponse;

describe('survey localStorage cache', () => {
  beforeEach(() => localStorage.clear());
  const far = new Date(Date.now() + 3600_000).toISOString();

  it('returns a fresh entry within 15 minutes', () => {
    const now = 1_000_000;
    writeSurveyCache(7, { sort: 'cr', num: 50 }, resp(far), now);
    expect(readSurveyCache(7, { num: 50, sort: 'cr' }, now + SURVEY_CACHE_TTL_MS - 1)?.data.surveys).toHaveLength(1);
  });

  it('expires after 15 minutes and is per user + query', () => {
    const now = 1_000_000;
    writeSurveyCache(7, { sort: 'cr' }, resp(far), now);
    expect(readSurveyCache(7, { sort: 'cr' }, now + SURVEY_CACHE_TTL_MS + 1)).toBeNull();
    expect(readSurveyCache(8, { sort: 'cr' }, now)).toBeNull();
    expect(readSurveyCache(7, { sort: 'loi' }, now)).toBeNull();
  });

  it('drops the entry when an open token has expired', () => {
    const now = Date.now();
    writeSurveyCache(7, { sort: 'cr' }, resp(new Date(now - 1000).toISOString()), now);
    expect(readSurveyCache(7, { sort: 'cr' }, now)).toBeNull();
  });

  it('prune(all) clears every cached list', () => {
    writeSurveyCache(7, { sort: 'cr' }, resp(far));
    pruneSurveyCache(Date.now(), true);
    expect(localStorage.length).toBe(0);
  });
});
