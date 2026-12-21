import { config } from '../config';

export function usd(n: number | null | undefined, digits = 2): string {
  const v = Number(n) || 0;
  return '$' + v.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

/** USD → coins (integer), coins = usd × usdToCurrency. */
export function toCoins(usdAmount: number | null | undefined): number {
  return Math.round((Number(usdAmount) || 0) * config.usdToCurrency);
}

/** Coins → USD rounded to cents. */
export function coinsToUsd(c: number | null | undefined): number {
  return Math.round(((Number(c) || 0) / config.usdToCurrency) * 100) / 100;
}

export function num(n: number | null | undefined, digits = 0): string {
  return (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: digits });
}

/** "1,234 Coins" from a USD amount. */
export function coins(usdAmount: number | null | undefined): string {
  const c = toCoins(usdAmount);
  const label = c === 1 ? config.currencySingular : config.currencyPlural;
  return `${num(c)} ${label}`;
}

/** "1 hour 9 minutes" / "6 days 1 hour" */
export function duration(totalSec: number): string {
  const s = Math.max(0, Math.floor(totalSec));
  const d = Math.floor(s / 86400);
  const h = Math.floor((s % 86400) / 3600);
  const m = Math.floor((s % 3600) / 60);
  const part = (n: number, u: string) => `${n} ${u}${n === 1 ? '' : 's'}`;
  if (d > 0) return h > 0 ? `${part(d, 'day')} ${part(h, 'hour')}` : part(d, 'day');
  if (h > 0) return `${part(h, 'hour')} ${part(m, 'minute')}`;
  if (m > 0) return part(m, 'minute');
  return part(s % 60, 'second');
}

/** "5 months ago" */
export function timeAgo(s: string | null | undefined): string {
  const d = parseDate(s);
  if (!d) return '';
  const sec = Math.max(0, (Date.now() - d.getTime()) / 1000);
  const units: [number, string][] = [
    [31536000, 'year'],
    [2592000, 'month'],
    [86400, 'day'],
    [3600, 'hour'],
    [60, 'minute'],
  ];
  for (const [u, name] of units) {
    const v = Math.floor(sec / u);
    if (v >= 1) return `${v} ${name}${v === 1 ? '' : 's'} ago`;
  }
  return 'just now';
}

/** ISO-3166 alpha-2 → flag emoji. */
export function flag(code: string | null | undefined): string {
  if (!code || !/^[A-Za-z]{2}$/.test(code)) return '';
  return String.fromCodePoint(...code.toUpperCase().split('').map((c) => 0x1f1e6 + c.charCodeAt(0) - 65));
}

/** MySQL "YYYY-MM-DD HH:MM:SS" (site local time) → Date. */
export function parseDate(s: string | null | undefined): Date | null {
  if (!s) return null;
  const d = new Date(s.includes('T') ? s : s.replace(' ', 'T'));
  return isNaN(d.getTime()) ? null : d;
}

export function formatDate(s: string | null | undefined): string {
  const d = parseDate(s);
  if (!d) return '';
  return d.toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function relativeTime(s: string | null | undefined, now: number = Date.now()): string {
  const d = parseDate(s);
  if (!d) return '';
  const sec = Math.round((now - d.getTime()) / 1000);
  if (sec < 45) return 'just now';
  const min = Math.round(sec / 60);
  if (min < 60) return `${min}m ago`;
  const h = Math.round(min / 60);
  if (h < 24) return `${h}h ago`;
  const days = Math.round(h / 24);
  if (days < 7) return `${days}d ago`;
  return d.toLocaleDateString();
}

/** Server HTML → plain text (never rendered as HTML, §16). */
export function stripTags(html: string | null | undefined): string {
  if (!html) return '';
  let text = String(html);
  if (typeof DOMParser !== 'undefined') {
    try {
      const doc = new DOMParser().parseFromString(text, 'text/html');
      doc.querySelectorAll('script,style,noscript,template').forEach((n) => n.remove());
      text = doc.body.textContent || '';
    } catch {
      text = text.replace(/<[^>]*>/g, ' ');
    }
  } else {
    text = text.replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]*>/g, ' ');
  }
  return text.replace(/\s+/g, ' ').trim();
}

export function humanize(s: string | null | undefined): string {
  if (!s) return '';
  return s.replace(/[_-]+/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
}

/** Only follow http(s) URLs returned by the API. */
export function isSafeUrl(url: unknown): url is string {
  if (typeof url !== 'string' || !url) return false;
  try {
    const u = new URL(url, window.location.href);
    return u.protocol === 'https:' || u.protocol === 'http:';
  } catch {
    return false;
  }
}

/** "android" → "Android", "ios" → "iOS" */
export function platformLabel(p: string): string {
  const l = String(p).toLowerCase();
  if (l === 'ios') return 'iOS';
  return humanize(l);
}

/** Two-tone wordmark: the last word ("My Site") or camel-case part ("MySite") is the accent; a single plain word has none. */
export function splitBrand(name: string): [string, string] {
  const s = name.trim();
  const space = s.lastIndexOf(' ');
  if (space > 0) return [s.slice(0, space + 1), s.slice(space + 1)];
  const camel = /^(.*[a-z0-9])([A-Z][^A-Z]*)$/.exec(s);
  return camel ? [camel[1], camel[2]] : [s, ''];
}
