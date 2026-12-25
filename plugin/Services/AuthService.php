<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\Users;
use SimpleOfferwall\Models\UserSessions;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\ExternalIdentifier;
use SimpleOfferwall\Support\IpReputation;
use SimpleOfferwall\Support\Recaptcha;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; signup velocity counts must be live, never cached

/**
 * Registration, login, sessions (§7). Completely independent of wp_users.
 */
class AuthService
{
  public static function passwordAlgo(): array
  {
    if (defined('PASSWORD_ARGON2ID')) {
      return [PASSWORD_ARGON2ID, 'argon2id', []];
    }
    return [PASSWORD_BCRYPT, 'bcrypt', ['cost' => 12]];
  }

  public static function hashPassword(string $password): array
  {
    [$algo, $name, $opts] = self::passwordAlgo();
    return [password_hash($password, $algo, $opts), $name];
  }

  /** Per-IP rate limit for auth routes (60s window, §16). */
  public static function rateLimit(string $action, string $ip, int $max): void
  {
    $key = 'ow_earn_reward_rl_' . $action . '_' . md5($ip);
    $count = (int) get_transient($key);
    if ($count >= $max) {
      throw new ApiException('ow_earn_reward_rate_limited', esc_html__('Too many attempts. Please wait a minute and try again.', 'simple-offerwall-earn-rewards'), 429);
    }
    set_transient($key, $count + 1, 60);
  }

  public static function validateCredentials(string $email, string $password): void
  {
    if (!is_email($email)) {
      throw new ApiException('ow_earn_reward_invalid_email', esc_html__('Please enter a valid email address.', 'simple-offerwall-earn-rewards'), 422);
    }
    if (strlen($password) < 8) {
      throw new ApiException('ow_earn_reward_weak_password', esc_html__('Password must be at least 8 characters.', 'simple-offerwall-earn-rewards'), 422);
    }
  }

  /**
   * §7.1. $input: email, password, fingerprint{ua,screen,tz,canvas,client_hints}, language, recaptcha_token
   * @return array{token: string, user: array}
   */
  public static function register(array $input, \WP_REST_Request $req): array
  {
    $ip = ClientContext::ip();
    self::rateLimit('register', $ip, 5);
    $email = sanitize_email((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    self::validateCredentials($email, $password);
    if (Users::findByEmail($email)) {
      throw new ApiException('ow_earn_reward_email_taken', esc_html__('An account with this email already exists.', 'simple-offerwall-earn-rewards'), 409);
    }

    // velocity: signups per IP per hour
    global $wpdb;
    $recent = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE signup_ip = %s AND created_at >= %s', Users::t(), $ip, simpleofferwall_now('-1 hour')));
    if (FraudService::velocityExceeded('signups_per_ip_hour', $recent, (int) Settings::get('velocity.signups_per_ip_hour', 3), null, ['ip' => $ip])) {
      FraudService::logEvent('signup_blocked', null, ['reason' => 'velocity', 'email' => $email]);
      throw new ApiException('ow_earn_reward_signup_blocked', esc_html__('Too many signups from your network. Please try again later.', 'simple-offerwall-earn-rewards'), 403);
    }

    $fp = is_array($input['fingerprint'] ?? null) ? $input['fingerprint'] : [];
    $fpHash = DeviceService::fingerprintHash($fp);
    $ua = ClientContext::userAgent($req);
    $hints = is_array($fp['client_hints'] ?? null) ? $fp['client_hints'] : ClientContext::clientHints($req);
    $language = sanitize_text_field((string) ($input['language'] ?? ClientContext::language($req)));
    $rep = IpReputation::lookup($ip);

    $vpnForRules = $rep['is_vpn'] && IpReputation::vpnBlockApplies($rep['country']);
    if ($rep['is_vpn']) {
      FraudService::logEvent('vpn_detected', null, ['org' => $rep['org'], 'country' => $rep['country'], 'email' => $email]);
      if ($vpnForRules && Recaptcha::passes($input['recaptcha_token'] ?? null, $ip)) {
        $vpnForRules = false; // solved the challenge (§8.2)
      }
    }

    $dupFp = DeviceService::fingerprintUsedByOthers($fpHash, null) > 0;
    $dupIp = DeviceService::ipUsedByOthers($ip, null) > 0;
    if ($dupFp) {
      FraudService::logEvent('duplicate_fp', null, ['fingerprint' => $fpHash, 'email' => $email]);
    }
    if ($dupIp) {
      FraudService::logEvent('duplicate_ip', null, ['email' => $email]);
    }
    $decision = FraudService::evaluate('signup', [
      'ip' => $ip,
      'ip_is_vpn' => $vpnForRules,
      'country_code' => $rep['country'],
      'duplicate_fp_30d' => $dupFp,
      'duplicate_ip_30d' => $dupIp,
      'email' => $email,
      'email_domain' => substr(strrchr($email, '@') ?: '', 1),
    ]);
    if ($decision->isBlocked()) {
      FraudService::logEvent('signup_blocked', null, ['email' => $email, 'reason' => $decision->reason, 'rule_id' => $decision->ruleId]);
      $data = $rep['is_vpn'] && Recaptcha::enabled() ? ['recaptcha_required' => true] : [];
      // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $data is a structured array of booleans for the JSON error payload, not output
      throw new ApiException('ow_earn_reward_signup_blocked', esc_html__('Signup is not possible from this device or network.', 'simple-offerwall-earn-rewards'), 403, $data);
    }

    $user = self::createUser($email, $password, $ip, $rep['is_vpn'] ? null : $rep['country'], false);
    [$device] = DeviceService::record((int) $user->id, $fpHash, $ip, $ua, $hints, $language, $rep['country'], $rep['is_vpn'], true);
    Users::updateRow((int) $user->id, ['signup_device_id' => (int) $device->id]);
    if (!empty($input['display_name'])) {
      Users::updateRow((int) $user->id, ['display_name' => mb_substr(sanitize_text_field((string) $input['display_name']), 0, 40)]);
    }
    ReferralService::attach($user, isset($input['ref']) ? (string) $input['ref'] : null, $ip);
    if ($decision->action === 'review' || $decision->action === 'flag') {
      FraudService::logEvent('rule_match', (int) $user->id, ['scope' => 'signup', 'queued_for_review' => true, 'reason' => $decision->reason], 'warning', $decision->ruleId);
    }
    $token = self::createSession((int) $user->id, (int) $device->id, $ip, $ua);
    return ['token' => $token, 'user' => Users::toPublic(Users::findById((int) $user->id))];
  }

  /** Creates the wp_ow_earn_reward_users row and derives external_identifier from the new id. */
  public static function createUser(string $email, string $password, string $ip, ?string $country, bool $byAdmin, array $extra = []): object
  {
    [$hash, $algo] = self::hashPassword($password);
    $now = current_time('mysql');
    $id = Users::insertRow(array_merge([
      'external_identifier' => 'tmp-' . bin2hex(random_bytes(8)),
      'referral_code' => ReferralService::generateCode(),
      'email' => $email,
      'email_normalized' => Users::normalizeEmail($email),
      'password_hash' => $hash,
      'password_algo' => $algo,
      'status' => 'active',
      'country_code' => $country,
      'signup_ip' => $ip,
      'created_by_admin' => $byAdmin ? 1 : 0,
      'created_at' => $now,
      'updated_at' => $now,
    ], $extra));
    Users::updateRow($id, ['external_identifier' => ExternalIdentifier::forUserId($id)]);
    if (($extra['role'] ?? 'user') !== 'admin') {
      StatsService::incrementDaily(['signups' => 1]);
    }
    return Users::findById($id);
  }

  /** §7.2 */
  public static function login(array $input, \WP_REST_Request $req): array
  {
    $ip = ClientContext::ip();
    self::rateLimit('login', $ip, 10);
    $email = sanitize_email((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $user = $email ? Users::findByEmail($email) : null;
    if (!$user || !password_verify($password, $user->password_hash)) {
      throw new ApiException('ow_earn_reward_invalid_credentials', esc_html__('Invalid email or password.', 'simple-offerwall-earn-rewards'), 401);
    }
    if (($user->role ?? 'user') === 'admin') {
      throw new ApiException('ow_earn_reward_admin_account', esc_html__('Admin accounts log in at the admin panel.', 'simple-offerwall-earn-rewards'), 403);
    }
    if ($user->status !== 'active') {
      FraudService::logEvent('login_blocked', (int) $user->id, ['reason' => 'status_' . $user->status]);
      throw new ApiException('ow_earn_reward_account_inactive', $user->status === 'banned' ? esc_html__('This account has been banned.', 'simple-offerwall-earn-rewards') : esc_html__('This account is not active.', 'simple-offerwall-earn-rewards'), 403);
    }
    [$algo, $algoName, $opts] = self::passwordAlgo();
    if (password_needs_rehash($user->password_hash, $algo, $opts)) {
      [$newHash] = self::hashPassword($password);
      Users::updateRow((int) $user->id, ['password_hash' => $newHash, 'password_algo' => $algoName]);
    }

    $fp = is_array($input['fingerprint'] ?? null) ? $input['fingerprint'] : [];
    $fpHash = DeviceService::fingerprintHash($fp);
    $ua = ClientContext::userAgent($req);
    $hints = is_array($fp['client_hints'] ?? null) ? $fp['client_hints'] : ClientContext::clientHints($req);
    $language = sanitize_text_field((string) ($input['language'] ?? ClientContext::language($req)));
    $rep = IpReputation::lookup($ip);

    $decision = FraudService::evaluate('login', [
      'user' => FraudService::userContext($user),
      'ip' => $ip,
      'ip_is_vpn' => $rep['is_vpn'],
      'country_code' => $rep['country'],
      'duplicate_fp_30d' => DeviceService::fingerprintUsedByOthers($fpHash, (int) $user->id) > 0,
    ]);
    if ($decision->isBlocked()) {
      FraudService::logEvent('login_blocked', (int) $user->id, ['reason' => $decision->reason, 'rule_id' => $decision->ruleId]);
      throw new ApiException('ow_earn_reward_login_blocked', esc_html__('Login is not possible from this device or network.', 'simple-offerwall-earn-rewards'), 403);
    }

    [$device, $newDevice, $newIp] = DeviceService::record((int) $user->id, $fpHash, $ip, $ua, $hints, $language, $rep['country'], $rep['is_vpn']);
    if ((int) $device->is_banned === 1) {
      FraudService::logEvent('login_blocked', (int) $user->id, ['reason' => 'banned_device', 'device_id' => (int) $device->id]);
      throw new ApiException('ow_earn_reward_device_banned', esc_html__('This device has been blocked.', 'simple-offerwall-earn-rewards'), 403);
    }
    if ($newDevice) {
      FraudService::velocityExceeded('login_devices_per_day', DeviceService::devicesLast24h((int) $user->id), (int) Settings::get('velocity.login_devices_per_day', 5) + 1, (int) $user->id);
    }
    if ($newIp) {
      FraudService::logEvent('new_ip', (int) $user->id, ['country' => $rep['country']], 'info', null, (int) $device->id, $ip);
    }
    $token = self::createSession((int) $user->id, (int) $device->id, $ip, $ua);
    Users::updateRow((int) $user->id, ['last_login_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
    StatsService::incrementDaily(['logins' => 1]);
    return ['token' => $token, 'user' => Users::toPublic(Users::findById((int) $user->id))];
  }

  public static function createSession(int $userId, ?int $deviceId, string $ip, string $ua): string
  {
    $token = bin2hex(random_bytes(32));
    $now = current_time('mysql');
    UserSessions::insertRow([
      'user_id' => $userId,
      'token_hash' => hash('sha256', $token),
      'device_id' => $deviceId,
      'ip' => $ip,
      'user_agent' => mb_substr($ua, 0, 255),
      'created_at' => $now,
      'last_used_at' => $now,
      'expires_at' => gmdate('Y-m-d H:i:s', current_time('timestamp') + (int) Settings::get('session_days', 30) * DAY_IN_SECONDS),
    ]);
    return $token;
  }

  /** Extract the 64-hex bearer token from a request, or null. */
  public static function bearerToken(\WP_REST_Request $req): ?string
  {
    $hdr = (string) $req->get_header('authorization');
    if ($hdr === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
      $hdr = sanitize_text_field(wp_unslash($_SERVER['REDIRECT_HTTP_AUTHORIZATION']));
    }
    return preg_match('#^Bearer\s+([a-f0-9]{64})$#i', $hdr, $m) ? strtolower($m[1]) : null;
  }

  /** Plugin admin login for /survey/admin. */
  public static function adminLogin(array $input): array
  {
    $ip = ClientContext::ip();
    self::rateLimit('admin_login', $ip, 5);
    $email = sanitize_email((string) ($input['email'] ?? ''));
    $user = $email ? Users::findByEmail($email) : null;
    if (!$user || !password_verify((string) ($input['password'] ?? ''), $user->password_hash)) {
      throw new ApiException('ow_earn_reward_invalid_credentials', esc_html__('Invalid email or password.', 'simple-offerwall-earn-rewards'), 401);
    }
    if (($user->role ?? 'user') !== 'admin' || $user->status !== 'active') {
      throw new ApiException('ow_earn_reward_not_admin', esc_html__('This account cannot access the admin panel.', 'simple-offerwall-earn-rewards'), 403);
    }
    $token = self::createSession((int) $user->id, null, $ip, ClientContext::userAgent());
    Users::updateRow((int) $user->id, ['last_login_at' => current_time('mysql')]);
    AuditService::log('admin_login', 'user', (int) $user->id, ['ip' => $ip], 'plugin_admin', (int) $user->id);
    return ['token' => $token, 'admin' => ['id' => (int) $user->id, 'email' => $user->email, 'role' => 'admin']];
  }

  /** Validates a plugin-admin bearer token. Returns [user, session] or null. */
  public static function authenticateAdmin(\WP_REST_Request $req): ?array
  {
    $token = self::bearerToken($req);
    $sess = $token ? UserSessions::findActiveByTokenHash(hash('sha256', $token)) : null;
    $user = $sess ? Users::findById((int) $sess->user_id) : null;
    if (!$user || ($user->role ?? 'user') !== 'admin' || $user->status !== 'active') {
      return null;
    }
    UserSessions::touch((int) $sess->id, 1); // admin sessions slide 24h
    return [$user, $sess];
  }

  /**
   * Bearer auth middleware (§7.4). Returns [user, session] or throws.
   */
  public static function authenticate(\WP_REST_Request $req): array
  {
    $hdr = (string) $req->get_header('authorization');
    if ($hdr === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
      $hdr = sanitize_text_field(wp_unslash($_SERVER['REDIRECT_HTTP_AUTHORIZATION']));
    }
    if ($hdr === '') {
      $hdr = (string) $req->get_header('x_sow_token');
      $hdr = $hdr !== '' ? 'Bearer ' . $hdr : '';
    }
    if (!preg_match('#^Bearer\s+([a-f0-9]{64})$#i', $hdr, $m)) {
      throw new ApiException('ow_earn_reward_unauthorized', esc_html__('Please log in.', 'simple-offerwall-earn-rewards'), 401);
    }
    $sess = UserSessions::findActiveByTokenHash(hash('sha256', strtolower($m[1])));
    if (!$sess) {
      throw new ApiException('ow_earn_reward_unauthorized', esc_html__('Session expired. Please log in again.', 'simple-offerwall-earn-rewards'), 401);
    }
    $user = Users::findById((int) $sess->user_id);
    if (!$user || $user->status !== 'active' || ($user->role ?? 'user') === 'admin') {
      throw new ApiException('ow_earn_reward_forbidden', esc_html__('Account not active.', 'simple-offerwall-earn-rewards'), 403);
    }
    UserSessions::touch((int) $sess->id, (int) Settings::get('session_days', 30));
    if (empty($user->last_seen_at) || strtotime($user->last_seen_at) < current_time('timestamp') - 300) {
      Users::updateRow((int) $user->id, ['last_seen_at' => current_time('mysql')]);
    }
    if (empty($user->country_code)) {
      $user = self::fillCountry($user);
    }
    return [$user, $sess];
  }

  /** Users can't set their country: it comes from their IP, once. A VPN's country is not saved. */
  private static function fillCountry(object $user): object
  {
    $rep = IpReputation::lookup(ClientContext::ip());
    if (!$rep['country'] || $rep['is_vpn']) {
      return $user;
    }
    Users::updateRow((int) $user->id, ['country_code' => $rep['country']]);
    return Users::findById((int) $user->id);
  }

  public static function logout(object $session): void
  {
    UserSessions::revoke((int) $session->id);
  }

  /** Admin-created user (§6.2 POST /admin/users, §14.6). No fingerprint, no VPN check. */
  public static function adminCreate(array $input): object
  {
    $email = sanitize_email((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    if ($password === '') {
      $password = wp_generate_password(14, true, false);
    }
    self::validateCredentials($email, $password);
    if (Users::findByEmail($email)) {
      throw new ApiException('ow_earn_reward_email_taken', esc_html__('An account with this email already exists.', 'simple-offerwall-earn-rewards'), 409);
    }
    $country = !empty($input['country_code']) ? strtoupper(substr(sanitize_text_field($input['country_code']), 0, 2)) : null;
    $method = in_array($input['payout_method'] ?? '', ['paypal', 'giftcard', 'crypto'], true) ? $input['payout_method'] : 'paypal';
    $user = self::createUser($email, $password, '0.0.0.0', $country, true, [
      'role' => ($input['role'] ?? 'user') === 'admin' ? 'admin' : 'user',
      'payout_method' => $method,
      'admin_note' => !empty($input['note']) ? mb_substr(sanitize_text_field($input['note']), 0, 255) : null,
    ]);
    [$device] = DeviceService::record((int) $user->id, hash('sha256', 'admin-created-' . $user->id), '0.0.0.0', 'admin-created', null, '', $country, false, true);
    Users::updateRow((int) $user->id, ['signup_device_id' => (int) $device->id]);
    AuditService::log('created_by_admin', 'user', (int) $user->id, ['email' => $email, 'role' => $user->role]);
    if (!empty($input['email_credentials'])) {
      \SimpleOfferwall\Support\Mailer::queue(
        $email,
        /* translators: %s: site name */
        sprintf(__('Your %s account', 'simple-offerwall-earn-rewards'), get_bloginfo('name')),
        /* translators: 1: account email address, 2: generated password, 3: login URL */
        sprintf(__("An account was created for you.\n\nEmail: %1\$s\nPassword: %2\$s\n\nLog in at %3\$s", 'simple-offerwall-earn-rewards'), $email, $password, home_url($user->role === 'admin' ? Settings::adminBase() : Settings::userBase()))
      );
    }
    return Users::findById((int) $user->id);
  }
}
