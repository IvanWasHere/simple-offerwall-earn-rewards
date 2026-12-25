<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * PrimeEarn hosted offerwall (iframe mode). The URL template and postback map are admin-editable:
 * verify both against the PrimeEarn publisher dashboard before going live.
 */
class PrimeearnAdapter extends IframeAdapter
{
  public function getNetworkCode(): string
  {
    return 'primeearn';
  }

  public function getDisplayName(): string
  {
    return 'PrimeEarn';
  }

  protected function defaultUrlTemplate(): string
  {
    return 'https://primeearn.com/offerwall?app={app_id}&uuid={external_identifier}';
  }

  public function getDefaultPostbackMap(): ?array
  {
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'transaction_id',
        'external_identifier' => 'uuid',
        'payout_usd' => ['param' => 'payout', 'cast' => 'float'],
        'currency_amount' => ['param' => 'reward', 'cast' => 'float', 'optional' => true],
        'offer_id' => ['param' => 'offer_id', 'cast' => 'int', 'optional' => true],
        'offer_name' => ['param' => 'offer_name', 'optional' => true],
        'callback_type' => ['param' => 'status', 'default' => 'conversion'],
        'ip' => ['param' => 'ip', 'optional' => true],
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'status', 'value_map' => ['chargeback' => true, 'reversed' => true, 'conversion' => false, 'completed' => false]],
      'signature' => ['type' => 'param_hash', 'param' => 'hash', 'algorithm' => 'hmac_sha256', 'secret_ref' => 'secret', 'include' => ['network_transaction_id', 'external_identifier', 'payout_usd']],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return ['transaction_id' => 'pe_test_' . substr(md5((string) microtime(true)), 0, 8), 'uuid' => 'sowpl-1', 'payout' => '0.40', 'reward' => '40', 'status' => 'conversion', 'offer_id' => '77', 'offer_name' => 'Sample offer'];
  }
}
