<?php

namespace SimpleOfferwall\Services;

use SimpleOfferwall\Models\GiftCardCodes;
use SimpleOfferwall\Support\ApiException;
use SimpleOfferwall\Support\Crypto;
use SimpleOfferwall\Support\Settings;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; atomic reservations must never be served from a cache

/** Gift card code inventory (§5.8, §12.4). Codes are only ever stored encrypted + hashed. */
class GiftCardService
{
  public static function codeHash(string $code): string
  {
    return hash_hmac('sha256', trim($code), wp_salt('auth'));
  }

  /**
   * CSV import: lines "brand,face_value_usd,code" (header optional).
   * @return array{imported: int, duplicates: int, invalid: int}
   */
  public static function import(string $csv, ?string $defaultBrand = null, ?float $defaultValue = null): array
  {
    $brands = (array) Settings::get('gift_card_brands', []);
    $res = ['imported' => 0, 'duplicates' => 0, 'invalid' => 0];
    $now = current_time('mysql');
    foreach (preg_split('/\r\n|\r|\n/', trim($csv)) as $i => $line) {
      $cols = array_map('trim', str_getcsv($line));
      if ($i === 0 && isset($cols[0]) && strtolower($cols[0]) === 'brand') {
        continue;
      }
      if (count($cols) === 1 && $defaultBrand && $defaultValue) {
        $cols = [$defaultBrand, (string) $defaultValue, $cols[0]];
      }
      [$brand, $value, $code] = array_pad($cols, 3, '');
      if (!isset($brands[$brand]) || !is_numeric($value) || (float) $value <= 0 || $code === '' || strlen($code) > 120) {
        $res['invalid']++;
        continue;
      }
      $hash = self::codeHash($code);
      if (GiftCardCodes::findOneBy(['code_hash' => $hash])) {
        $res['duplicates']++;
        continue;
      }
      GiftCardCodes::insertRow([
        'brand' => $brand,
        'face_value_usd' => round((float) $value, 2),
        'code_encrypted' => Crypto::encrypt($code),
        'code_hash' => $hash,
        'status' => 'available',
        'uploaded_at' => $now,
        'uploaded_by' => \SimpleOfferwall\Support\AdminGate::actorId(),
      ]);
      $res['imported']++;
    }
    AuditService::log('gift_cards_imported', 'gift_card_codes', null, $res);
    return $res;
  }

  /**
   * Atomic reservation (§12.4): SELECT … FOR UPDATE inside the caller's transaction.
   * @return int reserved code id
   */
  public static function reserve(string $brand, float $faceValue, int $payoutId): int
  {
    global $wpdb;
    $id = $wpdb->get_var($wpdb->prepare(
      "SELECT id FROM %i WHERE brand = %s AND face_value_usd = %f AND status = 'available' ORDER BY id LIMIT 1 FOR UPDATE",
      GiftCardCodes::t(),
      $brand,
      $faceValue
    ));
    if (!$id) {
      throw new ApiException('ow_earn_reward_no_code_available', esc_html__('This gift card is out of stock. Please choose another amount or brand.', 'simple-offerwall-earn-rewards'), 409);
    }
    $ok = $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'reserved', reserved_for_payout_id = %d WHERE id = %d AND status = 'available'", GiftCardCodes::t(), $payoutId, $id));
    if ((int) $ok !== 1) {
      throw new ApiException('ow_earn_reward_no_code_available', esc_html__('This gift card is out of stock. Please try again.', 'simple-offerwall-earn-rewards'), 409);
    }
    return (int) $id;
  }

  public static function release(int $codeId): void
  {
    global $wpdb;
    $wpdb->query($wpdb->prepare("UPDATE %i SET status = 'available', reserved_for_payout_id = NULL WHERE id = %d AND status = 'reserved'", GiftCardCodes::t(), $codeId));
  }

  public static function markUsed(int $codeId): void
  {
    GiftCardCodes::updateRow($codeId, ['status' => 'used', 'used_at' => current_time('mysql')]);
  }

  public static function reveal(int $codeId): ?string
  {
    $row = GiftCardCodes::findById($codeId);
    return $row ? Crypto::decrypt($row->code_encrypted) : null;
  }

  public static function inventory(): array
  {
    global $wpdb;
    return array_map(fn($r) => ['brand' => $r->brand, 'face_value_usd' => (float) $r->face_value_usd, 'status' => $r->status, 'count' => (int) $r->n], $wpdb->get_results($wpdb->prepare('SELECT brand, face_value_usd, status, COUNT(*) n FROM %i GROUP BY brand, face_value_usd, status ORDER BY brand, face_value_usd, status', GiftCardCodes::t())) ?: []);
  }
}
