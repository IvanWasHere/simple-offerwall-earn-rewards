import { useEffect, useRef, useState } from 'react';
import { useAuth } from '../auth/AuthContext';
import { fetchSurveys } from './surveyCache';
import { useAsync } from './useAsync';
import { useOpenRedirect } from './useOpen';

/** Survey list + opener. Like the ayeT SDK, the list reloads when the user returns from a survey opened in another tab. */
export function useSurveyList(query: Record<string, string | number>) {
  const { me } = useAuth();
  const [nonce, setNonce] = useState(0);
  const force = useRef(false);
  const list = useAsync(() => {
    const f = force.current;
    force.current = false;
    return fetchSurveys(me?.id ?? 0, query, f);
  }, [me?.id, nonce, JSON.stringify(query)]);
  const opener = useOpenRedirect();
  const refresh = () => {
    force.current = true;
    setNonce((n) => n + 1);
  };

  const { openedInTab } = opener;
  useEffect(() => {
    const onFocus = () => {
      if (openedInTab.current) {
        openedInTab.current = false;
        force.current = true;
        setNonce((n) => n + 1);
      }
    };
    window.addEventListener('focus', onFocus);
    return () => window.removeEventListener('focus', onFocus);
  }, [openedInTab]);

  return { ...list, refresh, opener };
}
