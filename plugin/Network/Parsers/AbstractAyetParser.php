<?php

namespace SimpleOfferwall\Network\Parsers;

if (!defined('ABSPATH')) {
  exit();
}

/** Field helpers shared by the ayeT-Studios parsers. */
abstract class AbstractAyetParser implements OfferParserInterface
{
  /** Fields copied verbatim by both ayeT parsers. */
  protected const COMMON = [
    'name', 'description', 'icon', 'icon_large', 'video_url', 'video_url_vp9', 'screenshots', 'landing_page', 'category',
    'conversion_type', 'conversion_time', 'max_conversion_time', 'epc', 'rating', 'platform', 'platforms', 'devices',
    'countries', 'state_targeting', 'min_android_version', 'max_android_version', 'min_ios_version', 'max_ios_version',
    'browser_requirements', 'devices_whitelist', 'devices_blacklist', 'has_installation_callback', 'payment_required',
    'store_id', 'offer_owner', 'score', 'offer_complexity', 'start_date', 'end_date', 'created_at', 'impression_url',
    'support_url', 'conversion_instructions_short', 'conversion_instructions_long', 'i18n', 'tags', 'kpi',
  ];

  protected function common(array $o, int $adslotId): array
  {
    $row = ['network_offer_id' => (int) ($o['id'] ?? 0), 'adslot_id' => $adslotId];
    foreach (self::COMMON as $f) {
      $row[$f] = $o[$f] ?? null;
    }
    $row['name'] = (string) ($row['name'] ?? ('Offer ' . $row['network_offer_id']));
    $row['conversion_type'] = strtolower((string) ($row['conversion_type'] ?? 'cpa')) ?: 'cpa';
    foreach (['platforms', 'devices', 'countries'] as $arr) {
      $row[$arr] = is_array($row[$arr]) ? array_values($row[$arr]) : [];
    }
    $row['countries'] = array_map('strtoupper', $row['countries']);
    foreach (['has_installation_callback', 'payment_required'] as $b) {
      $row[$b] = !empty($row[$b]) ? 1 : 0;
    }
    foreach (['start_date', 'end_date', 'created_at'] as $d) {
      $row[$d] = $this->date($row[$d]);
    }
    foreach (['rating', 'store_id', 'offer_complexity'] as $s) {
      $row[$s] = $row[$s] === null ? null : (string) $row[$s];
    }
    $row['epc'] = is_numeric($row['epc']) ? (float) $row['epc'] : null;
    $row['tracking_link_tpl'] = (string) ($o['tracking_link'] ?? '');
    $row['raw_payload'] = $o;
    return $row;
  }

  protected function date($v): ?string
  {
    if (!$v) {
      return null;
    }
    $ts = is_numeric($v) ? (int) $v : strtotime((string) $v);
    return $ts ? gmdate('Y-m-d H:i:s', $ts) : null;
  }

  protected function num($v): ?float
  {
    return is_numeric($v) ? (float) $v : null;
  }
}
