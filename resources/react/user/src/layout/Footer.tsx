import type { CSSProperties } from 'react';
import { Link } from 'react-router-dom';
import { Wordmark } from '../components/brand';
import { config } from '../config';

export function Footer() {
  const links = config.footerLinks;
  return (
    <footer className="sow-footer">
      <div className="sow-footer__inner">
        <div className="sow-footer__brand">
          <Wordmark />
          <p className="sow-footer__tag">Get rewarded for your time: surveys, apps and games that pay out in {config.currencyPlural.toLowerCase()}.</p>
        </div>
        <nav className="sow-footer__cols" aria-label="Footer" style={{ '--sow-footer-cols': links.length ? 4 : 3 } as CSSProperties}>
          <div>
            <h3>Explore</h3>
            <Link to="/">Earn</Link>
            <Link to="/offers">Offers</Link>
            <Link to="/surveys">Surveys</Link>
            <Link to="/withdraw">Withdraw</Link>
          </div>
          <div>
            <h3>Bonus</h3>
            <Link to="/leaderboard">Leaderboard</Link>
            <Link to="/rewards">Rewards</Link>
          </div>
          <div>
            <h3>Support</h3>
            <Link to="/support">Contact us</Link>
            <Link to="/faq">FAQ</Link>
          </div>
          {links.length > 0 && (
            <div>
              <h3>{config.footerLinksTitle}</h3>
              {links.map((l, i) => (
                <a key={i} href={l.url} {...(l.new_tab ? { target: '_blank', rel: 'noopener noreferrer' } : {})}>
                  {l.label}
                </a>
              ))}
            </div>
          )}
        </nav>
      </div>
      <div className="sow-footer__bar">
        <span>
          &copy; {new Date().getFullYear()} {config.siteName}. All rights reserved.
        </span>
      </div>
    </footer>
  );
}
