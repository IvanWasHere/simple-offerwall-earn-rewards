<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\UserProfileAnswers;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Network\Dto\SurveyRequest;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\DeviceDetector;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\Log;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; profile answers are upserted directly

/**
 * Server-side survey proxy (§10): the browser never sees external_identifier or upstream URLs.
 * Merges every enabled survey_api provider.
 */
class SurveyService
{
  /** Appendix B shape. */
  public static function list(object $user, \WP_REST_Request $req): array
  {
    $providers = Providers::enabled(['survey_api']);
    $deviceId = DeviceService::activeDeviceId((int) $user->id);
    $ua = ClientContext::userAgent($req);
    $hintsArr = ClientContext::clientHints($req);
    $answers = self::answersFor((int) $user->id);
    $out = ['filters' => [], 'surveywall' => [], 'profiler' => ['missing_profiler' => false, 'missing_profiler_qualifications' => 0], 'surveys' => [], 'errors' => []];

    foreach ($providers as $provider) {
      $adapter = NetworkRegistry::instantiate($provider);
      if (!$adapter) {
        continue;
      }
      $sr = new SurveyRequest(
        adslotId: $adapter->getAdslot(),
        externalIdentifier: ExternalIdentifier::forUser($user),
        ip: ClientContext::ip(),
        userAgent: $ua,
        language: self::language($req),
        clientHints: $hintsArr ? wp_json_encode($hintsArr) : null,
        targeting: in_array($req->get_param('targeting'), ['desktop', 'android_phone', 'android_tablet', 'ios_phone', 'ios_tablet'], true) ? (string) $req->get_param('targeting') : DeviceDetector::ayetTargeting($ua, $hintsArr),
        numSurveys: min(50, max(1, (int) ($req->get_param('num') ?: 20))),
        sort: in_array($req->get_param('sort'), ['loi', 'payout', 'cr', 'eepm', 'cph'], true) ? $req->get_param('sort') : null,
        minimumPayout: is_numeric($req->get_param('min_payout')) ? (float) $req->get_param('min_payout') : null,
        profileAnswers: $answers,
        deviceId: $deviceId,
      );
      $cacheKey = 'ow_earn_reward_surveys_' . $user->id . '_' . md5($provider->code . serialize([$sr->sort, $sr->numSurveys, $sr->minimumPayout, $sr->targeting, $answers, (int) get_transient('ow_earn_reward_surveys_rev_' . $user->id)]));
      $resp = get_transient($cacheKey);
      if (!$resp) {
        $resp = $adapter->getSurveyList($sr);
        if ($resp->error) {
          self::recordProviderError($provider, $resp->error === 'profiling_hash_mismatch'
            ? 'HTTP 401: the Profiling Data Validation Hash stored for this provider does not match ayeT-Studios.'
            : 'Survey fetch failed: ' . $resp->error);
          $out['errors'][] = ['network' => $provider->code, 'error' => $resp->error];
          continue;
        }
        if ($resp->surveys) {
          set_transient($cacheKey, $resp, 60); // never cache an empty list
        }
      }
      $out['filters'] = $out['filters'] ?: $resp->filters;
      $out['surveywall'] = $out['surveywall'] ?: array_intersect_key($resp->surveywall, array_flip(['currency_name_singular', 'currency_name_plural', 'currency_sale', 'currency_sale_multiplier']));
      $out['profiler']['missing_profiler'] = $out['profiler']['missing_profiler'] || !empty($resp->profiler['missing_profiler']);
      $out['profiler']['missing_profiler_qualifications'] += (int) ($resp->profiler['missing_profiler_qualifications'] ?? 0);

      $share = RewardCalculator::sharePct($provider, (float) Settings::get('reward_share_pct', 70));
      foreach ($resp->surveys as $s) {
        $card = self::card($user, $provider->code, $s, $share, $provider);
        if ($card) {
          $out['surveys'][] = $card;
        }
      }
    }
    $out['surveywall'] += [
      'currency_name_singular' => Settings::get('currency_name_singular'),
      'currency_name_plural' => Settings::get('currency_name_plural'),
    ];
    return $out;
  }

  /** Languages like the ayeT SDK sends them (navigator.languages joined), else Accept-Language. */
  private static function language(\WP_REST_Request $req): string
  {
    $l = (string) $req->get_param('language');
    if ($l !== '' && preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*(,[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*){0,9}$/', $l)) {
      return $l;
    }
    return ClientContext::language($req);
  }

  /** Estimated USD reward from CPI (virtual currency): CPI / currency rate × share. */
  public static function estimateRewardUsd(float $cpi, float $sharePct): float
  {
    $rate = (float) Settings::get('usd_to_currency_rate', 100) ?: 100;
    return round($cpi / $rate * $sharePct / 100, 2);
  }

  /** Token lifetime: covers the portal's 15-minute localStorage cache with margin. */
  public const OPEN_TOKEN_TTL = 3600;

  /**
   * One survey card built straight from the upstream JSON (§10, revised): nothing is written to
   * the database. The upstream URL travels only inside an encrypted, user-bound open token.
   */
  public static function card(object $user, string $network, array $s, float $share, ?object $provider = null): ?array
  {
    $sid = (int) ($s['id'] ?? 0);
    $url = (string) ($s['url'] ?? '');
    if ($sid <= 0 || !preg_match('#^https?://#i', $url)) {
      return null;
    }
    $cpi = (float) ($s['cpi'] ?? 0);
    // currency mode: the adslot's cpi IS the coins credited; share mode: estimate from cpi
    $reward = RewardCalculator::mode($provider) === 'currency' ? round($cpi / CoinLedger::rate(), 4) : self::estimateRewardUsd($cpi, $share);
    $token = \SimpleOfferwall\Support\Crypto::encryptArray([
      'u' => (int) $user->id,
      'n' => $network,
      's' => $sid,
      'c' => (string) ($s['category'] ?? ''),
      'url' => $url,
      'exp' => time() + self::OPEN_TOKEN_TTL,
    ]);
    return [
      'id' => $network . ':' . $sid,
      'network' => $network,
      'network_survey_id' => $sid,
      'reward_usd' => $reward,
      'reward_coins' => \SimpleOfferwall\Services\CoinLedger::toCoins($reward),
      'reward_display' => number_format(Settings::toCurrency($reward), 0) . ' ' . Settings::get('currency_name_plural'),
      'cpi' => $cpi,
      'loi_minutes' => (int) ($s['loi'] ?? 0),
      'category' => isset($s['category']) ? (string) $s['category'] : null,
      'category_icon_svg' => isset($s['category_icon_svg']) ? (string) $s['category_icon_svg'] : null,
      'category_icon_gif' => isset($s['category_icon_gif']) ? (string) $s['category_icon_gif'] : null,
      'remaining_completes' => isset($s['remaining_completes']) ? (int) $s['remaining_completes'] : null,
      'is_new' => !empty($s['is_new']),
      'cr' => isset($s['cr']) ? (float) $s['cr'] : null,
      'rating_average' => isset($s['rating_average']) ? (float) $s['rating_average'] : null,
      'rating_count' => isset($s['rating_count']) ? (int) $s['rating_count'] : null,
      'missing_qualifications' => (int) ($s['missing_qualifications'] ?? 0),
      'open_token' => $token,
      'expires_at' => gmdate('c', time() + self::OPEN_TOKEN_TTL),
    ];
  }

  /** §10.3 (revised): open a survey from its token — no survey row exists. */
  public static function openToken(object $user, string $token): array
  {
    $d = \SimpleOfferwall\Support\Crypto::decryptArray($token);
    if (!$d || (int) ($d['u'] ?? 0) !== (int) $user->id || empty($d['url'])) {
      throw new ApiException('ow_earn_reward_not_found', esc_html__('Survey not found. Please refresh the list.', 'simple-offerwall-earn-rewards'), 404);
    }
    if ((int) ($d['exp'] ?? 0) < time()) {
      throw new ApiException('ow_earn_reward_expired', esc_html__('This survey has expired. Please refresh the list.', 'simple-offerwall-earn-rewards'), 410);
    }
    $since1h = simpleofferwall_now('-1 hour');
    $since1d = simpleofferwall_now('-1 day');
    $hour = FraudService::countEvents('survey_opened', (int) $user->id, $since1h);
    $day = FraudService::countEvents('survey_opened', (int) $user->id, $since1d);
    if (FraudService::velocityExceeded('survey_opens_per_hour', $hour, (int) Settings::get('velocity.survey_opens_per_hour', 20), (int) $user->id)
      || FraudService::velocityExceeded('survey_opens_per_day', $day, (int) Settings::get('velocity.survey_opens_per_day', 100), (int) $user->id)) {
      throw new ApiException('ow_earn_reward_velocity', esc_html__('You have opened too many surveys recently. Please take a break and try again later.', 'simple-offerwall-earn-rewards'), 429);
    }
    $name = ucfirst((string) ($d['c'] ?: 'survey')) . ' survey #' . (int) $d['s'];
    FraudService::logEvent('survey_opened', (int) $user->id, ['network' => $d['n'], 'survey_id' => (int) $d['s'], 'name' => $name], 'info');
    StatsService::incrementDaily(['clicks' => 1]);
    StatsService::incrementCampaign((string) $d['n'], 'survey', (int) $d['s'], $name, ['clicks' => 1]);
    // opened links are used up at some networks (BitLabs): the next list must be fetched again
    set_transient('ow_earn_reward_surveys_rev_' . $user->id, time(), 300);
    return ['redirect_url' => (string) $d['url']];
  }

  /** @return array<int,string> questionId => answer */
  public static function answersFor(int $userId): array
  {
    $out = [];
    foreach (UserProfileAnswers::findAllBy(['user_id' => $userId], 'question_id ASC') as $a) {
      $out[(int) $a->question_id] = (string) $a->answer_value;
    }
    return $out;
  }

  /** §10.2: profile questions of the first enabled survey_api provider. */
  public static function profileQuestions(object $user): array
  {
    $questions = [];
    foreach (Providers::enabled(['survey_api']) as $p) {
      $adapter = NetworkRegistry::instantiate($p);
      foreach ($adapter ? $adapter->getProfileQuestions() : [] as $q) {
        $questions[$q['question_id']] = $q;
      }
    }
    $answers = self::answersFor((int) $user->id);
    return array_values(array_map(fn($q) => $q + ['answer' => $answers[$q['question_id']] ?? null], $questions));
  }

  /** §10.2 steps 1–4. $answers: [{question_id, answer}] */
  public static function saveAnswers(object $user, array $answers, \WP_REST_Request $req): array
  {
    $questions = [];
    foreach (self::profileQuestions($user) as $q) {
      $questions[(int) $q['question_id']] = $q;
    }
    $now = current_time('mysql');
    global $wpdb;
    foreach ($answers as $a) {
      $qid = (int) ($a['question_id'] ?? 0);
      $q = $questions[$qid] ?? null;
      if (!$q) {
        continue;
      }
      $value = $a['answer'] ?? '';
      if ($q['kind'] === 'multiselect') {
        $vals = array_map('strval', (array) $value);
        $allowed = array_column($q['options'], 'value');
        $vals = $allowed ? array_values(array_intersect($vals, $allowed)) : $vals;
        $value = implode(',', $vals);
      } elseif ($q['kind'] === 'select') {
        $allowed = array_column($q['options'], 'value');
        if ($allowed && !in_array((string) $value, $allowed, true)) {
          /* translators: %s: profile question label */
          throw new ApiException('ow_earn_reward_invalid_answer', sprintf(esc_html__('Invalid answer for "%s".', 'simple-offerwall-earn-rewards'), esc_html($q['label'])), 422);
        }
      } elseif ($q['kind'] === 'date') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
          /* translators: %s: profile question label */
          throw new ApiException('ow_earn_reward_invalid_answer', sprintf(esc_html__('Please enter a date for "%s".', 'simple-offerwall-earn-rewards'), esc_html($q['label'])), 422);
        }
      }
      $value = mb_substr(sanitize_text_field((string) $value), 0, 500);
      if ($value === '') {
        continue;
      }
      $wpdb->query($wpdb->prepare(
        'INSERT INTO %i (user_id, question_id, question_kind, answer_value, created_at, updated_at) VALUES (%d, %d, %s, %s, %s, %s)
         ON DUPLICATE KEY UPDATE answer_value = VALUES(answer_value), question_kind = VALUES(question_kind), updated_at = VALUES(updated_at)',
        UserProfileAnswers::t(),
        $user->id,
        $qid,
        $q['kind'],
        $value,
        $now,
        $now
      ));
    }
    Users::updateRow((int) $user->id, ['profile_completed_at' => $now, 'updated_at' => $now]);

    // optional dry-run against the first survey provider to verify the hash + qualifications
    $missing = 0;
    $hashOk = true;
    foreach (Providers::enabled(['survey_api']) as $p) {
      $adapter = NetworkRegistry::instantiate($p);
      if (!$adapter || !$adapter->getProfileQuestions()) {
        continue; // this network does not use our profile answers
      }
      try {
        $ua = ClientContext::userAgent($req);
        $resp = $adapter->getSurveyList(new SurveyRequest($adapter->getAdslot(), ExternalIdentifier::forUser($user), ClientContext::ip(), $ua, ClientContext::language($req), null, DeviceDetector::ayetTargeting($ua), 1, null, null, self::answersFor((int) $user->id), DeviceService::activeDeviceId((int) $user->id)));
        if ($resp->error === 'profiling_hash_mismatch') {
          $hashOk = false;
          self::recordProviderError($p, 'HTTP 401: the Profiling Data Validation Hash stored for this provider does not match ayeT-Studios.');
        } elseif (!$resp->error) {
          $missing += (int) ($resp->profiler['missing_profiler_qualifications'] ?? 0);
        }
      } catch (\Throwable $e) {
        Log::warning('profile dry-run failed: ' . $e->getMessage());
      }
      break;
    }
    return ['ok' => true, 'hash_ok' => $hashOk, 'missing_profiler_qualifications' => $missing];
  }

  public static function recordProviderError(object $provider, string $message): void
  {
    Providers::updateRow((int) $provider->id, ['last_error' => $message, 'last_error_at' => current_time('mysql')]);
    Log::error("[{$provider->code}] {$message}");
  }
}
