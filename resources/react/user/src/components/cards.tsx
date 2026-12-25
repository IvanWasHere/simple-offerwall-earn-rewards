import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import type { Offer, Quest, StartedTask, Survey, Wall } from '../api/types';
import { useAuth } from '../auth/AuthContext';
import { config } from '../config';
import { humanize, isSafeUrl, num, platformLabel, relativeTime, stripTags, toCoins } from '../lib/format';
import { useOpenRedirect } from '../lib/useOpen';
import { Coin, CoinAmount, Icon, IconBox, LogoOrName, Solid, type SolidName } from './brand';
import { Modal } from './Modal';
import { ErrorBox, StatusChip } from './ui';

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

const PLATFORM_ICON: Record<string, SolidName> = { android: 'android', ios: 'apple', iphone: 'apple', ipad: 'apple' };

/** One icon per platform (max 3); an empty list means every device. */
export function PlatformIcons({ platforms }: { platforms: string[] }) {
  const list = (platforms || []).map((p) => String(p).toLowerCase());
  const label = list.length ? list.map(platformLabel).join(', ') : 'All devices';
  const icons = Array.from(new Set(list.length ? list.map((p) => PLATFORM_ICON[p] || 'desktop') : (['android', 'apple', 'desktop'] as SolidName[])));
  return (
    <span className="sow-platforms" title={label} role="img" aria-label={label}>
      {icons.map((i) => (
        <span key={i}>
          <Solid name={i} size={12} />
        </span>
      ))}
    </span>
  );
}

/** Reward of an offer: coins, or the network's own text when it has no USD value. */
export function OfferReward({ o }: { o: Pick<Offer, 'reward_usd' | 'reward_display'> }) {
  const c = toCoins(o.reward_usd);
  return c > 0 ? <CoinAmount value={c} strong /> : <strong>{o.reward_display}</strong>;
}

/* ---------------- offers ---------------- */

function OfferImage({ o }: { o: Pick<Offer, 'icon' | 'name'> }) {
  const [broken, setBroken] = useState(false);
  if (isSafeUrl(o.icon) && !broken) return <img src={o.icon} alt="" loading="lazy" referrerPolicy="no-referrer" onError={() => setBroken(true)} />;
  return <span className="sow-ocard__ph">{stripTags(o.name).charAt(0).toUpperCase()}</span>;
}

export function OfferCard({ o, onOpen }: { o: Offer; onOpen: (o: Offer) => void }) {
  const c = offerCoins(o);
  const name = stripTags(o.name);
  return (
    <button type="button" className="sow-ocard" onClick={() => onOpen(o)} aria-label={`${name}, ${c > 0 ? `${num(c)} ${config.currencyPlural}` : o.reward_display}`}>
      <span className="sow-ocard__img">
        <OfferImage o={o} />
        <PlatformIcons platforms={o.platforms} />
      </span>
      <span className="sow-ocard__body">
        <span className="sow-ocard__cat">{humanize(o.category || o.conversion_type || 'Offer')}</span>
        <span className="sow-ocard__name">{name}</span>
        <span className="sow-ocard__foot">
          <span className="sow-ocard__reward">
            <OfferReward o={o} />
          </span>
          <span className="sow-go" aria-hidden="true">
            <Icon name="arrow" size={16} />
          </span>
        </span>
      </span>
    </button>
  );
}

/** Wide card of the "Featured tasks" row. */
export function FeaturedOffer({ o, onOpen }: { o: Offer; onOpen: (o: Offer) => void }) {
  const name = stripTags(o.name);
  return (
    <article className="sow-fcard">
      <div className="sow-fcard__media">
        {isSafeUrl(o.icon) && <img className="sow-fcard__blur" src={o.icon} alt="" loading="lazy" referrerPolicy="no-referrer" />}
        <span className="sow-fcard__icon">
          <OfferImage o={o} />
        </span>
        <PlatformIcons platforms={o.platforms} />
        <div className="sow-fcard__text">
          <h3>{name}</h3>
          <OfferReward o={o} />
        </div>
        {(o.category || o.conversion_type) && <span className="sow-fcard__cat">{humanize(o.category || o.conversion_type)}</span>}
      </div>
      <button type="button" className="sow-btn sow-btn--primary sow-btn--block" onClick={() => onOpen(o)} aria-label={`Start task: ${name}`}>
        Start Task <OfferReward o={o} />
      </button>
    </article>
  );
}

/** One row of "My tasks". */
export function TaskRow({ t, busy, onOpen, onRequest }: { t: StartedTask; busy?: boolean; onOpen: (t: StartedTask) => void; onRequest: (t: StartedTask) => void }) {
  const status = t.pending_coins > 0 ? 'pending' : t.earned_coins > 0 ? 'rewarded' : t.available ? 'in_progress' : 'ended';
  return (
    <li className="sow-task">
      <span className="sow-task__img">
        <OfferImage o={t} />
      </span>
      <span className="sow-task__main">
        <strong>{stripTags(t.name)}</strong>
        <span className="sow-muted sow-small">
          {humanize(t.network)} · started {relativeTime(t.started_at)}
        </span>
      </span>
      <StatusChip status={status} />
      <span className="sow-task__coins">
        <CoinAmount value={t.earned_coins + t.pending_coins} strong />
        <span className="sow-muted sow-small">
          of <OfferReward o={t} />
        </span>
      </span>
      <button type="button" className="sow-btn sow-btn--soft sow-btn--sm" disabled={!t.available || busy} onClick={() => onOpen(t)}>
        {busy ? 'Opening…' : 'Continue'}
      </button>
      <button type="button" className="sow-btn sow-btn--ghost sow-btn--sm" onClick={() => onRequest(t)} aria-label={`Request payout for ${stripTags(t.name)}`}>
        Request payout
      </button>
    </li>
  );
}

export function OfferModal({ o, sort, onClose }: { o: Offer; sort: string; onClose: () => void }) {
  const { open, openingId, error } = useOpenRedirect();
  const { me, openAuth } = useAuth();
  const description = stripTags(o.description);
  const instructions = stripTags(o.instructions);
  const tasks = taskLines(o.tasks);
  return (
    <Modal title={stripTags(o.name)} onClose={onClose} size="md">
      <div className="sow-offerdetail">
        <div className="sow-offerdetail__head">
          <span className="sow-offerdetail__img">
            <OfferImage o={o} />
          </span>
          <div>
            <div className="sow-offerdetail__reward"><OfferReward o={o} /></div>
            <div className="sow-chips">
              <span className="sow-pill">{humanize(o.network)}</span>
              {o.conversion_type && <span className="sow-pill">{o.conversion_type.toUpperCase()}</span>}
              {o.category && <span className="sow-pill">{humanize(o.category)}</span>}
              <span className="sow-pill">
                {o.platforms?.length ? o.platforms.map(platformLabel).join(', ') : 'All devices'}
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
            {openingId !== null ? 'Opening…' : <>Start Task <OfferReward o={o} /></>}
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
          {icon ? <img src={icon} alt="" referrerPolicy="no-referrer" /> : <Solid name="survey" size={20} />}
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
    <Modal title={frame.name} onClose={() => setFrame(null)} size="xl">
      <iframe className="sow-wall__frame" src={frame.url} sandbox={frame.sandbox ?? 'allow-scripts allow-same-origin allow-popups allow-forms'} title={`${frame.name} offerwall`} />
    </Modal>
  ) : null;
  return { run, modal };
}

export function WallTile({ w, onOpen }: { w: Wall; onOpen: (w: Wall) => void }) {
  return (
    <button type="button" className="sow-wtile" onClick={() => onOpen(w)} aria-label={`${w.name} (${w.category})${w.bonus_pct > 0 ? `, +${w.bonus_pct}% bonus` : ''}${w.hot ? ', popular' : ''}`}>
      <span className="sow-wtile__media">
        <LogoOrName url={w.logo_url} name={w.name} className="sow-wtile__logo" />
        {w.hot && (
          <span className="sow-wtile__hot" title="Popular">
            <Solid name="flame" size={13} />
          </span>
        )}
        {w.bonus_pct > 0 && <span className="sow-bonus">+{w.bonus_pct}%</span>}
      </span>
      <strong className="sow-wtile__name">{w.name}</strong>
      <span className="sow-wtile__cat">{w.category}</span>
    </button>
  );
}

/* ---------------- quests ---------------- */

const CTA: Record<string, { label: string; to: string }> = {
  offers: { label: 'Browse offers', to: '/offers' },
  surveys: { label: 'Find surveys', to: '/surveys' },
  earn: { label: 'Explore walls', to: '/' },
};

export function QuestCard({ q, label, onClaim, busy }: { q: Quest; label: string; onClaim?: (q: Quest) => void; busy?: boolean }) {
  const pct = q.target > 0 ? Math.min(100, (q.progress / q.target) * 100) : 0;
  const cta = CTA[q.cta] || CTA.offers;
  return (
    <div className={`sow-quest${q.claimed ? ' is-claimed' : ''}`}>
      <span className="sow-pill sow-quest__label">{label}</span>
      <IconBox name={q.claimed ? 'check' : q.cta === 'surveys' ? 'survey' : q.cta === 'earn' ? 'grid' : 'tasks'} size={64} />
      <span className="sow-quest__reward">
        <Coin size={20} /> +{num(q.reward_coins)}
      </span>
      <p className="sow-quest__title">{q.title}</p>
      <div className="sow-bar" role="progressbar" aria-valuemin={0} aria-valuemax={q.target} aria-valuenow={q.progress} aria-label={q.title}>
        <span style={{ width: `${pct}%` }} />
      </div>
      {q.claimed ? (
        <span className="sow-quest__btn is-done">
          Claimed <Icon name="check" size={14} />
        </span>
      ) : q.completed && onClaim ? (
        <button type="button" className="sow-btn sow-btn--primary sow-quest__btn" onClick={() => onClaim(q)} disabled={busy}>
          {busy ? 'Claiming…' : 'Claim reward'}
        </button>
      ) : (
        <Link to={cta.to} className="sow-quest__btn" aria-label={`${num(q.progress)} of ${num(q.target)}. ${cta.label}`}>
          {num(q.progress)} / {num(q.target)} <Icon name="arrow" size={14} />
        </Link>
      )}
    </div>
  );
}
