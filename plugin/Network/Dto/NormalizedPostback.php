<?php

namespace SimpleOfferwall\Network\Dto;

if (!defined('ABSPATH')) {
  exit();
}

/**
 * The canonical postback every provider's request is mapped onto (§11.6).
 * Property names are the canonical field names, so the mapper can assign them directly.
 */
final class NormalizedPostback
{
  public const CANONICAL_FIELDS = [
    'network_transaction_id', 'external_identifier', 'payout_usd', 'currency_amount', 'currency_identifier',
    'currency_conversion_rate', 'offer_id', 'offer_name', 'adslot_id', 'placement_identifier', 'sub_id', 'ip',
    'device_uuid', 'device_make', 'device_model', 'advertising_id', 'store_id', 'event_name', 'event_value',
    'task_name', 'task_uuid', 'callback_type', 'callback_ts', 'click_date', 'custom_1', 'custom_2', 'custom_3',
    'custom_4', 'custom_5', 'chargeback_reason', 'chargeback_date',
  ];

  public const REQUIRED_FIELDS = ['network_transaction_id', 'external_identifier', 'payout_usd'];

  public string $network = '';
  public ?string $network_transaction_id = null;
  public ?string $external_identifier = null;
  public ?float $payout_usd = null;
  public ?float $currency_amount = null;
  public ?string $currency_identifier = null;
  public ?float $currency_conversion_rate = null;
  public ?int $offer_id = null;
  public ?string $offer_name = null;
  public ?int $adslot_id = null;
  public ?string $placement_identifier = null;
  public ?string $sub_id = null;
  public ?string $ip = null;
  public ?string $device_uuid = null;
  public ?string $device_make = null;
  public ?string $device_model = null;
  public ?string $advertising_id = null;
  public ?string $store_id = null;
  public ?string $event_name = null;
  public ?float $event_value = null;
  public ?string $task_name = null;
  public ?string $task_uuid = null;
  public ?string $callback_type = null;
  public ?int $callback_ts = null;
  public ?string $click_date = null;
  public ?string $custom_1 = null;
  public ?string $custom_2 = null;
  public ?string $custom_3 = null;
  public ?string $custom_4 = null;
  public ?string $custom_5 = null;
  public ?string $chargeback_reason = null;
  public ?string $chargeback_date = null;

  public bool $isChargeback = false;
  /** The transaction id of the original conversion (prefix stripped) — set for chargebacks. */
  public ?string $originalTransactionId = null;
  /** A reversal that does not name its original conversion: PostbackService looks it up by user, offer and amount. */
  public bool $matchOriginal = false;
  /** Set when a value_map chargeback field had an unmapped value (needs manual review). */
  public ?string $unmappedChargebackValue = null;
  /** Set when the map's "ignore" rule matched: acknowledge, never credit (e.g. progress / pending notifications). */
  public ?string $ignoredReason = null;
  public array $raw = [];

  public function set(string $field, $value): void
  {
    if (!in_array($field, self::CANONICAL_FIELDS, true)) {
      return;
    }
    $type = (new \ReflectionProperty($this, $field))->getType()?->getName();
    if ($value === null || $value === '') {
      $this->$field = null;
      return;
    }
    $this->$field = match ($type) {
      'float' => is_numeric($value) ? (float) $value : null,
      'int' => is_numeric($value) ? (int) $value : null,
      default => is_scalar($value) ? (string) $value : json_encode($value),
    };
  }

  public function toArray(): array
  {
    $out = ['network' => $this->network, 'is_chargeback' => $this->isChargeback, 'original_transaction_id' => $this->originalTransactionId];
    foreach (self::CANONICAL_FIELDS as $f) {
      $out[$f] = $this->$f;
    }
    return $out;
  }
}
