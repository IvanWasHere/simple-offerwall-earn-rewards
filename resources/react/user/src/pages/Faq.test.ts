import { describe, expect, it } from 'vitest';
import { fillFaq } from './Faq';

// default config: Coins, 100 per $1
describe('fillFaq', () => {
  it('fills the currency name and rate', () => {
    expect(fillFaq('{currency} are our reward currency: {rate}.')).toBe('Coins are our reward currency: 100 coins = $1.00.');
    expect(fillFaq('Pending {currency} move. {currency} land here.')).toBe('Pending coins move. Coins land here.');
    expect(fillFaq('<p>{currency} pay</p>')).toBe('<p>Coins pay</p>');
    expect(fillFaq('No placeholders')).toBe('No placeholders');
  });
});
