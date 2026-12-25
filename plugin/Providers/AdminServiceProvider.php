<?php

namespace SimpleOfferwall\Providers;

use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Support\Settings;
use SimpleOfferwall\WPBones\Support\ServiceProvider;

if (!defined('ABSPATH')) {
  exit();
}

/** Keeps wp_ow_earn_reward_providers in sync with registered adapters on admin requests (§5.12) + plugin row links. */
class AdminServiceProvider extends ServiceProvider
{
  public function register()
  {
    add_action('admin_init', function () {
      if (!current_user_can('manage_options') || wp_doing_ajax()) {
        return;
      }
      // cheap: only re-sync when the registered adapter list changed
      $sig = md5(serialize(NetworkRegistry::registered()));
      if (get_option('simpleofferwall_adapters_sig') !== $sig) {
        try {
          NetworkRegistry::syncRegisteredAdapters();
          update_option('simpleofferwall_adapters_sig', $sig, false);
        } catch (\Throwable $e) {
          \SimpleOfferwall\Support\Log::error('provider sync failed: ' . $e->getMessage());
        }
      }
    });

    add_filter('plugin_action_links_' . plugin_basename(OW_EARN_REWARD_PLUGIN_FILE), function ($links) {
      array_unshift(
        $links,
        '<a href="' . esc_url(admin_url('admin.php?page=simple-offerwall')) . '">' . esc_html__('Settings', 'simple-offerwall-earn-rewards') . '</a>',
        '<a href="' . esc_url(home_url(Settings::adminBase() . '/')) . '" target="_blank">' . esc_html__('Admin panel', 'simple-offerwall-earn-rewards') . '</a>',
        '<a href="' . esc_url(home_url(Settings::userBase())) . '" target="_blank">' . esc_html__('Open portal', 'simple-offerwall-earn-rewards') . '</a>'
      );
      return $links;
    });
  }
}
