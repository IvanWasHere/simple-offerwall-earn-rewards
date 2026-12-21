import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { api } from '../api/client';
import type { Profile, UiPrefs } from '../api/types';
import { useAuth } from '../auth/AuthContext';

export type Theme = 'light' | 'dark';

export interface Prefs {
  theme: Theme;
  language: string;
  balance_animation: boolean;
  earn_sound: boolean;
  local_currency: boolean;
  /** Live feed of recent earnings under the header. */
  activity_bar: boolean;
}

const KEY = 'sow_prefs';
const DEFAULTS: Prefs = { theme: 'light', language: 'en', balance_animation: true, earn_sound: false, local_currency: false, activity_bar: true };

function normalize(p: UiPrefs | unknown[] | null | undefined): Partial<Prefs> {
  if (!p || Array.isArray(p) || typeof p !== 'object') return {};
  const out: Partial<Prefs> = {};
  if (p.theme === 'light' || p.theme === 'dark') out.theme = p.theme;
  if (typeof p.language === 'string') out.language = p.language;
  if (typeof p.balance_animation === 'boolean') out.balance_animation = p.balance_animation;
  if (typeof p.earn_sound === 'boolean') out.earn_sound = p.earn_sound;
  if (typeof p.local_currency === 'boolean') out.local_currency = p.local_currency;
  if (typeof p.activity_bar === 'boolean') out.activity_bar = p.activity_bar;
  return out;
}

function load(): Prefs {
  try {
    return { ...DEFAULTS, ...normalize(JSON.parse(localStorage.getItem(KEY) || '{}')) };
  } catch {
    return DEFAULTS;
  }
}

interface PrefsState {
  prefs: Prefs;
  /** Updates locally (localStorage) and, when logged in, PUT /me/profile {ui_prefs}. */
  setPrefs: (patch: Partial<Prefs>) => Promise<void>;
}

const Ctx = createContext<PrefsState | null>(null);

export function PrefsProvider({ children }: { children: ReactNode }) {
  const { me } = useAuth();
  const [prefs, setState] = useState<Prefs>(load);
  const userId = me?.id;

  // after login: server prefs win (theme follows the account across devices)
  useEffect(() => {
    if (!userId) return;
    let alive = true;
    api<Profile>('/me/profile')
      .then((p) => {
        if (!alive) return;
        const server = normalize(p.ui_prefs);
        if (Object.keys(server).length) {
          setState((cur) => {
            const next = { ...cur, ...server };
            try {
              localStorage.setItem(KEY, JSON.stringify(next));
            } catch {
              /* ignore */
            }
            return next;
          });
        }
      })
      .catch(() => undefined);
    return () => {
      alive = false;
    };
  }, [userId]);

  const setPrefs = useCallback(
    async (patch: Partial<Prefs>) => {
      setState((cur) => {
        const next = { ...cur, ...patch };
        try {
          localStorage.setItem(KEY, JSON.stringify(next));
        } catch {
          /* ignore */
        }
        return next;
      });
      if (userId) {
        await api('/me/profile', { method: 'PUT', body: { ui_prefs: patch } });
      }
    },
    [userId],
  );

  const value = useMemo(() => ({ prefs, setPrefs }), [prefs, setPrefs]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function usePrefs(): PrefsState {
  const c = useContext(Ctx);
  if (!c) throw new Error('usePrefs must be used inside PrefsProvider');
  return c;
}
