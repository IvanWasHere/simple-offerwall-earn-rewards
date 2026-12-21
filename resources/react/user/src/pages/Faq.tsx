import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Chevron, Icon, IconBox, SectionHead, type SolidName } from '../components/brand';
import { Empty } from '../components/ui';
import { config } from '../config';
import { num, stripTags } from '../lib/format';

const rate = () => `${num(config.usdToCurrency)} ${config.currencyPlural.toLowerCase()} = $1.00`;

/** Fill in {currency} and {rate}; a sentence that starts with {currency} gets the capitalised name. */
export function fillFaq(text: string): string {
  return text
    .replace(/(^|[.!?]\s+|<p>|<li>)\{currency\}/g, (_, pre: string) => pre + config.currencyPlural)
    .replace(/\{currency\}/g, config.currencyPlural.toLowerCase())
    .replace(/\{rate\}/g, rate());
}

const WAYS: { to: string; icon: SolidName; title: string; text: string }[] = [
  { to: '/offers', icon: 'tasks', title: 'Tasks', text: 'Try apps and games and get paid for every step' },
  { to: '/surveys', icon: 'survey', title: 'Surveys', text: 'Share your opinion and earn in minutes' },
  { to: '/rewards', icon: 'gift', title: 'Rewards', text: 'Daily bonuses, missions and level perks' },
  { to: '/affiliates', icon: 'affiliates', title: 'Affiliates', text: 'Invite friends and earn from what they make' },
];

export function FaqPage() {
  const [search, setSearch] = useState('');
  const q = search.trim().toLowerCase();
  const items = config.faq
    .map((f) => ({ q: fillFaq(f.question), a: fillFaq(f.answer) }))
    .filter((it) => !q || `${it.q} ${stripTags(it.a)}`.toLowerCase().includes(q));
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
            <Empty title={config.faq.length ? 'No answers found' : 'No questions yet'} icon="book">
              {config.faq.length ? 'Try other words, or ' : 'Have a question? '}
              <Link to="/support" className="sow-link">
                Contact support
              </Link>
              .
            </Empty>
          </div>
        ) : (
          <div className="sow-faq">
            {items.map((it) => (
              <details key={it.q} className="sow-faq__item">
                <summary>{it.q}</summary>
                {/* admin-written answer, sanitized with wp_kses on save and again on output (Settings::sanitizeFaq) */}
                <div className="sow-faq__a" dangerouslySetInnerHTML={{ __html: it.a }} />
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
