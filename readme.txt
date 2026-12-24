=== SimpleOfferwall ===
Contributors: ivanwashere
Tags: offerwall, surveys, rewards, gpt, monetization
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.0.7
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turn WordPress into a rewards portal. Users earn coins for surveys and offers, you earn from every completion.

== Description ==

**SimpleOfferwall** turns your WordPress site into a **Get-Paid-To (GPT) rewards portal**. Your visitors answer surveys, try apps and games and complete offers from partner networks. They collect **coins** and withdraw them via **PayPal, crypto or gift cards**, and **you keep a share of every payout**.

It works on any kind of site: a blog, a shop, a gaming community or a niche site. You get a complete, modern React portal for your users and a serious admin panel for you, without paying a SaaS revenue share.

= What is an offerwall? =

An **offerwall** is a page full of paid tasks from advertisers and market-research companies:

* **Surveys**: answer questions for brands and research panels.
* **App installs & games**: install an app, reach level 10, finish a tutorial.
* **Sign-ups & trials**: register for a service, start a free trial.
* **Cashback & purchases**: buy something and get coins back.

Advertisers pay the **network** (e.g. ayeT-Studios, CPX Research, Lootably) for every completed task. The network pays **you**, the publisher. You pass part of it on to your user as coins and keep the rest. Everybody wins: advertisers get real users, users get rewarded for their time, and you earn from your traffic.

= How it works, step by step =

1. **Sign up**: a visitor creates an account on your portal (`/surveys` by default). Device fingerprint and IP checks run in the background.
2. **Pick a task**: they browse survey and offer cards, or open a partner offerwall.
3. **Complete it**: the user is sent to the network with a private ID (e.g. `sowpl-42`), never their e-mail.
4. **Postback**: when they finish, the network calls your site server-to-server. SimpleOfferwall verifies it (IP whitelist and/or signature), blocks duplicates, runs fraud rules and credits the user.
5. **Coins in**: the reward lands in the user's balance, immediately or after a hold period that protects you from chargebacks.
6. **Cash out**: the user requests a withdrawal and you approve and pay it from the admin panel.

Example: the network pays you **$2.00** and your reward share is **70%**, so the user gets **$1.40 = 140 coins** and you keep **$0.60**.

= Features =

**For your users**

* Earn hub with featured offers, hot offerwalls and top surveys
* Survey list, fetched live per user, with a profile wizard that unlocks better surveys
* Offer cards with descriptions, requirements and rewards
* Partner offerwalls in a modal or a new tab
* Withdrawals: PayPal, crypto (USDT, BTC, ETH…) and gift cards
* Daily streak bonus, daily & weekly quests, bonus codes
* Leaderboards (daily & monthly) with optional prizes
* Referral links with QR codes and commission
* Community chat, support tickets, FAQ
* Mobile-friendly, light and dark mode, and themeable

**For you (the admin)**

* Dashboard with performance charts and period comparisons
* Users: devices, IPs, sessions, grants, blocks
* Networks: add, configure, logo from the media library, reward share, postback URL
* Postback mapping editor plus a "test postback" dry run
* Append-only ledger with raw payloads, reversals and approvals
* Payout queue, PayPal mass-payout CSV, gift-card stock
* Fraud engine: device fingerprints, optional VPN/proxy detection, velocity limits, JSON rules
* Campaign analytics per offer and survey
* Dashboard themes: any WordPress theme can ship a dashboard, switch with one click
* REST API for custom front-ends, filters for custom adapters and payout methods

**Built safe**

* Own user system: portal users are **not** WordPress users
* Argon2id passwords, hashed session tokens, encrypted secrets (Defuse)
* Unguessable per-network postback URLs, idempotent ledger, audit log for every admin action

= Supported providers =

**API connections** (offers and surveys shown as your own cards):

* ayeT-Studios Surveywall API: live surveys with profiler questions
* ayeT-Studios Offerwall API: per-user offers, including multi-step games
* ayeT-Studios Static API: full catalog with your own country, device and cap targeting
* PrimeEarn Offers API: per-user offers with personalised click links
* Torox Publisher API: full catalog with your own country and device targeting
* BitLabs Offers API: per-user offers and games
* BitLabs Surveys API: live surveys per user

**Offerwall presets** (URL, postback mapping and security built in, just enter your IDs):

* TimeWall
* PrimeEarn
* Lootably (SHA-256 signed postbacks)
* AdGate Rewards (IP whitelist, pending held back)
* RevU (Revenue Universe)

**Other offerwalls** (the provider's own page, in an iframe or new tab): connect any of these through the generic offerwall adapter:

* Torox (formerly OfferToro), Adscend Media, AdToWall
* CPX Research, BitLabs, GrabCherries, ayeT-Studios Offerwall and Surveywall, PrimeEarn walls
* …and any other network that has a wall URL and postbacks (AdGem, Wannads, MyChips, KiwiWall, PubScale, Notik, Monlix, Revlab, TheoremReach, inBrain…)

= Where to apply as a publisher =

Sign up as a **publisher** with the networks you want, get approved, then paste your IDs and postback URL into SimpleOfferwall. Good places to start:

* **ayeT-Studios**: surveys + offers, deepest built-in support. https://www.ayetstudios.com
* **CPX Research**: large survey inventory. https://cpx-research.com
* **BitLabs**: surveys from many panels in one wall. https://bitlabs.ai
* **Lootably**: offerwall popular with reward sites. https://lootably.com
* **Torox**: long-running offerwall (web, SDK, API). https://torox.io
* **RevU (Revenue Universe)**: veteran offerwall. https://revenueuniverse.com
* **AdGate Media**: offerwall with web walls. https://adgatemedia.com
* **TimeWall**: tasks, surveys and offers. https://timewall.io
* **PrimeEarn**: offerwall, surveys and an Offers API. https://docs.primeearn.com

**Tips to get approved fast:** have the portal live on your domain with HTTPS, a privacy policy and terms that mention third-party offers, and a short description of your traffic (countries, desktop vs mobile, where visitors come from).

SimpleOfferwall is not affiliated with any network. Check each network's current terms, countries and payout conditions before you sign up.

= Add offerwalls to any site =

The portal runs on its own address (default `https://your-site.com/surveys`), next to your existing pages. It does **not** replace your theme, so you can add it to any WordPress site in minutes:

**On a blog**

* Add an **"Earn rewards"** item to your main menu (Appearance → Menus → Custom link → `/surveys`).
* Put a call-to-action button at the end of popular posts: "Liked this? Earn gift cards while you read".
* Surveys work well for general audiences. Start with a survey wall (CPX Research, BitLabs or ayeT-Studios) plus one broad offerwall.

**On a shop**

* Link the portal from your header or footer as a **loyalty / rewards** area, e.g. `/rewards` (change the endpoint under Settings → General).
* Offer gift cards as a payout method: users can earn coins and spend them in stores.
* Portal accounts are separate from shop customer accounts, so your checkout stays untouched.

**On a niche site** (gaming, finance, students, crypto…)

* Pick networks that fit your audience: game-heavy offerwalls (Lootably, Torox, AdGate) for gamers, surveys for students, crypto payouts for crypto communities.
* Use **bonus badges** (+20%) and the **hot** flag on the networks that convert best for you.
* Turn on **quests, daily bonus and leaderboards** to bring visitors back every day.

**Make it look like your brand**

* Choose a dashboard theme (Default, or the separate Classic, Arcade and Ledger themes) under Settings → Themes, or build your own as a regular WordPress theme.
* Set your coin name ("Points", "Gems", "Stars"), the coin rate, the logo per network and the endpoint URL.

= Documentation =

**Plugin website & docs: https://ivanwashere.github.io/simple-offerwall-earn-rewards/**

Full guides, provider setup recipes, the REST API reference and theme development docs, all in one place.

* Getting started: https://ivanwashere.github.io/simple-offerwall-earn-rewards/getting-started/introduction/
* Supported providers: https://ivanwashere.github.io/simple-offerwall-earn-rewards/providers/directory/
* Postbacks explained: https://ivanwashere.github.io/simple-offerwall-earn-rewards/guides/postbacks/
* Building a dashboard theme: https://ivanwashere.github.io/simple-offerwall-earn-rewards/customize/building-a-theme/

= Source code & build =

The user portal and the admin panel are React apps. The plugin ships their compiled, minified bundles in `assets/dist/`. The full, human-readable source code is public:

https://github.com/IvanWasHere/simple-offerwall-earn-rewards

* React sources: `resources/react/user` and `resources/react/admin`
* To rebuild a bundle: `cd resources/react/user && npm ci && npm run build` (the same for `resources/react/admin`). The output is written to `assets/dist/`.
* PHP dependencies in `vendor/` are installed with `composer install --no-dev` from the included `composer.json` and `composer.lock`.

== External services ==

SimpleOfferwall is a portal for third-party offer and survey networks, so it connects to outside services. Nothing is contacted until you turn on the matching feature or add a network in the admin panel. No data is ever sent to the plugin author.

= Offer and survey networks you add =

When you add and enable a network, the plugin contacts that network only. It sends the user's anonymous portal ID (e.g. `sowpl-42`), never their e-mail or name.

* **ayeT-Studios APIs** (Surveywall, Offerwall and Static adapters): when a user opens the survey or offer list, the plugin requests offers from `www.ayetstudios.com`. It sends your adslot ID, the user's anonymous ID, IP address, user agent, browser language and, for surveys, the profile answers the user chose to give (as targeting data). Publisher terms: https://www.ayetstudios.com/publisher-terms, privacy policy: https://www.ayetstudios.com/privacy-policy
* **PrimeEarn Offers API**: when a user opens the offer list or an offer, the plugin requests offers from `partners.primeearn.com`. It sends your app token, the user's anonymous ID, IP address and user agent. Documentation and terms: https://docs.primeearn.com, privacy policy: https://primeearn.com/privacy-policy
* **Torox Publisher API**: on a schedule, the plugin downloads the offer catalog from `api.wall.torox.io` (or `api.wall.stage.torox.io` in staging mode) with your source ID and app key. When a user opens an offer, it sends the user's anonymous ID and country to get a click link. Website and documentation: https://torox.io/publisher-integration-guide/
* **BitLabs APIs** (offers and surveys): when a user opens the offer or survey list, or an offer, the plugin sends a request to `api.bitlabs.ai` with your API token, the user's anonymous ID, IP address and user agent. Website: https://bitlabs.ai, documentation: https://developer.bitlabs.ai
* **Offerwalls** (TimeWall, PrimeEarn, Lootably, AdGate Rewards, RevU and any wall you add with the generic adapter): the wall is loaded from the network's own site in the user's browser, with your publisher ID and the user's anonymous ID in the URL. The network's own terms and privacy policy apply, and you accept them when you sign up as their publisher.
* **Postbacks**: networks call your site to report completed tasks. These requests come in to your site; the plugin does not send any data out for them.

= IP country and VPN detection (optional, off by default) =

If you turn on *Settings → Fraud → VPN / proxy detection*, the plugin looks up the visitor's IP address when they sign up or log in, to learn their country and whether the IP belongs to a VPN, proxy or data center. Only the IP address is sent, and each result is cached for 30 days.

* **ipapi.co** (the default provider): terms https://ipapi.co/terms/, privacy policy https://ipapi.co/privacy/
* **ipinfo.io** (used instead if you choose it and enter your own token): terms https://ipinfo.io/terms-of-service, privacy policy https://ipinfo.io/privacy-policy

= Google reCAPTCHA (optional) =

If you enter reCAPTCHA v3 keys under *Settings → Integrations*, the portal loads the reCAPTCHA script from `www.google.com` on the sign-up and login pages, and the plugin sends the reCAPTCHA token and the visitor's IP address to Google to verify it. Google terms: https://policies.google.com/terms, privacy policy: https://policies.google.com/privacy

= PayPal Payouts (optional) =

If you enter PayPal API credentials and pay a withdrawal through PayPal, the plugin sends the payout amount, currency and the user's PayPal e-mail address to the PayPal API (`api-m.paypal.com`, or `api-m.sandbox.paypal.com` in sandbox mode). PayPal user agreement: https://www.paypal.com/us/legalhub/useragreement-full, privacy statement: https://www.paypal.com/us/legalhub/privacy-full

== Installation ==

1. Upload the plugin folder to `wp-content/plugins/` (it already contains `vendor/` and the built apps in `assets/dist/`) and activate it.
2. Add an encryption key to `wp-config.php`: `define('SOW_ENCRYPTION_KEY', '...');`. Generate one with `vendor/bin/generate-defuse-key`. Without it a key is stored in the database, and an admin notice reminds you.
3. On activation, three default accounts are created: a plugin admin (`admin@example.com`) and two portal users (`user1@example.com`, `user2@example.com`). Their random passwords are shown **once** on *wp-admin → SimpleOfferwall*. Change them right away.
4. Open the admin panel at `/survey/admin` (the default address) and log in with the plugin admin account. It is independent of WordPress users.
5. Go to **Networks → + Add network**, enter your publisher IDs, and paste the network's **postback URL** into the network's dashboard.
6. Use **Test postback** to dry-run a conversion, then switch the network on.
7. Link `/surveys` (the default address) from your menu and start earning.

Both addresses are only defaults: change them any time under **Settings → General → Endpoints**.

Step-by-step guide with screenshots: https://ivanwashere.github.io/simple-offerwall-earn-rewards/getting-started/quick-start/

Behind Cloudflare or a load balancer? Set **Settings → General → Trusted proxy header**, so postback IP checks see the real sender.

== Frequently Asked Questions ==

= Do my users become WordPress users? =

No. Portal users, sessions, balances and admins live in the plugin's own tables. Your wp-admin stays clean.

= How much can I earn? =

It depends on your traffic (country, device, motivation) and the networks you use. You decide the **reward share**: the default is 70% to the user and 30% to you. You can set it per network.

= What is a good coin rate? =

Most reward sites use 100 to 1,000 coins per $1. Pick it before launch, because the ledger is in USD and changing the rate later changes how every balance looks.

= Why are some rewards "pending"? =

App installs, in-app purchases and some events are often reversed by networks days later. A hold period (default 7 days) protects you from paying out money that gets charged back.

= How does it stop cheaters? =

Device fingerprints, velocity limits, duplicate-account checks and a JSON rules engine that can block, flag, hold or void activity. Every decision is logged. VPN/proxy detection is available too, but it is off by default because it sends visitor IP addresses to an IP lookup service (see *External services*); turn it on under *Settings → Fraud*.

= A network says it sent a postback, but nobody got credited? =

Check *Admin → Fraud → events* for `postback_ip_blocked` or `postback_signature_failed`, and the network's "last postback" status. For security, the endpoint always answers `200 OK`.

= Can I add a network that is not listed? =

Yes. Any offerwall with a wall URL and postbacks works with the generic adapter: paste the URL with `{external_identifier}` and map its postback parameters. To show offers from an API as your own cards, write a small adapter class.

= Can I change the addresses of the user dashboard and admin panel? =

Yes. `/surveys` (user dashboard) and `/survey/admin` (admin panel) are only the defaults. Change them under *Settings → General → Endpoints*, for example to `/rewards` and `/rewards-admin`. The new address works right after saving; the old one stops working and is not redirected, so update your menu links. Postback URLs stay the same.

= Can I change how the portal looks? =

Yes. Activate another dashboard theme, or build your own: any WordPress theme with a `SimpleOfferwall Theme: 1` header and a `simpleofferwall.php` template is detected automatically.

= What happens if I delete the plugin? =

Nothing is deleted unless you armed data deletion under *Settings → Danger zone*. Your ledger is safe from accidental deletes.

== Screenshots ==

1. The landing page visitors see before they sign up.
2. The Earn hub: featured offers and hot offerwalls.
3. Surveys fetched live for each user.
4. The offer catalog with featured offers.
5. Withdraw via PayPal, crypto or gift cards.
6. Daily streak bonus and quests.
7. Leaderboards for surveys and offers.
8. User profile with level, stats and earnings chart.
9. Admin dashboard with performance charts.
10. Networks: every provider with status, reward share and postback URL.
11. Postback mapping editor for any network.
12. Transactions: the full ledger with raw postback payloads.
13. The payout queue with bulk approve and PayPal export.
14. Fraud rules, events and the audit log.
15. Settings in wp-admin, including dashboard themes.

== Changelog ==

All notable changes to SimpleOfferwall.

= 0.0.7 =
* New default user dashboard: side menu, wallet page, races, level program, affiliates page, help center, and light and dark modes.
* My Tasks: users can find the offers they started, with pending and earned rewards.
* FAQ: edit the Help Center questions and answers under Settings → FAQ (basic formatting and links, {currency} and {rate} placeholders).
* Admin image fields (gift card and payout method images) can pick images from the media library, and previews show when an image is missing or fails to load.
* The previous dashboard is now a separate dashboard theme, SOW Classic. To keep it, install the `sow-classic` theme and activate it under Settings → Themes.

= 0.0.6 =
* Fix: activating the plugin on a fresh site failed with "Unknown column 'referral_code'" while creating the default accounts. The default accounts are now created after all other database updates.

= 0.0.5 =
* Footer text: edit the brand block of the user portal footer (logo, description, contact details) with the WordPress editor under Settings → General → Footer text.
* Support tickets per hour: new velocity limit under Settings → Fraud (0 = no limit, the default). Velocity limits now have readable labels and are validated on save.
* The user portal footer now shows only the links you define under Settings → General → Footer links; the built-in Explore, Bonus and Support columns were removed (those pages stay in the main menu).
* Fix: gift card and other payouts were still blocked for new accounts after lowering "Min account age for payouts". A duplicate default fraud rule ("Block account < 7d old") also enforced 7 days; it is no longer created, and the untouched default is turned off on update. The setting under Settings → Payouts is now the only place to change the waiting time.

= 0.0.4 =
* Footer links: add your own links (Terms of Service, Privacy Policy, social profiles…) to the user portal footer under Settings → General → Footer links. The placeholder Terms and Privacy links were removed.
* Withdraw page: new accounts see when their first withdrawal unlocks (minimum account age) instead of an error after submitting, and gift card values outside the payout minimum/maximum are shown as unavailable.
* VPN/proxy detection (IP lookups via ipapi.co / ipinfo.io) is now off by default; turn it on under Settings → Fraud.
* The readme documents every external service the plugin can contact and where to find the source code of the built React apps.

= 0.0.3 =
* WordPress.org Plugin Check compliance: prepared SQL with identifier placeholders, escaped error messages, translator comments, sanitized request headers.
* The user portal and admin panel now use the React bundled with WordPress instead of shipping their own copy (smaller downloads).
* Text domain is now `simple-offerwall-earn-rewards` (translations load from `/languages`).
* Requires WordPress 6.6 or later.
* Theme API functions renamed from `sow_*` to `simpleofferwall_*` (`simpleofferwall_theme_enqueue_app`, `simpleofferwall_theme_enqueue_default_spa`, `simpleofferwall_theme_config`, `simpleofferwall_dashboard_url`); the `simple-offerwall_loaded` action is now `simpleofferwall_loaded`.

= 0.0.2 =
* Dashboard themes: WordPress themes with a `SimpleOfferwall Theme` header are detected and can be activated. Two new themes, SOW Arcade and SOW Ledger.
* Offerwall titles are editable, and network logos can be picked from or uploaded to the WordPress media library.
* New offerwall presets for Lootably, AdGate Rewards and RevU, selectable in the *Add network* dialog.
* New PrimeEarn Offers API adapter: per-user offers, fresh click links per user, status-aware postbacks.
* Postback maps: optional "ignore" rule for progress/pending callbacks, SHA-1 and full-URL signatures, case-insensitive chargeback prefixes.
* Web offerwalls open in a modal. New admin Offers page.
* Admin tables (Transactions, Users, Payouts, Offers) fit the screen without horizontal scrolling.
* The chat shows usernames.

= 0.0.1 =
* First tagged release.

== Upgrade Notice ==

Upgrading is safe: your users, balances and ledger are kept.

= 0.0.7 =
New default user dashboard. To keep the previous one, install the `sow-classic` theme and activate it under Settings → Themes.

= 0.0.6 =
Fixes activation on fresh installs. Existing sites: default accounts that were deleted are created again once.

= 0.0.5 =
Fixes payouts staying blocked for new accounts after lowering the minimum account age. Turns off the duplicate default fraud rule "Block account < 7d old" if you never changed it.

= 0.0.4 =
VPN/proxy detection is now off by default for new installs; existing settings are kept. The readme lists every external service the plugin can contact.

= 0.0.3 =
Requires WordPress 6.6+. Custom dashboard themes must rename `sow_*` theme functions to `simpleofferwall_*`. Data is unchanged.

= 0.0.2 =
Adds dashboard themes, the PrimeEarn Offers API adapter and media-library logos for offerwalls. No breaking changes.
