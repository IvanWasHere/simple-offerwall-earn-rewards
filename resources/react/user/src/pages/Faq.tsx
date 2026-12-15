import { Link } from 'react-router-dom';
import { config } from '../config';

const rate = () => `${config.usdToCurrency.toLocaleString()} ${config.currencyPlural.toLowerCase()} = $1.00`;

const ITEMS: { q: string; a: () => string }[] = [
  { q: 'How do I earn?', a: () => 'Pick a survey, an offer or a partner wall and complete the task as described. When the partner confirms it, the coins land in your balance.' },
  { q: 'What are coins worth?', a: () => `Coins are our reward currency: ${rate()}. Your balance is always shown in coins with the dollar value next to it.` },
  { q: 'Why is my reward pending?', a: () => 'Some partners hold rewards for a short review period before confirming them. Pending coins move to your available balance automatically once confirmed.' },
  { q: "I completed an offer but wasn't credited.", a: () => 'Partners can take up to 24 hours to report. If it still has not arrived, open a support ticket and attach the related entry so we can chase it.' },
  { q: 'How do withdrawals work?', a: () => 'Go to Withdraw, choose PayPal, crypto or a gift card and enter the amount in coins. Requests are reviewed and usually processed within a few days.' },
  { q: 'Can I have more than one account?', a: () => 'No. One account per person and household. Duplicate accounts, VPNs and fake information lead to rewards being reversed and accounts closed.' },
  { q: 'How does the daily bonus work?', a: () => 'Claim once per day to build a streak. Each consecutive day raises your multiplier; your level raises the base amount.' },
];

export function FaqPage() {
  return (
    <div className="sow-page sow-narrow">
      <h1 className="sow-page__title">Frequently asked questions</h1>
      <div className="sow-faq">
        {ITEMS.map((it) => (
          <details key={it.q} className="sow-faq__item">
            <summary>{it.q}</summary>
            <p>{it.a()}</p>
          </details>
        ))}
      </div>
      <p className="sow-muted">
        Still stuck? <Link to="/support" className="sow-link">Contact support</Link>.
      </p>
    </div>
  );
}
