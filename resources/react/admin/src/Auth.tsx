import { createContext, useCallback, useContext, useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { AUTH_EVENT, api, errorMessage, getToken, setToken, ApiError } from './api';
import { CONFIG } from './config';
import { Spinner } from './components/ui';

export interface AdminIdentity {
  id: number;
  email: string;
  role: string;
}

interface AuthApi {
  admin: AdminIdentity | null;
  logout: () => Promise<void>;
}

const Ctx = createContext<AuthApi>({ admin: null, logout: async () => undefined });
export const useAuth = () => useContext(Ctx);

function siteName(): string {
  return document.title.split(' — ')[0] || 'SimpleOfferwall';
}

function LoginScreen({ onLoggedIn, notice }: { onLoggedIn: (a: AdminIdentity) => void; notice?: string | null }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(notice || null);
  const [busy, setBusy] = useState(false);
  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const r = await api.post<{ token: string; admin: AdminIdentity }>('/admin/auth/login', { email: email.trim(), password });
      setToken(r.token);
      onLoggedIn(r.admin);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) setError(err.message || 'Wrong email or password.');
      else if (err instanceof ApiError && err.status === 429) setError(err.message || 'Too many attempts. Try again later.');
      else if (err instanceof ApiError && err.status === 403) setError(err.message || 'This account is not an administrator.');
      else setError(errorMessage(err));
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="sow-admin sow-login">
      <form className="sow-login__card" onSubmit={submit}>
        <div className="sow-brand sow-brand--login">
          <span className="sow-brand__logo">S</span>
          <span>
            {siteName()}
            <small>SimpleOfferwall admin</small>
          </span>
        </div>
        <label className="sow-field">
          <span className="sow-field__label">Email</span>
          <input type="email" autoComplete="username" autoFocus required value={email} onChange={(e) => setEmail(e.target.value)} />
        </label>
        <label className="sow-field">
          <span className="sow-field__label">Password</span>
          <input type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} />
        </label>
        {error && <div className="sow-alert sow-alert--error">{error}</div>}
        <button type="submit" className="sow-btn sow-btn--primary sow-btn--block" disabled={busy || !email || !password}>
          {busy ? 'Logging in…' : 'Log in'}
        </button>
      </form>
    </div>
  );
}

/** Token-mode gate (/survey/admin): validates the stored token, shows the login screen otherwise. */
export function AuthGate({ children }: { children: ReactNode }) {
  const [state, setState] = useState<'checking' | 'login' | 'ok'>(CONFIG.authMode === 'token' ? (getToken() ? 'checking' : 'login') : 'ok');
  const [admin, setAdmin] = useState<AdminIdentity | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    if (CONFIG.authMode !== 'token') return;
    const onExpired = () => {
      setAdmin(null);
      setNotice('Your session has expired. Please log in again.');
      setState('login');
    };
    window.addEventListener(AUTH_EVENT, onExpired);
    if (getToken()) {
      api
        .get<AdminIdentity>('/admin/auth/me')
        .then((a) => {
          setAdmin(a);
          setState('ok');
        })
        .catch(() => {
          setToken(null);
          setState('login');
        });
    }
    return () => window.removeEventListener(AUTH_EVENT, onExpired);
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post('/admin/auth/logout');
    } catch {
      /* token may already be invalid */
    }
    setToken(null);
    setAdmin(null);
    setNotice(null);
    setState('login');
  }, []);

  if (state === 'checking')
    return (
      <div className="sow-admin sow-login">
        <Spinner />
      </div>
    );
  if (state === 'login')
    return (
      <LoginScreen
        notice={notice}
        onLoggedIn={(a) => {
          setAdmin(a);
          setNotice(null);
          setState('ok');
        }}
      />
    );
  return <Ctx.Provider value={{ admin, logout }}>{children}</Ctx.Provider>;
}
