<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/** TimeWall hosted offerwall (iframe mode) — §9.2, §11.6.3 TimeWall-style map. */
class TimewallAdapter extends IframeAdapter
{
  public function getNetworkCode(): string
  {
    return 'timewall';
  }

  public function getDisplayName(): string
  {
    return 'TimeWall';
  }

  protected function defaultUrlTemplate(): string
  {
    return 'https://timewall.io/users/login?oid={app_id}&uid={external_identifier}';
  }

  public function getDefaultPostbackMap(): ?array
  {
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'transactionID',
        'external_identifier' => 'userID',
        'payout_usd' => ['param' => 'revenue', 'cast' => 'float'],
        'currency_amount' => ['param' => 'currencyAmount', 'cast' => 'float'],
        'callback_type' => 'type',
        'offer_id' => ['param' => 'offerID', 'cast' => 'int', 'optional' => true],
        'custom_1' => ['param' => 'withdrawid', 'optional' => true],
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'type', 'value_map' => ['chargeback' => true, 'conversion' => false, 'survey' => false]],
      'signature' => ['type' => 'param_hash', 'param' => 'hash', 'algorithm' => 'hmac_sha256', 'secret_ref' => 'secret', 'include' => ['network_transaction_id', 'external_identifier', 'payout_usd', 'currency_amount']],
      'ack' => ['status' => 200, 'body' => 'OK'],
    ];
  }

  public function getSamplePostback(): array
  {
    return ['transactionID' => 'tw_test_' . substr(md5((string) microtime(true)), 0, 8), 'userID' => 'sowpl-1', 'revenue' => '0.50', 'currencyAmount' => '50', 'type' => 'conversion', 'offerID' => '123'];
  }
}
