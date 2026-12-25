<?php

namespace SimpleOfferwall\Payout;

use SimpleOfferwall\Support\HttpClient;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

/** PayPal: CSV mass-pay export by default; optional Payouts API on approve (§12.3). */
class PaypalPayoutMethod extends AbstractPayoutMethod
{
  public function getCode(): string
  {
    return 'paypal';
  }

  public function getLabel(): string
  {
    return 'PayPal';
  }

  public function validateDestination(string $destination, array $input = []): bool|string
  {
    return is_email($destination) ? true : __('Please enter your PayPal email address.', 'simple-offerwall-earn-rewards');
  }

  public function initiate(object $payout): PayoutResult
  {
    if (!Settings::get('paypal_api_enabled') || !Settings::get('paypal_client_id') || !Settings::get('paypal_secret')) {
      return new PayoutResult('approved', null, 'Export via PayPal CSV');
    }
    $base = Settings::get('paypal_sandbox') ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
    $auth = wp_remote_post($base . '/v1/oauth2/token', [
      'timeout' => 20,
      'headers' => ['Authorization' => 'Basic ' . base64_encode(Settings::get('paypal_client_id') . ':' . Settings::get('paypal_secret'))],
      'body' => ['grant_type' => 'client_credentials'],
    ]);
    $token = json_decode((string) wp_remote_retrieve_body($auth), true)['access_token'] ?? null;
    if (!$token) {
      throw new \RuntimeException('PayPal authentication failed');
    }
    $r = (new HttpClient())->post($base . '/v1/payments/payouts', [
      'sender_batch_header' => ['sender_batch_id' => 'sow-' . $payout->id . '-' . time(), 'email_subject' => get_bloginfo('name') . ' payout'],
      'items' => [[
        'recipient_type' => 'EMAIL',
        'amount' => ['value' => number_format((float) $payout->amount_usd, 2, '.', ''), 'currency' => 'USD'],
        'receiver' => $payout->destination,
        'sender_item_id' => (string) $payout->id,
        'note' => 'Payout #' . $payout->id,
      ]],
    ], ['Authorization' => 'Bearer ' . $token], 30, true);
    $batch = $r['json']['batch_header']['payout_batch_id'] ?? null;
    if (!$batch) {
      throw new \RuntimeException(esc_html('PayPal payout failed: ' . ($r['json']['message'] ?? $r['error'] ?? 'HTTP ' . $r['status'])));
    }
    return new PayoutResult('processing', $batch, 'PayPal Payouts API batch created');
  }
}
