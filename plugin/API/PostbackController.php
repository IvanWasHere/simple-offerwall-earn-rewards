<?php

namespace SimpleOfferwall\API;

use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Services\FraudService;
use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Services\PostbackParamMapper;
use SimpleOfferwall\Services\PostbackService;
use SimpleOfferwall\Support\ClientContext;
use SimpleOfferwall\Support\Log;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Public postback endpoint /postback/<provider_hash> (§11.1–§11.2).
 * Unknown/disabled hashes get an identical 410 so providers can't be enumerated (§16).
 */
class PostbackController extends BaseController
{
  public function dispatch()
  {
    // from the path only: get_param() prefers the query, where many networks send their signature as ?hash=
    $hash = strtolower((string) ($this->request->get_url_params()['hash'] ?? ''));
    $provider = preg_match('/^[a-z0-9]{6}$/', $hash) ? Providers::findByProviderHash($hash) : null;
    if (!$provider || !(int) $provider->is_enabled) {
      return $this->gone();
    }
    $adapter = NetworkRegistry::instantiate($provider);
    if (!$adapter) {
      return $this->gone();
    }
    $ip = ClientContext::ip();
    $map = NetworkRegistry::postbackMap($provider, $adapter);
    if (!$map) {
      Log::error("postback {$provider->code}: no postback map configured");
      return $this->ack(['status' => 200, 'body' => 'OK']);
    }
    $raw = PostbackParamMapper::extractRaw($this->request, (string) ($map['transport'] ?? 'get_query'));
    $sig = (array) ($map['signature'] ?? ['type' => 'none']);
    $ack = (array) ($map['ack'] ?? ['status' => 200, 'body' => 'OK']);

    // 1. IP whitelist (per provider). An empty whitelist is only accepted when a signature is enforced.
    $whitelist = $adapter->getPostbackWhitelistIps();
    $ipOk = $whitelist ? in_array($ip, $whitelist, true) : (($sig['type'] ?? 'none') !== 'none');
    if (!$ipOk) {
      FraudService::logEvent('postback_ip_blocked', null, ['provider' => $provider->code, 'ip' => $ip, 'raw' => $raw], null, null, null, $ip);
      $this->touch($provider, 'blocked');
      return $this->ack($ack);
    }

    // 2. Signature (adapter algorithm, location from the map)
    if (($sig['type'] ?? 'none') !== 'none' && !$adapter->verifyPostbackSignature($raw, $sig, (array) ($map['fields'] ?? []))) {
      FraudService::logEvent('postback_signature_failed', null, ['provider' => $provider->code, 'raw' => $raw], null, null, null, $ip);
      Providers::updateRow((int) $provider->id, ['last_error' => 'Postback signature verification failed', 'last_error_at' => current_time('mysql')]);
      $this->touch($provider, 'blocked');
      return $this->ack($ack);
    }

    // 3. Map → NormalizedPostback (§11.6), 4. business logic
    try {
      $postback = (new PostbackParamMapper($map))->apply($raw);
      $postback->network = $provider->code;
      $result = (new PostbackService($provider))->handle($postback, $ip);
      $this->touch($provider, in_array($result->status, ['OK', 'CHARGED_BACK', 'ALREADY_PROCESSED', 'VOIDED', 'IGNORED'], true) ? 'ok' : strtolower($result->status));
      Log::info("postback {$provider->code}: {$result->status}", ['tid' => $postback->network_transaction_id]);
    } catch (\Throwable $e) {
      Log::error("postback {$provider->code} failed: " . $e->getMessage());
      $this->touch($provider, 'failed');
      // a 500 makes the network retry (useful for transient DB errors)
      return new \WP_REST_Response(['status' => 'error'], 500);
    }

    // 5. Ack in the provider's format
    return $this->ack($ack);
  }

  private function touch(object $provider, string $status): void
  {
    Providers::updateRow((int) $provider->id, ['last_postback_at' => current_time('mysql'), 'last_postback_status' => mb_substr($status, 0, 20)]);
  }

  private function gone(): \WP_REST_Response
  {
    return new \WP_REST_Response(['status' => 'not_found'], 410);
  }

  /** Plain-text ack (most networks want "OK" or "1"). */
  private function ack(array $ack): \WP_REST_Response
  {
    $status = (int) ($ack['status'] ?? 200);
    $body = (string) ($ack['body'] ?? 'OK');
    $type = (string) ($ack['content_type'] ?? 'text/plain');
    add_filter('rest_pre_serve_request', function ($served, $result) use ($body, $type) {
      if ($result instanceof \WP_REST_Response && $result->get_data() === ['__ow_earn_reward_ack' => $body]) {
        if (!headers_sent()) {
          header('Content-Type: ' . $type . '; charset=utf-8');
        }
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw plain-text/JSON ack for the network's server (not HTML), body defined by the admin's ack map
        return true;
      }
      return $served;
    }, 10, 2);
    return new \WP_REST_Response(['__ow_earn_reward_ack' => $body], $status);
  }
}
