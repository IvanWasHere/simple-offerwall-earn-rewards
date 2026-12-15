<?php

if (!defined('ABSPATH')) {
  exit();
}

/*
|--------------------------------------------------------------------------
| Plugin deactivation (§15.3)
|--------------------------------------------------------------------------
|
| Data stays in place: only unschedule cron and flush rewrite rules.
|
*/

\SimpleOfferwall\Providers\CronServiceProvider::unscheduleAll();
flush_rewrite_rules(false);
