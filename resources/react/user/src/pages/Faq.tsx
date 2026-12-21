import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Chevron, Icon, IconBox, SectionHead, type SolidName } from '../components/brand';
import { Empty } from '../components/ui';
import { config } from '../config';

const rate = () => `${config.usdToCurrency.toLocaleString()} ${config.currencyPlural.toLowerCase()} = $1.00`;

const ITEMS: { q: string; a: () => string }[] = [
  { q: 'How do I earn?', a: () => 'Pick a survey, a task or a partner wall and complete the task as described. When the partner confirms it, the coins land in your balance.' },
  { q: 'What are coins worth?', a: () => `Coins are our reward currency: ${rate()}. Your balance is always shown in coins with the dollar value next to it.` },
  { q: 'Why is my reward pending?', a: () => 'Some partners hold rewards for a short review period before confirming them. Pending coins move to your available balance automatically once confirmed.' },
  { q: "I completed a task but wasn't credited.", a: () => 'Partners can take up to 24 hours to report. If it still has not arrived, open a support ticket and attach the related entry so we can chase it.' },
  { q: 'How do withdrawals work?', a: () => 'Open your Wallet, choose PayPal, crypto or a gift card and enter the amount in coins. Requests are reviewed and usually processed within a few days.' },
  { q: 'Can I have more than one account?', a: () => 'No. One account per person and household. Duplicate accounts, VPNs and fake information lead to rewards being reversed and accounts closed.' },
  { q: 'How does the daily bonus work?', a: () => 'Claim once per day to build a streak. Each consecutive day raises your multiplier; your level raises the base amount.' },
];

const WAYS: { to: string; icon: SolidName; title: string; text: string }[] = [
  { to: '/offers', icon: 'tasks', title: 'Tasks', text: 'Try apps and games and get paid for every step' },
  { to: '/surveys', icon: 'survey', title: 'Surveys', text: 'Share your opinion and earn in minutes' },
  { to: '/rewards', icon: 'gift', title: 'Rewards', text: 'Daily bonuses, missions and level perks' },
  { to: '/affiliates', icon: 'affiliates', title: 'Affiliates', text: 'Invite friends and earn from what they make' },
];

export function FaqPage() {
  const [search, setSearch] = useState('');
  const q = search.trim().toLowerCase();
  const items = ITEMS.map((it) => ({ q: it.q, a: it.a() })).filter((it) => !q || `${it.q} ${it.a}`.toLowerCase().includes(q));
  return (
    <div className="sow-page">
      <section className="sow-helphero">
        <h1>
          Help <em>Center</em>
        </h1>
        <p className="sow-muted">From your first task to your first cashout: answers in one place</p>
        <label className="sow-search">
          <Icon name="search" size={19} />
          <span className="sow-sr-only">Search the help center</span>
          <input type="search" placeholder="How do withdrawals work?" value={search} onChange={(e) => setSearch(e.target.value)} />
        </label>
      </section>
      <section className="sow-band">
        <SectionHead title="Frequently asked questions" />
        {items.length === 0 ? (
          <div className="sow-panel">
            <Empty title="No answers found" icon="book">
              Try other words, or <Link to="/support" className="sow-link">contact support</Link>.
            </Empty>
          </div>
        ) : (
          <div className="sow-faq">
            {items.map((it) => (
              <details key={it.q} className="sow-faq__item">
                <summary>{it.q}</summary>
                <p>{it.a}</p>
              </details>
            ))}
          </div>
        )}
      </section>
      <section className="sow-band">
        <SectionHead title="Ways to earn" />
        <div className="sow-rowgrid">
          {WAYS.map((w) => (
            <Link key={w.to} to={w.to} className="sow-rowcard">
              <IconBox name={w.icon} />
              <span className="sow-rowcard__text">
                <strong>{w.title}</strong>
                <span className="sow-muted sow-small">{w.text}</span>
              </span>
              <Chevron dir="right" />
            </Link>
          ))}
        </div>
      </section>
      <div className="sow-panel sow-callout">
        <IconBox name="headset" size={48} />
        <div className="sow-callout__text">
          <h3>Still stuck?</h3>
          <p className="sow-muted">Open a ticket and we will look into it.</p>
        </div>
        <Link to="/support" className="sow-btn sow-btn--primary">
          Contact Support
        </Link>
      </div>
    </div>
  );
}
