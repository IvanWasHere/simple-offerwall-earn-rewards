<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\FraudEvents;
use SimpleOfferwall\Models\Payouts;
use SimpleOfferwall\Models\SupportTickets;
use SimpleOfferwall\Models\Transactions;
use SimpleOfferwall\Models\UserDevices;
use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Models\UserSessions;
use SimpleOfferwall\Services\AuditService;
use SimpleOfferwall\Services\AuthService;
use SimpleOfferwall\Services\PayoutService;
use SimpleOfferwall\Services\TaskPayoutService;
use SimpleOfferwall\Services\TicketService;
use SimpleOfferwall\Services\UsersService;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin user views must show live data

/** Users management (§14.6). */
class UsersController extends BaseController
{
  private function adminRow(object $u): array
  {
    return [
      'id' => (int) $u->id,
      'email' => $u->email,
      'display_name' => $u->display_name ?? null,
      'profile_public' => (bool) ($u->profile_public ?? 1),
      'referred_by' => !empty($u->referred_by) ? (int) $u->referred_by : null,
      'referral_code' => $u->referral_code ?? null,
      'external_identifier' => $u->external_identifier,
      'status' => $u->status,
      'role' => $u->role ?? 'user',
      'ban_reason' => $u->ban_reason,
      'balance' => round((float) $u->balance, 4),
      'pending_balance' => round((float) $u->pending_balance, 4),
      'lifetime_earned' => round((float) $u->lifetime_earned, 4),
      'lifetime_paid_out' => round((float) $u->lifetime_paid_out, 4),
      'country_code' => $u->country_code,
      'signup_ip' => $u->signup_ip,
      'device_count' => isset($u->device_count) ? (int) $u->device_count : null,
      'payout_method' => $u->payout_method,
      'payout_address' => $u->payout_address,
      'created_by_admin' => (bool) $u->created_by_admin,
      'admin_note' => $u->admin_note,
      'shoutbox_muted_until' => $u->shoutbox_muted_until,
      'profile_completed_at' => $u->profile_completed_at,
      'created_at' => $u->created_at,
      'last_login_at' => $u->last_login_at,
    ];
  }

  public function index()
  {
    return $this->run(function () {
      global $wpdb;
      [$page, $per] = $this->page();
      $where = '1=1';
      $args = [];
      if ($q = trim(sanitize_text_field((string) $this->param('search', '')))) {
        $like = '%' . $wpdb->esc_like(strtolower($q)) . '%';
        $where .= ' AND (email_normalized LIKE %s OR external_identifier LIKE %s OR signup_ip = %s OR id = %d)';
        array_push($args, $like, $like, $q, (int) $q);
      }
      if (in_array($this->param('role'), ['user', 'admin'], true)) {
        $where .= ' AND role = %s';
        $args[] = $this->param('role');
      }
      if ($s = sanitize_key((string) $this->param('status', ''))) {
        $where .= ' AND status = %s';
        $args[] = $s;
      }
      if ($c = strtoupper(substr(sanitize_text_field((string) $this->param('country', '')), 0, 2))) {
        $where .= ' AND country_code = %s';
        $args[] = $c;
      }
      if ($from = sanitize_text_field((string) $this->param('from', ''))) {
        $where .= ' AND created_at >= %s';
        $args[] = $from . ' 00:00:00';
      }
      if ($to = sanitize_text_field((string) $this->param('to', ''))) {
        $where .= ' AND created_at <= %s';
        $args[] = $to . ' 23:59:59';
      }
      $sort = in_array($this->param('sort'), ['id', 'balance', 'lifetime_earned', 'created_at', 'last_login_at'], true) ? $this->param('sort') : 'id';
      $dir = strtolower((string) $this->param('dir', 'desc')) === 'asc' ? 'ASC' : 'DESC';
      $select = '*, (SELECT COUNT(*) FROM ' . UserDevices::t() . ' d WHERE d.user_id = ' . Users::t() . '.id) AS device_count';
      if ($this->param('format') === 'csv') {
        $res = Users::paginate($where, $args, 1, 200, "{$sort} {$dir}", $select);
        $total = $res['total'];
        $rows = $res['items'];
        for ($p = 2; ($p - 1) * 200 < min($total, 20000); $p++) {
          $rows = array_merge($rows, Users::paginate($where, $args, $p, 200, "{$sort} {$dir}", $select)['items']);
        }
        $lines = ['id,email,external_identifier,status,balance,pending_balance,lifetime_earned,lifetime_paid_out,country,devices,created_at,last_login_at'];
        foreach ($rows as $u) {
          $lines[] = implode(',', array_map(fn($v) => '"' . str_replace('"', '""', ltrim((string) $v, '=+-@')) . '"', [$u->id, $u->email, $u->external_identifier, $u->status, $u->balance, $u->pending_balance, $u->lifetime_earned, $u->lifetime_paid_out, $u->country_code, $u->device_count, $u->created_at, $u->last_login_at]));
        }
        AuditService::log('users_exported', 'user', null, ['count' => count($rows)]);
        return ['filename' => 'users-' . current_time('Ymd-His') . '.csv', 'csv' => implode("\n", $lines) . "\n"];
      }
      $res = Users::paginate($where, $args, $page, $per, "{$sort} {$dir}", $select);
      $res['items'] = array_map([$this, 'adminRow'], $res['items']);
      return $res;
    });
  }

  public function create()
  {
    return $this->run(fn() => $this->response($this->adminRow(AuthService::adminCreate($this->body())), 201));
  }

  private function user(): object
  {
    return Users::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'User not found', 404);
  }

  public function show()
  {
    return $this->run(function () {
      $u = $this->user();
      $u->device_count = UserDevices::countBy(['user_id' => (int) $u->id]);
      return $this->adminRow($u);
    });
  }

  public function update()
  {
    return $this->run(function () {
      $u = $this->user();
      $in = $this->body();
      if (isset($in['status']) && $in['status'] !== $u->status) {
        UsersService::setStatus((int) $u->id, (string) $in['status'], $in['reason'] ?? $in['ban_reason'] ?? null);
      }
      $fields = [];
      if (isset($in['role']) && in_array($in['role'], ['user', 'admin'], true) && $in['role'] !== ($u->role ?? 'user')) {
        if ($in['role'] === 'user') {
          global $wpdb;
          $admins = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE role = 'admin' AND status = 'active'", Users::t()));
          if ($admins <= 1 || (\SimpleOfferwall\Support\AdminGate::$admin && (int) \SimpleOfferwall\Support\AdminGate::$admin->id === (int) $u->id)) {
            throw new ApiException('ow_earn_reward_last_admin', 'You cannot remove the admin role from yourself or from the last admin.', 409);
          }
        }
        $fields['role'] = $in['role'];
        UserSessions::revokeAllForUser((int) $u->id);
      }
      if (isset($in['payout_method']) && in_array($in['payout_method'], ['paypal', 'giftcard', 'crypto'], true)) {
        $fields['payout_method'] = $in['payout_method'];
      }
      foreach (['payout_address' => 255, 'admin_note' => 255] as $k => $len) {
        if (array_key_exists($k, $in)) {
          $fields[$k] = $in[$k] === null ? null : mb_substr(sanitize_text_field((string) $in[$k]), 0, $len);
        }
      }
      if (isset($in['country_code'])) {
        $fields['country_code'] = $in['country_code'] ? strtoupper(substr(sanitize_text_field($in['country_code']), 0, 2)) : null;
      }
      if (isset($in['email']) && is_email($in['email']) && Users::normalizeEmail($in['email']) !== $u->email_normalized) {
        if (Users::findByEmail($in['email'])) {
          throw new ApiException('ow_earn_reward_email_taken', 'Email already in use.', 409);
        }
        $fields['email'] = sanitize_email($in['email']);
        $fields['email_normalized'] = Users::normalizeEmail($in['email']);
      }
      if (!empty($in['password'])) {
        if (strlen((string) $in['password']) < 8) {
          throw new ApiException('ow_earn_reward_weak_password', 'Password must be at least 8 characters.', 422);
        }
        [$fields['password_hash'], $fields['password_algo']] = AuthService::hashPassword((string) $in['password']);
      }
      if ($fields) {
        $fields['updated_at'] = current_time('mysql');
        Users::updateRow((int) $u->id, $fields);
        AuditService::log('user_updated', 'user', (int) $u->id, ['fields' => array_values(array_diff(array_keys($fields), ['password_hash', 'updated_at']))]);
      }
      return $this->adminRow(Users::findById((int) $u->id));
    });
  }

  public function grantReward()
  {
    return $this->run(function () {
      $u = $this->user();
      $in = $this->body();
      $txId = UsersService::grantReward((int) $u->id, (float) ($in['amount_usd'] ?? 0), (string) ($in['reason'] ?? ''), !empty($in['allow_negative']));
      return ['transaction_id' => $txId, 'user' => $this->adminRow(Users::findById((int) $u->id))];
    });
  }

  /** The tasks of one offer (network + campaign_id) with their payout state for this user. */
  public function taskPayouts()
  {
    return $this->run(fn() => TaskPayoutService::forUser((int) $this->user()->id, sanitize_key((string) $this->param('network', '')), $this->int('campaign_id')));
  }

  public function payTasks()
  {
    return $this->run(function () {
      $in = $this->body();
      return TaskPayoutService::pay((int) $this->user()->id, sanitize_key((string) ($in['network'] ?? '')), (int) ($in['campaign_id'] ?? 0), (array) ($in['tasks'] ?? []), !empty($in['ticket_id']) ? (int) $in['ticket_id'] : null, !empty($in['finish']), (string) ($in['response'] ?? ''));
    });
  }

  public function mute()
  {
    return $this->run(fn() => $this->adminRow(UsersService::mute((int) $this->user()->id, (int) ($this->body()['days'] ?? 0))));
  }

  public function revokeSession()
  {
    return $this->run(function () {
      $u = $this->user();
      $s = UserSessions::findById($this->int('session_id'));
      if (!$s || (int) $s->user_id !== (int) $u->id) {
        throw new ApiException('ow_earn_reward_not_found', 'Session not found', 404);
      }
      UserSessions::revoke((int) $s->id);
      AuditService::log('session_revoked', 'user', (int) $u->id, ['session_id' => (int) $s->id]);
      return ['ok' => true];
    });
  }

  public function banDevice()
  {
    return $this->run(function () {
      $u = $this->user();
      $d = UserDevices::findById($this->int('device_id'));
      if (!$d || (int) $d->user_id !== (int) $u->id) {
        throw new ApiException('ow_earn_reward_not_found', 'Device not found', 404);
      }
      $banned = !empty($this->body()['banned']);
      UserDevices::updateRow((int) $d->id, ['is_banned' => $banned ? 1 : 0]);
      AuditService::log($banned ? 'device_banned' : 'device_unbanned', 'user', (int) $u->id, ['device_id' => (int) $d->id]);
      return ['ok' => true];
    });
  }

  /** Lazily loaded detail tabs (§6.2). */
  public function tab()
  {
    return $this->run(function () {
      global $wpdb;
      $u = $this->user();
      $uid = (int) $u->id;
      [$page, $per] = $this->page();
      switch ((string) $this->param('tab')) {
        case 'offers-clicked':
          $imp = simpleofferwall_table('offer_impressions');
          $off = simpleofferwall_table('offers');
          $fe = simpleofferwall_table('fraud_events');
          $tx = Transactions::t();
          $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM (
               SELECT 'offer' AS campaign_type, o.name, o.network, o.network_offer_id AS campaign_id, i.event, i.created_at AS at, i.device_id, i.ip,
                      (SELECT t.status FROM %i t WHERE t.user_id = i.user_id AND t.network = o.network AND t.offer_id = o.network_offer_id AND t.type = 'credit' LIMIT 1) AS conversion_status,
                      (SELECT t.reward_usd FROM %i t WHERE t.user_id = i.user_id AND t.network = o.network AND t.offer_id = o.network_offer_id AND t.type = 'credit' LIMIT 1) AS reward_usd
                 FROM %i i JOIN %i o ON o.id = i.offer_id WHERE i.user_id = %d AND i.event IN ('clicked','opened')
               UNION ALL
               SELECT 'survey', JSON_UNQUOTE(JSON_EXTRACT(f.detail, '$.name')), JSON_UNQUOTE(JSON_EXTRACT(f.detail, '$.network')), CAST(JSON_EXTRACT(f.detail, '$.survey_id') AS UNSIGNED), 'opened', f.created_at, f.device_id, f.ip,
                      (SELECT t.status FROM %i t WHERE t.user_id = f.user_id AND t.type = 'credit' AND t.offer_id = CAST(JSON_EXTRACT(f.detail, '$.survey_id') AS UNSIGNED) LIMIT 1),
                      (SELECT t.reward_usd FROM %i t WHERE t.user_id = f.user_id AND t.type = 'credit' AND t.offer_id = CAST(JSON_EXTRACT(f.detail, '$.survey_id') AS UNSIGNED) LIMIT 1)
                 FROM %i f WHERE f.user_id = %d AND f.event_type = 'survey_opened'
             ) x ORDER BY at DESC LIMIT %d OFFSET %d",
            $tx,
            $tx,
            $imp,
            $off,
            $uid,
            $tx,
            $tx,
            $fe,
            $uid,
            $per,
            ($page - 1) * $per
          )) ?: [];
          return ['items' => $rows, 'page' => $page, 'per_page' => $per];
        case 'earnings':
          return Transactions::paginate("user_id = %d AND direction = 'in'", [$uid], $page, $per);
        case 'transactions':
          return Transactions::paginate('user_id = %d', [$uid], $page, $per);
        case 'payouts':
          $res = Payouts::paginate('user_id = %d', [$uid], $page, $per);
          $res['items'] = array_map(fn($p) => PayoutService::toPublic($p, false), $res['items']);
          return $res;
        case 'devices':
          return ['items' => UserDevices::findAllBy(['user_id' => $uid], 'last_seen_at DESC', 500)];
        case 'ip-addresses':
          $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ip, MIN(first_seen) first_seen, MAX(last_seen) last_seen, GROUP_CONCAT(DISTINCT source) sources, MAX(country) country, MAX(vpn) is_vpn FROM (
               SELECT ip, first_seen_at first_seen, last_seen_at last_seen, 'device' source, ip_country country, ip_is_vpn vpn FROM %i WHERE user_id = %d
               UNION ALL SELECT ip, created_at, last_used_at, 'session', NULL, 0 FROM %i WHERE user_id = %d
             ) x GROUP BY ip ORDER BY last_seen DESC LIMIT 500",
            UserDevices::t(),
            $uid,
            UserSessions::t(),
            $uid
          )) ?: [];
          foreach ($rows as $r) {
            $r->shared_with = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT user_id) FROM %i WHERE ip = %s AND user_id <> %d', UserDevices::t(), $r->ip, $uid));
            $r->is_vpn = (bool) $r->is_vpn;
          }
          return ['items' => $rows];
        case 'fraud':
          return FraudEvents::paginate('user_id = %d', [$uid], $page, $per);
        case 'sessions':
          return ['items' => array_map(function ($s) {
            unset($s->token_hash);
            $s->active = !$s->revoked_at && strtotime($s->expires_at) > current_time('timestamp');
            return $s;
          }, UserSessions::findAllBy(['user_id' => $uid], 'id DESC', 200))];
        case 'tickets':
          $res = SupportTickets::paginate('user_id = %d', [$uid], $page, $per);
          $res['items'] = array_map([TicketService::class, 'toPublic'], $res['items']);
          return $res;
      }
      throw new ApiException('ow_earn_reward_unknown_tab', 'Unknown tab', 404);
    });
  }
}
