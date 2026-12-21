import { describe, expect, it } from 'vitest';
import type { Level } from '../api/types';
import { splitBrand } from './format';
import { buildTiers, tierWindow } from './tiers';

describe('splitBrand', () => {
  it('accents the last word or camel-case part', () => {
    expect(splitBrand('Survey Offerwall')).toEqual(['Survey ', 'Offerwall']);
    expect(splitBrand('MySite')).toEqual(['My', 'Site']);
    expect(splitBrand('Rewards')).toEqual(['Rewards', '']);
    expect(splitBrand('GPT')).toEqual(['GPT', '']);
  });
});

describe('tiers', () => {
  // level 3 with base 100: 900 XP reached, 1,600 needed for level 4
  const lvl: Level = { xp: 1300, level: 3, level_xp: 900, next_level_xp: 1600, xp_to_next: 300, progress: 0.57 };
  const levels = [{ level: 5, coins: 20 }, { level: 0, coins: 10 }, { level: 2, coins: 15 }];

  it('derives XP thresholds and progress between tiers', () => {
    const t = buildTiers(levels, lvl);
    expect(t.map((x) => x.xp)).toEqual([0, 400, 2500]);
    expect(t.map((x) => x.unlocked)).toEqual([true, true, false]);
    expect(t[2].xpLeft).toBe(1200);
    expect(t[2].progress).toBeCloseTo((1300 - 400) / 2100);
  });

  it('keeps the next tier inside the window', () => {
    const many = buildTiers([0, 1, 2, 3, 10, 20, 30].map((level) => ({ level, coins: level })), lvl);
    expect(tierWindow(many, 4).map((t) => t.level)).toEqual([1, 2, 3, 10]);
    expect(tierWindow(buildTiers(levels, lvl), 4).map((t) => t.level)).toEqual([2, 5]);
  });
});
