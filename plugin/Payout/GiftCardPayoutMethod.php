<?php

namespace SimpleOfferwall\Payout;

use SimpleOfferwall\Models\GiftCardCodes;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; available gift card stock must be read live

/** Gift cards: a code is reserved atomically at request time and revealed on approval (§12.3/§12.4). */
class GiftCardPayoutMethod extends AbstractPayoutMethod
{
  public function getCode(): string
  {
    return 'giftcard';
  }

  public function getLabel(): string
  {
    return 'Gift card';
  }

  public function validateDestination(string $destination, array $input = []): bool|string
  {
    $brands = (array) Settings::get('gift_card_brands', []);
    return isset($brands[$destination]) ? true : __('Please choose a gift card brand.', 'simple-offerwall-earn-rewards');
  }

  public function initiate(object $payout): PayoutResult
  {
    return new PayoutResult('paid', $payout->gift_card_code_id ? 'giftcard-' . $payout->gift_card_code_id : null, 'Gift card code revealed to the user');
  }

  /** Available denominations per brand. */
  public function describe(): array
  {
    global $wpdb;
    $brands = (array) Settings::get('gift_card_brands', []);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT brand, face_value_usd, COUNT(*) n FROM %i WHERE status = 'available' GROUP BY brand, face_value_usd ORDER BY brand, face_value_usd", GiftCardCodes::t())) ?: [];
    $out = [];
    foreach ($rows as $r) {
      if (!isset($brands[$r->brand])) {
        continue;
      }
      $images = (array) Settings::get('gift_card_brand_images', []);
      $out[$r->brand] = $out[$r->brand] ?? ['code' => $r->brand, 'label' => $brands[$r->brand], 'image_url' => (string) ($images[$r->brand] ?? ''), 'denominations' => []];
      $out[$r->brand]['denominations'][] = ['value' => (float) $r->face_value_usd, 'available' => (int) $r->n];
    }
    return ['brands' => array_values($out)];
  }
}
