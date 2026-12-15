=== SimpleOfferwall ===
Tags: offerwall, surveys, gpt, rewards
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turns a WordPress site into a Get-Paid-To portal for survey and offer networks.

== Description ==

* Independent user system (own registration, login, sessions, balances) — not WordPress users.
* ayeT-Studios Surveywall (survey_api), Offerwall API (offerwall_api) and Static API (static_api) adapters; PrimeEarn and TimeWall iframe adapters; more via the `simpleofferwall_networks` filter.
* Per-provider postback endpoints `/wp-json/simpleofferwall/v1/postback/<hash>` with IP whitelists, signatures and admin-editable parameter maps.
* Payouts (PayPal CSV, gift cards with atomic reservation, crypto), fraud rules engine, velocity limits, VPN detection.
* Support tickets, shoutbox, campaign analytics, event-driven stats.
* React user SPA on `/surveys`, React admin SPA in wp-admin and on `/survey/admin`.

== Installation ==

1. Upload the folder to `wp-content/plugins/` (it already contains `vendor/` and the built `assets/dist/`).
2. Recommended: add an encryption key to `wp-config.php`:
   `define('SOW_ENCRYPTION_KEY', '...');` — generate one with `vendor/bin/generate-defuse-key`.
   Without it the plugin generates a key and stores it in the database (an admin notice reminds you).
3. Activate. Tables are created by migrations; default settings, providers and fraud rules are seeded.
4. On activation three default accounts are created: a plugin admin (admin@example.com) and two portal
   users (user1@example.com, user2@example.com) with random passwords, shown once on the
   wp-admin SimpleOfferwall settings page. Change them after first login.
5. wp-admin only holds the plugin Settings. The full admin panel (users, tickets, payouts, networks,
   fraud, shoutbox) is at /survey/admin and logs in with plugin admin accounts (role = admin),
   independent of WordPress users.
6. In the admin panel open Networks, enter credentials and copy each postback URL into the network dashboard.

== Development ==

* `composer install` — PHP deps; `vendor/bin/phpunit` — unit tests.
* `cd resources/react/user && npm install && npm run build` (same for `resources/react/admin`).
