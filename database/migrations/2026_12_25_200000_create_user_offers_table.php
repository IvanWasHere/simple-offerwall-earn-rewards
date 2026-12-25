<?php

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; one-time migration

use SimpleOfferwall\Services\UserOfferService;
use SimpleOfferwall\WPBones\Database\Migration;

/*
 * wp_ow_earn_reward_user_offers: what an offerwall_api network returned for ONE user (their tracking link,
 * payout, status and task progress). wp_ow_earn_reward_offers keeps only what is the same for every user.
 *
 * Offers saved before this table existed still hold the data of the user who loaded them last: remove it.
 */
return new class extends Migration {
  public function up()
  {
    global $wpdb;
    $this->create('ow_earn_reward_user_offers', "(
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      user_id BIGINT UNSIGNED NOT NULL,
      network VARCHAR(40) NOT NULL,
      network_offer_id BIGINT NOT NULL,
      click_url TEXT NOT NULL,
      details LONGTEXT NOT NULL,
      created_at DATETIME NOT NULL,
      updated_at DATETIME NOT NULL,
      PRIMARY KEY  (id),
      UNIQUE KEY uniq_user_offer (user_id,network,network_offer_id),
      KEY idx_updated (updated_at)
    ) {$this->charsetCollate}");

    $offers = $this->table('ow_earn_reward_offers');
    $last = 0;
    do {
      $rows = $wpdb->get_results($wpdb->prepare("SELECT o.id, o.offer_status, o.cpe_instructions, o.raw_payload FROM %i o JOIN %i p ON p.code = o.network WHERE p.integration_mode = 'offerwall_api' AND o.id > %d ORDER BY o.id LIMIT 200", $offers, $this->table('ow_earn_reward_providers'), $last)) ?: [];
      foreach ($rows as $row) {
        $last = (int) $row->id;
        $shared = UserOfferService::shared([
          'cpe_instructions' => json_decode((string) $row->cpe_instructions, true),
          'raw_payload' => json_decode((string) $row->raw_payload, true),
        ]);
        foreach (['cpe_instructions', 'raw_payload'] as $f) {
          $shared[$f] = $shared[$f] === null ? null : wp_json_encode($shared[$f]);
        }
        if (in_array($row->offer_status, ['archived', 'ended', 'expired'], true)) {
          unset($shared['offer_status']);
        }
        $wpdb->update($offers, $shared, ['id' => $last]);
      }
    } while ($rows);
  }
};
