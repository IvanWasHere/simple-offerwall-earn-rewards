import { useEffect, useState } from 'react';
import { api } from '../api/client';
import type { LiveItem } from '../api/types';
import { Avatar, Coin } from '../components/brand';
import { humanize, num } from '../lib/format';

const POLL_MS = 30000;

/** Strip of the latest earnings across the site (public feed); hidden while there is nothing to show. */
export function LiveTicker() {
  const [items, setItems] = useState<LiveItem[]>([]);
  useEffect(() => {
    let alive = true;
    const load = () => {
      if (document.visibilityState !== 'visible') return;
      api<LiveItem[]>('/live-feed', { query: { limit: 12 } }).then(
        (d) => alive && Array.isArray(d) && setItems(d),
        () => undefined,
      );
    };
    load();
    const t = window.setInterval(load, POLL_MS);
    return () => {
      alive = false;
      window.clearInterval(t);
    };
  }, []);
  if (!items.length) return null;
  return (
    <ul className="sow-ticker" aria-label="Latest earnings">
      {items.map((i) => (
        <li key={i.id} className="sow-tick">
          <Avatar initial={i.initial || i.name} color={i.avatar_color} size={34} />
          <span className="sow-tick__text">
            <strong>{i.name}</strong>
            <span>{humanize(i.source)}</span>
          </span>
          <span className="sow-tick__coins">
            <Coin size={14} /> {num(i.coins)}
          </span>
        </li>
      ))}
    </ul>
  );
}
