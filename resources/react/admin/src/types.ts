import type { Num } from './format';

/** Shapes of the /admin/* REST responses (see plugin/API/Admin/*.php). Raw DB rows come back with numeric strings. */

export interface Paginated<T> {
  items: T[];
  total: number;
  page: number;
  per_page: number;
}

export type Direction = 'more' | 'less' | 'same';

export interface PeriodCard {
  metric: string;
  period: 'today' | 'yesterday' | '7d' | '30d';
  count: number;
  previous_count: number;
  series: number[];
  delta_pct: number | null;
  direction: Direction;
}

export interface DayValue {
  day: string;
  value: number;
}

export interface Overview {
  users: { total: number; active: number; banned: number };
  conversions_today: PeriodCard;
  revenue_today: PeriodCard;
  earnings_today: PeriodCard;
  payouts_pending: { count: number; total_usd: number };
  held_transactions: number;
  open_tickets: number;
  fraud_alerts_today: number;
  reconciliation_note: { at: string; detail: unknown } | null;
  series_30d: { signups: DayValue[]; conversions: DayValue[]; payout_usd: DayValue[]; reward_usd: DayValue[] };
}

export type UserStatus = 'active' | 'banned' | 'locked';

export interface AdminUser {
  id: number;
  email: string;
  external_identifier: string;
  status: UserStatus | string;
  role?: 'user' | 'admin' | string;
  display_name?: string | null;
  ban_reason: string | null;
  balance: number;
  pending_balance: number;
  lifetime_earned: number;
  lifetime_paid_out: number;
  country_code: string | null;
  signup_ip: string | null;
  device_count: number | null;
  payout_method: string | null;
  payout_address: string | null;
  created_by_admin: boolean;
  admin_note: string | null;
  shoutbox_muted_until: string | null;
  profile_completed_at: string | null;
  created_at: string;
  last_login_at: string | null;
}

export interface Transaction {
  id: Num;
  user_id: Num;
  network: string;
  network_transaction_id: string;
  external_identifier: string | null;
  type: string;
  direction: string;
  payout_usd: Num;
  reward_usd: Num;
  currency_amount: Num;
  currency_identifier: string | null;
  survey_id: Num;
  offer_id: Num;
  offer_name: string | null;
  adslot_id: Num;
  device_id: Num;
  callback_type: string | null;
  callback_ts: string | null;
  click_date: string | null;
  status: string;
  confirm_after: string | null;
  hold_reason: string | null;
  raw_payload: unknown;
  is_chargeback: Num;
  chargeback_reason: string | null;
  created_at: string;
  [k: string]: unknown;
}

export interface Payout {
  id: number;
  method: string;
  amount_usd: number;
  fee_usd: number;
  currency: string | null;
  destination: string | null;
  status: string;
  requested_at: string | null;
  approved_at: string | null;
  processed_at: string | null;
  rejection_reason: string | null;
  external_payout_id: string | null;
  user_id?: number;
  email?: string | null;
  user_status?: string | null;
  processor_note?: string | null;
}

export interface Device {
  id: Num;
  user_id: Num;
  fingerprint_hash: string;
  ip: string;
  ip_country: string | null;
  ip_is_vpn: Num;
  user_agent: string | null;
  client_hints: unknown;
  language: string | null;
  is_first_device: Num;
  is_banned: Num;
  first_seen_at: string;
  last_seen_at: string;
}

export interface IpRow {
  ip: string;
  first_seen: string;
  last_seen: string;
  sources: string;
  country: string | null;
  is_vpn: boolean;
  shared_with: number;
}

export interface FraudEvent {
  id: Num;
  event_type: string;
  user_id: Num;
  device_id: Num;
  ip: string | null;
  severity: string;
  rule_id: Num;
  detail: unknown;
  created_at: string;
}

export interface Session {
  id: Num;
  user_id: Num;
  device_id: Num;
  ip: string;
  user_agent: string | null;
  created_at: string;
  last_used_at: string | null;
  expires_at: string;
  revoked_at: string | null;
  active: boolean;
}

export interface ClickRow {
  campaign_type: string;
  name: string;
  network: string;
  campaign_id: Num;
  event: string;
  at: string;
  device_id: Num;
  ip: string | null;
  conversion_status: string | null;
  reward_usd: Num;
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
  user_id?: number;
  email?: string | null;
  age_hours?: number;
  resolved_by?: number | null;
  granted_tx_id?: number | null;
}

export interface TicketList extends Paginated<Ticket> {
  counters: { open: number; in_review: number; resolved_today: number };
}

export interface OfferTaskPayout {
  key: string;
  name: string;
  /** null when it can't be derived from the network's data */
  reward_usd: number | null;
  network_reward: string | null;
  status: 'available' | 'requested' | 'paid' | 'rejected';
  /** The network already sent a reward for this task. */
  network_credit: 'credited' | 'credit_pending' | null;
  ticket_id: number | null;
  transaction_id: number | null;
  paid_usd: number | null;
  resolved_at: string | null;
}

/** GET /admin/users/{id}/task-payouts */
export interface TaskPayouts {
  network: string;
  network_offer_id: number;
  offer_name: string;
  tasks: OfferTaskPayout[];
}

export interface TicketDetail {
  ticket: Ticket;
  /** Every task of the ticket's offer; null when the ticket isn't about an offer. */
  task_payouts: TaskPayouts | null;
  /** The tasks this ticket asks for. */
  requested_tasks: { key: string; name: string; status: string; reward_usd: number | null }[];
  transaction: Transaction | null;
  click_evidence: { kind: string; event: string; created_at: string; device_id: Num; ip: string | null }[];
  user_snapshot: {
    user_id: number;
    email: string;
    status: string;
    balance: number;
    lifetime_earned: number;
    created_at: string;
    devices: number;
    distinct_ips: number;
    vpn_devices: number;
    prior_tickets: number;
    prior_grants_30d: number;
    prior_granted_usd: number;
    fraud_events_30d: number;
    repeat_claimer_warning: boolean;
  } | null;
}

export type Indicator = 'high' | 'medium' | 'low' | null;

export interface CampaignRow {
  network: string;
  campaign_type: string;
  campaign_id: number;
  campaign_name: string | null;
  clicks: number;
  conversions: number;
  chargebacks: number;
  reward_usd: number;
  payout_usd: number;
  margin_usd: number;
  margin_pct: number | null;
  indicators: { clicks: Indicator; reward_usd: Indicator; payout_usd: Indicator };
}

export interface CampaignDayRow {
  day: string;
  clicks: number;
  conversions: number;
  chargebacks: number;
  reward_usd: number;
  payout_usd: number;
  indicator: Indicator;
  p33: number | null;
  p66: number | null;
}

export interface CampaignDetail {
  network: string;
  campaign_id: number;
  campaign_name: string | null;
  metric: 'clicks' | 'reward_usd' | 'payout_usd';
  window: number;
  rows: CampaignDayRow[];
  sparklines: { clicks: number[]; reward_usd: number[]; payout_usd: number[] };
}

export type IntegrationMode = 'survey_api' | 'offerwall_api' | 'static_api' | 'iframe' | 'redirect' | string;

export interface NetworkSummary {
  id: number;
  code: string;
  display_name: string;
  /** what users see; null = display_name */
  public_name: string | null;
  provider_hash: string;
  integration_mode: IntegrationMode;
  adapter: string | null;
  adapter_name: string | null;
  archived_at: string | null;
  has_transactions: boolean;
  is_enabled: boolean;
  is_configured: boolean;
  status: 'not_configured' | 'configured' | 'live' | string;
  reward_share_pct: number | null;
  effective_reward_share_pct: number;
  postback_url: string;
  last_postback_at: string | null;
  last_postback_status: string | null;
  last_error: string | null;
  last_error_at: string | null;
  last_refresh_at: string | null;
  last_refresh_count: number | null;
  catalog_refresh_interval_sec: number | null;
  sort_order: number;
}

export interface NetworkStatsRow {
  network: string;
  conversions: number;
  chargebacks: number;
  payout_usd: number;
  reward_usd: number;
}

export interface NetworksIndex {
  networks: NetworkSummary[];
  archived_count?: number;
  stats: {
    totals: { conversions: number; chargebacks: number; payout_usd: number; reward_usd: number; chargeback_rate: number };
    by_network: NetworkStatsRow[];
  };
}

export interface SchemaField {
  key: string;
  label: string;
  type: 'text' | 'secret' | 'number' | 'select' | 'bool' | 'json' | string;
  required: boolean;
  in: 'credentials' | 'extra';
  options?: string[];
  placeholder?: string;
}

export type FieldSpec = string | { param?: string; json?: string; cast?: 'int' | 'float' | 'bool' | 'crc32'; optional?: boolean; default?: unknown };

export interface PostbackMap {
  transport: 'get_query' | 'post_form' | 'post_json' | string;
  fields: Record<string, FieldSpec>;
  chargeback?: {
    mode?: 'bool_field' | 'value_map' | 'prefix' | 'negative' | 'none' | string;
    field?: string;
    true_values?: string[];
    value_map?: Record<string, boolean>;
    prefix?: string;
    reason_field?: string;
    date_field?: string;
    [k: string]: unknown;
  };
  signature?: {
    type?: 'none' | 'param_hash' | string;
    param?: string;
    algorithm?: 'hmac_sha256' | 'hmac_sha1' | 'sha256' | 'sha1' | 'md5' | string;
    secret_ref?: string;
    include?: string[];
    [k: string]: unknown;
  };
  ack?: { status?: number; body?: string; content_type?: string };
  [k: string]: unknown;
}

export interface NetworkDetail extends NetworkSummary {
  schema: SchemaField[];
  values: { credentials: Record<string, unknown> | unknown[]; extra: Record<string, unknown> | unknown[] };
  ip_whitelist: string[];
  ip_whitelist_custom: string[] | null;
  ip_whitelist_refreshed_at: string | null;
  postback_param_map: PostbackMap | null;
  default_postback_map: PostbackMap | null;
  effective_postback_map: PostbackMap | null;
  canonical_fields: string[];
  required_fields: string[];
  callback_url_template: string | null;
  sample_postback: Record<string, unknown> | unknown[];
}

export interface TestPostbackResult {
  normalized: Record<string, unknown>;
  signature_valid: boolean | null;
  ip: string;
  ip_whitelisted: boolean;
  result: { status: string; [k: string]: unknown };
}

export interface FraudRule {
  id: Num;
  name: string;
  scope: string;
  expression: unknown;
  action: string;
  is_enabled: Num | boolean;
  created_at: string;
  updated_at: string;
}

export interface WhitelistRow {
  network: string;
  display_name: string;
  ips: string[];
  custom: boolean;
  refreshed_at: string | null;
}

export interface AuditRow {
  id: Num;
  actor_type: string;
  actor_id: Num;
  action: string;
  target_type: string | null;
  target_id: Num;
  detail: unknown;
  created_at: string;
}

export interface ShoutMessage {
  id: number;
  sender_name: string;
  sender_color: string;
  message: string;
  created_at: string;
  user_id: number;
  email: string | null;
  is_hidden: boolean;
  hidden_by: number | null;
  hidden_at: string | null;
}

export interface ShoutboxSettings {
  shoutbox_enabled: boolean;
  shoutbox_min_days: number;
  shoutbox_min_lifetime_earned_usd: number;
  shoutbox_rate_per_hour: number;
  shoutbox_max_length: number;
  shoutbox_block_urls: boolean;
  shoutbox_profanity_list: string[];
}

export interface Theme {
  slug: string;
  name: string;
  description: string;
  screenshot: string;
  /** plugin = bundled, wp_theme = wp-content/themes/<folder> (slug "wp:<folder>"), filter = simpleofferwall_themes */
  source: 'plugin' | 'wp_theme' | 'filter' | string;
  version: string;
  author: string;
  active: boolean;
  compatible: boolean;
  issues: string[];
}

export interface GiftInventoryRow {
  brand: string;
  face_value_usd: number;
  status: string;
  count: number;
}

export interface FaqItemCfg {
  question: string;
  answer: string;
}

export interface FooterLinkCfg {
  label: string;
  url: string;
  new_tab: boolean;
}

export interface PayoutMethodCfg {
  enabled: boolean;
  fee_pct: number;
  min: number;
  max: number;
}

export interface SettingsData {
  external_identifier_prefix: string;
  user_endpoint: string;
  admin_endpoint: string;
  reward_share_pct: number;
  min_payout_usd: number;
  max_payout_usd: number;
  currency: string;
  currency_name_singular: string;
  currency_name_plural: string;
  usd_to_currency_rate: number;
  payout_hold_days: number;
  hold_days_by_callback_type: Record<string, number>;
  payout_min_account_age_days: number;
  admin_email: string;
  remember_me_enabled: boolean;
  session_days: number;
  trusted_proxy_header: string;
  velocity: Record<string, number>;
  shoutbox_enabled: boolean;
  shoutbox_min_days: number;
  shoutbox_min_lifetime_earned_usd: number;
  shoutbox_rate_per_hour: number;
  shoutbox_max_length: number;
  shoutbox_block_urls: boolean;
  shoutbox_profanity_list: string[];
  fraud_rules_enabled: boolean;
  country_detection_enabled: boolean;
  vpn_detection_enabled: boolean;
  vpn_block_countries: string[];
  vpn_provider: string;
  ipinfo_token: string;
  recaptcha_site_key: string;
  recaptcha_secret_key: string;
  recaptcha_threshold: number;
  payout_methods: Record<string, PayoutMethodCfg>;
  gift_card_brands: Record<string, string>;
  crypto_currencies: Record<string, string>;
  paypal_api_enabled: boolean;
  paypal_client_id: string;
  paypal_secret: string;
  paypal_sandbox: boolean;
  offer_max_age_days: number;
  hidden_offer_categories: string[];
  hidden_conversion_types: string[];
  footer_brand_html: string;
  footer_links_title: string;
  footer_links: FooterLinkCfg[];
  faq_items: FaqItemCfg[];
  active_theme: string;
  _meta: {
    prefix_locked: boolean;
    using_fallback_key: boolean;
    user_url: string;
    admin_url: string;
    delete_on_uninstall_armed: boolean;
  };
  [k: string]: unknown;
}

export interface OfferListItem {
  id: number | string;
  network: string;
  network_offer_id: number | string;
  adslot_id: number | string;
  name: string;
  icon: string | null;
  category: string | null;
  conversion_type: string | null;
  payout: string | null;
  payout_name: string | null;
  payout_usd: string | null;
  currency_amount: string | null;
  currency_name: string | null;
  reward_usd: string | null;
  epc: string | null;
  platform: string | null;
  platforms: string[] | null;
  devices: string[] | null;
  countries: string[] | null;
  offer_status: string | null;
  daily_cap: number | string | null;
  start_date: string | null;
  end_date: string | null;
  first_seen_at: string | null;
  last_refreshed_at: string | null;
}

export interface OfferDetail extends OfferListItem {
  description: string | null;
  landing_page: string | null;
  tracking_link_tpl: string | null;
  introduction: string | null;
  rules_requirements: string | null;
  conversion_instructions_short: string | null;
  conversion_instructions_long: string | null;
  tasks: unknown;
  cpe_instructions: unknown;
  raw_payload: unknown;
  [key: string]: unknown;
}

export interface OffersIndex extends Paginated<OfferListItem> {
  status_counts: Record<string, number>;
  conversion_types: string[];
  categories: string[];
}

/** Image attachment from the WordPress media library (GET /admin/media). */
export interface MediaItem {
  id: number;
  title: string;
  filename: string;
  url: string;
  thumb: string;
  width: number;
  height: number;
  mime: string;
  date: string;
}
