# SimpleOfferwall

SimpleOfferwall turns a WordPress site into a **Get-Paid-To (GPT) rewards portal**. Users sign up, complete surveys and offers from partner networks (ayeT-Studios and others), collect coins and withdraw them via PayPal, crypto or gift cards. Admins manage networks, users, payouts, fraud rules, support tickets and rewards from an independent admin panel.

📖 **Website & documentation: [https://ivanwashere.github.io/simple-offerwall-earn-rewards/](https://ivanwashere.github.io/simple-offerwall-earn-rewards/)**

The plugin is **independent of WordPress users**: it has its own accounts, sessions, balances, ledger and admin accounts, all stored in its own `wp_ow_earn_reward_*` tables. WordPress only hosts it (routing, REST API, cron, the settings page).

---

## Contents

1. [How it works — the big picture](#1-how-it-works--the-big-picture)
2. [Installation & first steps](#2-installation--first-steps)
3. [The user portal](#3-the-user-portal)
4. [The admin panel](#4-the-admin-panel)
5. [Networks, adapters & postbacks](#5-networks-adapters--postbacks)
6. [Money: coins, rewards, holds, payouts](#6-money-coins-rewards-holds-payouts)
7. [Fraud prevention](#7-fraud-prevention)
8. [Engagement: daily bonus, quests, codes, referrals, leaderboards](#8-engagement-daily-bonus-quests-codes-referrals-leaderboards)
9. [Statistics](#9-statistics)
10. [Scheduled jobs (cron)](#10-scheduled-jobs-cron)
11. [REST API](#11-rest-api)
12. [Security](#12-security)
13. [Development, building & tests](#13-development-building--tests)
14. [Code layout & extending](#14-code-layout--extending)

---

## 1. How it works — the big picture

![How SimpleOfferwall works: users, plugin admins and WordPress administrators reach the user portal, admin panel and wp-admin settings; all three talk to the REST API, which drives the services, the wp_ow_earn_reward_* tables and the network adapters. Adapters fetch surveys and offers from the networks; networks send postbacks (conversions and chargebacks) to the postback endpoint, which verifies, maps, de-duplicates, runs fraud rules and credits the ledger. Payouts go out via PayPal, crypto and gift cards.](docs/architecture.png)

<sub>Diagram source: [`docs/architecture.html`](docs/architecture.html). Edit it and re-render with headless Chrome at 2× (`--force-device-scale-factor=2 --window-size=1350,1110`).</sub>

**The earning loop**

1. A user signs up on `/surveys` (device fingerprint + IP are logged, fraud rules run).
2. They browse **surveys** (fetched live from the network for that user), **offers** (saved campaigns) and **offerwalls** (the provider's own page, in an iframe or new tab).
3. Opening a survey/offer sends them to the network with their **external identifier** (`<prefix>-<user id>`, e.g. `sowpl-42`) and tracking parameters.
4. When they complete it, the network calls the network's **postback URL** (server-to-server). The plugin verifies it (IP whitelist / signature), maps the parameters, checks idempotency and fraud rules, and writes a **ledger transaction**. The user's balance goes up immediately, or after a hold period.
5. A chargeback postback reverses the credit (and any referral commission).
6. The user withdraws; an admin approves and pays.

Every money movement is a row in the append-only ledger (`wp_ow_earn_reward_transactions`); balances are kept in sync atomically.

---

## 2. Installation & first steps

1. Download `simple-offerwall-earn-rewards-<version>.zip` from the [Releases page](https://github.com/IvanWasHere/simple-offerwall-earn-rewards/releases), upload it under *Plugins → Add New → Upload Plugin* (or extract it into `wp-content/plugins/`) and activate it. The zip includes `vendor/` and the built React apps, so the server needs no Composer, Node or shell access and shared hosting works.

   Don't use GitHub's *Source code* archives or a plain `git clone` for this: they don't contain `vendor/`. To run from a clone, run `composer install` in the plugin folder first. To build the zip yourself, run `.github/scripts/build-release.sh`.
2. **Activation** runs the database migrations (all `wp_ow_earn_reward_*` tables), seeds default settings and fraud rules, schedules the cron jobs and creates **three default accounts**:
   - `admin@example.com` — plugin **admin** (logs in at `/survey/admin` by default)
   - `user1@example.com`, `user2@example.com` — portal users

   Their random passwords are shown **once** on *wp-admin → SimpleOfferwall*. Store them, then change them.
3. Recommended: add an encryption key to `wp-config.php` (secrets such as API keys are encrypted with it):
   ```php
   define('OW_EARN_REWARD_ENCRYPTION_KEY', '...'); // generate with: vendor/bin/generate-defuse-key
   ```
   Without it a key is generated and stored in the database (a warning banner reminds you).
4. Log in to **`/survey/admin`** (the default address) → **Networks** → **+ Add network**, configure credentials, copy the network's **postback URL** into the network's dashboard and enable it.
5. Users can now earn at **`/surveys`** (the default address).

| Default URL | What |
| --- | --- |
| `/surveys` (+ `/surveys/...`) | User portal |
| `/survey/admin` (also `/surveys/admin`) | Admin panel — plugin admin accounts |
| `wp-admin → SimpleOfferwall` | Plugin settings for WordPress administrators |
| `/wp-json/simpleofferwall/v1/postback/<hash>` | Postback endpoint per network |

### Changing the dashboard routes

`/surveys` and `/survey/admin` are only the **defaults**. Both routes can be changed under **Settings → General → Endpoints**, in the admin panel or in wp-admin:

| Setting | Default | Example |
| --- | --- | --- |
| User portal endpoint | `/surveys` | `/rewards` → `https://your-site.com/rewards` |
| Admin endpoint | `/survey/admin` | `/rewards-admin` → `https://your-site.com/rewards-admin` |

- The new address works right after saving. The old one stops working and is **not redirected**, so update menu links, bookmarks and shared referral links.
- The admin panel also opens at `<user portal endpoint>/admin` (`/surveys/admin` by default).
- Use letters, digits, `-`, `_` and `/`. Pick an address that no existing page uses; routes starting with `/wp-` are rejected.
- WordPress permalinks must not be set to *Plain* (wp-admin → Settings → Permalinks).
- Postback URLs do not change, so nothing has to be updated at the networks.

The rest of this document uses the default routes.

---

## 3. The user portal

A React single-page app on `/surveys` by default ([changeable](#changing-the-dashboard-routes)) with a side menu, light and dark modes, mobile-friendly. The previous dashboard lives on as the separate `sow-classic` dashboard theme. Users authenticate with a bearer session token (stored in `sessionStorage`, optional "remember me").

### Landing & sign-up
Visitors see what the site offers; content previews are blurred until they sign up. Sign-up collects email, optional display name and password, plus a device fingerprint for fraud checks. Referral links (`/surveys/r/<code>`) pre-fill the referral.

![Landing page](docs/screenshots/portal-landing.jpg)
![Sign-up dialog](docs/screenshots/portal-signup.jpg)

### Home
Balance, level progress, pending rewards, recommended tasks, surveys and all offerwalls in one page. A live activity bar (can be turned off) shows recent earnings.

![Home page](docs/screenshots/portal-earn.jpg)
![Home page in dark mode](docs/screenshots/portal-dark.jpg)

### Surveys
Surveys come **live** from survey-API networks (e.g. ayeT-Studios Surveywall) for the current user — **they are not stored in the database**. The list is cached in the browser for **15 minutes** (*Updated X min ago* / refresh button). Each card shows length, missing qualifications, category, rating and coins; opening one uses a signed, user-bound token and opens the survey in a **new tab**; when the user comes back, the list reloads. A banner invites users to complete their profiling questions to unlock more surveys.

![Surveys page](docs/screenshots/portal-surveys.jpg)

### Tasks & My Tasks
Offers from offer-API networks (Static API and Offerwall API) are **saved as campaigns** and shown as cards. Users can search, sort and filter by device, category and provider. Clicking opens a detail dialog (description, CPE tasks) and the tracked link. Started offers move to **My Tasks**, with pending and earned rewards.

![Tasks page](docs/screenshots/portal-offers.jpg)
![My Tasks page](docs/screenshots/portal-mytasks.jpg)

### Wallet
Balance, promo codes and withdrawals. Payout methods (PayPal, each configured cryptocurrency) and the gift-card catalogue. Amounts are entered in coins; fees, minimums, maximums and the balance are validated. Below: the user's withdrawals (gift-card codes are revealed here after approval).

![Wallet page](docs/screenshots/portal-withdraw.jpg)

### Leaderboard
Daily and monthly boards for surveys and offers with a podium, countdown to reset and optional prizes.

![Leaderboard](docs/screenshots/portal-leaderboard.jpg)

### Rewards & Affiliates
Daily bonus with a streak multiplier, level program, daily and weekly missions (quests) and promo codes. Affiliates has its own page: code, link with QR code, revenue chart and commission history.

![Rewards: level, bonuses](docs/screenshots/portal-rewards.jpg)
![Rewards: level program and missions](docs/screenshots/portal-rewards-quests.jpg)
![Affiliates](docs/screenshots/portal-affiliates.jpg)

### Profile
Level/XP, stats, an earnings chart (30 days / 7 days / 24 hours) and tabs for tasks, settings, security, transactions, withdrawals and achievements. Settings: dark mode, activity bar, balance animation, earn sound, local currency, display name, public/private profile, country, sign out and delete account.

![Profile](docs/screenshots/portal-profile.jpg)
![Profile settings](docs/screenshots/portal-profile-settings.jpg)

### Support & Help Center
The Help Center shows the questions admins write under Settings → FAQ, with search. Users open tickets (typically "completed but not credited"), optionally linked to an earnings entry, and see admin replies. Limits: 3 tickets per day, 1 per campaign per day.

![Support](docs/screenshots/portal-support.jpg)
![Help Center](docs/screenshots/portal-faq.jpg)

### Community chat
A public chat that opens in a column next to the page, which narrows to make room (on screens under 1200px it opens as a floating panel). Everyone can read; posting unlocks after a minimum account age and lifetime earnings (both configurable). Messages are filtered (links, profanity) and rate-limited.

![Community chat](docs/screenshots/portal-chat.jpg)

---

## 4. The admin panel

The full admin panel lives at **`/survey/admin`** by default ([changeable](#changing-the-dashboard-routes)) and uses **plugin admin accounts** (users with role `admin`), independent of WordPress logins. Admin accounts can't log into the user portal and vice versa. WordPress administrators only get the **Settings** page inside wp-admin.

![Admin login](docs/screenshots/admin-login.jpg)

### Dashboard
A **Performance** chart (Activity counts and Money in USD on one time axis, synced crosshair, range picker, table view), counters (users, pending payouts, held transactions, open tickets, fraud alerts, conversions today) and period cards comparing today / yesterday / 7 / 30 days with the previous period.

![Dashboard](docs/screenshots/admin-dashboard.jpg)
![Dashboard cards](docs/screenshots/admin-dashboard-cards.jpg)

### Users
Search, filter (status, role, country, dates), export CSV, create users (role user/admin). The detail page has tabs for overview, clicked offers, earnings, payouts, devices (ban per device), IP addresses (shared-IP detection), fraud events, sessions (revoke) and tickets, plus actions: edit, block/unblock, grant reward (negative = clawback), mute in chat.

![Users](docs/screenshots/admin-users.jpg)
![User detail](docs/screenshots/admin-user-detail.jpg)

### Tickets
Queue of support tickets with age and claimed amount. The detail view shows the claimed transaction, click evidence, and a fraud snapshot of the user; actions: start review, **grant reward**, reject, close (the user is emailed).

![Tickets](docs/screenshots/admin-tickets.jpg)

### Campaigns
Per-offer / per-survey performance from the campaign stats table: clicks, conversions, chargebacks, earnings (cost), payouts (revenue), margin, and **High / Medium / Low** indicators against each campaign's own recent history. The detail page has sparklines and a daily breakdown.

![Campaigns](docs/screenshots/admin-campaigns.jpg)
![Campaign detail](docs/screenshots/admin-campaign-detail.jpg)

### Transactions
The full ledger (credits, chargebacks, adjustments, bonuses, referrals) with filters and the raw postback payload. Actions: **reverse** a credit, **approve** a held/pending one.

![Transactions](docs/screenshots/admin-transactions.jpg)

### Payouts
Withdrawal queue by status with approve / reject (refunds the balance) / mark paid, PayPal mass-payout CSV export, and the gift-card stock with CSV import.

![Payouts](docs/screenshots/admin-payouts.jpg)

### Networks
All networks with type, status, enable switch, reward share, postback URL and last postback / last error. **+ Add network** creates a new one (see [section 5](#5-networks-adapters--postbacks)). Networks with transactions can only be **archived** (hidden, disabled, offers hidden, history kept); others can be deleted.

![Networks](docs/screenshots/admin-networks.jpg)
![Add network](docs/screenshots/admin-add-network.jpg)

Clicking a network opens its drawer:

| Tab | What |
| --- | --- |
| Settings | Credentials (encrypted, masked, *Reveal* is audit-logged), options, reward share, portal display (logo, bonus badge, hot wall) |
| Postback | Postback URL + regenerate hash, ready-made callback URL template for ayeT-Studios, IP whitelist |
| Postback mapping | Which incoming parameter feeds which field, chargeback detection, signature, reply body |
| Test postback | Dry-run a payload through the full pipeline without writing a transaction |

![Network settings](docs/screenshots/admin-network-settings.jpg)
![Network postback](docs/screenshots/admin-network-postback.jpg)
![Postback mapping](docs/screenshots/admin-network-mapping.jpg)
![Test postback](docs/screenshots/admin-network-test.jpg)

### Fraud
Rules engine (scope, action, JSON expression, test against a sample context), fraud event log, postback IP whitelists per network and the admin **audit log**.

![Fraud](docs/screenshots/admin-fraud.jpg)

### Rewards
Bonus codes (reward, max uses, minimum lifetime coins, expiry) and the history of leaderboard prize payouts.

![Rewards](docs/screenshots/admin-rewards.jpg)

### Shoutbox
Moderation feed (hide/unhide messages, mute users) and chat settings (minimum account age and earnings, rate limit, length, link blocking, profanity list).

![Shoutbox moderation](docs/screenshots/admin-shoutbox.jpg)

### Admins
Any admin can add more admins under **Settings → Admins → + Add admin**: enter an email, set or generate a password and optionally email the login details. All admins have the same full access. *Remove access* signs an admin out and turns the account into a normal portal user; you can't remove yourself or the last active admin. To promote an existing portal user, change their role under Users → Edit.

WordPress administrators have the same tab in *wp-admin → SimpleOfferwall*, so they can add a new admin if nobody can log in to the panel anymore.

### Settings
General (endpoints, currency & coin rate, reward share, payout limits, hold periods, sessions, external-identifier prefix), **Admins** (add or remove plugin admins), Payouts, Fraud (velocity limits, VPN detection), Integrations (reCAPTCHA, admin email), **Rewards & engagement** (referrals, daily bonus, quests, leaderboard prizes, images), **FAQ** (Help Center questions), Themes and a Danger zone (arm data deletion on uninstall).

![Settings](docs/screenshots/admin-settings.jpg)
![Rewards & engagement settings](docs/screenshots/admin-settings-rewards.jpg)

### wp-admin
WordPress administrators see only the Settings page (plus the one-time default-accounts card) and a button to open the admin panel.

![wp-admin settings](docs/screenshots/wpadmin-settings.jpg)

---

## 5. Networks, adapters & postbacks

### Network types

| Type | Example | How users see it | Stored? |
| --- | --- | --- | --- |
| **Survey API** (`survey_api`) | ayeT-Studios Surveywall | Your own survey cards, fetched live per user | No — browser cache 15 min |
| **Offerwall API** (`offerwall_api`) | ayeT-Studios Offerwall API | Your own offer cards (not a wall), fetched per user | Yes — saved as campaigns |
| **Static API** (`static_api`) | ayeT-Studios Static API | Your own offer cards, catalog downloaded on a schedule; **we** target by country, device, OS, browser, daily cap | Yes — saved as campaigns |
| **Offerwall (iframe / link)** | TimeWall, PrimeEarn, any wall | A wall tile; opens the network's own page in an iframe or new tab | Not applicable |

### Adapters

An **adapter** knows one API's request parameters and JSON response structure, so its data parses correctly. When adding an **API** network you choose its adapter; you can add several networks with the same adapter (e.g. one per adslot). **Offerwalls need no adapter** — they use the generic offerwall adapter (URL template with `{external_identifier}`, `{user_id}`, `{app_id}` + a postback mapping).

Built-in adapters: `ayetstudios` (Surveywall), `ayetstudios_offerwall` (Offerwall API), `ayetstudios_static` (Static API), `primeearn_offers` (PrimeEarn Offers API), `torox` (Torox Publisher API, type Static API), `bitlabs_offers` (BitLabs Offers API, type Offerwall API), `bitlabs_surveys` (BitLabs Surveys API, type Survey API), `generic_offerwall`, and the offerwall presets `timewall`, `primeearn`, `lootably`, `adgate`, `revu` (pick a preset in *Add network*).

**Setting up Torox** — *Add network → Static API → Torox Publisher API*. Enter the source ID, app key and placement secret key, and paste the postback URL into the Torox placement. Turn on reversal postbacks there if you want chargebacks. A Torox reversal does not name the original conversion, so it is matched by user, offer and amount; reversals that match nothing are logged under Fraud. Most Torox offers are limited to countries: a user whose country is unknown (IP country detection is off by default, Settings → Fraud) only sees worldwide offers.

**Setting up BitLabs** — offers and surveys are two networks, each with its own callback URL, so use a separate BitLabs app for each. Enter the app's API token and secret, then copy the **Callback URL template** from the network's *Postback* tab into the BitLabs dashboard. For surveys, ask BitLabs to enable server-side requests (`client_ip`). `PENDING` callbacks are acknowledged without a credit, `COMPLETED` credits, `RECONCILED` reverses.

For ayeT-Studios networks, **User reward** chooses how users are paid:
- `share` (default): `payout_usd × reward share %`
- `currency`: credit exactly the coins ayeT reports (`cpi` / `currency_amount`) — set the adslot currency to match your coin rate.

### Postbacks

Each network has its own unguessable endpoint: `/wp-json/simpleofferwall/v1/postback/<6-char hash>`. Unknown, disabled or archived hashes answer an identical **410**.

Processing pipeline:

1. **IP whitelist** (per network; ayeT's published IPs by default, refreshed weekly) and/or **signature** (`param_hash`: HMAC-SHA256, HMAC-SHA1, SHA-256, SHA-1 or MD5 over chosen fields or the full URL, with the network secret).
2. **Mapping** — the network's postback map turns the incoming query / form / JSON body into canonical fields (`network_transaction_id`, `external_identifier`, `payout_usd`, …) and detects chargebacks (boolean field, value map, `r-` prefix or negative amount).
3. **Ignore rule & idempotency** — postbacks matching the map's optional `ignore` rule (e.g. progress / pending notifications) are acknowledged as `IGNORED` without a ledger row; `(network, transaction id)` is unique, so retries answer `ALREADY_PROCESSED`.
4. **User lookup** by external identifier; **fraud rules** (`postback` scope), unexpected-device and pending-limit checks → `block`, `void`, `review` (held) or allow.
5. **Reward** (share or currency mode) and **status**: `confirmed` for surveys/conversions, `pending` with a hold window for installation / optional / IAP / IAA callbacks, `held` for review.
6. Ledger row, balance update, referral commission, stats counters, campaign stats.
7. **Chargebacks** reverse the original credit (balance or pending), claw back referral commission and log a fraud event; a negative balance raises a `negative_balance` alert.
8. The network always gets its configured acknowledgement (default `200 OK`) so it stops retrying.

The **Test postback** tab runs steps 2–5 as a dry run.

---

## 6. Money: coins, rewards, holds, payouts

- The ledger is in **USD**; users see **coins** (`1 USD = N coins`, default 100, Settings → General).
- **Reward share** (default 70 %) can be overridden per network.
- **Hold periods** per callback type (default 7 days) — the hourly job promotes pending credits to the balance.
- **Payouts**: PayPal (CSV export, optional PayPal Payouts API), gift cards (codes imported via CSV, stored encrypted, reserved atomically when the user requests, revealed after approval), crypto (manual, admin pastes the tx hash). The amount + fee is deducted (escrow) at request time and refunded on rejection. Limits: min/max per method, 1 request per 24 h, minimum account age (7 days by default) and payout fraud rules.

---

## 7. Fraud prevention

Four layers:

1. **Device + IP log** — fingerprint hash (UA, screen, timezone, canvas, client hints) and IP on every signup/login; duplicate fingerprints and IPs across accounts are detected.
2. **VPN / proxy detection** — ipapi.co (or ipinfo.io with a token), cached 30 days; VPN signups are blocked unless reCAPTCHA v3 passes (country exceptions configurable).
3. **Velocity limits** — signups per IP, devices per day, survey opens per hour/day, pending USD, payout requests, tickets, chat posts.
4. **Rules engine** — JSON expressions per scope (`signup`, `login`, `postback`, `payout`, `ticket`) with actions `block`, `flag`, `review`, `void`. Defaults are seeded on activation (VPN, duplicate fingerprint/IP, high pending, banned device, young accounts, blacklisted countries, repeat ticket claimers).

Every decision writes a fraud event; every admin action writes to the audit log.

---

## 8. Engagement: daily bonus, quests, codes, referrals, leaderboards

All amounts are configured in **coins** (Settings → Rewards & engagement).

- **Levels & XP** — 1 XP per coin earned; level *n* needs `base × n²` XP.
- **Daily bonus** — claim once a day; multiplier grows along the streak (default ×1 → ×2.5 on day 7+), base amount rises with level; requires a minimum of coins earned in the last 30 days (default 1,000).
- **Quests** — daily and weekly goals (earn N coins, complete N surveys / offers, earn on N different walls, earn N on a specific network), each claimable once per period.
- **Bonus codes** — created in the admin Rewards page; one use per user, optional max uses, expiry and minimum lifetime earnings.
- **Referrals** — each user has an editable link; the referrer earns a % of the friend's offer/survey earnings (default 10 %), the friend gets a welcome bonus (default 100 coins); commissions are clawed back on chargebacks.
- **Leaderboards** — surveys and offers, daily and monthly. Optional prizes are paid automatically by an hourly job at the end of each period (off by default).

---

## 9. Statistics

Stats are **event-driven**: every signup, login, click, conversion, chargeback, payout, ticket and chat message increments a daily counter (`wp_ow_earn_reward_daily_stats`) and, for campaigns, `wp_ow_earn_reward_campaign_daily_stats`, with an atomic upsert in the same request. Admin pages read these tables only (fast). A nightly job reconciles yesterday's counters against the raw tables and logs any correction.

---

## 10. Scheduled jobs (cron)

| Hook | When | Does |
| --- | --- | --- |
| `ow_earn_reward_refresh_offers` | every 5 min | Refresh due Static API catalogs |
| `ow_earn_reward_promote_pending_tx` | hourly | Pending → confirmed after the hold window |
| `ow_earn_reward_leaderboard_payout` | hourly | Pay prizes of finished leaderboard periods (if enabled) |
| `ow_earn_reward_refresh_ayet_whitelist` | weekly | Refresh postback IP whitelists |
| `ow_earn_reward_refresh_profilers` | daily | Refresh survey profiler questions (if a URL is configured) |
| `ow_earn_reward_reconcile_stats` | daily | Reconcile yesterday's stats |
| `ow_earn_reward_expire_old_offers` | daily | End expired offers, delete stale ones |
| `ow_earn_reward_prune_*` | daily | Prune old impressions, fraud events, sessions, campaign stats, chat |

---

## 11. REST API

Namespace: `/wp-json/simpleofferwall/v1`. All routes are defined in [`api/simpleofferwall/v1/route.php`](api/simpleofferwall/v1/route.php).

- **Portal** (`Authorization: Bearer <session token>`): `/auth/*`, `/me`, `/me/profile`, `/surveys`, `/surveys/open`, `/offers`, `/offers/{id}/open`, `/me/walls`, `/me/providers`, `/me/payouts`, `/me/payout-methods`, `/me/transactions`, `/me/tickets`, `/me/shoutbox`, `/me/daily-bonus`, `/me/quests`, `/me/bonus-code`, `/me/referrals`, `/leaderboard`, …
- **Admin** (`/admin/*`): plugin admin bearer token or a WordPress administrator with the REST nonce.
- **Postbacks**: `/postback/<hash>` (public, verified per network).

---

## 12. Security

- Passwords hashed with Argon2id (bcrypt fallback); session tokens stored as SHA-256 hashes.
- Secrets (API keys, profiling hash, PayPal secret, gift-card codes) encrypted with Defuse\Crypto.
- All SQL through `$wpdb->prepare()`; no `dangerouslySetInnerHTML` in the React apps.
- Postback endpoints keyed on random hashes; IP whitelist + signatures; idempotent ledger.
- Survey links and external identifiers never reach the browser in clear (signed open tokens; saved offer links use an `{external_identifier}` placeholder filled per click).
- Rate limits on login/registration/bonus codes; audit log for every admin action.

---

## 13. Development, building & tests

```bash
composer install                      # PHP dependencies (WP Bones, Defuse, PHPUnit)
vendor/bin/phpunit                    # unit tests

cd resources/react/user  && npm install && npm run build   # → assets/dist/user/main.{js,css}
cd resources/react/admin && npm install && npm run build   # → assets/dist/admin/main.{js,css}
npx vitest run                        # portal tests (in resources/react/user)

# integration smoke test against a running dev site (run from the WordPress root):
wp eval-file wp-content/plugins/<plugin-folder>/tests/integration-smoke.php
```

Database changes are WP Bones migrations in `database/migrations/` — they run on activation and on version change (bump `Version` in `simple-offerwall-earn-rewards.php`). Released migrations are never edited.

---

## 14. Code layout & extending

```
simple-offerwall-earn-rewards.php plugin header / bootstrap (WP Bones)
api/simpleofferwall/v1/       REST routes
config/                       plugin + menu config
database/migrations/          schema + seeds
plugin/
  API/        REST controllers (portal, admin, postback)
  Services/   business logic (Auth, Survey, Offer, Postback, Payout, Fraud, Rewards, Stats, …)
  Network/    adapters, parsers, DTOs
  Payout/     payout methods
  Models/     wp_ow_earn_reward_* table models
  Providers/  WordPress hooks: rewrites, cron, admin
  Support/    settings, crypto, device detection, IP reputation, …
resources/react/user|admin    React apps (Vite)
assets/dist                   built apps
assets/themes/default         portal theme template
tests/                        PHPUnit + integration smoke test
```

Extension filters:

| Filter | Purpose |
| --- | --- |
| `simpleofferwall_networks` | Register network adapters (`key => AdapterClass`) |
| `simpleofferwall_offer_parsers` | Override an adapter's offer parser |
| `simpleofferwall_payout_methods` | Register payout methods |
| `simpleofferwall_themes` | Register portal themes |
| `simpleofferwall_user_bundle_url` | Replace the portal JS bundle |

To support a new API network: create an adapter extending `SimpleOfferwall\Network\AbstractAdapter` (set `getIntegrationMode()`, the request in `getSurveyList()` / `getOfferList()` / `fetchOfferCatalog()`, `getOfferParser()`, `getDefaultPostbackMap()`), register it with `simpleofferwall_networks`, then add a network for it in the admin panel.

---

## License

SimpleOfferwall is free software: you can redistribute it and/or modify it under the terms of the **GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version** (`GPL-3.0-or-later`).

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the [GNU General Public License](LICENSE) for more details.

Bundled third-party code keeps its own (GPL-compatible) licence: WP Bones (LGPL-3.0-or-later), defuse/php-encryption (MIT), React and react-router (MIT), qrcode-generator (MIT).
