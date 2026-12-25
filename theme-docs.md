# Building a SimpleOfferwall user-dashboard theme

The user dashboard (the page at the **user endpoint**, `/surveys` by default) is a single-page app. SimpleOfferwall
ships one built-in theme, and any WordPress theme can provide another. Admins pick the theme under
**SimpleOfferwall → Settings → Themes**.

A dashboard theme does **not** have to be the site's active WordPress theme. The site can keep its normal theme
for the blog and pages, while the plugin serves your theme's template only on the user endpoint.

Three complete example themes live in `wp-content/themes/`:

| Theme | Folder | Look |
| --- | --- | --- |
| SOW Arcade | `sow-arcade` | Dark neon gaming style: sidebar, XP bar, live payout ticker, card grids |
| SOW Classic | `sow-classic` | The plugin's original dashboard: top navigation, offer carousels, docked chat |
| SOW Ledger | `sow-ledger` | Paper-white bank-statement style: one column, serif type, bottom tabs on phones |

Each one is a standalone React + Vite app. Copy one to start your own.

---

## 1. How the plugin recognises a theme

The plugin scans every theme in `wp-content/themes` (`wp_get_themes()`). A theme is listed as a
**dashboard theme** when both of these hold:

1. Its `style.css` header contains `SimpleOfferwall Theme: <contract>`. The contract is an integer, currently `1`.
2. Its root folder contains a `simpleofferwall.php` template.

```css
/*
Theme Name: My Rewards Theme
Version: 1.0.0
Author: You
SimpleOfferwall Theme: 1
*/
```

The theme's slug in the plugin is `wp:<folder>` (for example `wp:sow-arcade`). Name, description, version, author
and `screenshot.png` come from the normal WordPress theme headers and files.

A theme that has the header but cannot be used still appears in the admin, under **Not compatible**, with the
reason. It cannot be activated. Possible reasons:

- The header value is not a positive integer.
- The header asks for a contract newer than the installed plugin supports. The plugin implements contract
  `ThemeService::CONTRACT`; bump your header only when you rely on features from a newer contract.
- `simpleofferwall.php` is missing.
- WordPress itself reports the theme as broken (for example, a missing `index.php`).

If the active dashboard theme is deleted or becomes unusable, the plugin falls back to the built-in `default` theme.

> **Other ways to register themes.** Plugins can still add theme definitions through the `simpleofferwall_themes`
> filter: `slug => ['name', 'description', 'screenshot', 'template', 'dir', 'assets_url', 'stylesheet']`.
> WordPress-theme detection runs before that filter, so the filter can change or remove detected themes too.

### Recommended folder layout

```
my-rewards-theme/
├── style.css            ← WP header + "SimpleOfferwall Theme: 1"
├── index.php            ← required by WordPress; redirect to the dashboard (see the examples)
├── simpleofferwall.php  ← the dashboard template (required by SimpleOfferwall)
├── screenshot.png       ← 1200×900, shown in the admin theme picker
├── build/app.js         ← your compiled SPA
├── build/app.css
└── src/…                ← sources (React, Vue, Svelte, plain JS — anything)
```

`index.php` is only used when someone activates the theme as the *site* theme. The examples redirect it to
`simpleofferwall_dashboard_url()`, so the site never shows an empty page.

---

## 2. The template: `simpleofferwall.php`

The plugin `include`s this file for every request under the user endpoint (`/surveys`, `/surveys/withdraw`,
`/surveys/anything/deep`). The request has already been answered with `200`, and after your template runs the
plugin calls `exit`. Routing inside the endpoint is up to your SPA (History API).

A local `$theme` array holds the active theme definition:

| Key | Meaning |
| --- | --- |
| `slug` | e.g. `wp:my-rewards-theme` |
| `name`, `version`, `author`, `description` | from `style.css` |
| `dir` | absolute path of the theme folder |
| `assets_url` | public URL of the theme folder, with a trailing slash |
| `source` | `wp_theme` for WordPress themes |

Minimal template:

```php
<?php
if (!defined('ABSPATH')) {
  exit();
}
simpleofferwall_theme_enqueue_app($theme, 'build/app.js', 'build/app.css');
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?php echo esc_html(get_bloginfo('name')); ?></title>
  <?php wp_print_styles(); ?>
  <?php wp_print_head_scripts(); ?>
</head>
<body>
  <div id="sow-root"></div>
  <?php wp_print_footer_scripts(); ?>
</body>
</html>
```

Print the styles and scripts yourself, as above. Do **not** call `wp_head()` / `wp_footer()`: the dashboard is a
standalone page, and the site theme's and other plugins' assets should stay out of it.

### PHP helpers (stable API for themes)

Defined by the plugin in `functions.php`. Guard them with `function_exists()` if your theme might load without the
plugin.

| Function | What it does |
| --- | --- |
| `simpleofferwall_theme_enqueue_app(array $theme, string $script, string $style = '')` | Enqueues your script and optional stylesheet (paths relative to the theme folder; the file modification time busts the cache). Prints `window.SOW_CONFIG` right before the script, and loads reCAPTCHA v3 when it is configured. |
| `simpleofferwall_theme_enqueue_default_spa(array $theme)` | Alternative: loads the plugin's **built-in** React app instead of your own. Use it for a "re-skin" theme that only overrides CSS. Enqueue your extra CSS after it with `wp_enqueue_style(..., ['sow-user-bundle'])`. |
| `simpleofferwall_theme_config(): array` | The same object as `window.SOW_CONFIG` / `GET /config`, for server-side rendering. |
| `simpleofferwall_dashboard_url(string $path = ''): string` | Absolute URL of the dashboard, e.g. `simpleofferwall_dashboard_url('withdraw')`. |

---

## 3. Runtime config: `window.SOW_CONFIG`

Printed before your script by `simpleofferwall_theme_enqueue_app()`. It is also available unauthenticated at `GET /config`.

```json
{
  "apiBase": "https://example.com/wp-json/simpleofferwall/v1",
  "userBaseUrl": "/surveys",
  "siteName": "My Site",
  "currency": "USD",
  "currencySingular": "Coin",
  "currencyPlural": "Coins",
  "usdToCurrency": 100,
  "rememberMe": false,
  "recaptchaSiteKey": "",
  "shoutboxEnabled": true,
  "racePrizes": { "daily": 0, "monthly": 9000 },
  "faq": [{ "question": "How do I earn?", "answer": "Pick a survey or a task…" }],
  "theme": "wp:my-rewards-theme",
  "themeAssetsUrl": "https://example.com/wp-content/themes/my-rewards-theme/",
  "themeContract": 1
}
```

- `userBaseUrl`: use it as the **router basename**. Admins can change the endpoint, so never hard-code `/surveys`.
- `usdToCurrency`: the coin rate. Fields named `*_usd`, plus `balance` / `pending_balance` / `lifetime_*` on the
  user, are **USD**: multiply them by this rate to show coins. Fields named `*_coins` are already coins.
- `faq`: the Help Center questions from Settings → FAQ, in order. `answer` is sanitized HTML (links, bold, italic, lists; line breaks kept). Replace `{currency}` with your currency name and `{rate}` with the exchange rate before showing them.
- `racePrizes`: total leaderboard prize coins per period over both boards; `0` while prizes are off.
- `rememberMe`: when `false`, keep the token in `sessionStorage` only.

---

## 4. REST API

Base URL: `SOW_CONFIG.apiBase` (`/wp-json/simpleofferwall/v1`). JSON in, JSON out.

### Authentication

`POST /auth/login` and `POST /auth/register` return `{ token, user }`. Send the token on every user call:

```
Authorization: Bearer <64-hex token>
```

If your server strips `Authorization`, the header `X-SOW-Token: <token>` works too. Send requests with
`credentials: 'omit'`: the API does not use WordPress cookies.

Optional header: `X-Client-Hints: <JSON of navigator.userAgentData.getHighEntropyValues(...)>`. The fraud checks and
the survey device targeting use it.

### Errors

Errors use the standard WordPress error shape, with a status code:

```json
{ "code": "ow_earn_reward_invalid_amount", "message": "Amount must be between $5.00 and $100.00.", "data": { "status": 422 } }
```

`message` is translated and safe to show to users. On `401`, the token is invalid or expired: delete it and show
the login screen. `403` means the account is not active. `429` means a rate or velocity limit was hit.

### Endpoints

🔓 = public, 🔑 = needs a Bearer token.

#### Config & auth

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔓 | `GET /config` | — | `SOW_CONFIG` object |
| 🔓 | `POST /auth/register` | `email`, `password` (min 8), `fingerprint`*, `client_hints?`, `language?`, `display_name?`, `ref?` (referral code), `recaptcha_token?` | `201 { token, user }` |
| 🔓 | `POST /auth/login` | `email`, `password`, `fingerprint`*, `client_hints?`, `language?` | `{ token, user }` |
| 🔑 | `POST /auth/logout` | — | `204` |

\* `fingerprint = { ua, screen: "WxHxDepth", tz, language, canvas: sha256-of-canvas-dataURL, client_hints }`. It is used
for duplicate-account detection, so send it. Both example themes include a ready-made implementation in
`src/core/api.ts`. If `recaptchaSiteKey` is set, get a v3 token with action `signup` and send it on register; the
server may answer `{ data: { recaptcha_required: true } }` for VPN sign-ups without one.

**Referral links** are `<dashboard>/r/<code>`. Keep the code (the examples store it in `localStorage.sow_ref`) and
send it as `ref` on register.

#### Account

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔑 | `GET /me` | — | user + `needs_profile`, `currency_balance` |
| 🔑 | `GET /me/profile` | — | user + `balance_coins`, `pending_coins`, `level {level, xp, progress 0–1, xp_to_next}`, `stats {…_coins}`, `referral {code, link, commission_pct, users_referred, total_earned_coins}`, `ui_prefs` |
| 🔑 | `PUT /me/profile` | any of `display_name` (≤40), `profile_public`, `country_code`, `ui_prefs {theme, language, balance_animation, earn_sound, local_currency, activity_bar}` | updated profile |
| 🔑 | `POST /me/delete-account` | `password` | `{ ok }` |
| 🔑 | `GET /me/profile-questions` | — | `[{ question_id, kind: text\|select\|multiselect\|date\|number, label, options?, answer }]` |
| 🔑 | `POST /me/profile-answers` | `{ answers: [{ question_id, answer }] }` (multiselect: array of values) | `{ ok, missing_profiler_qualifications }` |
| 🔑 | `GET /me/notifications` | — | `[{ id, kind, title, body, status, at }]` |
| 🔑 | `GET /me/achievements` | — | `[{ key, title, description, progress, target, unlocked }]` |
| 🔑 | `GET /me/earnings-chart` | `range = 24h \| 7d \| 30d`, `type?` (one ledger type, e.g. `referral`) | `{ range, bucket: hour\|day, points: [{ t, coins }] }` |
| 🔑 | `GET /me/transactions` | `page`, `per_page` (≤200), `type?` | `{ items: [{ id, type, direction: in\|out, reward_usd, offer_name, network, status, is_chargeback, created_at }], total, page, per_page }` |

When `GET /me` returns `needs_profile: true`, survey networks are waiting for profile answers. Prompt the user to
answer the profile questions to unlock more surveys.

#### Earning

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔑 | `GET /me/walls` | — | `[{ code, name, category, logo_url, bonus_pct, hot, description, action }]` — hosted offerwalls |
| 🔑 | `GET /me/providers` | — | `[{ code, name, kind: surveys\|offers, logo_url, bonus_pct }]` — logos/badges for native cards |
| 🔑 | `GET /me/networks` | — | legacy wall cards (`open_mode`, `url`, `sandbox`) |
| 🔑 | `GET /surveys` | `num` (≤50), `sort = loi\|payout\|cr\|eepm\|cph`, `min_payout?`, `targeting?`, `language?` | `{ surveys: [{ id, network, reward_coins, reward_usd, loi_minutes, category, is_new, rating_average, open_token, expires_at, … }], profiler, errors }` |
| 🔑 | `POST /surveys/open` | `{ token: survey.open_token }` | `{ redirect_url }` |
| 🔑 | `GET /offers` | `num` (≤100), `sort` (default `epc`), `network?`, `category?`, `conversion_type?` | `{ offers: [{ id, name, description, icon, category, platforms, reward_usd, instructions, … }], filters }` |
| 🔑 | `GET /me/tasks` | — | `{ items: [offer + { started_at, earned_coins, pending_coins, available }], pending_coins, earned_coins }`: offers the user has opened (they no longer appear in `GET /offers`) |
| 🔑 | `POST /offers/{id}/open` | — | `{ redirect_url }` |

**Opening things:**

- **Surveys and offers.** Call the `open` endpoint, then send the user to `redirect_url`, usually in a new tab.
  Open the tab synchronously inside the click handler (`window.open('about:blank')`), then set its `location` once
  the request resolves, or popup blockers will stop it. Open tokens expire (`expires_at`), so reload the survey
  list when the user comes back to the tab.
- **Walls.** `action.type` is one of:
  - `iframe`: embed `action.url` with `sandbox={action.sandbox}`;
  - `new_tab`: `window.open(action.url)`;
  - `route`: an internal path; navigate inside your SPA.

#### Withdrawals

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔑 | `GET /me/payout-methods` | — | `[{ method: paypal\|giftcard\|crypto\|…, label, fee_pct, min_amount, max_amount, is_enabled, image_url, brands?, currencies? }]` (amounts in USD) |
| 🔑 | `POST /me/payouts` | `method`, `amount_usd`, `destination`, `currency?` | `201` payout |
| 🔑 | `GET /me/payouts` | — | `[{ id, method, amount_usd, fee_usd, destination, status, requested_at, rejection_reason, gift_card_code? }]` |

`destination` depends on the method:

- `paypal`: an email address.
- `crypto`: a wallet address, plus `currency` (a key of `currencies`).
- `giftcard`: the brand `code`, with `amount_usd` set to one of the brand's `denominations[].value`.

The fee is `round(amount × fee_pct / 100, 2)` and is charged on top of the amount. Limits: one request per 24 h
(`429`), and a minimum account age is enforced.

#### Rewards & community

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔑 | `GET /me/daily-bonus` | — | `{ enabled, streak, claimed_today, eligible, next_claim_coins, steps[], next_reset_in_sec, min_earned_coins_30d, earned_coins_30d }` |
| 🔑 | `POST /me/daily-bonus/claim` | — | status + `claimed_coins` |
| 🔑 | `GET /me/quests` | — | `{ enabled, daily: Quest[], weekly: Quest[], resets }`, Quest = `{ key, title, goal, target, progress, reward_coins, completed, claimed, cta }` |
| 🔑 | `POST /me/quests/{key}/claim` | — | quests + `claimed_coins` |
| 🔑 | `POST /me/bonus-code` | `code` | `{ ok, reward_coins }` |
| 🔑 | `GET /me/referrals` | — | referral stats |
| 🔑 | `PUT /me/referral-code` | `code` | referral stats |
| 🔓 | `GET /leaderboard` | `board = surveys\|offers`, `period = daily\|monthly` | `{ entries: [{ rank, name, initial, avatar_color, earned_coins, bonus_coins, is_you }], you, resets_in_sec, prizes_enabled }` (`is_you`/`you` need a token) |
| 🔓 | `GET /live-feed` | `limit` (5–50) | `[{ id, name, initial, avatar_color, coins, source, at }]` |
| 🔑 | `GET /me/shoutbox` | `before?`, `limit?` | `{ enabled, messages: [{ id, sender_name, sender_color, message, created_at }], can_post, eligibility, max_length }` |
| 🔑 | `POST /me/shoutbox` | `message` | `201 { message }` |

Hide the chat when `SOW_CONFIG.shoutboxEnabled` is `false`.

#### Support

| | Method & path | Body / query | Returns |
| --- | --- | --- | --- |
| 🔑 | `POST /me/tickets` | `category = missing_reward\|payout\|account\|other`, `subject` (≤191), `message` (10–5000), `transaction_id?`, `network?`, `network_campaign_id?` | `201` ticket |
| 🔑 | `GET /me/tickets` | `page`, `per_page`, `status?` | paginated `{ items: [{ id, subject, message, status, admin_response, created_at, … }] }` |
| 🔑 | `GET /me/tickets/{id}` | — | ticket |

The `/admin/*` and `/postback/*` routes are not part of the theme API.

---

## 5. Building with the example toolchain

```bash
cd wp-content/themes/sow-arcade
npm install
npm run build      # tsc + vite → build/app.js, build/app.css
npm run dev        # rebuild on save
```

The examples use `vite.config.ts` to output **one IIFE and one CSS file without hashes**, so the PHP template can
reference fixed paths. `src/core/` holds the parts you will want in any theme:

- `api.ts`: config, token storage, fetch wrapper with 401 handling, fingerprint, reCAPTCHA, `openRedirect()`.
- `hooks.tsx`: `useAsync`, a small History-API router based on `userBaseUrl`, and `AuthProvider` / `useAuth`.
- `types.ts`: TypeScript types for the responses above.

Ship the built `build/` folder with your theme: WordPress sites will not run `npm` for you.

## 6. Checklist

- [ ] `style.css` has `SimpleOfferwall Theme: 1`
- [ ] `simpleofferwall.php` calls `simpleofferwall_theme_enqueue_app()` and prints `<div id="sow-root">`
- [ ] `index.php` exists (WordPress requires it)
- [ ] The router uses `SOW_CONFIG.userBaseUrl` as its basename, and deep links work after a reload
- [ ] USD fields are converted with `usdToCurrency`
- [ ] A `401` clears the token and shows the login screen
- [ ] Popups open synchronously inside the click handler
- [ ] `screenshot.png` (1200×900) is included
- [ ] The theme shows up under **Settings → Themes**, and activating it serves your app on the user endpoint
