export type Num = number | string | null | undefined;

export function toNum(v: Num): number {
  if (v === null || v === undefined || v === '') return 0;
  const n = typeof v === 'number' ? v : parseFloat(v);
  return Number.isFinite(n) ? n : 0;
}

export function isBlank(v: unknown): boolean {
  return v === null || v === undefined || v === '';
}

export function money(v: Num, digits = 2): string {
  if (isBlank(v)) return '—';
  const n = toNum(v);
  const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: Math.max(digits, 2) });
  return (n < 0 ? '-$' : '$') + s;
}

export function money4(v: Num): string {
  if (isBlank(v)) return '—';
  const n = toNum(v);
  const abs = Math.abs(n);
  const digits = abs !== 0 && abs < 0.01 ? 4 : 2;
  return (n < 0 ? '-$' : '$') + abs.toLocaleString('en-US', { minimumFractionDigits: digits, maximumFractionDigits: 4 });
}

export function int(v: Num): string {
  if (isBlank(v)) return '—';
  return Math.round(toNum(v)).toLocaleString('en-US');
}

export function pct(v: Num, digits = 1): string {
  if (isBlank(v)) return '—';
  return toNum(v).toFixed(digits) + '%';
}

export function signedPct(v: number | null): string {
  if (v === null || v === undefined) return 'new';
  return (v > 0 ? '+' : '') + v.toFixed(1) + '%';
}

/** MySQL datetime "YYYY-MM-DD HH:MM:SS" (site time) → compact display. */
export function dt(v: string | null | undefined): string {
  if (!v) return '—';
  return v.length >= 16 ? v.slice(0, 16) : v;
}

export function parseMysql(v: string | null | undefined): Date | null {
  if (!v) return null;
  const d = new Date(v.replace(' ', 'T'));
  return isNaN(d.getTime()) ? null : d;
}

export function relAge(hours: number): string {
  if (hours < 1) return '<1h';
  if (hours < 48) return `${hours}h`;
  return `${Math.floor(hours / 24)}d ${hours % 24}h`;
}

export function truthy(v: unknown): boolean {
  return v === true || v === 1 || v === '1' || v === 'true';
}

export function shortHash(v: string | null | undefined, n = 12): string {
  if (!v) return '—';
  return v.length > n ? v.slice(0, n) + '…' : v;
}

export function isPlainObject(v: unknown): v is Record<string, unknown> {
  return !!v && typeof v === 'object' && !Array.isArray(v);
}

/** PHP encodes empty associative arrays as []; normalise to {}. */
export function asObject<T = unknown>(v: unknown): Record<string, T> {
  return isPlainObject(v) ? (v as Record<string, T>) : {};
}

export function safeUrl(v: string | null | undefined): string | undefined {
  if (!v) return undefined;
  return /^(https?:)?\/\//i.test(v) || v.startsWith('/') ? v : undefined;
}
