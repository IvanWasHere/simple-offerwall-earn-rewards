import type { Level } from '../api/types';

export interface Tier {
  level: number;
  /** base daily bonus unlocked at this level */
  coins: number;
  /** total XP needed */
  xp: number;
  xpLeft: number;
  unlocked: boolean;
  /** 0–1, from the previous tier to this one */
  progress: number;
}

/** Level tiers with their XP thresholds. Mirrors LevelService: level n needs base × n² XP. */
export function buildTiers(levels: { level: number; coins: number }[], current: Level): Tier[] {
  const base = current.next_level_xp / Math.pow(current.level + 1, 2);
  let from = 0;
  return [...levels]
    .sort((a, b) => a.level - b.level)
    .map((l) => {
      const xp = Math.round(base * l.level * l.level);
      const unlocked = current.level >= l.level;
      const span = xp - from;
      const progress = unlocked ? 1 : span > 0 ? Math.max(0, Math.min(1, (current.xp - from) / span)) : 0;
      from = xp;
      return { ...l, xp, xpLeft: Math.max(0, xp - current.xp), unlocked, progress };
    });
}

/** Up to `size` tiers above level 0 that include the next one to unlock. */
export function tierWindow(tiers: Tier[], size = 4): Tier[] {
  const list = tiers.filter((t) => t.level > 0);
  const next = list.findIndex((t) => !t.unlocked);
  const end = next < 0 ? list.length : Math.max(size, next + 1);
  return list.slice(Math.max(0, end - size), end);
}
