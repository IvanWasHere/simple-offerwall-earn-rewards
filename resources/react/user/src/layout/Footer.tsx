import { Link } from 'react-router-dom';
import { Wordmark } from '../components/brand';
import { config } from '../config';

export function Footer() {
  return (
    <footer className="sow-footer">
      <div className="sow-footer__inner">
        <div className="sow-footer__brand">
          <Wordmark />
          <p className="sow-footer__tag">Get rewarded for your time: surveys, apps and games that pay out in {config.currencyPlural.toLowerCase()}.</p>
        </div>
        <nav className="sow-footer__cols" aria-label="Footer">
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
            <Link to="/">Terms of Service</Link>
            <Link to="/">Privacy Policy</Link>
          </div>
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
