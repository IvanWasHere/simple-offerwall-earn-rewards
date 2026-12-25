<?php

namespace SimpleOfferwall\Network;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * Lootably hosted offerwall preset — https://documentation.lootably.com/docs/postbacks
 *
 * Postback URL to set on the Lootably placement (Postback settings):
 *   <postback url>?userID={userID}&transactionID={transactionID}&revenue={revenue}&currencyReward={currencyReward}
 *     &status={status}&offerID={offerID}&numericOfferID={numericOfferID}&offerName={offerName}&ip={ip}
 *     &goalID={goalID}&goalName={goalName}&hash={hash}
 * Signature (documented): hash = SHA256(userID . ip . revenue . currencyReward . postbackSecret), no separator.
 * status "1" = completed, "0" = chargeback. Lootably expects the response body "1".
 */
class LootablyAdapter extends IframeAdapter
{
  public function getNetworkCode(): string
  {
    return 'lootably';
  }

  public function getDisplayName(): string
  {
    return 'Lootably';
  }

  protected function defaultUrlTemplate(): string
  {
    return 'https://wall.lootably.com/?placementID={app_id}&sid={external_identifier}';
  }

  public function getAdminSettingsSchema(): array
  {
    return [
      self::field('app_id', 'Placement ID (placementID)', 'text', true),
      self::field('secret', 'Postback secret (placement → Postback settings)', 'secret', true),
      self::field('url_template', 'Offerwall URL template ({app_id}, {external_identifier})', 'text', false, 'extra', ['placeholder' => $this->defaultUrlTemplate()]),
      self::field('open_mode', 'Open mode', 'select', false, 'extra', ['options' => ['iframe', 'new_tab']]),
      self::field('sandbox_flags', 'iframe sandbox flags', 'text', false, 'extra', ['placeholder' => 'allow-scripts allow-same-origin allow-popups allow-forms']),
    ];
  }

  public function getDefaultPostbackMap(): ?array
  {
    $opt = fn(string $p, ?string $cast = null) => array_filter(['param' => $p, 'cast' => $cast, 'optional' => true], fn($v) => $v !== null);
    return [
      'transport' => 'get_query',
      'fields' => [
        'network_transaction_id' => 'transactionID',
        'external_identifier' => 'userID',
        'payout_usd' => ['param' => 'revenue', 'cast' => 'float'],
        'currency_amount' => $opt('currencyReward', 'float'),
        'offer_id' => $opt('numericOfferID', 'int'),
        'offer_name' => $opt('offerName'),
        'ip' => $opt('ip'),
        'task_uuid' => $opt('goalID'),
        'task_name' => $opt('goalName'),
      ],
      'chargeback' => ['mode' => 'value_map', 'field' => 'status', 'value_map' => ['1' => false, '0' => true]],
      // documented: SHA256(userID . ip . revenue . currencyReward . secret), values exactly as sent
      'signature' => ['type' => 'param_hash', 'param' => 'hash', 'algorithm' => 'sha256', 'secret_ref' => 'secret', 'include' => ['external_identifier', 'ip', 'payout_usd', 'currency_amount']],
      'ack' => ['status' => 200, 'body' => '1'],
    ];
  }

  public function getSamplePostback(): array
  {
    return [
      'userID' => 'sowpl-1',
      'transactionID' => 'lt_test_' . substr(md5((string) microtime(true)), 0, 8),
      'revenue' => '0.5000',
      'currencyReward' => '50.00',
      'status' => '1',
      'offerID' => 'abc123',
      'numericOfferID' => '123',
      'offerName' => 'Puzzle Quest',
      'ip' => '203.0.113.44',
    ];
  }
}
