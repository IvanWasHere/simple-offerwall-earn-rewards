<?php

namespace SimpleOfferwall\Network;

use SimpleOfferwall\Support\ExternalIdentifier;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Any hosted offerwall (iframe or link). Offerwalls need no JSON parser: the network renders its
 * own UI, so a URL template + a postback parameter map (§11.6) are all that's needed.
 * The integration mode (iframe | redirect) comes from the network row.
 */
class GenericOfferwallAdapter extends AbstractAdapter
{
  public function getNetworkCode(): string
  {
    return 'generic_offerwall';
  }

  public function getIntegrationMode(): string
  {
    $mode = $this->provider->integration_mode ?? 'iframe';
    return in_array($mode, ['iframe', 'redirect'], true) ? $mode : 'iframe';
  }

  public function getDisplayName(): string
  {
    return 'Offerwall';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('url_template', 'Offerwall URL template — placeholders: {external_identifier}, {user_id}, {app_id}', 'text', true, 'extra', ['placeholder' => 'https://network.example/wall?app={app_id}&uid={external_identifier}']),
      self::field('app_id', 'App / placement ID (used for {app_id})', 'text', false),
      self::field('secret', 'Postback secret (for a param_hash signature in the postback mapping)', 'secret', false),
      self::field('open_mode', 'Open mode', 'select', false, 'extra', ['options' => ['iframe', 'new_tab']]),
      self::field('sandbox_flags', 'iframe sandbox flags', 'text', false, 'extra', ['placeholder' => 'allow-scripts allow-same-origin allow-popups allow-forms']),
    ];
  }

  public function buildOfferwallUrl(object $user, array $opts = []): string
  {
    return strtr((string) $this->extra('url_template', ''), [
      '{external_identifier}' => rawurlencode(ExternalIdentifier::forUser($user)),
      '{user_id}' => rawurlencode((string) $user->id),
      '{app_id}' => rawurlencode((string) $this->credential('app_id', '')),
    ]);
  }

  /** Starting map — edit it in Networks → Postback mapping to the parameter names the network sends. */
  public function getDefaultPostbackMap(): ?array
  {
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'transaction_id',
        'external_identifier' => 'user_id',
        'payout_usd' => ['param' => 'payout', 'cast' => 'float'],
        'currency_amount' => ['param' => 'amount', 'cast' => 'float', 'optional' => true],
        'offer_id' => ['param' => 'offer_id', 'cast' => 'int', 'optional' => true],
        'offer_name' => ['param' => 'offer_name', 'optional' => true],
        'ip' => ['param' => 'ip', 'optional' => true],
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'status', 'value_map' => ['chargeback' => true, 'reversed' => true, 'completed' => false, 'conversion' => false]],
      'signature' => ['type' => 'none'],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return ['transaction_id' => 'test_' . substr(md5((string) microtime(true)), 0, 8), 'user_id' => 'sowpl-1', 'payout' => '0.50', 'amount' => '50', 'status' => 'completed', 'offer_id' => '1', 'offer_name' => 'Sample offer'];
  }
}
