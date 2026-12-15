import { useAuth } from '../auth/AuthContext';
import { Coin, Icon } from '../components/brand';
import { config } from '../config';

/** Shown on member-only pages (and as teaser overlay) for anonymous visitors. */
export function LoginGate({ title, compact, text }: { title: string; compact?: boolean; text?: string }) {
  const { openAuth } = useAuth();
  return (
    <div className={`sow-gate${compact ? ' sow-gate--compact' : ''}`}>
      <span className="sow-gate__icon">
        <Icon name="lock" size={22} />
      </span>
      <h1 className="sow-gate__title">{title}</h1>
      <p className="sow-muted">{text || `Log in or create a free ${config.siteName} account to continue.`}</p>
      <div className="sow-gate__cta">
        <button type="button" className="sow-btn sow-btn--primary" onClick={() => openAuth('register')}>
          Create free account
        </button>
        <button type="button" className="sow-btn sow-btn--ghost" onClick={() => openAuth('login')}>
          Log in
        </button>
      </div>
    </div>
  );
}

/** Blurred placeholder grid with a login prompt — content teaser for anonymous visitors. */
export function Teaser({ kind, count = 8 }: { kind: 'offers' | 'surveys' | 'walls'; count?: number }) {
  const { openAuth } = useAuth();
  return (
    <div className="sow-teaser">
      <div className={`sow-teaser__grid sow-teaser__grid--${kind}`} aria-hidden="true">
        {Array.from({ length: count }, (_, i) => (
          <div key={i} className={`sow-teaser__card sow-teaser__card--${kind}`}>
            <span className="sow-teaser__img" />
            <span className="sow-teaser__line" />
            <span className="sow-teaser__coin">
              <Coin size={14} /> {(((i * 37) % 9) + 1) * 120}
            </span>
          </div>
        ))}
      </div>
      <div className="sow-teaser__overlay">
        <p>Sign in to see the {kind} available in your country.</p>
        <button type="button" className="sow-btn sow-btn--primary" onClick={() => openAuth('register')}>
          Get started
        </button>
        <button type="button" className="sow-link" onClick={() => openAuth('login')}>
          I already have an account
        </button>
      </div>
    </div>
  );
}

export function Hero() {
  const { openAuth } = useAuth();
  return (
    <section className="sow-hero">
      <div className="sow-hero__text">
        <span className="sow-pill sow-pill--accent">
          <Icon name="spark" size={14} /> Free to join
        </span>
        <h1 className="sow-hero__title">Turn spare minutes into {config.currencyPlural.toLowerCase()}</h1>
        <p className="sow-hero__lead">
          Answer surveys, try apps and play games from trusted partners. Every task pays {config.currencyPlural.toLowerCase()} you can withdraw:{' '}
          <strong>{config.usdToCurrency.toLocaleString()} {config.currencyPlural.toLowerCase()} = $1.00</strong>.
        </p>
        <div className="sow-hero__cta">
          <button type="button" className="sow-btn sow-btn--primary sow-btn--lg" onClick={() => openAuth('register')}>
            Start earning
          </button>
          <button type="button" className="sow-btn sow-btn--ghost sow-btn--lg" onClick={() => openAuth('login')}>
            Log in
          </button>
        </div>
      </div>
      <ol className="sow-hero__steps">
        <li>
          <span>1</span>
          <div>
            <strong>Sign up</strong>
            <p>It takes a few seconds.</p>
          </div>
        </li>
        <li>
          <span>2</span>
          <div>
            <strong>Complete tasks</strong>
            <p>Surveys, offers and partner walls.</p>
          </div>
        </li>
        <li>
          <span>3</span>
          <div>
            <strong>Cash out</strong>
            <p>PayPal, crypto or gift cards.</p>
          </div>
        </li>
      </ol>
    </section>
  );
}
