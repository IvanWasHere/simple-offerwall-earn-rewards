import { describe, expect, it } from 'vitest';
import { coinsToUsd, duration, flag, platformLabel, stripTags, toCoins } from './format';

describe('format helpers', () => {
  it('converts USD ↔ coins with the configured rate (default 100)', () => {
    expect(toCoins(1.234)).toBe(123);
    expect(toCoins(0)).toBe(0);
    expect(coinsToUsd(1530)).toBe(15.3);
    expect(coinsToUsd(1)).toBe(0.01);
  });
  it('formats countdowns', () => {
    expect(duration(4140)).toBe('1 hour 9 minutes');
    expect(duration(6 * 86400 + 3600)).toBe('6 days 1 hour');
    expect(duration(59)).toBe('59 seconds');
  });
  it('strips HTML (including script bodies) to text', () => {
    expect(stripTags('<b>Install</b> and play.<script>alert(1)</script> Go')).toBe('Install and play. Go');
  });
  it('builds flag emoji and platform labels', () => {
    expect(flag('de')).toBe('\u{1F1E9}\u{1F1EA}');
    expect(flag('x')).toBe('');
    expect(platformLabel('ios')).toBe('iOS');
    expect(platformLabel('android')).toBe('Android');
  });
});
