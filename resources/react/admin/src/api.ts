import { CONFIG } from './config';

const TOKEN_KEY = 'ow_earn_reward_admin_token';
/** Fired when a token-mode request gets 401: the app shows the login screen again. */
export const AUTH_EVENT = 'sow-admin-auth-required';

export function getToken(): string | null {
  try {
    return window.sessionStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}
export function setToken(token: string | null): void {
  try {
    if (token) window.sessionStorage.setItem(TOKEN_KEY, token);
    else window.sessionStorage.removeItem(TOKEN_KEY);
  } catch {
    /* storage unavailable */
  }
}

function authHeaders(): Record<string, string> {
  if (CONFIG.authMode === 'token') {
    const t = getToken();
    return t ? { Authorization: 'Bearer ' + t } : {};
  }
  return CONFIG.nonce ? { 'X-WP-Nonce': CONFIG.nonce } : {};
}

export type QueryValue = string | number | boolean | null | undefined;
export type Query = Record<string, QueryValue>;

/** WP_Error JSON: {code, message, data:{status, ...}} */
export class ApiError extends Error {
  code: string;
  status: number;
  data: Record<string, unknown>;
  constructor(message: string, code: string, status: number, data: Record<string, unknown> = {}) {
    super(message);
    this.code = code;
    this.status = status;
    this.data = data;
  }
}

export function buildQuery(query?: Query): string {
  if (!query) return '';
  const parts: string[] = [];
  for (const [k, v] of Object.entries(query)) {
    if (v === undefined || v === null || v === '' || v === false) continue;
    parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v === true ? '1' : String(v)));
  }
  return parts.join('&');
}

/** Works with pretty permalinks (/wp-json/ns) and plain ones (?rest_route=/ns). */
export function apiUrl(path: string, query?: Query): string {
  let url = CONFIG.apiBase.replace(/\/+$/, '') + path;
  const qs = buildQuery(query);
  if (qs) url += (url.includes('?') ? '&' : '?') + qs;
  return url;
}

async function request<T>(method: string, path: string, body?: unknown, query?: Query): Promise<T> {
  let res: Response;
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData;
  try {
    res = await fetch(apiUrl(path, query), {
      method,
      credentials: 'same-origin',
      // FormData: let the browser set the multipart boundary
      headers: { ...authHeaders(), ...(isForm ? {} : { 'Content-Type': 'application/json' }), Accept: 'application/json' },
      body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
    });
  } catch (e) {
    throw new ApiError('Network error: could not reach the server.', 'network_error', 0);
  }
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
    if (res.status === 401 && CONFIG.authMode === 'token' && path !== '/admin/auth/login') {
      setToken(null);
      window.dispatchEvent(new Event(AUTH_EVENT));
    }
    const err = (json && typeof json === 'object' ? json : {}) as { code?: string; message?: string; data?: Record<string, unknown> };
    let message = err.message || `Request failed (HTTP ${res.status}).`;
    if (err.code === 'rest_cookie_invalid_nonce') message = 'Your session expired. Reload the page and try again.';
    throw new ApiError(message, err.code || 'http_' + res.status, res.status, err.data || {});
  }
  if (json === null && text) {
    throw new ApiError('The server returned an invalid response.', 'invalid_json', res.status);
  }
  return json as T;
}

export const api = {
  get: <T>(path: string, query?: Query) => request<T>('GET', path, undefined, query),
  post: <T>(path: string, body: unknown = {}, query?: Query) => request<T>('POST', path, body, query),
  put: <T>(path: string, body: unknown = {}) => request<T>('PUT', path, body),
  del: <T>(path: string) => request<T>('DELETE', path),
  /** multipart/form-data upload: the file is sent as field `file`. */
  upload: <T>(path: string, file: File) => {
    const fd = new FormData();
    fd.append('file', file);
    return request<T>('POST', path, fd);
  },
};

export function errorMessage(e: unknown): string {
  if (e instanceof ApiError) return e.message;
  if (e instanceof Error) return e.message;
  return String(e);
}

/** {filename, csv} → client-side download. */
export function downloadCsv(file: { filename: string; csv: string }): void {
  const blob = new Blob([file.csv], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = file.filename || 'export.csv';
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
