import { useRef, useState } from 'react';
import { api, errorMessage } from '../api/client';
import { isSafeUrl } from './format';

/** POST …/open → window.location = redirect_url (only URLs from the API). */
export function useOpenRedirect() {
  const [openingId, setOpeningId] = useState<string | number | null>(null);
  /** set when a survey was opened in another tab — the page reloads its list when focus returns */
  const openedInTab = useRef(false);
  const [error, setError] = useState<string | null>(null);

  /**
   * newTab: like the ayeT SDK, open the survey in a new tab. The tab is opened synchronously
   * (inside the click) so popup blockers allow it, then pointed at the URL once the API answers.
   */
  const open = async (id: string | number, path: string, query?: Record<string, string>, body?: unknown, newTab = false) => {
    setOpeningId(id);
    setError(null);
    const tab = newTab ? window.open('about:blank', '_blank') : null;
    try {
      const res = await api<{ redirect_url?: string }>(path, { method: 'POST', query, ...(body !== undefined ? { body } : {}) });
      if (!isSafeUrl(res?.redirect_url)) throw new Error('This link is not available right now. Please refresh and try again.');
      if (tab && !tab.closed) {
        tab.opener = null;
        tab.location.href = res.redirect_url;
        openedInTab.current = true;
        setOpeningId(null);
      } else {
        window.location.href = res.redirect_url;
      }
    } catch (e) {
      if (tab && !tab.closed) tab.close();
      setError(errorMessage(e));
      setOpeningId(null);
    }
  };
  return { open, openingId, error, openedInTab, clearError: () => setError(null) };
}
