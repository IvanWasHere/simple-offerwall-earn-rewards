<?php

namespace SimpleOfferwall\API\Admin;

use SimpleOfferwall\API\BaseController;
use SimpleOfferwall\Models\Offers;
use SimpleOfferwall\Support\ApiException;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; admin catalog facets must reflect the live table

/** Admin view of the cached offer catalog (wp_ow_earn_reward_offers) saved from static_api / offerwall_api networks. */
class OffersController extends BaseController
{
  private const SORTS = [
    'last_refreshed_at' => 'last_refreshed_at DESC, id DESC',
    'first_seen_at' => 'first_seen_at DESC, id DESC',
    'payout_usd' => 'payout_usd DESC, id DESC',
    'reward_usd' => 'reward_usd DESC, id DESC',
    'epc' => 'epc DESC, id DESC',
    'name' => 'name ASC, id ASC',
  ];

  /** List columns: everything but the heavy JSON/text blobs (those come with show()). */
  private const LIST_COLUMNS = 'id, network, network_offer_id, adslot_id, name, icon, category, conversion_type, payout, payout_name, payout_usd, currency_amount, currency_name, reward_usd, epc, platform, platforms, devices, countries, offer_status, daily_cap, start_date, end_date, first_seen_at, last_refreshed_at';

  public function index()
  {
    return $this->run(function () {
      global $wpdb;
      [$page, $per] = $this->page();
      $where = '1=1';
      $args = [];
      foreach (['network', 'offer_status', 'conversion_type', 'category'] as $f) {
        if ($v = sanitize_text_field((string) $this->param($f, ''))) {
          $where .= " AND {$f} = %s";
          $args[] = $v;
        }
      }
      if ($platform = sanitize_key((string) $this->param('platform', ''))) {
        $where .= ' AND (platform = %s OR platforms LIKE %s)';
        array_push($args, $platform, '%"' . $wpdb->esc_like($platform) . '"%');
      }
      if ($country = strtoupper(sanitize_key((string) $this->param('country', '')))) {
        $where .= " AND (countries = '[]' OR countries LIKE %s)";
        $args[] = '%"' . $wpdb->esc_like($country) . '"%';
      }
      if ($q = sanitize_text_field((string) $this->param('search', ''))) {
        $where .= ' AND (name LIKE %s OR network_offer_id = %s)';
        array_push($args, '%' . $wpdb->esc_like($q) . '%', $q);
      }
      $sort = self::SORTS[(string) $this->param('sort', '')] ?? self::SORTS['last_refreshed_at'];
      $result = Offers::paginate($where, $args, $page, $per, $sort, self::LIST_COLUMNS);

      $statusRows = $wpdb->get_results($wpdb->prepare('SELECT offer_status, COUNT(*) n FROM %i GROUP BY offer_status', Offers::t())) ?: [];
      $result['status_counts'] = (object) array_column(array_map(fn($r) => ['k' => $r->offer_status, 'n' => (int) $r->n], $statusRows), 'n', 'k');
      $result['conversion_types'] = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT conversion_type FROM %i WHERE conversion_type IS NOT NULL AND conversion_type <> '' ORDER BY conversion_type", Offers::t())) ?: [];
      $result['categories'] = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT category FROM %i WHERE category IS NOT NULL AND category <> '' ORDER BY category", Offers::t())) ?: [];
      return $result;
    });
  }

  public function show()
  {
    return $this->run(fn() => Offers::findById($this->int('id')) ?? throw new ApiException('ow_earn_reward_not_found', 'Offer not found', 404));
  }
}
