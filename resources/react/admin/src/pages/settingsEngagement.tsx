import { useState, type ReactNode } from 'react';
import { api } from '../api';
import { useAsync } from '../hooks';
import type { NetworksIndex, SettingsData } from '../types';
import { asObject, int, isPlainObject } from '../format';
import { ImagePreview } from '../components/ImagePreview';
import { MediaPicker } from '../components/MediaPicker';
import { Alert, Card, Field, Toggle } from '../components/ui';

type Setter = (k: string, v: unknown) => void;
type NumCell = number | '';

const QUEST_GOALS = ['earn_coins', 'complete_surveys', 'complete_offers', 'distinct_walls', 'earn_on_network'];
const QUEST_CTAS = ['offers', 'surveys', 'earn'];
const KEY_RE = /^[A-Za-z0-9_-]+$/;

export interface Quest {
  key: string;
  period: 'daily' | 'weekly' | string;
  goal: string;
  target: NumCell;
  reward_coins: NumCell;
  title: string;
  cta: string;
  network?: string;
}

const toCell = (s: string): NumCell => (s === '' ? '' : Number(s));
const cellStr = (v: unknown) => (v === '' || v === null || v === undefined ? '' : String(v));
const numArr = (v: unknown): NumCell[] => (Array.isArray(v) ? v.map((x) => (x === '' ? '' : Number(x))) : []);
const sum = (a: NumCell[]) => a.reduce<number>((t, x) => t + (typeof x === 'number' && Number.isFinite(x) ? x : 0), 0);

/** Row of number inputs with add/remove (multipliers, prize ladders). */
function NumRow({ value, onChange, label, step = '1', addValue = 0 }: { value: NumCell[]; onChange: (v: NumCell[]) => void; label: (i: number) => string; step?: string; addValue?: number }) {
  return (
    <div className="sow-numrow">
      {value.map((v, i) => (
        <label key={i} className="sow-numrow__cell">
          <span className="sow-numrow__label">{label(i)}</span>
          <input type="number" step={step} min={0} value={cellStr(v)} onChange={(e) => onChange(value.map((x, j) => (j === i ? toCell(e.target.value) : x)))} />
          <button type="button" className="sow-numrow__x" title="Remove" onClick={() => onChange(value.filter((_, j) => j !== i))}>
            ×
          </button>
        </label>
      ))}
      <button type="button" className="sow-btn sow-btn--xs" onClick={() => onChange([...value, value.length ? (value[value.length - 1] === '' ? addValue : value[value.length - 1]) : addValue])}>
        + Add
      </button>
    </div>
  );
}

function ImageRows({ rows, value, onChange }: { rows: { key: string; label: ReactNode }[]; value: Record<string, string>; onChange: (v: Record<string, string>) => void }) {
  const [picking, setPicking] = useState<string | null>(null);
  return (
    <div className="sow-imgrows">
      {rows.map((r) => {
        const url = value[r.key] || '';
        return (
          <div key={r.key} className="sow-imgrow">
            <span className="sow-imgrow__label">{r.label}</span>
            <ImagePreview url={url} />
            <input type="text" placeholder="https://…/logo.png" aria-label={`Image URL: ${typeof r.label === 'string' ? r.label : r.key}`} value={url} onChange={(e) => onChange({ ...value, [r.key]: e.target.value })} />
            <button type="button" className="sow-btn" onClick={() => setPicking(r.key)}>
              Media library
            </button>
            {url ? (
              <button type="button" className="sow-btn sow-btn--ghost" title="Remove image" onClick={() => onChange({ ...value, [r.key]: '' })}>
                Remove
              </button>
            ) : (
              <span />
            )}
          </div>
        );
      })}
      <MediaPicker
        open={picking !== null}
        onClose={() => setPicking(null)}
        onSelect={(m) => {
          if (picking !== null) onChange({ ...value, [picking]: m.url });
          setPicking(null);
        }}
      />
    </div>
  );
}

export function validateQuests(v: unknown): string[] {
  const errs: string[] = [];
  if (!Array.isArray(v)) return ['quests must be a list'];
  const seen = new Set<string>();
  (v as Quest[]).forEach((q, i) => {
    const n = `Quest ${i + 1}`;
    if (!q.key || !KEY_RE.test(q.key)) errs.push(`${n}: key must match A–Z, 0–9, _ or -`);
    else if (seen.has(q.key)) errs.push(`${n}: duplicate key "${q.key}"`);
    seen.add(q.key);
    if (!q.title || !q.title.trim()) errs.push(`${n}: title is required`);
    if (!(typeof q.target === 'number' && q.target > 0)) errs.push(`${n}: target must be > 0`);
    if (!(typeof q.reward_coins === 'number' && q.reward_coins >= 0)) errs.push(`${n}: reward must be ≥ 0`);
    if (q.goal === 'earn_on_network' && !q.network) errs.push(`${n}: choose a network`);
  });
  return errs;
}

/** Normalise engagement values before PUT (drop blank cells, strip unused props). */
export function cleanEngagementValue(k: string, v: unknown): unknown {
  const clean = (a: unknown) => numArr(a).filter((x): x is number => typeof x === 'number' && Number.isFinite(x));
  switch (k) {
    case 'daily_bonus_multipliers':
      return clean(v);
    case 'leaderboard_prizes': {
      const o = asObject<unknown>(v);
      const out: Record<string, Record<string, number[]>> = {};
      for (const b of ['surveys', 'offers']) {
        const p = asObject<unknown>(o[b]);
        out[b] = { daily: clean(p.daily), monthly: clean(p.monthly) };
      }
      return out;
    }
    case 'daily_bonus_base_by_level':
      return Object.fromEntries(Object.entries(asObject<NumCell>(v)).filter(([kk, n]) => kk.trim() !== '' && n !== '').map(([kk, n]) => [kk.trim(), n]));
    case 'gift_card_brand_images':
    case 'payout_method_images':
      return Object.fromEntries(Object.entries(asObject<string>(v)).filter(([, u]) => (u || '').trim() !== '').map(([kk, u]) => [kk, u.trim()]));
    case 'quests':
      return (Array.isArray(v) ? (v as Quest[]) : []).map((q) => {
        const o: Quest = { key: q.key.trim(), period: q.period, goal: q.goal, target: q.target, reward_coins: q.reward_coins, title: q.title.trim(), cta: q.cta };
        if (q.goal === 'earn_on_network' && q.network) o.network = q.network;
        return o;
      });
  }
  return v;
}

export const ENGAGEMENT_KEYS = ['daily_bonus_multipliers', 'leaderboard_prizes', 'daily_bonus_base_by_level', 'gift_card_brand_images', 'payout_method_images', 'quests'];

export function Engagement({ d, set }: { d: SettingsData; set: Setter }) {
  const networks = useAsync(() => api.get<NetworksIndex>('/admin/networks'), []);
  const netCodes = (networks.data?.networks || []).map((n) => n.code);
  const rate = Number(d.usd_to_currency_rate) || 0;
  const coinHint = `1 USD = ${rate.toLocaleString()} coins`;
  const b = (k: string) => !!d[k];
  const n = (k: string) => cellStr(d[k]);
  const numIn = (k: string, attrs: { min?: number; max?: number; step?: string } = {}) => (
    <input type="number" min={attrs.min} max={attrs.max} step={attrs.step || '1'} value={n(k)} onChange={(e) => set(k, toCell(e.target.value))} />
  );

  // daily bonus by level: ordered rows
  const byLevel = Object.entries(asObject<NumCell>(d.daily_bonus_base_by_level));
  const emitLevels = (rows: [string, NumCell][]) => set('daily_bonus_base_by_level', Object.fromEntries(rows));

  const quests: Quest[] = Array.isArray(d.quests) ? (d.quests as Quest[]) : [];
  const setQuest = (i: number, patch: Partial<Quest>) => set('quests', quests.map((q, j) => (j === i ? { ...q, ...patch } : q)));
  const questErrors = validateQuests(quests);

  const prizes = isPlainObject(d.leaderboard_prizes) ? (d.leaderboard_prizes as Record<string, unknown>) : {};
  const setPrize = (board: string, period: string, arr: NumCell[]) => {
    const cur = asObject<unknown>(prizes[board]);
    set('leaderboard_prizes', { ...prizes, [board]: { ...cur, [period]: arr } });
  };

  const brands = asObject<string>(d.gift_card_brands);
  const brandImages = asObject<string>(d.gift_card_brand_images);
  const cryptos = asObject<string>(d.crypto_currencies);
  const methodImages = asObject<string>(d.payout_method_images);
  const brandRows = Object.entries(brands).map(([k, l]) => ({ key: k, label: <>{l} <code className="sow-small">{k}</code></> }));
  const methodRows = [
    { key: 'paypal', label: <>PayPal <code className="sow-small">paypal</code></> },
    ...Object.entries(cryptos).map(([k, l]) => ({ key: `crypto:${k}`, label: <>{l} <code className="sow-small">crypto:{k}</code></> })),
  ];
  // keep image keys that no longer match a brand/method visible so they can be cleared
  Object.keys(brandImages).forEach((k) => !brands[k] && brandRows.push({ key: k, label: <><span className="sow-muted">unknown brand</span> <code className="sow-small">{k}</code></> }));
  Object.keys(methodImages).forEach((k) => !methodRows.some((r) => r.key === k) && methodRows.push({ key: k, label: <><span className="sow-muted">unknown method</span> <code className="sow-small">{k}</code></> }));

  return (
    <div className="sow-stack">
      <Alert tone="info">All rewards below are in coins (display currency): {coinHint}.</Alert>

      <Card title="Live feed & referrals">
        <div className="sow-form-grid">
          <div className="sow-field">
            <Toggle checked={b('live_feed_enabled')} onChange={(v) => set('live_feed_enabled', v)} label="Show the live earnings feed in the portal" />
          </div>
          <Field label="Referral commission %" hint="0–100 % of what referred users earn">
            {numIn('referral_commission_pct', { min: 0, max: 100, step: 'any' })}
          </Field>
          <Field label="Referral welcome bonus (coins)" hint={coinHint}>
            {numIn('referral_welcome_coins', { min: 0 })}
          </Field>
        </div>
      </Card>

      <Card title="Daily bonus & levels">
        <div className="sow-form-grid">
          <div className="sow-field">
            <Toggle checked={b('daily_bonus_enabled')} onChange={(v) => set('daily_bonus_enabled', v)} label="Daily bonus enabled" />
          </div>
          <Field label="Min. coins earned in last 30 days" hint="Users below this can't claim the daily bonus">
            {numIn('daily_bonus_min_earned_coins_30d', { min: 0 })}
          </Field>
          <Field label="XP level base" hint="Level n needs base × n² XP; 1 XP per coin earned">
            {numIn('xp_level_base', { min: 1 })}
          </Field>
        </div>
        <h4>Streak multipliers</h4>
        <p className="sow-small sow-muted">Day 1, day 2, … of a claim streak. The last value applies to all later days.</p>
        <NumRow value={numArr(d.daily_bonus_multipliers)} onChange={(v) => set('daily_bonus_multipliers', v)} label={(i) => `Day ${i + 1}`} step="0.1" addValue={1} />
        <h4>Base bonus by level</h4>
        <p className="sow-small sow-muted">From this level up the base daily bonus is N coins (the highest matching level wins).</p>
        <div className="sow-kl">
          {byLevel.map(([lvl, coins], i) => (
            <div key={i} className="sow-row">
              <span className="sow-small sow-muted">Level ≥</span>
              <input type="number" min={0} step={1} className="sow-input-sm" value={lvl} onChange={(e) => emitLevels(byLevel.map((r, j) => (j === i ? [e.target.value, r[1]] : r)))} />
              <span className="sow-small sow-muted">→</span>
              <input type="number" min={0} step={1} className="sow-input-sm" value={cellStr(coins)} onChange={(e) => emitLevels(byLevel.map((r, j) => (j === i ? [r[0], toCell(e.target.value)] : r)))} />
              <span className="sow-small sow-muted">coins</span>
              <button className="sow-btn sow-btn--xs" onClick={() => emitLevels(byLevel.filter((_, j) => j !== i))}>
                Remove
              </button>
            </div>
          ))}
          <button className="sow-btn sow-btn--xs" onClick={() => emitLevels([...byLevel, ['', '']])}>
            + Add level
          </button>
        </div>
      </Card>

      <Card title="Quests">
        <div className="sow-field">
          <Toggle checked={b('quests_enabled')} onChange={(v) => set('quests_enabled', v)} label="Quests enabled" />
        </div>
        <div className="sow-table-wrap">
          <table className="sow-table sow-table--compact sow-questtable">
            <thead>
              <tr>
                <th>Key</th>
                <th>Title</th>
                <th>Period</th>
                <th>Goal</th>
                <th>Network</th>
                <th>Target</th>
                <th>Reward (coins)</th>
                <th>Button</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {quests.length === 0 && (
                <tr>
                  <td colSpan={9} className="sow-table__empty">
                    No quests.
                  </td>
                </tr>
              )}
              {quests.map((q, i) => {
                const dupe = quests.findIndex((x) => x.key === q.key) !== i;
                const badKey = !q.key || !KEY_RE.test(q.key) || dupe;
                return (
                  <tr key={i}>
                    <td>
                      <input type="text" className={`sow-mono${badKey ? ' is-invalid' : ''}`} value={q.key} onChange={(e) => setQuest(i, { key: e.target.value })} />
                    </td>
                    <td>
                      <input type="text" value={q.title} onChange={(e) => setQuest(i, { title: e.target.value })} />
                    </td>
                    <td>
                      <select value={q.period} onChange={(e) => setQuest(i, { period: e.target.value })}>
                        <option value="daily">daily</option>
                        <option value="weekly">weekly</option>
                      </select>
                    </td>
                    <td>
                      <select value={q.goal} onChange={(e) => setQuest(i, { goal: e.target.value })}>
                        {QUEST_GOALS.map((g) => (
                          <option key={g}>{g}</option>
                        ))}
                      </select>
                    </td>
                    <td>
                      {q.goal === 'earn_on_network' ? (
                        <select value={q.network || ''} onChange={(e) => setQuest(i, { network: e.target.value })}>
                          <option value="">— choose —</option>
                          {[...new Set([...netCodes, ...(q.network ? [q.network] : [])])].map((c) => (
                            <option key={c}>{c}</option>
                          ))}
                        </select>
                      ) : (
                        <span className="sow-muted">—</span>
                      )}
                    </td>
                    <td>
                      <input type="number" min={1} className="sow-input-xs" value={cellStr(q.target)} onChange={(e) => setQuest(i, { target: toCell(e.target.value) })} />
                    </td>
                    <td>
                      <input type="number" min={0} className="sow-input-xs" value={cellStr(q.reward_coins)} onChange={(e) => setQuest(i, { reward_coins: toCell(e.target.value) })} />
                    </td>
                    <td>
                      <select value={q.cta} onChange={(e) => setQuest(i, { cta: e.target.value })}>
                        {QUEST_CTAS.map((c) => (
                          <option key={c}>{c}</option>
                        ))}
                      </select>
                    </td>
                    <td>
                      <button className="sow-btn sow-btn--xs" onClick={() => set('quests', quests.filter((_, j) => j !== i))}>
                        Remove
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <div className="sow-row" style={{ marginTop: 8 }}>
          <button className="sow-btn sow-btn--xs" onClick={() => set('quests', [...quests, { key: `quest_${quests.length + 1}`, period: 'daily', goal: 'earn_coins', target: 100, reward_coins: 25, title: '', cta: 'offers' }])}>
            + Add quest
          </button>
        </div>
        {questErrors.length > 0 && <Alert tone="warning">{questErrors.join(' · ')}</Alert>}
      </Card>

      <Card title="Leaderboard">
        <div className="sow-form-grid">
          <div className="sow-field">
            <Toggle checked={b('leaderboard_enabled')} onChange={(v) => set('leaderboard_enabled', v)} label="Leaderboard enabled" />
          </div>
          <Field label="Leaderboard size" hint="3–100 ranks shown">
            {numIn('leaderboard_size', { min: 3, max: 100 })}
          </Field>
          <div className="sow-field">
            <Toggle checked={b('leaderboard_prizes_enabled')} onChange={(v) => set('leaderboard_prizes_enabled', v)} label="Pay leaderboard prizes" />
          </div>
        </div>
        {b('leaderboard_prizes_enabled') && <Alert tone="warning">Prizes are paid automatically in coins to the top ranks at the end of each day / month.</Alert>}
        <h4>Prizes (coins per rank)</h4>
        {(['surveys', 'offers'] as const).map((board) =>
          (['daily', 'monthly'] as const).map((period) => {
            const arr = numArr(asObject<unknown>(prizes[board])[period]);
            return (
              <div key={`${board}-${period}`} className="sow-prizerow">
                <div className="sow-prizerow__head">
                  <strong>
                    {board} · {period}
                  </strong>
                  <span className="sow-muted sow-small">
                    total {int(sum(arr))} coins{rate ? ` ≈ $${(sum(arr) / rate).toFixed(2)}` : ''}
                  </span>
                </div>
                <NumRow value={arr} onChange={(v) => setPrize(board, period, v)} label={(i) => `#${i + 1}`} />
              </div>
            );
          }),
        )}
      </Card>

      <div className="sow-grid sow-grid--2">
        <Card title="Gift card brand images">
          <ImageRows rows={brandRows} value={brandImages} onChange={(v) => set('gift_card_brand_images', v)} />
          <p className="sow-small sow-muted">Brands come from Settings → Payouts.</p>
        </Card>
        <Card title="Payout method images">
          <ImageRows rows={methodRows} value={methodImages} onChange={(v) => set('payout_method_images', v)} />
        </Card>
      </div>
    </div>
  );
}
