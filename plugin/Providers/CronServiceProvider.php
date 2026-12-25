<?php

namespace SimpleOfferwall\Providers;

use SimpleOfferwall\API\Admin\NetworksController;
use SimpleOfferwall\Models\FraudEvents;
use SimpleOfferwall\Models\Providers;
use SimpleOfferwall\Models\UserSessions;
use SimpleOfferwall\Services\CampaignStatsService;
use SimpleOfferwall\Services\NetworkRegistry;
use SimpleOfferwall\Services\OfferCatalogService;
use SimpleOfferwall\Services\PostbackService;
use SimpleOfferwall\Services\ShoutboxService;
use SimpleOfferwall\Support\Log;
use SimpleOfferwall\WPBones\Support\ServiceProvider;

if (!defined('ABSPATH')) {
  exit();
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own custom tables; retention purges are one-off writes, nothing to cache

/** Cron jobs (§15.4). Scheduling happens on activation; handlers are hooked here. */
class CronServiceProvider extends ServiceProvider
{
  /** hook => recurrence */
  public const JOBS = [
    'ow_earn_reward_refresh_ayet_whitelist' => 'weekly',
    'ow_earn_reward_promote_pending_tx' => 'hourly',
    'ow_earn_reward_prune_fraud_events' => 'daily',
    'ow_earn_reward_prune_sessions' => 'daily',
    'ow_earn_reward_refresh_profilers' => 'daily',
    'ow_earn_reward_refresh_offers' => 'ow_earn_reward_5min',
    'ow_earn_reward_expire_old_offers' => 'daily',
    'ow_earn_reward_prune_impressions' => 'daily',
    'ow_earn_reward_reconcile_stats' => 'daily',
    'ow_earn_reward_prune_campaign_stats' => 'daily',
    'ow_earn_reward_prune_shoutbox' => 'daily',
    'ow_earn_reward_leaderboard_payout' => 'hourly',
  ];

  public function register()
  {
    add_filter('cron_schedules', [self::class, 'schedules']);
    foreach (array_keys(self::JOBS) as $hook) {
      add_action($hook, function () use ($hook) {
        try {
          $this->{self::method($hook)}();
        } catch (\Throwable $e) {
          Log::error("cron {$hook}: " . $e->getMessage());
        }
      });
    }
    // self-heal if a schedule went missing (e.g. after a cron reset)
    add_action('admin_init', [self::class, 'scheduleAll']);
  }

  public static function schedules(array $s): array
  {
    $s['ow_earn_reward_5min'] = ['interval' => 300, 'display' => 'Every 5 minutes (SimpleOfferwall)'];
    if (!isset($s['weekly'])) {
      $s['weekly'] = ['interval' => WEEK_IN_SECONDS, 'display' => 'Once weekly'];
    }
    return $s;
  }

  public static function scheduleAll(): void
  {
    add_filter('cron_schedules', [self::class, 'schedules']);
    foreach (self::JOBS as $hook => $rec) {
      if (!wp_next_scheduled($hook)) {
        wp_schedule_event(time() + 60, $rec, $hook);
      }
    }
  }

  public static function unscheduleAll(): void
  {
    foreach (array_keys(self::JOBS) as $hook) {
      wp_clear_scheduled_hook($hook);
    }
  }

  private static function method(string $hook): string
  {
    return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', substr($hook, strlen('ow_earn_reward_'))))));
  }

  public function refreshAyetWhitelist(): void
  {
    foreach (Providers::all_() as $p) {
      if ((int) $p->is_enabled) {
        NetworksController::refreshProviderWhitelist($p);
      }
    }
  }

  public function promotePendingTx(): void
  {
    $n = PostbackService::promotePending();
    if ($n) {
      Log::info("promoted {$n} pending transactions");
    }
  }

  public function pruneFraudEvents(): void
  {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created_at < %s', FraudEvents::t(), simpleofferwall_now('-12 months')));
  }

  public function pruneSessions(): void
  {
    UserSessions::pruneExpired();
  }

  public function refreshProfilers(): void
  {
    foreach (Providers::enabled(['survey_api']) as $p) {
      $a = NetworkRegistry::instantiate($p);
      if ($a && method_exists($a, 'fetchProfileQuestions') && ($q = $a->fetchProfileQuestions()) !== null) {
        $extra = is_array($p->extra_settings) ? $p->extra_settings : [];
        $extra['profiler_questions_cache'] = $q;
        Providers::updateRow((int) $p->id, ['extra_settings' => $extra]);
      }
    }
  }

  public function refreshOffers(): void
  {
    OfferCatalogService::refreshDue();
  }

  public function expireOldOffers(): void
  {
    OfferCatalogService::expireOld();
  }

  public function pruneImpressions(): void
  {
    OfferCatalogService::pruneImpressions();
  }

  public function reconcileStats(): void
  {
    CampaignStatsService::reconcileDay(gmdate('Y-m-d', current_time('timestamp') - DAY_IN_SECONDS));
  }

  public function pruneCampaignStats(): void
  {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', simpleofferwall_table('campaign_daily_stats'), gmdate('Y-m-d', strtotime('-24 months', current_time('timestamp')))));
  }

  public function leaderboardPayout(): void
  {
    \SimpleOfferwall\Services\LeaderboardService::payoutEnded();
  }

  public function pruneShoutbox(): void
  {
    ShoutboxService::prune();
  }
}
