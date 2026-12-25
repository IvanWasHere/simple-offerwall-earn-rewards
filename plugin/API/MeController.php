<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\UserDevices;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Services\OfferService;
use SimpleOfferwall\Services\SurveyService;
use SimpleOfferwall\Services\ThemeService;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; session revocation must take effect immediately

class MeController extends BaseController
{
  /** Public SPA config (no auth). */
  public function config()
  {
    return $this->run(fn() => ThemeService::userConfig());
  }

  public function me()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      $hasQuestions = (bool) SurveyService::profileQuestions($u);
      return \SimpleOfferwall\Services\ProfileService::profile($u) + [
        'needs_profile' => $hasQuestions && empty($u->profile_completed_at),
        'currency_balance' => Settings::toCurrency((float) $u->balance),
      ];
    });
  }

  public function profileQuestions()
  {
    return $this->run(fn() => SurveyService::profileQuestions($this->requireUser()));
  }

  public function profileAnswers()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      $body = $this->body();
      $answers = $body['answers'] ?? ($body === array_values($body) ? $body : []);
      if (!is_array($answers)) {
        throw new ApiException('ow_earn_reward_invalid_answers', 'answers must be an array', 422);
      }
      return SurveyService::saveAnswers($u, $answers, $this->request);
    });
  }

  public function transactions()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      [$page, $per] = $this->page();
      $where = 'user_id = %d';
      $args = [(int) $u->id];
      $type = sanitize_key((string) $this->param('type', ''));
      if ($type) {
        $where .= ' AND type = %s';
        $args[] = $type;
      }
      $res = Transactions::paginate($where, $args, $page, $per, 'id DESC');
      $res['items'] = array_map([Transactions::class, 'toPublic'], $res['items']);
      return $res;
    });
  }

  public function devices()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      return array_map(fn($d) => [
        'id' => (int) $d->id,
        'user_agent' => $d->user_agent,
        'ip' => $d->ip,
        'ip_country' => $d->ip_country,
        'is_banned' => (bool) $d->is_banned,
        'is_current' => $this->session && (int) $this->session->device_id === (int) $d->id,
        'first_seen_at' => $d->first_seen_at,
        'last_seen_at' => $d->last_seen_at,
      ], UserDevices::findAllBy(['user_id' => (int) $u->id], 'last_seen_at DESC', 100));
    });
  }

  public function revokeDevice()
  {
    return $this->run(function () {
      $u = $this->requireUser();
      $d = UserDevices::findById($this->int('id'));
      if (!$d || (int) $d->user_id !== (int) $u->id) {
        throw new ApiException('ow_earn_reward_not_found', esc_html__('Device not found.', 'simple-offerwall-earn-rewards'), 404);
      }
      if ($this->session && (int) $this->session->device_id === (int) $d->id) {
        throw new ApiException('ow_earn_reward_current_device', esc_html__('You cannot revoke the device you are using. Log out instead.', 'simple-offerwall-earn-rewards'), 409);
      }
      UserDevices::updateRow((int) $d->id, ['is_banned' => 1]);
      global $wpdb;
      $wpdb->query($wpdb->prepare('UPDATE %i SET revoked_at = %s WHERE user_id = %d AND device_id = %d AND revoked_at IS NULL', simpleofferwall_table('user_sessions'), current_time('mysql'), $u->id, $d->id));
      return new \WP_REST_Response(null, 204);
    });
  }

  /** iframe/redirect network cards (§9.2). */
  public function networks()
  {
    return $this->run(fn() => OfferService::networkCards($this->requireUser()));
  }
}
