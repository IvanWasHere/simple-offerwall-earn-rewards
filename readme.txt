=== Simple Offerwall Earn Rewards ===
Contributors: ivanwashere
Tags: offerwall, surveys, rewards, gpt, monetization
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turn WordPress into a rewards portal. Users earn coins for surveys and offers, you earn from every completion.

== Description ==

**Simple Offerwall Earn Rewards** (SimpleOfferwall for short) adds a rewards portal to your WordPress site. Visitors answer surveys, try apps and complete offers from partner networks. They collect coins and withdraw them via PayPal, crypto or gift cards, and you keep a share.

The portal has its own address and its own user accounts, so your theme and WordPress users stay as they are.

= How it works =

1. A user signs up on your portal and picks a survey, an offer or an offerwall.
2. The network confirms the completed task with a server-to-server call (a postback).
3. The plugin checks the call, applies your fraud rules and credits the coins.
4. The user requests a withdrawal, and you approve it in the admin panel.

Example: the network pays you $2.00 and your reward share is 70%. The user gets 140 coins ($1.40) and you keep $0.60.

= For your users =

* Surveys, offers and offerwalls in one place, on desktop and mobile, in light and dark mode
* Withdrawals by PayPal, crypto or gift card
* Daily bonus, quests, bonus codes, leaderboards and referrals
* Community chat, support tickets and a help center

= For you =

* A separate admin panel for users, networks, payouts, tickets and statistics
* A postback mapping editor with a test mode
* Fraud rules, duplicate-device checks, hold periods and an audit log
* Dashboard themes, a REST API, and filters for your own adapters

= Supported providers =

* **API connections** (shown as your own cards): ayeT-Studios, PrimeEarn, Torox, BitLabs
* **Offerwall presets:** TimeWall, PrimeEarn, Lootably, AdGate Rewards, RevU
* **Any other offerwall** that has a wall URL and postbacks

You need your own publisher account with each network. This plugin is not affiliated with any of them.

= Documentation and source code =

* Guides and provider tutorials: https://ivanwashere.github.io/simple-offerwall-earn-rewards/
* Source code: https://github.com/IvanWasHere/simple-offerwall-earn-rewards

The portal and admin panel are React apps, shipped as minified files in `assets/dist/`. Their sources are in `resources/react/user` and `resources/react/admin` in the repository. To rebuild one, run `npm ci && npm run build` in its folder.

== External services ==

SimpleOfferwall is a portal for third-party offer and survey networks, so it connects to outside services. Nothing is contacted until you turn on the matching feature or add a network in the admin panel. No data is ever sent to the plugin author.

= Offer and survey networks you add =

When you add and enable a network, the plugin contacts that network only. It sends the user's anonymous portal ID (e.g. `sowpl-42`), never their e-mail or name.

* **ayeT-Studios APIs** (Surveywall, Offerwall and Static adapters): when a user opens the survey or offer list, the plugin requests offers from `www.ayetstudios.com`. It sends your adslot ID, the user's anonymous ID, IP address, user agent, browser language and, for surveys, the profile answers the user chose to give (as targeting data). Publisher terms: https://www.ayetstudios.com/publisher-terms, privacy policy: https://www.ayetstudios.com/privacy-policy
* **PrimeEarn Offers API**: when a user opens the offer list or an offer, the plugin requests offers from `partners.primeearn.com`. It sends your app token, the user's anonymous ID, IP address and user agent. Documentation and terms: https://docs.primeearn.com, privacy policy: https://primeearn.com/privacy-policy
* **Torox Publisher API**: on a schedule, the plugin downloads the offer catalog from `api.wall.torox.io` (or `api.wall.stage.torox.io` in staging mode) with your source ID and app key. When a user opens an offer, it sends the user's anonymous ID and country to get a click link. Terms: https://torox.io/terms-conditions/, privacy policy: https://torox.io/privacy-policy/
* **BitLabs APIs** (offers and surveys): when a user opens the offer or survey list, or an offer, the plugin sends a request to `api.bitlabs.ai` with your API token, the user's anonymous ID, IP address and user agent. Terms: https://dashboard.bitlabs.ai/termsOfService, privacy policy: https://bitlabs.ai/privacy-policy-old
* **Offerwalls** (TimeWall, PrimeEarn, Lootably, AdGate Rewards, RevU and any wall you add with the generic adapter): the wall is loaded from the network's own site in the user's browser, with your publisher ID and the user's anonymous ID in the URL. The network's own terms and privacy policy apply, and you accept them when you sign up as their publisher.
* **Postbacks**: networks call your site to report completed tasks. These requests come in to your site; the plugin does not send any data out for them.

= IP country and VPN detection =

Offers are limited to countries, so once you have enabled a network the plugin looks up the IP address of users to set their country: when they sign up or log in, and on a visit while their country is unknown. Turn this off under *Settings → Fraud → Set users' country from their IP*. Behind Cloudflare (*Settings → General → proxy header*) the country comes from Cloudflare's header and nothing is sent.

*Settings → Fraud → VPN / proxy detection* (off by default) uses the same lookup to learn whether the IP belongs to a VPN, proxy or data center. If you turn both off, nothing is sent.

Only the IP address is sent, and each result is cached for 30 days.

* **ipapi.co** (the default provider): terms https://ipapi.co/terms/, privacy policy https://ipapi.co/privacy/
* **ipinfo.io** (used instead if you choose it and enter your own token): terms https://ipinfo.io/terms-of-service, privacy policy https://ipinfo.io/privacy-policy

= Google reCAPTCHA (optional) =

If you enter reCAPTCHA v3 keys under *Settings → Integrations*, the portal loads the reCAPTCHA script from `www.google.com` on the sign-up and login pages, and the plugin sends the reCAPTCHA token and the visitor's IP address to Google to verify it. Google terms: https://policies.google.com/terms, privacy policy: https://policies.google.com/privacy

= PayPal Payouts (optional) =

If you enter PayPal API credentials and pay a withdrawal through PayPal, the plugin sends the payout amount, currency and the user's PayPal e-mail address to the PayPal API (`api-m.paypal.com`, or `api-m.sandbox.paypal.com` in sandbox mode). PayPal user agreement: https://www.paypal.com/us/legalhub/useragreement-full, privacy statement: https://www.paypal.com/us/legalhub/privacy-full

== Installation ==

1. Install and activate the plugin.
2. Open *wp-admin → SimpleOfferwall*. It shows the passwords of the three default accounts (one plugin admin, two portal users) **once**. Change them right away.
3. Recommended: add your own encryption key to `wp-config.php` as `OW_EARN_REWARD_ENCRYPTION_KEY`. Without it, a key is stored in the database.
4. Log in to the admin panel at `/survey/admin`, add a network and enter your publisher IDs.
5. Copy the network's postback URL into the network's own dashboard, then run **Test postback**.
6. Link the portal (`/surveys`) from your menu.

You can change both addresses under *Settings → General → Endpoints*.

Step-by-step guide: https://ivanwashere.github.io/simple-offerwall-earn-rewards/getting-started/quick-start/

== Frequently Asked Questions ==

= Do my users become WordPress users? =

No. Portal users, balances and admins live in the plugin's own tables.

= How much can I earn? =

It depends on your traffic and networks. You choose the reward share; by default 70% goes to the user and 30% to you.

= Why are some rewards "pending"? =

Networks sometimes reverse rewards days later. A hold period (7 days by default) protects you from paying those out.

= A network sent a postback, but nobody got credited. Why? =

Look at *Fraud → Events* in the admin panel for a blocked IP address or a failed signature.

= Can I add a network that is not listed? =

Yes, if it has an offerwall URL and postbacks. See https://ivanwashere.github.io/simple-offerwall-earn-rewards/providers/any-offerwall/

= What happens if I delete the plugin? =

Your data stays, unless you turned on data deletion under *Settings → Danger zone*.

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

= 0.1.1 =
* Users can request payouts for single tasks, and admins can pay several tasks at once.
* Offers for another device are listed with "Share on device": QR code, messengers, email or a link.
* The user's country is set from their IP address (on by default, see External services); users can no longer change it.
* Networks have a public name that users see as the provider.
* Fix: Offerwall API links and progress are saved per user, so a conversion can't be credited to someone else.
* Fix: tasks show the coins the user gets, not the network's payout.
* Fix: ayeT-Studios Static API offers for computers are shown, and their links carry the user's ID.
* Adds database tables. See changelog.txt for the full list.

= 0.1.0 =
* New providers: Torox Publisher API, BitLabs Offers API and BitLabs Surveys API.
* Add more plugin admins under Settings → Admins.
* On wide screens the chat now sits next to the page instead of covering it.
* Fix: the ready-made ayeT-Studios callback URL is shown for every ayeT-Studios network, whatever its code.

Older versions are listed in `changelog.txt`.
