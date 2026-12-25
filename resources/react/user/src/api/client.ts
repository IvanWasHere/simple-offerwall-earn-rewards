import { config } from '../config';

const TOKEN_KEY = 'sow_token';

/** WP_Error JSON: {code, message, data:{status, ...extra}} */
export class ApiError extends Error {
  code: string;
  status: number;
  data: Record<string, unknown>;

  constructor(message: string, code: string, status: number, data: Record<string, unknown> = {}) {
    super(message);
    this.name = 'ApiError';
    this.code = code;
    this.status = status;
    this.data = data;
  }
}

export function errorMessage(e: unknown): string {
  if (e instanceof Error && e.message) return e.message;
  return 'Something went wrong. Please try again.';
}

/* ---------------- token storage ---------------- */

function safe<T>(fn: () => T, fallback: T): T {
  try {
    return fn();
  } catch {
    return fallback;
  }
}

export function getToken(): string | null {
  return safe(() => sessionStorage.getItem(TOKEN_KEY) || localStorage.getItem(TOKEN_KEY), null);
}

export function setToken(token: string, remember: boolean): void {
  clearToken();
  safe(() => (remember && config.rememberMe ? localStorage : sessionStorage).setItem(TOKEN_KEY, token), undefined);
}

export function clearToken(): void {
  safe(() => sessionStorage.removeItem(TOKEN_KEY), undefined);
  safe(() => localStorage.removeItem(TOKEN_KEY), undefined);
  // cached survey lists belong to the session that fetched them
  safe(() => {
    for (let i = localStorage.length - 1; i >= 0; i--) {
      const k = localStorage.key(i);
      if (k && k.startsWith('sow_surveys:')) localStorage.removeItem(k);
    }
  }, undefined);
}

/* ---------------- unauthorized notification ---------------- */

type Listener = () => void;
const unauthorizedListeners = new Set<Listener>();

export function onUnauthorized(fn: Listener): () => void {
  unauthorizedListeners.add(fn);
  return () => {
    unauthorizedListeners.delete(fn);
  };
}

/* ---------------- client hints (cached once) ---------------- */

interface UADataLike {
  getHighEntropyValues?: (hints: string[]) => Promise<Record<string, unknown>>;
}

let hintsPromise: Promise<Record<string, unknown> | null> | null = null;

export function getClientHints(): Promise<Record<string, unknown> | null> {
  if (!hintsPromise) {
    hintsPromise = (async () => {
      const uad = (navigator as Navigator & { userAgentData?: UADataLike }).userAgentData;
      // Safari on an iPad claims to be a Mac; only the touch screen gives it away
      if (!uad && /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1) return { platform: 'iPadOS' };
      if (!uad || typeof uad.getHighEntropyValues !== 'function') return null;
      try {
        return await uad.getHighEntropyValues(['architecture', 'bitness', 'brands', 'mobile', 'model', 'platform', 'platformVersion', 'uaFullVersion', 'fullVersionList', 'wow64']);
      } catch {
        return null;
      }
    })();
  }
  return hintsPromise;
}

/* ---------------- fetch wrapper ---------------- */

type Query = Record<string, string | number | boolean | null | undefined>;

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'DELETE';
  body?: unknown;
  query?: Query;
  /** Skip the global 401 handler (e.g. for logout). */
  silent401?: boolean;
  signal?: AbortSignal;
}

function buildUrl(path: string, query?: Query): string {
  let url = config.apiBase + path;
  if (query) {
    const qs = new URLSearchParams();
    for (const [k, v] of Object.entries(query)) {
      if (v !== undefined && v !== null && v !== '') qs.set(k, String(v));
    }
    const s = qs.toString();
    if (s) url += (url.includes('?') ? '&' : '?') + s;
  }
  return url;
}

export async function api<T>(path: string, opts: RequestOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  const hints = await getClientHints();
  if (hints) headers['X-Client-Hints'] = JSON.stringify(hints);
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json';

  let res: Response;
  try {
    res = await fetch(buildUrl(path, opts.query), {
      method: opts.method || 'GET',
      headers,
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
      credentials: 'omit',
      signal: opts.signal,
    });
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') throw e;
    throw new ApiError('Network error. Please check your connection and try again.', 'network_error', 0);
  }

  if (res.status === 204) return undefined as T;
  const text = await res.text();
  let json: unknown = null;
  if (text) {
    try {
      json = JSON.parse(text);
    } catch {
      json = null;
    }
  }

  if (!res.ok) {
    const err = (json && typeof json === 'object' ? json : {}) as { code?: string; message?: string; data?: Record<string, unknown> };
    const apiErr = new ApiError(
      err.message || `Request failed (${res.status}).`,
      err.code || 'http_error',
      res.status,
      err.data && typeof err.data === 'object' ? err.data : {},
    );
    if (res.status === 401 && !opts.silent401) {
      clearToken();
      unauthorizedListeners.forEach((fn) => fn());
    }
    throw apiErr;
  }
  return json as T;
}
