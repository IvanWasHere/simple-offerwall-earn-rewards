import { useAuth } from '../auth/AuthContext';
import { HeroArt } from '../components/art';
import { Coin, Icon, IconBox, type SolidName } from '../components/brand';
import { config } from '../config';
import { num } from '../lib/format';

/** Shown on member-only pages (and as teaser overlay) for anonymous visitors. */
export function LoginGate({ title, compact, text }: { title: string; compact?: boolean; text?: string }) {
  const { openAuth } = useAuth();
  return (
    <div className={`sow-gate${compact ? ' sow-gate--compact' : ''}`}>
      <IconBox name="lock" size={52} />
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
        <p>Sign in to see the {kind === 'offers' ? 'tasks' : kind} available in your country.</p>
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

const STEPS: { icon: SolidName; title: string; text: string }[] = [
  { icon: 'user', title: 'Sign up', text: 'It is free and takes a few seconds.' },
  { icon: 'tasks', title: 'Complete tasks', text: 'Surveys, apps, games and partner walls.' },
  { icon: 'wallet', title: 'Cash out', text: 'Withdraw your balance from your wallet.' },
];

export function Hero() {
  const { openAuth } = useAuth();
  const coins = config.currencyPlural.toLowerCase();
  return (
    <>
      <section className="sow-blue sow-hero">
        <div className="sow-welcome__body">
          <h1 className="sow-hero__title">Turn spare minutes into {coins}</h1>
          <p className="sow-hero__lead">
            Answer surveys, try apps and play games. Every task pays {coins} you can withdraw:{' '}
            <strong>
              {num(config.usdToCurrency)} {coins} = $1.00
            </strong>
            .
          </p>
          <div className="sow-welcome__cta">
            <button type="button" className="sow-btn sow-btn--lime" onClick={() => openAuth('register')}>
              Start Earning Now <Icon name="arrow" size={16} />
            </button>
            <button type="button" className="sow-btn sow-btn--glass" onClick={() => openAuth('login')}>
              Log in
            </button>
          </div>
        </div>
        <HeroArt />
      </section>
      <ol className="sow-statrow sow-steps">
        {STEPS.map((s) => (
          <li key={s.title} className="sow-panel sow-stat">
            <IconBox name={s.icon} />
            <span>
              <strong>{s.title}</strong>
              <span className="sow-muted sow-small">{s.text}</span>
            </span>
          </li>
        ))}
      </ol>
    </>
  );
}
