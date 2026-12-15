import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import type { Offer, Quest, Survey, Wall } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { humanize, isSafeUrl, num, platformLabel, stripTags, toCoins } from '../lib/format';
import { useOpenRedirect } from '../lib/useOpen';
import { Coin, CoinAmount, Icon, LogoOrName } from './brand';
import { Modal } from './Modal';
import { ErrorBox } from './ui';

export interface TaskLine {
  key: string;
  name: string;
  reward: string;
  done: boolean;
}

function str(v: unknown): string {
  return typeof v === 'string' || typeof v === 'number' ? String(v) : '';
}

/** tasks (static_api) or cpe_instructions (offerwall_api) — shapes differ; render defensively as text. */
export function taskLines(tasks: unknown): TaskLine[] {
  if (!Array.isArray(tasks)) return [];
  return tasks
    .map((t, i): TaskLine | null => {
      if (typeof t === 'string') return { key: String(i), name: stripTags(t), reward: '', done: false };
      if (!t || typeof t !== 'object') return null;
      const o = t as Record<string, unknown>;
      const name = stripTags(str(o.name) || str(o.title) || str(o.description) || str(o.task) || str(o.event_name));
      if (!name) return null;
      const amount = str(o.payout) || str(o.currency_amount) || str(o.reward) || str(o.amount);
      const reward = amount ? `${amount}${o.currency ? ' ' + str(o.currency) : ''}` : '';
      return { key: str(o.uuid) || String(i), name, reward, done: o.completed === true || o.status === 'completed' };
    })
    .filter((x): x is TaskLine => x !== null);
}

export function offerCoins(o: Offer): number {
  return toCoins(o.reward_usd);
}

function isMobileOnly(p: string[]): boolean {
  const l = p.map((x) => String(x).toLowerCase());
  return l.length > 0 && l.every((x) => x === 'android' || x === 'ios' || x === 'mobile');
}

export function PlatformIcon({ platforms }: { platforms: string[] }) {
  const mobile = isMobileOnly(platforms || []);
  const label = platforms && platforms.length ? platforms.map(platformLabel).join(', ') : 'All devices';
  return (
    <span className="sow-platform" title={label} aria-label={label}>
      <Icon name={mobile ? 'phone' : 'desktop'} size={14} />
    </span>
  );
}

/* ---------------- offers ---------------- */

export function OfferTile({ o, onOpen }: { o: Offer; onOpen: (o: Offer) => void }) {
  const c = offerCoins(o);
  const name = stripTags(o.name);
  return (
    <button type="button" className="sow-otile" onClick={() => onOpen(o)} aria-label={`${name}, ${c > 0 ? `${num(c)} coins` : o.reward_display}`}>
      <span className="sow-otile__img">
        {isSafeUrl(o.icon) ? <img src={o.icon} alt="" loading="lazy" referrerPolicy="no-referrer" /> : <span className="sow-otile__ph">{name.charAt(0).toUpperCase()}</span>}
        <PlatformIcon platforms={o.platforms} />
      </span>
      <span className="sow-otile__name">{name}</span>
      {c > 0 ? <CoinAmount value={c} className="sow-otile__coins" /> : <span className="sow-otile__coins">{o.reward_display}</span>}
    </button>
  );
}

export function OfferModal({ o, sort, onClose }: { o: Offer; sort: string; onClose: () => void }) {
  const { open, openingId, error } = useOpenRedirect();
  const { me, openAuth } = useAuth();
  const description = stripTags(o.description);
  const instructions = stripTags(o.instructions);
  const tasks = taskLines(o.tasks);
  const c = offerCoins(o);
  return (
    <Modal title={stripTags(o.name)} onClose={onClose} size="md">
      <div className="sow-offerdetail">
        <div className="sow-offerdetail__head">
          <span className="sow-otile__img sow-offerdetail__img">
            {isSafeUrl(o.icon) ? <img src={o.icon} alt="" referrerPolicy="no-referrer" /> : <span className="sow-otile__ph">{stripTags(o.name).charAt(0)}</span>}
          </span>
          <div>
            <div className="sow-offerdetail__reward">{c > 0 ? <CoinAmount value={c} strong /> : o.reward_display}</div>
            <div className="sow-chips">
              <span className="sow-pill">{humanize(o.network)}</span>
              {o.conversion_type && <span className="sow-pill">{o.conversion_type.toUpperCase()}</span>}
              {o.category && <span className="sow-pill">{humanize(o.category)}</span>}
              <span className="sow-pill">
                <PlatformIcon platforms={o.platforms} /> {o.platforms?.length ? o.platforms.map(platformLabel).join(', ') : 'All devices'}
              </span>
            </div>
          </div>
        </div>
        {description && <p className="sow-pre">{description}</p>}
        {instructions && (
          <p>
            <strong>How to complete: </strong>
            {instructions}
          </p>
        )}
        {tasks.length > 0 && (
          <ol className="sow-tasks">
            {tasks.map((t) => (
              <li key={t.key} className={t.done ? 'is-done' : ''}>
                <span>{t.name}</span>
                {t.reward && <span className="sow-tasks__reward">{t.reward}</span>}
              </li>
            ))}
          </ol>
        )}
        {error && <ErrorBox message={error} />}
        {me ? (
          <button type="button" className="sow-btn sow-btn--primary sow-btn--block" disabled={openingId !== null} onClick={() => open(o.id, `/offers/${encodeURIComponent(String(o.id))}/open`, { sort })}>
            {openingId !== null ? 'Opening…' : 'Start offer'}
          </button>
        ) : (
          <button type="button" className="sow-btn sow-btn--primary sow-btn--block" onClick={() => openAuth('login')}>
            Log in to start
          </button>
        )}
      </div>
    </Modal>
  );
}

/* ---------------- surveys ---------------- */

export function Stars({ value }: { value: number | null }) {
  const v = Math.max(0, Math.min(5, Number(value) || 0));
  return (
    <span className="sow-stars" aria-label={value ? `Rated ${v.toFixed(1)} of 5` : 'Not rated yet'}>
      {[1, 2, 3, 4, 5].map((i) => (
        <span key={i} className={i <= Math.round(v) ? 'is-on' : ''} aria-hidden="true">
          <Icon name="star" size={13} filled />
        </span>
      ))}
    </span>
  );
}

export function SurveyTile({ s, logo, busy, onOpen }: { s: Survey; logo?: { url: string; name: string }; busy?: boolean; onOpen: () => void }) {
  const c = typeof s.reward_coins === 'number' ? s.reward_coins : toCoins(s.reward_usd);
  const [hover, setHover] = useState(false);
  // like the ayeT SDK: the static category icon swaps to its animated GIF on hover
  const icon = hover && isSafeUrl(s.category_icon_gif) ? s.category_icon_gif : isSafeUrl(s.category_icon_svg) ? s.category_icon_svg : null;
  const quals = s.missing_qualifications || 0;
  return (
    <button
      type="button"
      className="sow-stile"
      onClick={onOpen}
      onMouseEnter={() => setHover(true)}
      onMouseLeave={() => setHover(false)}
      onFocus={() => setHover(true)}
      onBlur={() => setHover(false)}
      disabled={busy}
      aria-label={`${s.category || 'Survey'}: ${num(c)} coins, ${s.loi_minutes} minutes${quals ? `, ${quals} missing ${quals === 1 ? 'qualification' : 'qualifications'}` : ''}. Opens in a new tab.`}
    >
      <span className="sow-stile__top">
        <span className="sow-stile__icon" aria-hidden="true">
          {icon ? <img src={icon} alt="" referrerPolicy="no-referrer" /> : <Icon name="quest" size={20} />}
        </span>
        <span className="sow-stile__meta">
          <span className="sow-stile__loi">
            <Icon name="clock" size={13} /> {s.loi_minutes} min
          </span>
          {quals > 0 && (
            <span className="sow-stile__quals" title="Answer a few more profile questions to qualify">
              <Icon name="info" size={13} /> {quals} {quals === 1 ? 'qualification' : 'qualifications'}
            </span>
          )}
        </span>
        {logo && isSafeUrl(logo.url) && <img className="sow-stile__logo" src={logo.url} alt={logo.name} referrerPolicy="no-referrer" />}
      </span>
      <span className="sow-stile__coins">
        <Coin size={20} /> {num(c)}
      </span>
      <span className="sow-stile__tags">
        {s.category && <span className="sow-stile__tag">{s.category}</span>}
        {s.is_new && <span className="sow-stile__tag sow-stile__tag--new">New</span>}
      </span>
      <span className="sow-stile__foot">
        <Stars value={s.rating_average} />
      </span>
      {busy && <span className="sow-card__overlay">Opening…</span>}
    </button>
  );
}

/* ---------------- walls ---------------- */

export function useWallAction() {
  const navigate = useNavigate();
  const { me, openAuth } = useAuth();
  const [frame, setFrame] = useState<{ name: string; url: string; sandbox?: string } | null>(null);
  const run = (w: Wall) => {
    if (!me) return openAuth('login');
    const a = w.action;
    if (a.type === 'route') {
      if (typeof a.to === 'string' && a.to.startsWith('/')) navigate(a.to);
    } else if (isSafeUrl(a.url)) {
      if (a.type === 'iframe') setFrame({ name: w.name, url: a.url, sandbox: a.sandbox });
      else window.open(a.url, '_blank', 'noopener,noreferrer');
    }
  };
  const modal = frame ? (
    <Modal title={frame.name} onClose={() => setFrame(null)} size="full">
      <iframe className="sow-wall__frame" src={frame.url} sandbox={frame.sandbox ?? 'allow-scripts allow-same-origin allow-popups allow-forms'} title={`${frame.name} offerwall`} />
    </Modal>
  ) : null;
  return { run, modal };
}

export function WallTile({ w, onOpen }: { w: Wall; onOpen: (w: Wall) => void }) {
  return (
    <button type="button" className="sow-wtile" onClick={() => onOpen(w)} aria-label={`${w.name} (${w.category})${w.bonus_pct > 0 ? `, +${w.bonus_pct}% bonus` : ''}`}>
      <span className="sow-wtile__cat">{w.category}</span>
      {w.bonus_pct > 0 && <span className="sow-wtile__bonus">+{w.bonus_pct}%</span>}
      <LogoOrName url={w.logo_url} name={w.name} className="sow-wtile__logo" />
    </button>
  );
}

/* ---------------- quests ---------------- */

const CTA: Record<string, { label: string; to: string }> = {
  offers: { label: 'Browse offers', to: '/offers' },
  surveys: { label: 'Find surveys', to: '/surveys' },
  earn: { label: 'Explore walls', to: '/' },
};

export function QuestCard({ q, onClaim, busy }: { q: Quest; onClaim?: (q: Quest) => void; busy?: boolean }) {
  const pct = q.target > 0 ? Math.min(100, (q.progress / q.target) * 100) : 0;
  const cta = CTA[q.cta] || CTA.offers;
  return (
    <div className={`sow-quest${q.claimed ? ' is-claimed' : ''}`}>
      <div className="sow-quest__top">
        <span className="sow-quest__icon">
          <Icon name={q.cta === 'surveys' ? 'quest' : q.cta === 'earn' ? 'spark' : 'gift'} size={16} />
        </span>
        <span className="sow-pill sow-pill--coin">
          <Coin size={13} /> +{num(q.reward_coins)}
        </span>
      </div>
      <p className="sow-quest__title">{q.title}</p>
      <div className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={q.target} aria-valuenow={q.progress} aria-label={q.title}>
        <span style={{ width: `${pct}%` }} />
      </div>
      <p className="sow-quest__prog">
        <strong>{num(q.progress)}</strong> / {num(q.target)}
      </p>
      {q.claimed ? (
        <span className="sow-quest__btn is-done">
          Claimed <Icon name="check" size={14} />
        </span>
      ) : q.completed && onClaim ? (
        <button type="button" className="sow-quest__btn sow-quest__btn--claim" onClick={() => onClaim(q)} disabled={busy}>
          {busy ? 'Claiming…' : 'Claim reward'}
        </button>
      ) : (
        <Link to={cta.to} className="sow-quest__btn">
          {cta.label} <Icon name="arrow" size={14} />
        </Link>
      )}
    </div>
  );
}
