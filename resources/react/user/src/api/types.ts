/* Response shapes, mirrored from the PHP controllers/services (plugin/API, plugin/Services). */

export interface PublicUser {
  id: number;
  email: string;
  display_name?: string | null;
  public_name?: string;
  profile_public?: boolean;
  avatar_color?: string;
  status: string;
  balance: number;
  pending_balance: number;
  lifetime_earned: number;
  lifetime_paid_out: number;
  country_code: string | null;
  payout_method: string | null;
  payout_address: string | null;
  profile_completed: boolean;
  created_at: string;
  last_login_at: string | null;
  /** Site-local datetime from which a new account may withdraw (min account age); null when already allowed. */
  payout_available_at?: string | null;
}

export interface Me extends PublicUser {
  needs_profile: boolean;
  currency_balance: number;
}

export interface AuthResponse {
  token: string;
  user: PublicUser;
}

export type QuestionKind = 'text' | 'select' | 'multiselect' | 'date' | 'number';

export interface ProfileQuestion {
  question_id: number;
  kind: QuestionKind;
  label: string;
  options?: { value: string; label: string }[];
  answer: string | null;
}

export interface ProfileAnswersResponse {
  ok: boolean;
  hash_ok?: boolean;
  missing_profiler_qualifications: number;
}

export interface Survey {
  /** "<network>:<network_survey_id>" — surveys are not stored server-side */
  id: string;
  network: string;
  network_survey_id: number;
  reward_usd: number;
  reward_display: string;
  cpi: number;
  loi_minutes: number;
  category: string | null;
  category_icon_svg: string | null;
  category_icon_gif: string | null;
  remaining_completes: number | null;
  is_new: boolean;
  cr: number | null;
  rating_average: number | null;
  rating_count: number | null;
  missing_qualifications: number;
  reward_coins: number;
  /** signed, user-bound token for POST /surveys/open */
  open_token: string;
  /** ISO time after which open_token is rejected */
  expires_at: string;
}

export interface SurveysResponse {
  filters: Record<string, unknown> | unknown[];
  surveywall: Record<string, unknown> | unknown[];
  profiler: { missing_profiler: boolean; missing_profiler_qualifications: number };
  surveys: Survey[];
  errors: { network: string; error: string }[];
}

export interface Offer {
  id: number | string;
  source: 'static_api' | 'offerwall_api';
  /** true: it can't be started on this device, only on one of open_on */
  wrong_device: boolean;
  open_on: string[];
  network: string;
  /** public name of the network */
  provider_name: string;
  network_offer_id: number;
  name: string;
  description: string;
  icon: string | null;
  category: string | null;
  conversion_type: string | null;
  conversion_time: number | null;
  platforms: string[];
  reward_usd: number;
  reward_display: string;
  epc: number | null;
  rating: number | string | null;
  /** coins is null when the network reports no value we can convert; network_reward is then its own text */
  tasks: { key: string; name: string; coins: number | null; network_reward: string | null; completed: boolean }[] | null;
  instructions: string | null;
}

export interface OffersResponse {
  offers: Offer[];
  filters: Record<string, unknown>;
}

export interface NetworkCard {
  code: string;
  name: string;
  mode: string;
  open_mode: 'iframe' | 'new_tab' | string;
  url: string;
  sandbox: string;
  description: string;
  logo_url: string;
}

export interface Transaction {
  id: number;
  network: string | null;
  type: string;
  direction: string;
  reward_usd: number;
  offer_id: number | null;
  offer_name: string | null;
  callback_type: string | null;
  status: string;
  is_chargeback: boolean;
  created_at: string;
}

export interface Paginated<T> {
  items: T[];
  total: number;
  page: number;
  per_page: number;
}

export interface Payout {
  id: number;
  method: string;
  amount_usd: number;
  fee_usd: number;
  currency: string;
  destination: string;
  status: string;
  requested_at: string;
  approved_at: string | null;
  processed_at: string | null;
  rejection_reason: string | null;
  external_payout_id: string | null;
  gift_card_code?: string | null;
}

export interface GiftCardBrand {
  code: string;
  label: string;
  image_url?: string;
  denominations: { value: number; available: number }[];
}

export interface PayoutMethod {
  method: string;
  label: string;
  fee_pct: number;
  min_amount: number;
  max_amount: number;
  is_enabled: boolean;
  min_coins?: number;
  max_coins?: number;
  coins_per_usd?: number;
  image_url?: string;
  brands?: GiftCardBrand[];
  currencies?: Record<string, string> | unknown[];
  currency_list?: { code: string; label: string; image_url: string }[];
}

export interface Ticket {
  id: number;
  category: string;
  subject: string;
  message: string;
  status: string;
  transaction_id: number | null;
  network: string | null;
  network_campaign_id: number | null;
  amount_claimed_usd: number | null;
  admin_response: string | null;
  granted_reward_usd: number | null;
  resolved_at: string | null;
  created_at: string;
  updated_at: string;
  /** Tasks of a task payout request; not part of the ticket list. */
  tasks?: { key: string; name: string; status: 'requested' | 'paid' | 'rejected'; reward_usd: number | null }[];
}

export interface Device {
  id: number;
  user_agent: string | null;
  ip: string | null;
  ip_country: string | null;
  is_banned: boolean;
  is_current: boolean;
  first_seen_at: string;
  last_seen_at: string;
}

export interface ShoutMessage {
  id: number;
  /** username: display name or "User #id" */
  sender_name: string;
  sender_color: string;
  message: string;
  created_at: string;
}

export interface Eligibility {
  ok: boolean;
  days_left: number;
  earned_left: number;
  muted_until: string | null;
  reason: 'banned' | 'muted' | 'threshold' | null | string;
}

export interface ShoutboxFeed {
  enabled: boolean;
  messages: ShoutMessage[];
  can_post: boolean;
  eligibility: Eligibility;
  max_length: number;
}

/* ---------- portal redesign ---------- */

export interface Level {
  xp: number;
  level: number;
  level_xp: number;
  next_level_xp: number;
  xp_to_next: number;
  progress: number;
}

export interface UiPrefs {
  theme?: 'light' | 'dark' | string;
  language?: string;
  balance_animation?: boolean;
  earn_sound?: boolean;
  local_currency?: boolean;
  activity_bar?: boolean;
}

/** An offer the user has opened (GET /me/tasks). */
export interface StartedTask extends Omit<Offer, 'source'> {
  source: string;
  started_at: string;
  earned_coins: number;
  pending_coins: number;
  /** false when the offer or its network is no longer active */
  available: boolean;
}

export interface OfferTask {
  key: string;
  name: string;
  /** null when the network reports no value we can convert; network_reward is then its own text */
  coins: number | null;
  network_reward: string | null;
  status: 'available' | 'requested' | 'paid' | 'rejected' | 'credited' | 'credit_pending';
  requestable: boolean;
}

/** GET /me/tasks/{offer id} */
export interface OfferTasks {
  offer_id: number;
  offer_name: string;
  tasks: OfferTask[];
}

export interface StartedTasks {
  items: StartedTask[];
  pending_coins: number;
  earned_coins: number;
}

export interface Referral {
  code: string;
  link: string;
  users_referred: number;
  total_earned_coins: number;
  commission_pct: number;
  welcome_coins: number;
}

export interface Profile extends PublicUser {
  balance_coins: number;
  pending_coins: number;
  level: Level;
  stats: {
    total_earnings_coins: number;
    completed_offers: number;
    users_referred: number;
    earnings_30d_coins: number;
    referral_earnings_coins: number;
  };
  ui_prefs: UiPrefs | unknown[];
  referral: Referral;
}

export interface LiveItem {
  id: number;
  name: string;
  initial: string;
  avatar_color: string;
  coins: number;
  source: string;
  at: string;
}

export interface LeaderEntry {
  rank: number;
  name: string;
  avatar_color: string;
  initial: string;
  earned_coins: number;
  bonus_coins: number;
  is_you: boolean;
}

export interface Leaderboard {
  board: 'surveys' | 'offers';
  period: 'daily' | 'monthly';
  period_key: string;
  resets_in_sec: number;
  prizes_enabled: boolean;
  prize_pool_coins: { surveys: number; offers: number };
  entries: LeaderEntry[];
  you: { rank: number; earned_coins: number } | null;
}

export type WallAction =
  | { type: 'route'; to: string }
  | { type: 'iframe' | 'new_tab'; url: string; sandbox?: string };

/** API provider (survey_api / offerwall_api / static_api) — not a wall; feeds native cards. */
export interface Provider {
  code: string;
  name: string;
  mode: string;
  kind: 'surveys' | 'offers';
  logo_url: string;
  bonus_pct: number;
  description: string;
}

/** Hosted offerwall (iframe / redirect network) shown as a wall tile. */
export interface Wall {
  code: string;
  name: string;
  mode: string;
  category: 'Offers' | 'Surveys' | string;
  logo_url: string;
  bonus_pct: number;
  hot: boolean;
  description: string;
  action: WallAction;
}

export interface Notification {
  id: string;
  kind: string;
  title: string;
  body: string;
  status: string;
  at: string;
}

export interface Achievement {
  key: string;
  title: string;
  description: string;
  progress: number;
  target: number;
  unlocked: boolean;
}

export interface ChartData {
  range: string;
  bucket: 'hour' | 'day';
  points: { t: string; coins: number }[];
}

export interface DailyBonus {
  enabled: boolean;
  streak: number;
  claimed_today: boolean;
  next_day: number;
  base_coins: number;
  multiplier: number;
  next_claim_coins: number;
  eligible: boolean;
  min_earned_coins_30d: number;
  earned_coins_30d: number;
  next_reset_in_sec: number;
  steps: { day: number; multiplier: number; coins: number; last: boolean }[];
  levels: { level: number; coins: number }[];
  level: Level;
  claimed_coins?: number;
}

export interface Quest {
  key: string;
  title: string;
  goal: string;
  network: string | null;
  target: number;
  progress: number;
  reward_coins: number;
  cta: 'offers' | 'surveys' | 'earn' | string;
  completed: boolean;
  claimed: boolean;
}

export interface Quests {
  enabled: boolean;
  daily: Quest[];
  weekly: Quest[];
  resets: { daily?: number; weekly?: number };
  claimed_coins?: number;
}
