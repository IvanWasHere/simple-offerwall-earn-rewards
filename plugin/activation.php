<?php

if (!defined('ABSPATH')) {
  exit();
}

/*
|--------------------------------------------------------------------------
| Plugin activation (§15.3)
|--------------------------------------------------------------------------
|
| Runs before WP Bones applies pending migrations. Tables + the fraud rules seed
| come from database/migrations; providers are synced from the adapter filter on
| the next admin request (AdminServiceProvider) once the tables exist.
|
*/

\SimpleOfferwall\Support\Settings::seedDefaults();
\SimpleOfferwall\Providers\CronServiceProvider::scheduleAll();
\SimpleOfferwall\Providers\RewriteServiceProvider::addRules();
delete_option('simpleofferwall_adapters_sig');
update_option('simpleofferwall_flush_rewrite', 1);
flush_rewrite_rules(false);
