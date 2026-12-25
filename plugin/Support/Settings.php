<?php

namespace SimpleOfferwall\Support;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Global settings in the single wp_options row `simpleofferwall_settings` (§14.1).
 * Provider-specific settings live in wp_ow_earn_reward_providers (§5.12), not here.
 */
class Settings
{
  public const OPTION = 'simpleofferwall_settings';
  public const ACTIVE_THEME_OPTION = 'simpleofferwall_active_theme';

  /** Keys encrypted at rest and masked in REST responses. */
  public const SECRETS = ['paypal_secret', 'recaptcha_secret_key', 'ipinfo_token'];

  private static ?array $cache = null;

  public static function defaults(): array
  {
    return [
      'external_identifier_prefix' => 'sowpl',
      'user_endpoint' => '/surveys',
      'admin_endpoint' => '/survey/admin',
      'reward_share_pct' => 70,
      'min_payout_usd' => 5,
      'max_payout_usd' => 250,
      'currency' => 'USD',
      'currency_name_singular' => 'Coin',
      'currency_name_plural' => 'Coins',
      'usd_to_currency_rate' => 100,          // 1 USD = 100 Coins (display only; ledger is USD)
      'payout_hold_days' => 7,
      'hold_days_by_callback_type' => ['installation' => 7, 'optional' => 7, 'iap' => 7, 'iaa' => 7],
      'payout_min_account_age_days' => 7,
      'admin_email' => get_option('admin_email'),
      'remember_me_enabled' => false,
      'session_days' => 30,
      'trusted_proxy_header' => '',           // '' = REMOTE_ADDR only; or HTTP_X_FORWARDED_FOR / HTTP_CF_CONNECTING_IP
      // velocity (§8.3)
      'velocity' => [
        'signups_per_ip_hour' => 3,
        'login_devices_per_day' => 5,
        'survey_opens_per_hour' => 20,
        'survey_opens_per_day' => 100,
        'pending_usd_per_day' => 50,
        'pending_usd_lifetime_review' => 200,
        'payout_requests_per_day' => 1,
        'tickets_per_hour' => 0,              // 0 = no hourly limit
        'tickets_per_day' => 3,
        'tickets_per_campaign_day' => 1,
      ],
      // shoutbox (§14.9)
      'shoutbox_enabled' => true,
      'shoutbox_min_days' => 7,
      'shoutbox_min_lifetime_earned_usd' => 5.00,
      'shoutbox_rate_per_hour' => 10,
      'shoutbox_max_length' => 280,
      'shoutbox_block_urls' => true,
      'shoutbox_profanity_list' => [],
      // fraud / integrations
      'fraud_rules_enabled' => true,
      'country_detection_enabled' => true,  // users' country from their IP; asks ipapi.co / ipinfo.io once a network is enabled
      'vpn_detection_enabled' => false,     // opt-in: sends visitor IPs to ipapi.co / ipinfo.io
      'vpn_block_countries' => ['*'],
      'vpn_provider' => 'ipapi',              // ipapi | ipinfo
      'ipinfo_token' => '',
      'recaptcha_site_key' => '',
      'recaptcha_secret_key' => '',
      'recaptcha_threshold' => 0.7,
      // payouts (§12)
      'payout_methods' => [
        'paypal' => ['enabled' => true, 'fee_pct' => 0, 'min' => 5, 'max' => 250],
        'giftcard' => ['enabled' => true, 'fee_pct' => 0, 'min' => 5, 'max' => 100],
        'crypto' => ['enabled' => true, 'fee_pct' => 2, 'min' => 10, 'max' => 250],
      ],
      'gift_card_brands' => ['amazon_us' => 'Amazon US', 'amazon_de' => 'Amazon DE', 'googleplay' => 'Google Play', 'itunes' => 'iTunes'],
      'crypto_currencies' => ['USDT-TRC20' => 'USDT (TRC-20)', 'BTC' => 'Bitcoin', 'ETH' => 'Ethereum'],
      'paypal_api_enabled' => false,
      'paypal_client_id' => '',
      'paypal_secret' => '',
      'paypal_sandbox' => true,
      // engagement (portal redesign)
      'live_feed_enabled' => true,
      'referral_commission_pct' => 10,
      'referral_welcome_coins' => 100,
      'daily_bonus_enabled' => true,
      'daily_bonus_min_earned_coins_30d' => 1000,
      'daily_bonus_multipliers' => [1, 1.2, 1.4, 1.6, 1.8, 2, 2.5],
      'daily_bonus_base_by_level' => ['0' => 10, '10' => 20, '20' => 30, '30' => 40, '40' => 50, '70' => 75, '100' => 100],
      'xp_level_base' => 100,               // level n needs xp_level_base * n^2 XP (1 XP per coin earned)
      'quests_enabled' => true,
      'quests' => [
        ['key' => 'd_earn_120', 'period' => 'daily', 'goal' => 'earn_coins', 'target' => 120, 'reward_coins' => 25, 'title' => 'Earn 120 coins', 'cta' => 'offers'],
        ['key' => 'd_survey_1', 'period' => 'daily', 'goal' => 'complete_surveys', 'target' => 1, 'reward_coins' => 25, 'title' => 'Complete 1 survey', 'cta' => 'surveys'],
        ['key' => 'd_offer_1', 'period' => 'daily', 'goal' => 'complete_offers', 'target' => 1, 'reward_coins' => 25, 'title' => 'Complete 1 offer', 'cta' => 'offers'],
        ['key' => 'w_earn_900', 'period' => 'weekly', 'goal' => 'earn_coins', 'target' => 900, 'reward_coins' => 100, 'title' => 'Earn 900 coins', 'cta' => 'offers'],
        ['key' => 'w_walls_2', 'period' => 'weekly', 'goal' => 'distinct_walls', 'target' => 2, 'reward_coins' => 100, 'title' => 'Earn on 2 different walls', 'cta' => 'earn'],
        ['key' => 'w_survey_5', 'period' => 'weekly', 'goal' => 'complete_surveys', 'target' => 5, 'reward_coins' => 100, 'title' => 'Complete 5 surveys', 'cta' => 'surveys'],
      ],
      'leaderboard_enabled' => true,
      'leaderboard_size' => 25,
      'leaderboard_prizes_enabled' => false,
      'leaderboard_prizes' => [
        'surveys' => ['daily' => [250, 150, 100, 50, 25, 15, 10, 5, 3, 2], 'monthly' => [2500, 1500, 1000, 500, 250, 150, 100, 50, 30, 20]],
        'offers' => ['daily' => [250, 150, 100, 50, 25, 15, 10, 5, 3, 2], 'monthly' => [2500, 1500, 1000, 500, 250, 150, 100, 50, 30, 20]],
      ],
      'gift_card_brand_images' => [],
      'payout_method_images' => [],
      // portal footer: an extra column of admin-defined links (terms, privacy, social…)
      'footer_brand_html' => '',             // footer brand block (WYSIWYG); '' = logo + default tagline
      'footer_links_title' => 'Legal',
      'footer_links' => [],                  // [{label, url, new_tab}]
      'faq_items' => null,                   // [{question, answer}]; null = never saved → defaultFaq()
      // offers (§10.5)
      'offer_max_age_days' => 14,
      'hidden_offer_categories' => [],
      'hidden_conversion_types' => [],
    ];
  }

  /** All settings, secrets decrypted. */
  public static function all(): array
  {
    if (self::$cache !== null) {
      return self::$cache;
    }
    $stored = get_option(self::OPTION, []);
    $stored = is_array($stored) ? $stored : [];
    foreach (self::SECRETS as $key) {
      if (!empty($stored[$key])) {
        $stored[$key] = Crypto::decrypt($stored[$key]) ?? '';
      }
    }
    return self::$cache = array_replace_recursive(self::defaults(), $stored);
  }

  public static function get(string $key, $default = null)
  {
    $all = self::all();
    if (array_key_exists($key, $all)) {
      return $all[$key];
    }
    // dot notation: velocity.tickets_per_day
    $value = $all;
    foreach (explode('.', $key) as $part) {
      if (!is_array($value) || !array_key_exists($part, $value)) {
        return $default;
      }
      $value = $value[$part];
    }
    return $value;
  }

  /** Merge and persist; secrets get encrypted. */
  public static function update(array $values): array
  {
    $current = self::all();
    foreach ($values as $key => $value) {
      if (in_array($key, self::SECRETS, true) && is_string($value) && preg_match('/^\*+$|^.{2}\*{4,}.{2}$/', $value)) {
        continue; // untouched masked value sent back by the UI
      }
      $current[$key] = $value;
    }
    $store = $current;
    foreach (self::SECRETS as $key) {
      $store[$key] = !empty($store[$key]) ? Crypto::encrypt((string) $store[$key]) : '';
    }
    update_option(self::OPTION, $store, true);
    self::$cache = null;
    return self::all();
  }

  public const FAQ_MAX = 50;
  public const FAQ_QUESTION_MAX = 200;
  public const FAQ_ANSWER_MAX = 3000;
  /** HTML an FAQ answer may contain. */
  public const FAQ_ALLOWED_HTML = [
    'a' => ['href' => true, 'target' => true, 'rel' => true],
    'strong' => [],
    'b' => [],
    'em' => [],
    'i' => [],
    'br' => [],
    'p' => [],
    'ul' => [],
    'ol' => [],
    'li' => [],
  ];

  /** Built-in questions, shown until an admin saves the FAQ. {currency} and {rate} are filled in by the portal. */
  public static function defaultFaq(): array
  {
    $faq = [
      ['How do I earn?', 'Pick a survey, a task or a partner wall and complete it as described. When the partner confirms it, the {currency} land in your balance.'],
      ['What are {currency} worth?', '{currency} are our reward currency: {rate}. You can withdraw them from your wallet.'],
      ['Why is my reward pending?', 'Some partners hold rewards for a short review period before confirming them. Pending {currency} move to your available balance automatically once confirmed.'],
      ["I completed a task but wasn't credited.", 'Partners can take up to 24 hours to report. If it still has not arrived, open a support ticket and attach the related entry so we can chase it.'],
      ['How do withdrawals work?', 'Open your wallet, choose a payout method and enter the amount. Requests are reviewed and usually processed within a few days.'],
      ['Can I have more than one account?', 'No. One account per person and household. Duplicate accounts, VPNs and fake information lead to rewards being reversed and accounts closed.'],
      ['How does the daily bonus work?', 'Claim once per day to build a streak. Each consecutive day raises your multiplier; your level raises the base amount.'],
    ];
    return array_map(fn($f) => ['question' => $f[0], 'answer' => $f[1]], $faq);
  }

  /** The FAQ the portal shows: the admin's list (possibly empty) or, if never saved, the built-in one. */
  public static function faqItems(): array
  {
    $items = self::get('faq_items');
    return is_array($items) ? self::sanitizeFaq($items) : self::defaultFaq();
  }

  /**
   * Clean FAQ items from the admin UI: question (plain text), answer (basic HTML: links, bold, italic, lists, line
   * breaks). Rows missing either part are dropped.
   *
   * @return list<array{question: string, answer: string}>
   */
  public static function sanitizeFaq($items): array
  {
    $out = [];
    foreach (is_array($items) ? $items : [] as $item) {
      if (!is_array($item)) {
        continue;
      }
      $q = mb_substr(trim(sanitize_text_field((string) ($item['question'] ?? ''))), 0, self::FAQ_QUESTION_MAX);
      $a = trim(wp_kses((string) ($item['answer'] ?? ''), self::FAQ_ALLOWED_HTML));
      $a = str_replace(["\r\n", "\r"], "\n", $a);
      if ($q === '' || $a === '' || mb_strlen($a) > self::FAQ_ANSWER_MAX) {
        continue;
      }
      $out[] = ['question' => $q, 'answer' => $a];
      if (count($out) >= self::FAQ_MAX) {
        break;
      }
    }
    return $out;
  }

  public const FOOTER_LINKS_MAX = 20;
  public const FOOTER_BRAND_MAX = 10000;

  /** Footer brand HTML from the WYSIWYG editor: post-safe HTML only (wp_kses_post), capped in length. */
  public static function sanitizeFooterBrand($html): string
  {
    $html = trim(wp_kses_post((string) $html));
    return mb_strlen($html) > self::FOOTER_BRAND_MAX ? '' : $html;
  }

  /**
   * Clean footer links from the admin UI: label (plain text, ≤ 60 chars), url (http(s), mailto, tel or a
   * site-relative path), new_tab flag. Rows without a label or a usable URL are dropped.
   *
   * @return list<array{label: string, url: string, new_tab: bool}>
   */
  public static function sanitizeFooterLinks($links): array
  {
    $out = [];
    foreach (is_array($links) ? $links : [] as $link) {
      if (!is_array($link)) {
        continue;
      }
      $label = mb_substr(trim(sanitize_text_field((string) ($link['label'] ?? ''))), 0, 60);
      $url = self::sanitizeLinkUrl((string) ($link['url'] ?? ''));
      if ($label === '' || $url === '') {
        continue;
      }
      $out[] = ['label' => $label, 'url' => $url, 'new_tab' => !empty($link['new_tab'])];
      if (count($out) >= self::FOOTER_LINKS_MAX) {
        break;
      }
    }
    return $out;
  }

  /** http(s)://, mailto:, tel: or a path starting with a single "/"; anything else (javascript:, data:, //host) → ''. */
  public static function sanitizeLinkUrl(string $url): string
  {
    $url = trim($url);
    if ($url === '' || mb_strlen($url) > 500) {
      return '';
    }
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
      return preg_match('#^/[^\s<>"\'`\\\\]*$#', $url) ? $url : '';
    }
    if (!preg_match('#^(https?://|mailto:|tel:)#i', $url)) {
      return '';
    }
    return (string) esc_url_raw($url, ['http', 'https', 'mailto', 'tel']);
  }

  public static function masked(): array
  {
    $all = self::all();
    foreach (self::SECRETS as $key) {
      $all[$key] = Crypto::mask($all[$key] ?? '');
    }
    $all['active_theme'] = self::activeTheme();
    $all['faq_items'] = self::faqItems();
    return $all;
  }

  public static function seedDefaults(): void
  {
    if (get_option(self::OPTION) === false) {
      add_option(self::OPTION, self::defaults(), '', true);
    }
    if (get_option(self::ACTIVE_THEME_OPTION) === false) {
      add_option(self::ACTIVE_THEME_OPTION, 'default', '', true);
    }
  }

  public static function activeTheme(): string
  {
    return (string) get_option(self::ACTIVE_THEME_OPTION, 'default');
  }

  public static function flush(): void
  {
    self::$cache = null;
  }

  public static function userBase(): string
  {
    return '/' . trim((string) self::get('user_endpoint', '/surveys'), '/');
  }

  public static function adminBase(): string
  {
    return '/' . trim((string) self::get('admin_endpoint', '/survey/admin'), '/');
  }

  /** USD → display currency (coins). */
  public static function toCurrency(float $usd): float
  {
    return round($usd * (float) self::get('usd_to_currency_rate', 100), 2);
  }
}
