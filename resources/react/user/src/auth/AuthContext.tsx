import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api, clearToken, getToken, onUnauthorized, setToken } from '../api/client';
import type { AuthResponse, Me } from '../api/types';
import { config } from '../config';
import { getFingerprint, getRecaptchaToken } from '../lib/fingerprint';

export type AuthMode = 'login' | 'register';

interface AuthState {
  me: Me | null;
  /** True until the first /me check finishes (only when a token exists). */
  booting: boolean;
  authModal: AuthMode | null;
  sessionExpired: boolean;
  openAuth: (mode: AuthMode) => void;
  closeAuth: () => void;
  refreshMe: () => Promise<Me | null>;
  login: (email: string, password: string, remember: boolean) => Promise<void>;
  register: (email: string, password: string, remember: boolean, displayName?: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthState | null>(null);

export const REF_KEY = 'sow_ref';

export function readRef(): string {
  try {
    return localStorage.getItem(REF_KEY) || '';
  } catch {
    return '';
  }
}

export function saveRef(code: string): void {
  try {
    localStorage.setItem(REF_KEY, code);
  } catch {
    /* storage unavailable */
  }
}

function clearRef(): void {
  try {
    localStorage.removeItem(REF_KEY);
  } catch {
    /* storage unavailable */
  }
}

function language(): string {
  return (navigator.languages && navigator.languages[0]) || navigator.language || 'en';
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [me, setMe] = useState<Me | null>(null);
  const [booting, setBooting] = useState<boolean>(() => !!getToken());
  const [authModal, setAuthModal] = useState<AuthMode | null>(null);
  const [sessionExpired, setSessionExpired] = useState(false);

  const refreshMe = useCallback(async () => {
    if (!getToken()) {
      setMe(null);
      return null;
    }
    try {
      const m = await api<Me>('/me');
      setMe(m);
      return m;
    } catch {
      return null;
    }
  }, []);

  useEffect(() => {
    let alive = true;
    if (getToken()) {
      refreshMe().finally(() => alive && setBooting(false));
    }
    const off = onUnauthorized(() => {
      setMe((prev) => {
        if (prev) setSessionExpired(true);
        return null;
      });
      setAuthModal('login');
    });
    return () => {
      alive = false;
      off();
    };
  }, [refreshMe]);

  // keep the balance fresh while the tab is visible
  const loggedIn = !!me;
  useEffect(() => {
    if (!loggedIn) return;
    const t = window.setInterval(() => {
      if (document.visibilityState === 'visible') refreshMe();
    }, 60000);
    return () => window.clearInterval(t);
  }, [loggedIn, refreshMe]);

  const finishAuth = useCallback(
    async (res: AuthResponse, remember: boolean) => {
      setToken(res.token, remember);
      setSessionExpired(false);
      setAuthModal(null);
      await refreshMe();
    },
    [refreshMe],
  );

  const login = useCallback(
    async (email: string, password: string, remember: boolean) => {
      const fingerprint = await getFingerprint();
      const res = await api<AuthResponse>('/auth/login', {
        method: 'POST',
        body: { email, password, fingerprint, client_hints: fingerprint.client_hints, language: language() },
        silent401: true,
      });
      await finishAuth(res, remember);
    },
    [finishAuth],
  );

  const register = useCallback(
    async (email: string, password: string, remember: boolean, displayName?: string) => {
      const fingerprint = await getFingerprint();
      const ref = readRef();
      const recaptcha_token = config.recaptchaSiteKey ? await getRecaptchaToken(config.recaptchaSiteKey, 'signup') : undefined;
      const res = await api<AuthResponse>('/auth/register', {
        method: 'POST',
        body: {
          email,
          password,
          fingerprint,
          client_hints: fingerprint.client_hints,
          language: language(),
          recaptcha_token,
          ref: ref || undefined,
          display_name: displayName?.trim() || undefined,
        },
        silent401: true,
      });
      await finishAuth(res, remember);
      clearRef();
    },
    [finishAuth],
  );

  const logout = useCallback(async () => {
    try {
      await api('/auth/logout', { method: 'POST', silent401: true });
    } catch {
      /* token already invalid — nothing to do */
    }
    clearToken();
    setMe(null);
  }, []);

  const value = useMemo<AuthState>(
    () => ({
      me,
      booting,
      authModal,
      sessionExpired,
      openAuth: (mode) => setAuthModal(mode),
      closeAuth: () => setAuthModal(null),
      refreshMe,
      login,
      register,
      logout,
    }),
    [me, booting, authModal, sessionExpired, refreshMe, login, register, logout],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside AuthProvider');
  return ctx;
}
