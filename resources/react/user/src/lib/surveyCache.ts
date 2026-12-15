import { api } from '../api/client';
import type { SurveysResponse } from '../api/types';

/**
 * Surveys (survey_api) are never stored server-side: the list is fetched live and cached in
 * localStorage for 15 minutes per user + query. Each card carries a signed open token valid
 * longer than the cache, so a cached card can still be opened.
 */
export const SURVEY_CACHE_TTL_MS = 15 * 60 * 1000;
const PREFIX = 'sow_surveys:v1:';

interface Entry {
  at: number;
  data: SurveysResponse;
}

const keyFor = (userId: number | string, query: Record<string, string | number>) =>
  PREFIX + userId + ':' + Object.keys(query).sort().map((k) => `${k}=${query[k]}`).join('&');

export function readSurveyCache(userId: number | string, query: Record<string, string | number>, now = Date.now()): Entry | null {
  try {
    const raw = localStorage.getItem(keyFor(userId, query));
    if (!raw) return null;
    const e = JSON.parse(raw) as Entry;
    if (!e || typeof e.at !== 'number' || now - e.at > SURVEY_CACHE_TTL_MS || !e.data || !Array.isArray(e.data.surveys)) return null;
    // drop the cache early if any card's open token has expired
    if (e.data.surveys.some((s) => s.expires_at && Date.parse(s.expires_at) <= now)) return null;
    return e;
  } catch {
    return null;
  }
}

export function writeSurveyCache(userId: number | string, query: Record<string, string | number>, data: SurveysResponse, now = Date.now()): void {
  try {
    pruneSurveyCache(now);
    localStorage.setItem(keyFor(userId, query), JSON.stringify({ at: now, data }));
  } catch {
    /* quota / private mode: just don't cache */
  }
}

/** Remove expired entries (and, with all=true, every entry — used on logout). */
export function pruneSurveyCache(now = Date.now(), all = false): void {
  try {
    for (let i = localStorage.length - 1; i >= 0; i--) {
      const k = localStorage.key(i);
      if (!k || !k.startsWith(PREFIX)) continue;
      if (all) {
        localStorage.removeItem(k);
        continue;
      }
      const e = JSON.parse(localStorage.getItem(k) || 'null') as Entry | null;
      if (!e || now - e.at > SURVEY_CACHE_TTL_MS) localStorage.removeItem(k);
    }
  } catch {
    /* ignore */
  }
}

/** Device targeting exactly like the ayeT Surveywall SDK's getPlatform(). */
export function surveyTargeting(ua: string = navigator.userAgent): string {
  if (/iPad|iPhone|iPod/.test(ua)) return /iPad/.test(ua) ? 'ios_tablet' : 'ios_phone';
  if (/android/i.test(ua)) return /mobile/i.test(ua) ? 'android_phone' : 'android_tablet';
  return 'desktop';
}

/** The browser-side parameters the SDK sends (language list + targeting). */
export function sdkParams(): Record<string, string> {
  const langs = (navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language || 'en']).join(',');
  return { language: langs, targeting: surveyTargeting() };
}

/** Cached fetch: returns the cached list when fresh unless force=true. */
export async function fetchSurveys(userId: number | string, query: Record<string, string | number>, force = false): Promise<SurveysResponse & { _cachedAt: number }> {
  if (!force) {
    const hit = readSurveyCache(userId, query);
    if (hit) return { ...hit.data, _cachedAt: hit.at };
  }
  const data = await api<SurveysResponse>('/surveys', { query: { ...query, ...sdkParams() } });
  const now = Date.now();
  // never cache an empty list (provider down, no inventory yet) so the next visit retries
  if (data.surveys.length > 0) writeSurveyCache(userId, query, data, now);
  return { ...data, _cachedAt: now };
}
