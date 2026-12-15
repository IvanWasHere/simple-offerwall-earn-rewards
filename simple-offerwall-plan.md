# SimpleOfferwall — Implementation Plan

**Plugin slug:** `simple-offerwall`
**Display name:** SimpleOfferwall
**Document type:** Implementation plan (spec + schemas + critical-path code skeletons)
**Framework:** [WP Bones 3.x](https://wpbones.com/) — Laravel-like WordPress plugin framework (service providers, Blade views, Database\Model + Eloquent, migrations, `bones` CLI, React/webpack assets). See §4.2 and Appendix D.
**Target platform:** WordPress 6.4+ on PHP 8.1–8.4 (WP Bones supported range), MySQL 5.7+/MariaDB 10.4+
**Networks:** Multiple providers live simultaneously — adapter pattern, mixing `survey_api` mode (ayeT-Studios) with `iframe`/`redirect` mode (PrimeEarn, TimeWall, …). See §9.2 and §14.4.
**Owner:** (TBD — plugin author)

---

## 1. Goals & Scope

### 1.1 What SimpleOfferwall is

SimpleOfferwall is a WordPress plugin that turns a WordPress site into a **Get-Paid-To (GPT) portal** focused on survey offers from ayeT-Studios (and, later, other networks). It is **completely independent of the WordPress user system**: it ships its own registration, login, sessions, balances, payouts, and fraud tracking, all stored in plugin-owned custom tables. WordPress is used only as the host application (admin screens, rewrite rules, REST routing, asset enqueuing, cron).

### 1.2 User-visible flows

| Flow | Endpoint (default, admin-configurable) | Auth |
| --- | --- | --- |
| Sign up | `/surveys` (modal on the SPA) | Anonymous |
| Log in / log out | `/surveys` (modal on the SPA) | Anonymous → user session |
| Profiling survey (first-time questions q5, q6, q7, …) | `/surveys` | User |
| Browse available surveys | `/surveys` | User |
| Open a survey (redirect to ayetstudios `survey.url`) | `/surveys` (link out) | User |
| Dashboard — balance, pending, history, payouts | `/surveys/dashboard` | User |
| Payout request (PayPal / gift card / crypto) | `/surveys/dashboard/payout` | User |
| Support ticket (e.g. "completed offer, not credited") | `/surveys/dashboard/support` | User |
| Shoutbox (view always; post after N days + N earnings) | `/surveys/dashboard` / `/surveys/shoutbox` | User |
| Independent admin | `/survey/admin` | WP admin (separate from user auth) |

### 1.3 Admin-visible screens (inside `/wp-admin/`)

* `admin.php?page=simple-offerwall` — dashboard: **signup stats** (today / yesterday / last 7 days / last 30 days, each with the delta vs the previous same period — more or less, as % + arrow, §14.5), conversion count, pending payouts, fraud alerts, quick links.
* `admin.php?page=simple-offerwall-settings` — endpoints, API keys, adslot IDs, payout config, currency, theme selector.
* `admin.php?page=simple-offerwall-users` — users list (search, filter, paginate) + **create user**, **grant reward**, **block/unblock**, and a tabbed **user detail page** (Overview / Clicked offers / Earnings / Payouts / Devices / IP addresses / Fraud / Sessions / Tickets). See §14.6.
* `admin.php?page=simple-offerwall-tickets` — **support ticket queue**: review user-submitted tickets, inspect the related transaction/campaign and the user's fraud snapshot, then **grant a reward** or **reject** with a response. See §14.8.
* `admin.php?page=simple-offerwall-campaigns` — **per-campaign analytics**: daily clicks / earnings / payouts datatable + sparkline chart per metric with a **High / Medium / Low** indicator. See §14.7.
* `admin.php?page=simple-offerwall-transactions` — raw conversion log incl. chargebacks.
* `admin.php?page=simple-offerwall-payouts` — payout requests queue + fulfilment UI.
* `admin.php?page=simple-offerwall-fraud` — rules engine, blocked signups, velocity alerts, audit log.

### 1.4 Out of scope (for v1)

* In-browser offerwall widgets other than the Surveywall API (offerwall, rewarded video — adapters can be added later).
* Mobile native apps (the SPA is mobile-responsive and the Surveywall SDK works in mobile browsers).
* Multi-currency wallet (v1 stores a single admin-configured currency; USD is the canonical conversion unit).
* Built-in KYC provider integration (v1 only stores a flag and a manual-review queue).

---

## 2. Glossary

### 2.1 Terms

| Term | Meaning |
| --- | --- |
| `external_identifier` | Our stable, unique, reversible user handle passed to every network on every survey/offer request and echoed back in the postback. Format: **`<prefix>-<user_id>`** where `<prefix>` is an admin-defined 5-character alphanumeric string (e.g. `sowpl`) set once in plugin settings, and `<user_id>` is the `wp_sow_users.id` BIGINT. Example: `sowpl-4287`. Same format for every network — see §2.2 and §9.2. |
| `adslot` | ayeT-Studios adslot ID. Admin configures one per active placement. |
| Profiling answers | Optional pre-answered demographic questions (`q{questionId}={answer}`) sent with the survey request. Reduces `profiler.missing_profiler_qualifications`. |
| Profiling Data Validation Hash | Secret key in the ayetstudios dashboard used to HMAC-sign the profiling parameters. Stored in plugin settings, never exposed to the browser. |
| Postback / conversion callback | Server-to-server HTTP call from a network to our public `/simple-offerwall/v1/postback/<provider_hash>` endpoint (e.g. `/postback/ayet12`) when a survey/offer is completed or charged back. The `<provider_hash>` is a unique 6-character unguessable string per provider (§5.12). |
| CPI | Conversion payout in **virtual currency** as configured in the adslot (the `cpi` field returned per survey). |
| `payout_usd` | The USD value ayetstudios pays us for the conversion. |
| Reward share | The portion of `payout_usd` we credit to the user. Admin-configurable per-adslot percentage (default 70%). |
| Device fingerprint | SHA-256 hash of `user_agent + screen + timezone + canvas fingerprint + client_hints`, computed client-side and verified server-side. |
| Velocity | Per-user rolling limits: max surveys started/hour, max pending USD/day, etc. |
| WP Bones | The Laravel-like framework this plugin is built on (https://wpbones.com/): service providers, Blade views, `Database\Model`/Eloquent, migrations, REST routing via the `Route::` facade, and the `php bones` CLI for scaffolding, migrations, and deploy. |
| `bones` CLI | WP Bones' command-line tool (`php bones <command>`): `install`, `rename`, `make:controller`, `make:api`, `make:eloquent-model`, `migrate:create`, `migrate`, `tinker`, `deploy`, and more (28 commands). |

### 2.2 The external identifier (canonical format)

Every network we integrate with needs a stable user handle: we send it on survey/offer requests, the network echoes it back in the postback, and we use it to credit the right user. SimpleOfferwall uses a single, simple, **reversible** format for every network:

```
<admin-prefix>-<user_id>
```

* `<admin-prefix>` is a 5-character alphanumeric string, admin-defined once in plugin settings (§14.1). Example: `sowpl`. Validated on save with `/^[a-z0-9]{5}$/i`. Stored in `wp_options` under `simpleofferwall_settings.external_identifier_prefix`.
* `<user_id>` is the `wp_sow_users.id` BIGINT.
* Example for user 4287 with prefix `sowpl`: `sowpl-4287`.

**Derivation (server-side only):**

```php
final class ExternalIdentifier {
    public static function forUser(User $u): string {
        $prefix = Settings::get('external_identifier_prefix');   // e.g. 'sowpl'
        return $prefix . '-' . $u->id;
    }
    public static function parse(string $extId): ?int {
        $prefix = Settings::get('external_identifier_prefix');
        if (!str_starts_with($extId, $prefix . '-')) return null;     // not ours
        $id = substr($extId, strlen($prefix) + 1);
        return ctype_digit($id) ? (int)$id : null;
    }
}
```

**Lookup on postback:** `ExternalIdentifier::parse()` returns the `wp_sow_users.id`, then `UserRepository::findById()`. We also store `external_identifier` denormalized in `wp_sow_users.external_identifier` (unique) for direct lookups when networks send the id verbatim.

**Why this format:**
* The admin prefix namespaces our users on shared networks — if two publishers both use the same network with the same `user_id` value, the prefix prevents collisions.
* It is reversible: split on the last `-`, parse the right side as int, done. No HMAC, no per-network secret, no lookup table.
* It is short: 6–16 chars, fits every network's `external_identifier` length limit.
* It is opaque enough that a raw `wp_users.id` is not directly exposed, but not so opaque that we cannot debug a postback manually.

**Admin constraints (enforced in §14.2 settings UI):**
* Default on activation: `sowpl`.
* Cannot be changed once the plugin has any `wp_sow_transactions` row — changing it would break attribution on already-sent conversions. The settings UI disables the field and shows a warning when transactions exist.
* If the admin must change it (e.g. for a fresh install), the plugin re-derives `external_identifier` for every `wp_sow_users` row in a single UPDATE.

**Per-network note:** Some networks (e.g. iframe-mode networks like PrimeEarn, TimeWall) accept custom id formats and will receive the same `sowpl-4287` value in their `?uuid=`/`?uid=` query param. This is simpler than the per-network HMAC derivation considered earlier; the admin prefix is enough namespacing for v1.

---

## 3. External API references (ayeT-Studios, real fields)

These are the authoritative fields and URLs the plugin must use. Source: ayeT-Studios Publisher API docs (v1.31.0) — see `https://docs.ayetstudios.com/v/product-docs/publisher-api-reference/surveywall-api/surveywall-api` and `https://docs.ayetstudios.com/v/product-docs/callbacks-and-testing/callbacks/offerwall-callbacks`.

### 3.1 Get-surveys endpoint

```
GET https://www.ayetstudios.com/surveys/surveywall_api/{adslot}
```

**Path parameter**

| Name | Type | Required | Description |
| --- | --- | --- | --- |
| `adslot` | string | yes | Adslot ID configured in the ayetstudios dashboard. |

**Query parameters**

| Name | Type | Required | Description |
| --- | --- | --- | --- |
| `external_identifier` | string | yes | Our user handle, `sowpl-<user_id>` (see §2.2). |
| `targeting` | enum | optional | `desktop` / `android_phone` / `android_tablet` / `ios_phone` / `ios_tablet`. Auto-detected from UA if omitted. |
| `ip` | string | optional | User IP. Required when called server-side. |
| `num_surveys` | int | optional | Default 20. |
| `survey_sorting` | enum | optional | `loi` / `payout` / `cr` / `eepm` / `cph`. Falls back to adslot default. |
| `minimum_payout` | number | optional | e.g. `0.44`. |
| `custom_1` … `custom_5` | string | optional | Echoed back in conversion callbacks. |
| `language` | string | optional | Comma-separated ISO 639-1 codes (e.g. `de,en`) or full `Accept-Language` header value. |
| `user_agent` | string | optional | Browser UA. Required when called server-side. |
| `client_hints` | string | optional | JSON string of navigator.userAgentData high-entropy values. |
| `q{questionId}` | string | optional | Profiling answers. Format `q<survey_profilers.id>=<answer>`. Multiple answers comma-separated. Requires `hash`. |
| `hash` | string | optional | HMAC-SHA256 of `http_build_query(sorted_params_excluding_hash)` using the **Profiling Data Validation Hash** as the key. Required whenever any `q{}` parameter is sent. |

**Successful 200 response** (abbreviated, full example below):

```json
{
  "status": "success",
  "filters": {
    "targeting": "desktop",
    "user_agent": "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 ...",
    "client_hints": "{...}",
    "ip": "127.0.0.1",
    "language": ["de","en"],
    "num_surveys": 20,
    "survey_sorting": "cr",
    "minimum_payout": 0
  },
  "surveywall": {
    "name": "surveywall test",
    "currency_name_singular": "Coin",
    "currency_name_plural": "Coins",
    "currency_sale": false,
    "currency_sale_multiplier": 1,
    "currency_sale_end": null
  },
  "profiler": {
    "missing_profiler": false,
    "missing_profiler_qualifications": 0
  },
  "surveys": [
    {
      "id": 6232459,
      "cpi": 32.21,
      "loi": 17,
      "category": "miscellaneous",
      "remaining_completes": 2,
      "is_new": false,
      "cr": 0.341,
      "rating_average": null,
      "rating_count": null,
      "url": "https://example.com",
      "missing_qualifications": 0,
      "category_icon_svg": "https://cdn.ayet.io/sw-icons/Other.svg",
      "category_icon_gif": "https://cdn.ayet.io/sw-icons/Other.gif"
    },
    {
      "id": 6232614,
      "loi": 16,
      "category": "technology",
      "remaining_completes": 2,
      "is_new": false,
      "cr": 0.287,
      "rating_average": 3.89,
      "rating_count": 9,
      "cpi": 54.25,
      "url": "https://example.com",
      "missing_qualifications": 1,
      "category_icon_svg": "https://cdn.ayet.io/sw-icons/Technology.svg",
      "category_icon_gif": "https://cdn.ayet.io/sw-icons/Technology.gif"
    }
  ]
}
```

Survey object fields we use: `id`, `cpi`, `loi`, `category`, `remaining_completes`, `is_new`, `cr`, `rating_average`, `rating_count`, `url`, `missing_qualifications`, `category_icon_svg`, `category_icon_gif`.

**401 response**: profiling data was appended but the `hash` doesn’t match. We must surface a clear error to the admin (and to logs) because it means the Profiling Data Validation Hash stored in plugin settings is wrong.

### 3.2 Profiling-answer request construction (canonical example)

From `https://docs.ayet.io/publishers/surveywall/api/#pass-profiling-answers-optional`:

```
external_identifier=testuser1234&q5=1995-05-31&q6=20500&q7=8&hash={hash}
```

`hash = hash_hmac("sha256", http_build_query(sorted_params_excluding_hash), $profiling_data_validation_hash)`.

The plugin must:

1. Fetch the catalog of `survey_profilers` (questionId + type + options) for the adslot — the ayetstudios publisher dashboard exposes this; we cache it for 24h.
2. Render the questions to the user as a React form **the first time** they visit `/surveys`.
3. On submit, persist the answers in `wp_sow_user_profile_answers`.
4. For every subsequent `GET /surveywall_api/{adslot}` call from the **server**, append `q{questionId}=...` for every persisted answer and compute `hash`.

### 3.3 Conversion postback (callback) — ayeT-Studios → us

Admin configures this URL in the ayetstudios dashboard (example shows the ayetstudios provider hash `ayet12`):

```
https://<our-site>/wp-json/simple-offerwall/v1/postback/ayet12
```

AyeT-Studios calls it with the following macro values substituted as query parameters. Each is documented for `Offerwall Callbacks`; the same parameter set applies to surveywall postbacks (`callback_type = "survey"`).

| Parameter | Type | Notes |
| --- | --- | --- |
| `transaction_id` | string | **Idempotency key.** For chargebacks the original tid is prepended with `r-`. |
| `payout_usd` | float | Our share in USD (negative on chargeback). |
| `currency_amount` | float | Virtual currency credited to the user (negative on chargeback). |
| `external_identifier` | string | The `sowpl-<user_id>` we sent on the survey request. **Our lookup key.** |
| `user_id` | int | ayeT-Studios internal user id. |
| `placement_identifier` | string | Placement identifier. |
| `adslot_id` | int | Adslot id. |
| `sub_id` | string | Placement id `PL-1..n`. |
| `ip` | string | Converting device IP, `0.0.0.0` if unknown. |
| `offer_id` | int | (Surveys: survey id.) |
| `offer_name` | string | Survey title. |
| `store_id` | string | App store id (empty for surveys). |
| `device_uuid` | string | ayeT-Studios internal device id. |
| `device_make` / `device_model` | string | Device info. |
| `advertising_id` | string | GAID/IDFA if known. |
| `sha1_android_id` / `sha1_imei` | string | Hashed device ids. |
| `is_chargeback` | int | 0 = conversion, 1 = chargeback. |
| `chargeback_reason` / `chargeback_date` | string | Only on chargeback. |
| `event_name` / `event_value` | string/float | Event details. |
| `task_name` / `task_uuid` | string | CPE tasks only. |
| `currency_identifier` | string | Virtual currency name from adslot. |
| `currency_conversion_rate` | decimal | Conversion rate used. |
| `click_date` | string | `Y-m-d H:i:s` of the click. |
| `callback_type` | string | `conversion` / `chargeback` / `installation` / `optional` / `iap` / `iaa` / `survey`. |
| `callback_ts` | int | Event timestamp. |
| `custom_1` … `custom_5` | string | Echoes from the survey request. We use `custom_1` for our internal `user_device_id`. |

**Reply:** HTTP 200 always. Otherwise ayeT-Studios resends up to 12 times over 1 hour.

**Sanitized variants:** every parameter is also available as `{name}_sanitized` (URL-encoded) — we use the unsanitized form because we re-validate everything ourselves.

**Verification (no HMAC from ayeT-Studios):**

1. Reject the request unless the source IP is in the ayeT-Studios whitelist (see §3.4).
2. Look up the user by `external_identifier`; reject if not found.
3. Validate `transaction_id` uniqueness inside `wp_sow_transactions`. If seen before and `is_chargeback = 0`, reply 200 with body `ALREADY_PROCESSED` and do nothing. If `is_chargeback = 1` and the original `transaction_id` exists, reverse the original transaction (see §11.4).
4. Cross-check `custom_1` (our `user_device_id`) against the `wp_sow_user_devices` table; if the device is banned, **still reply 200** but record a `fraud_event` and skip crediting.

### 3.4 ayeT-Studios postback IP whitelist

Last updated 2025-01-30. The plugin ships these as a default in the fraud rules engine, and refreshes them via a weekly cron that re-fetches `https://docs.ayetstudios.com/v/product-docs/callbacks-and-testing/callbacks/ip-whitelist`:

```
51.79.101.241
158.69.185.134
158.69.185.154
35.165.166.40
35.166.159.131
52.40.3.140
```

### 3.5 ayeT-Studios Surveywall JS SDK (reference)

The official SDK is `https://cdn.ayet.io/offerwall/js/ayetsurveywallapisdk.min.js` (unminified: `.../ayetsurveywallapisdk_source.js`). Working example: `https://jsbin.com/nizusojeke/edit?html,output`. We use it as a reference for how to construct the request, but we **proxy all survey calls through our own REST endpoint** so the user-facing `external_identifier` is never exposed to the browser (see §10).

---

## 4. High-level architecture

```
                          ┌─────────────────────────────────────────────────────────┐
                          │                      WordPress host                       │
                          │                                                          │
   Anonymous / users  ──▶ │  /surveys, /survey/admin  (custom rewrite rules)          │
                          │     │                       │                            │
                          │     ▼                       ▼                            │
                          │  simple-offerwall SPA     simple-offerwall Admin SPA      │
                          │  (Vite + React,           (Vite + React,                │
                          │   user-facing)            WP-admin mounted)              │
                          │     │                       │                            │
                          │     ▼                       ▼                            │
                          │  WP REST: /wp-json/simple-offerwall/v1/*                  │
                          │     │                                                    │
                          │     ▼                                                    │
                          │  Plugin PHP backend (controllers, services, repositories) │
                          │     │       │       │       │       │                   │
                          │     ▼       ▼       ▼       ▼       ▼                   │
                          │  Auth    Survey  Postback Payout  Fraud                  │
                          │  service  service  handler service  engine                │
                          │     │       │       │       │       │                   │
                          │     ▼       ▼       ▼       ▼       ▼                   │
                          │  wp_sow_* custom tables (see §5)                          │
                          │     │                                                    │
                          │     ▼                                                    │
                          │  NetworkAdapter (interface)                              │
                          │     └──▶ AyetstudiosAdapter (HTTP client + HMAC signer)   │
                          │              │                                           │
                          └──────────────┼───────────────────────────────────────────┘
                                         │
                                         ▼
                       ayeT-Studios Surveywall API  +  ayeT-Studios postback servers
```

### 4.1 Layering (top-down, each layer may only call the layer below it)

1. **Presentation (React SPAs + admin React)** — only talks to WP REST.
2. **REST controllers** (`src/API/*Controller.php`, extending WP Bones `RestController`) — input validation, auth, response shaping. No business logic.
3. **Services** (`src/Services/*Service.php`) — business logic: `AuthService`, `SurveyService`, `PostbackService`, `PayoutService`, `FraudService`, `PayoutFulfilmentService`, `OfferCatalogService`.
4. **Models / repositories** (`src/Models/*`) — WP Bones `Database\Model` (query-builder) classes, one per `wp_sow_*` table; Eloquent models where relationships help. SQL access stays behind these classes.
5. **Adapters** (`src/Network/*Adapter.php`) — implement `NetworkAdapterInterface`. `AyetstudiosAdapter` is the first implementation.
6. **Infrastructure** — options store, scheduler, logger (`logger()`), mailer, HTTP client (`wp_remote_*`).

### 4.2 WP Bones foundation (skeleton, namespaces, tooling)

The plugin is scaffolded with the WP Bones 3.x boilerplate, not plain PHP. Everything in this plan maps onto WP Bones concepts — see Appendix D for the field-by-field mapping and code examples.

**Scaffolding workflow (one-time):**

```bash
# 1. Clone the WP Bones boilerplate into wp-content/plugins/simple-offerwall
git clone https://github.com/wpbones/WPBones-Boilerplate.git simple-offerwall
cd simple-offerwall

# 2. Install dependencies (runs composer install)
php bones install

# 3. Rename to our plugin: name, namespace, slug, vars, internal id, main file
php bones rename "Simple Offerwall" SimpleOfferwall
#    → Name:      Simple Offerwall
#    → Namespace: SimpleOfferwall        (PSR-4, src files use namespace SimpleOfferwall\...)
#    → Slug:      simple_offerwall
#    → Vars:      simple_offerwall       (options, CPT, taxonomy prefixes)
#    → ID:        simple-offerwall       (CSS/JS handles, internal id)
#    → Main file: simple-offerwall.php

# 4. Frontend deps
yarn install
```

**Resulting skeleton (WP Bones 3.x):**

```
simple-offerwall/
├── simple-offerwall.php          # main plugin file (header, Version, bootstrap)
├── bones                         # WP Bones CLI
├── config/
│   ├── plugin.php                # constants, textdomain, default options
│   └── menus.php                 # admin menu + routing → controller@method
├── src/
│   ├── API/                      # REST controllers (extend RestController) + route.php
│   │   ├── route.php             # Route::get/post/request(...) — all our §6 routes
│   │   ├── AuthController.php
│   │   ├── UsersController.php
│   │   ├── SurveysController.php
│   │   ├── OffersController.php
│   │   ├── PayoutsController.php
│   │   ├── Admin/…                # /admin/* controllers (manage_options)
│   │   └── PostbackController.php # dispatch($hash) — §11.2
│   ├── Http/Controllers/         # admin page controllers (routed from config/menus.php)
│   ├── Services/                 # AuthService, PostbackService, FraudService, …
│   ├── Models/                   # Users, UserDevices, UserSessions, Transactions,
│   │                             # Payouts, Offers, Providers, FraudEvents, …
│   │                             # (extend SimpleOfferwall\WPBones\Database\Model)
│   ├── Network/                  # NetworkAdapterInterface, AyetstudiosAdapter,
│   │                             # PrimeearnAdapter, TimewallAdapter, parsers
│   │   └── Parsers/              # OfferParserInterface + per-network parsers
│   └── Providers/                # service providers (hooks registration, cron,
│                                 # blade, asset enqueue)
├── database/
│   └── migrations/               # one migration per wp_sow_* table + seeders (fraud rules)
├── resources/
│   ├── views/                    # Blade views for admin pages
│   └── react/
│       ├── user/                 # user SPA (Vite project, §13)
│       └── admin/                # admin SPA (Vite project, §13.5)
├── assets/                       # compiled bundles (dist) + default theme
│   └── themes/default/           # simpleOfferwall default user theme (§13.4)
├── vendor/                       # composer deps incl. vendor/wpbones
└── tests/                        # PHPUnit + fixtures (canned API responses)
```

**What WP Bones gives us for free:**

| Need | WP Bones provides |
| --- | --- |
| PSR-4 autoloading + namespacing | `SimpleOfferwall\` namespace, composer autoload |
| REST routing | `Route::get/post/request('/path', Controller@method, [permission_callback])` in `src/API/route.php`; URL becomes `/wp-json/simpleofferwall/v1/<path>` |
| DB schema versioning | migrations in `database/migrations/`, `php bones migrate:create <Name>`, run on activation + version change + `php bones migrate` (§5) |
| Query layer | `Database\Model` query-builder classes with WP prefix handling, plus optional Eloquent ORM |
| Admin pages | `config/menus.php` routes → `Http/Controllers` + Blade views in `resources/views` |
| React/TS frontend | webpack + React/TypeScript build pipeline in `resources/react` (we keep Vite per §13 — only the emitted bundle matters, WP Bones enqueues whatever we ship) |
| CLI tooling | `bones make:controller|api|eloquent-model`, `migrate`, `tinker` (REPL with WP loaded — handy for postback dry-runs), `deploy` (production build) |
| Logging | `logger()` helper → plugin log file |
| Cron/scheduling | service providers register `wp_cron` actions (we keep the §15.4 job table) |

**Namespace conventions used throughout the rest of this plan:**

| Plan concept | Actual class |
| --- | --- |
| `AuthService` | `SimpleOfferwall\Services\AuthService` |
| `PostbackController` | `SimpleOfferwall\API\PostbackController` (extends `SimpleOfferwall\WPBones\Routing\API\RestController`) |
| `UserRepository` / `ProviderRepository` | `SimpleOfferwall\Models\Users` / `SimpleOfferwall\Models\Providers` |
| `AyetstudiosAdapter` | `SimpleOfferwall\Network\AyetstudiosAdapter` |
| migration | anonymous class in `database/migrations/` extending `SimpleOfferwall\WPBones\Database\Migration` |

The REST namespace `simple-offerwall/v1` used everywhere in §6–§11 is realised by the WP Bones vendor folder `simpleofferwall/v1` — i.e. `/wp-json/simpleofferwall/v1/...`.

---

## 5. Data model

All tables share the prefix `wp_sow_` (the actual WP prefix is read from `$wpdb->prefix` at install time, so on a `wp_` install the tables are `wp_sow_users` etc.).

**On WP Bones (§4.2):** every `CREATE TABLE` below is delivered as a WP Bones migration — `php bones migrate:create Users` scaffolds `database/migrations/<timestamp>_create_users_table.php`, and the SQL body goes verbatim into `$this->create('sow_users', "( ... ) {$this->charsetCollate}")`. Migrations run automatically on plugin activation and on version change, or manually via `php bones migrate`; WP Bones records which migrations ran so they never re-run. See Appendix D for a full example migration for `wp_sow_users`.

### 5.1 `wp_sow_users`

Independent of `wp_users`. Stores the GPT portal user.

```sql
CREATE TABLE wp_sow_users (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  external_identifier VARCHAR(64)  NOT NULL,              -- 'sowpl-<id>', see §2.2 (denormalized for direct lookup)
  email             VARCHAR(191) NOT NULL,
  email_normalized  VARCHAR(191) NOT NULL,                 -- lowercased, used in UNIQUE
  password_hash     VARCHAR(255) NOT NULL,                -- password_hash(PASSWORD_ARGON2ID)
  password_algo     VARCHAR(16)  NOT NULL DEFAULT 'argon2id',
  status            VARCHAR(20)  NOT NULL DEFAULT 'active',-- active|banned|locked|deleted
  ban_reason        VARCHAR(255) NULL,
  balance           DECIMAL(14,4) NOT NULL DEFAULT 0,     -- available balance (USD)
  pending_balance   DECIMAL(14,4) NOT NULL DEFAULT 0,    -- pending conversion payouts
  lifetime_earned   DECIMAL(14,4) NOT NULL DEFAULT 0,
  lifetime_paid_out DECIMAL(14,4) NOT NULL DEFAULT 0,
  country_code      CHAR(2)  NULL,                        -- from signup IP geo-lookup
  signup_ip         VARCHAR(45) NOT NULL,
  signup_device_id  BIGINT UNSIGNED NULL,                 -- FK wp_sow_user_devices.id (first device)
  email_verified_at DATETIME NULL,
  profile_completed_at DATETIME NULL,                    -- when profiling answers were last saved
  payout_method    VARCHAR(20) NOT NULL DEFAULT 'paypal', -- paypal|giftcard|crypto
  payout_address   VARCHAR(255) NULL,                    -- PayPal email / wallet address
  payout_method_verified_at DATETIME NULL,
  shoutbox_muted_until DATETIME NULL,                   -- moderation mute; null = not muted
  created_at       DATETIME NOT NULL,
  updated_at       DATETIME NOT NULL,
  last_login_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_external (external_identifier),
  UNIQUE KEY uniq_email (email_normalized),
  KEY idx_status (status),
  KEY idx_country (country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.2 `wp_sow_user_devices`

Logged on signup and on every login from a new device or new IP. Drives fraud detection.

```sql
CREATE TABLE wp_sow_user_devices (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT UNSIGNED NOT NULL,
  fingerprint_hash CHAR(64) NOT NULL,                  -- SHA-256 of UA + screen + tz + canvas + client_hints
  ip              VARCHAR(45) NOT NULL,
  ip_country      CHAR(2) NULL,
  ip_is_vpn       TINYINT(1) NOT NULL DEFAULT 0,
  user_agent      VARCHAR(255) NOT NULL,
  client_hints    TEXT NULL,                           -- raw JSON
  language        VARCHAR(64) NULL,
  is_first_device TINYINT(1) NOT NULL DEFAULT 0,
  is_banned       TINYINT(1) NOT NULL DEFAULT 0,
  first_seen_at   DATETIME NOT NULL,
  last_seen_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_fp (fingerprint_hash),
  KEY idx_ip (ip),
  KEY idx_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.3 `wp_sow_user_sessions`

Self-managed sessions (no WP cookies). The session token is a 64-char hex string, stored hashed.

```sql
CREATE TABLE wp_sow_user_sessions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  token_hash    CHAR(64) NOT NULL,                  -- SHA-256 of the raw token
  device_id     BIGINT UNSIGNED NULL,
  ip            VARCHAR(45) NOT NULL,
  user_agent    VARCHAR(255) NULL,
  created_at    DATETIME NOT NULL,
  last_used_at  DATETIME NOT NULL,
  expires_at    DATETIME NOT NULL,
  revoked_at    DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_token (token_hash),
  KEY idx_user (user_id),
  KEY idx_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.4 `wp_sow_user_profile_answers`

Stores the user's answers to the ayeT-Studios profiling questions so we can resend them on every survey request.

```sql
CREATE TABLE wp_sow_user_profile_answers (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      BIGINT UNSIGNED NOT NULL,
  question_id  INT NOT NULL,                     -- survey_profilers.id
  question_kind VARCHAR(20) NOT NULL,            -- 'text' | 'select' | 'multiselect'
  answer_value TEXT NOT NULL,                    -- text answer or comma-separated multiple ids
  created_at   DATETIME NOT NULL,
  updated_at   DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_user_q (user_id, question_id),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.5 `wp_sow_surveys`

A cache of the surveys we've shown a user (so we can render the dashboard's history and lookup `survey_id` → metadata on postback without an extra API round-trip).

```sql
CREATE TABLE wp_sow_surveys (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  network         VARCHAR(40) NOT NULL,            -- 'ayetstudios'
  network_survey_id BIGINT NOT NULL,               -- survey.id from the API
  network_adslot_id BIGINT NOT NULL,
  user_id         BIGINT UNSIGNED NOT NULL,
  category        VARCHAR(64) NULL,
  category_icon_svg VARCHAR(255) NULL,
  category_icon_gif VARCHAR(255) NULL,
  cpi             DECIMAL(14,4) NOT NULL,          -- virtual currency from API
  payout_usd_estimated DECIMAL(14,4) NULL,          -- our share estimate (admin % of CPI converted)
  loi             INT NULL,
  cr              DECIMAL(6,4) NULL,
  rating_average  DECIMAL(3,2) NULL,
  rating_count    INT NULL,
  missing_qualifications INT NOT NULL DEFAULT 0,
  url             VARCHAR(512) NOT NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'shown', -- shown|opened|completed|charged_back|expired
  shown_at        DATETIME NOT NULL,
  opened_at       DATETIME NULL,
  completed_at    DATETIME NULL,
  expires_at      DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_user_survey (user_id, network, network_survey_id),
  KEY idx_network_survey (network, network_survey_id),
  KEY idx_status (status),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.6 `wp_sow_transactions`

Append-only ledger of every credit/debit to a user's balance. The postback handler writes here; the dashboard reads from here. The `transaction_id` is the **network transaction id** (`{transaction_id}` macro) — not our internal id.

```sql
CREATE TABLE wp_sow_transactions (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          BIGINT UNSIGNED NOT NULL,
  network          VARCHAR(40) NOT NULL,
  network_transaction_id VARCHAR(80) NOT NULL,    -- ayetstudios transaction_id; 'r-<tid>' for chargebacks
  external_identifier VARCHAR(64) NOT NULL,
  type             VARCHAR(20) NOT NULL,           -- credit|chargeback|payout|adjustment|referral
  direction        VARCHAR(6)  NOT NULL,          -- 'in' | 'out'
  payout_usd       DECIMAL(14,4) NOT NULL,        -- network-reported USD value
  reward_usd       DECIMAL(14,4) NOT NULL,        -- amount credited to user
  currency_amount  DECIMAL(14,4) NULL,            -- virtual currency the network reported (cpi)
  currency_identifier VARCHAR(40) NULL,
  survey_id        BIGINT NULL,                   -- FK wp_sow_surveys.id when known
  offer_id         BIGINT NULL,
  offer_name       VARCHAR(255) NULL,
  adslot_id        BIGINT NULL,
  device_id        BIGINT UNSIGNED NULL,
  callback_type    VARCHAR(20) NULL,              -- conversion|chargeback|survey|iap|iaa|...
  callback_ts      DATETIME NULL,
  click_date       DATETIME NULL,
  status           VARCHAR(20) NOT NULL DEFAULT 'pending', -- pending|confirmed|reversed|failed
  raw_payload      JSON NULL,                     -- entire postback for audit
  is_chargeback    TINYINT(1) NOT NULL DEFAULT 0,
  chargeback_reason VARCHAR(255) NULL,
  created_at       DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_network_tid (network, network_transaction_id),
  KEY idx_user (user_id),
  KEY idx_status (status),
  KEY idx_created (created_at),
  KEY idx_survey (survey_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.7 `wp_sow_payouts`

Payout requests the user creates from the dashboard; the admin fulfils them.

```sql
CREATE TABLE wp_sow_payouts (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT UNSIGNED NOT NULL,
  method          VARCHAR(20) NOT NULL,           -- paypal|giftcard|crypto
  amount_usd      DECIMAL(14,4) NOT NULL,
  fee_usd         DECIMAL(14,4) NOT NULL DEFAULT 0,
  currency        VARCHAR(10) NOT NULL DEFAULT 'USD',
  destination     VARCHAR(255) NOT NULL,          -- PayPal email / gift card code id / crypto wallet
  gift_card_code_id BIGINT UNSIGNED NULL,         -- FK wp_sow_gift_card_codes.id (for giftcard method)
  status          VARCHAR(20) NOT NULL DEFAULT 'requested', -- requested|approved|processing|paid|rejected|cancelled
  external_payout_id VARCHAR(80) NULL,            -- PayPal Payouts API batch id / tx id
  requested_at    DATETIME NOT NULL,
  approved_at     DATETIME NULL,
  approved_by     BIGINT UNSIGNED NULL,           -- wp_users.id (admin)
  processed_at    DATETIME NULL,
  processor_note  VARCHAR(255) NULL,
  rejection_reason VARCHAR(255) NULL,
  audit_payload   JSON NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_status (status),
  KEY idx_requested (requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.8 `wp_sow_gift_card_codes`

Admin uploads gift card codes; payout logic assigns one atomically.

```sql
CREATE TABLE wp_sow_gift_card_codes (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  brand         VARCHAR(40) NOT NULL,             -- amazon|googleplay|...
  face_value_usd DECIMAL(14,4) NOT NULL,
  code_encrypted VARBINARY(255) NOT NULL,         -- AES-256-GCM, key = admin secret
  code_hash     CHAR(64) NOT NULL,                -- for lookup/dedup
  status        VARCHAR(20) NOT NULL DEFAULT 'available', -- available|reserved|used|expired|invalid
  reserved_for_payout_id BIGINT UNSIGNED NULL,
  used_at       DATETIME NULL,
  uploaded_at   DATETIME NOT NULL,
  uploaded_by   BIGINT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_brand_face (brand, face_value_usd),
  KEY idx_status (status),
  UNIQUE KEY uniq_code (code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.9 `wp_sow_fraud_events`

Append-only audit log for every fraud signal, blocked signup, manual review decision, and rules-engine action.

```sql
CREATE TABLE wp_sow_fraud_events (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_type    VARCHAR(40) NOT NULL,            -- signup_blocked|login_blocked|duplicate_fp|duplicate_ip|vpn_detected|velocity_breach|chargeback|manual_ban|manual_unban|rule_match
  user_id       BIGINT UNSIGNED NULL,
  device_id     BIGINT UNSIGNED NULL,
  ip            VARCHAR(45) NULL,
  severity      VARCHAR(10) NOT NULL DEFAULT 'info', -- info|warning|critical
  rule_id       INT NULL,
  detail        JSON NULL,
  created_at    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_event (event_type),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.10 `wp_sow_fraud_rules`

Admin-editable rules engine. Each rule is a small JSON expression evaluated by `FraudService::evaluate()`.

```sql
CREATE TABLE wp_sow_fraud_rules (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name        VARCHAR(120) NOT NULL,
  scope       VARCHAR(20) NOT NULL,              -- signup|login|postback|payout
  expression  JSON NOT NULL,                     -- see §8.4 expression grammar
  action      VARCHAR(20) NOT NULL,              -- block|flag|review|void
  is_enabled  TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL,
  updated_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_scope (scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.11 `wp_sow_audit_log`

Generic admin-action audit log (settings changed, payout approved, etc.).

```sql
CREATE TABLE wp_sow_audit_log (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_type  VARCHAR(20) NOT NULL,             -- admin|system|user
  actor_id    BIGINT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,
  target_type VARCHAR(40) NULL,
  target_id   BIGINT UNSIGNED NULL,
  detail      JSON NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_action (action),
  KEY idx_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.12 `wp_sow_providers` (the providers / networks registry — single source of truth)

One row per registered network adapter. This is where per-provider configuration and operational state live, replacing what would otherwise be a pile of `wp_options` keys. The Networks management page (§14.4), the `NetworkRegistry` service, the cron catalog-refresh jobs (§15.4), and the postback controllers all read from and write to this table. Global settings (endpoints, currency, prefix, …) stay in `wp_options`; everything provider-specific lives here.

```sql
CREATE TABLE wp_sow_providers (
  id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                     VARCHAR(40)  NOT NULL,   -- 'ayetstudios', 'primeearn', 'timewall', ...  
                                                      -- matches wp_sow_transactions.network and wp_sow_offers.network
  provider_hash            CHAR(6)      NOT NULL,   -- unique 6-char alphanumeric hash used in the postback URL, e.g. 'ayet12'.
                                                      -- Generated on row creation (random, collision-checked); regenerable by admin.
                                                      -- Unguessable so /postback/<hash> can't be probed by code name.
  display_name             VARCHAR(120) NOT NULL,   -- 'ayeT-Studios Surveywall'
  adapter_class            VARCHAR(191) NOT NULL,   -- 'AyetstudiosAdapter' — FQCN registered via the filter
  integration_mode         VARCHAR(20)  NOT NULL,   -- survey_api|offerwall_api|static_api|iframe|redirect
  is_enabled               TINYINT(1)   NOT NULL DEFAULT 0,
  is_configured            TINYINT(1)   NOT NULL DEFAULT 0,  -- true once required credentials are present
  credentials_encrypted    VARBINARY(2048) NULL,    -- JSON {adslot_id, api_key, profiling_hash, app_id, oid, secret, ...}
                                                      -- encrypted with Defuse\Crypto (SOW_ENCRYPTION_KEY)
  reward_share_pct         DECIMAL(5,2) NULL,       -- NULL = inherit global default from wp_options
  postback_endpoint        VARCHAR(191) NULL,       -- '/postback/ayet12' — derived from provider_hash (read-only,
                                                      -- admin copies into network dashboard)
  postback_param_map       JSON NULL,               -- per-provider postback mapping: which incoming param feeds which canonical
                                                      -- NormalizedPostback field, how chargeback is derived, signature location, ack body.
                                                      -- NULL = use the adapter's default map (see §11.6). Admin-editable per provider.
  ip_whitelist             JSON NULL,               -- ["51.79.101.241", ...]
  ip_whitelist_refreshed_at DATETIME NULL,
  catalog_refresh_interval_sec INT NULL,            -- static_api mode only; default 600, min 300
  last_refresh_at          DATETIME NULL,           -- static_api catalog refresh timestamp
  last_refresh_count       INT NULL,                -- offers cached in the last refresh
  last_error               TEXT NULL,               -- last fetch / signature / API error
  last_error_at            DATETIME NULL,
  last_postback_at         DATETIME NULL,           -- last conversion callback received
  last_postback_status     VARCHAR(20) NULL,        -- 'ok' | 'blocked' | 'failed'
  sort_order               INT NOT NULL DEFAULT 0,  -- display order of the network's cards in the SPA feed
  extra_settings           JSON NULL,               -- mode-specific non-secret settings (include_mobile_offers, sandbox flags, ...)
  created_at               DATETIME NOT NULL,
  updated_at               DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_code (code),
  UNIQUE KEY uniq_provider_hash (provider_hash),
  KEY idx_enabled_mode (is_enabled, integration_mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**How rows get created (adapter registration flow):**

1. Adapters register via the `simpleofferwall_networks` PHP filter (§9.2), returning `code`, `display_name`, `adapter_class`, `integration_mode`.
2. On every admin request (and once on activation), `ProviderRegistry::syncRegisteredAdapters()` upserts a row per registered adapter using `INSERT ... ON DUPLICATE KEY UPDATE` on `uniq_code`. Rows are never deleted automatically — if an adapter is unregistered (plugin deactivated), its row stays with `is_enabled = 0` so historical transactions keep their provider reference.
3. The admin then configures each row via the Networks page: credentials (encrypted), reward share, catalog refresh interval, sort order, enabled toggle.
4. `is_configured` is recomputed on every save: each adapter declares its required credential fields (`getAdminSettingsSchema()`); all must be non-empty.

**Provider hash (`provider_hash`)** — every provider gets a unique 6-character alphanumeric string (e.g. `ayet12` for the ayeT-Studios provider) generated when the row is first synced from the adapter-registration filter: 6 random chars from `[a-z0-9]`, retried on the (astronomically unlikely) collision with an existing row. The hash appears in the postback URL — `/wp-json/simple-offerwall/v1/postback/ayet12?...` — so the endpoint is unguessable: an attacker can't probe `/postback/ayetstudios` by guessing the provider code, and inactive providers can't be enumerated. The hash is **not** the primary authentication — the IP whitelist (§3.4) and per-provider signature (§11.6) remain the real verification; the hash is defense-in-depth plus a stable, opaque handle the admin pastes into each network's dashboard. The admin can regenerate it from the Networks page (confirm dialog: regenerating breaks the URL already configured in that network's dashboard until the admin updates it there).

**Runtime consumers:**

| Consumer | Query |
| --- | --- |
| `NetworkRegistry::enabledByMode('static_api')` | `WHERE is_enabled = 1 AND is_configured = 1 AND integration_mode = 'static_api'` — drives the SPA's `/offers` feed and the catalog-refresh cron. |
| `PostbackController::dispatch($hash)` | `WHERE provider_hash = $hash` — loads the adapter, its credentials, its `ip_whitelist`, and its **`postback_param_map`** (falling back to the adapter's `getDefaultPostbackMap()`). The generic `PostbackParamMapper` (§11.6) turns the raw request into a `NormalizedPostback`. Unknown hash or disabled provider gets `410 Gone`. |
| `RewardCalculator` | `reward_share_pct ?? global default` — per-provider override of the global share. |
| `OfferCatalogService::refresh($code)` | reads `credentials_encrypted` + `catalog_refresh_interval_sec`, writes `last_refresh_at` / `last_refresh_count` / `last_error`. |
| Networks admin page (§14.4) | reads and writes everything; the "Last postback" / "Last error" / "Status" columns come straight from this table. |

**Secrets:** `credentials_encrypted` is the only place provider secrets live (API keys, Profiling Data Validation Hash, iframe placement secrets). Encrypted with `Defuse\Crypto` under the `SOW_ENCRYPTION_KEY` wp-config constant (§16). Masked in every REST response; the admin "Reveal" action writes an `audit_log` entry.

**Migration from v0 of this plan:** earlier drafts stored `sow_ayetstudios_ip_whitelist`, `sow_offers_last_refresh_<network>` and per-network settings in `wp_options`. All of those move into this table; the activation routine migrates any existing option values into rows and deletes the options.

### 5.13 `wp_sow_offers` (cached offer catalog for `static_api` and `offerwall_api` networks)

Single canonical offer table for every adapter that exposes offers (ayetstudios static_api and offerwall_api today; future networks later). Each adapter runs its own parser (§10.5.2) that maps the network's response fields into this schema. The schema is modelled on the ayeT-Studios offerwall_api CPE offer response (see §10.5.1) — fields that a given network doesn't provide are left `NULL`. The `network` column is the provider `code` from `wp_sow_providers` (§5.12).

```sql
CREATE TABLE wp_sow_offers (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  network             VARCHAR(40)  NOT NULL,            -- 'ayetstudios'
  network_offer_id    BIGINT       NOT NULL,            -- upstream offer.id
  adslot_id           BIGINT       NOT NULL,            -- upstream adslot the offer belongs to
  name                VARCHAR(255) NOT NULL,
  description         TEXT NULL,
  icon                VARCHAR(512) NULL,
  icon_large          VARCHAR(512) NULL,
  video_url           VARCHAR(512) NULL,
  video_url_vp9       VARCHAR(512) NULL,
  screenshots         JSON NULL,                        -- ["https://...", ...]
  landing_page        VARCHAR(512) NULL,
  category            VARCHAR(64)  NULL,                -- 'incent'
  conversion_type     VARCHAR(20)  NOT NULL,            -- cpi|cpe|cpa|...
  conversion_time     INT NULL,                         -- seconds
  max_conversion_time INT NULL,
  payout              DECIMAL(14,4) NULL,               -- virtual currency (ayetstudios offerwall_api)
  payout_base         DECIMAL(14,4) NULL,
  payout_name         VARCHAR(64)  NULL,                -- '697 Coins'
  payout_usd          DECIMAL(14,4) NULL,              -- USD value (ayetstudios static_api)
  currency_amount     DECIMAL(14,4) NULL,
  currency_name       VARCHAR(40)  NULL,                -- 'Coins'
  reward_usd          DECIMAL(14,4) NOT NULL,          -- our share, computed at refresh time = payout_usd * reward_share_pct / 100
  epc                 DECIMAL(10,4) NULL,
  rating              VARCHAR(8)   NULL,                -- '4.5'
  button_text         VARCHAR(32)  NULL,                -- '+697'
  platforms           JSON NOT NULL,                    -- ["android","ios","desktop","web"]
  platform            VARCHAR(20)  NULL,                 -- upstream 'platform' scalar
  devices             JSON NOT NULL,                    -- ["phone","tablet"] or []
  countries           JSON NOT NULL,                    -- ["DE","US"] or [] = worldwide
  state_targeting     JSON NULL,                        -- ["CA","NY"] or NULL
  min_android_version VARCHAR(20)  NULL,
  max_android_version VARCHAR(20)  NULL,
  min_ios_version     VARCHAR(20)  NULL,
  max_ios_version     VARCHAR(20)  NULL,
  browser_requirements JSON NULL,                      -- [{browser,min_version,max_version}]
  devices_whitelist   JSON NULL,                        -- [{make,model}]
  devices_blacklist   JSON NULL,
  daily_cap           INT NULL,
  tags                JSON NULL,                        -- {tab,tasks[],categories[]}
  require_reservation TINYINT(1) NOT NULL DEFAULT 0,
  has_installation_callback TINYINT(1) NOT NULL DEFAULT 0,
  payment_required    TINYINT(1) NOT NULL DEFAULT 0,
  store_id            VARCHAR(120) NULL,
  offer_owner         INT NULL,
  score               INT NULL,
  priority            INT NULL,
  offer_complexity    VARCHAR(20)  NULL,
  offer_status        VARCHAR(20)  NOT NULL DEFAULT 'active', -- active|new|paused|expired|ended
  offer_status_days_left INT NULL,
  start_date          DATETIME NULL,
  end_date            DATETIME NULL,
  created_at          DATETIME NULL,                    -- upstream created timestamp
  tracking_link_tpl   VARCHAR(1024) NOT NULL,           -- contains literal {external_identifier} placeholder
  impression_url     VARCHAR(512) NULL,
  support_url        VARCHAR(512) NULL,
  introduction       TEXT NULL,
  rules_requirements TEXT NULL,
  conversion_instructions_short TEXT NULL,
  conversion_instructions_long  TEXT NULL,
  i18n               JSON NULL,                         -- {"en":{...},"de":{...}}
  cpe_instructions   JSON NULL,                         -- [{name,uuid,event_name,payout,payout_base,multi_limit,currency,type,bonus_task,status,...}]
  cpe_total_rewards_currency_name VARCHAR(40) NULL,
  cpe_progressbar_percentage VARCHAR(8) NULL,
  tasks              JSON NULL,                         -- static_api tasks (different shape from cpe_instructions)
  raw_payload        JSON NULL,                         -- full upstream offer object, for audit / future fields
  first_seen_at      DATETIME NOT NULL,
  last_refreshed_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_network_offer (network, network_offer_id),
  KEY idx_adslot_status (adslot_id, offer_status),
  KEY idx_status (offer_status),
  KEY idx_refresh (last_refreshed_at),
  KEY idx_conversion_type (conversion_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Notes:

* `payout` (virtual currency) and `payout_usd` (USD) are both kept because the offerwall_api response returns `payout` + `payout_base` in virtual currency, while the static_api returns `payout_usd` + `currency_amount`. The parser fills whichever the network provides.
* `reward_usd` is **denormalized** at refresh time using the per-network reward share % from settings, so the targeting matcher doesn't have to recompute it per request.
* `tracking_link_tpl` stores the upstream `tracking_link` with the `{external_identifier}` placeholder intact; we substitute the user-specific id at click time (§10.5.5).
* `raw_payload` stores the full upstream offer JSON, so we can backfill any future field without re-fetching.

### 5.14 `wp_sow_offer_impressions`

Append-only event log: every `shown` / `clicked` / `opened` event for a cached offer. Used for dedup ("don't show the same offer twice"), daily cap enforcement, and analytics.

```sql
CREATE TABLE wp_sow_offer_impressions (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id     BIGINT UNSIGNED NOT NULL,
  offer_id    BIGINT UNSIGNED NOT NULL,    -- FK wp_sow_offers.id
  event       VARCHAR(20) NOT NULL,      -- shown|clicked|opened
  device_id   BIGINT UNSIGNED NULL,
  ip          VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user_offer (user_id, offer_id),
  KEY idx_offer_event (offer_id, event, created_at),
  KEY idx_user_event (user_id, event, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

### 5.15 Stats tables — event-driven counters (no on-the-fly aggregation)

Admin stats are **never computed on the fly** from the raw tables. Two stats tables are maintained **incrementally on every tracked event** — a signup, a survey/offer click, a conversion postback, a chargeback, a payout request, a payout paid, a manual credit — each increment being a single atomic upsert in the same request that causes the event. Every admin stats read (dashboard cards §14.5, campaign page §14.7) is then a fast indexed `SELECT`/`SUM` over these tables.

#### 5.15.1 `wp_sow_daily_stats` (global per-day counters)

One row per day, created on the day's first tracked event.

```sql
CREATE TABLE wp_sow_daily_stats (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  day                   DATE         NOT NULL,
  signups               INT          NOT NULL DEFAULT 0,
  logins                INT          NOT NULL DEFAULT 0,
  clicks                INT          NOT NULL DEFAULT 0,  -- survey opens + offer clicks
  conversions           INT          NOT NULL DEFAULT 0,
  chargebacks           INT          NOT NULL DEFAULT 0,
  reward_usd            DECIMAL(14,4) NOT NULL DEFAULT 0, -- earnings credited to users (our cost)
  payout_usd            DECIMAL(14,4) NOT NULL DEFAULT 0, -- provider payout to us (our revenue)
  manual_credits        INT          NOT NULL DEFAULT 0,  -- admin grant-reward calls
  payout_requests       INT          NOT NULL DEFAULT 0,
  payout_requested_usd  DECIMAL(14,4) NOT NULL DEFAULT 0,
  payout_paid           INT          NOT NULL DEFAULT 0,
  payout_paid_usd       DECIMAL(14,4) NOT NULL DEFAULT 0,
  fraud_events          INT          NOT NULL DEFAULT 0,
  tickets_opened        INT          NOT NULL DEFAULT 0,
  tickets_resolved      INT          NOT NULL DEFAULT 0,  -- granted + rejected
  tickets_granted_usd   DECIMAL(14,4) NOT NULL DEFAULT 0, -- rewards granted via tickets
  shoutbox_messages     INT          NOT NULL DEFAULT 0,
  updated_at            DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### 5.15.2 `wp_sow_campaign_daily_stats` (per-campaign per-day counters)

One row per (network, campaign, day). "Campaign" is a specific upstream offer or survey: `(network, offer_id)` for offers, `(network, network_survey_id)` for surveys.

```sql
CREATE TABLE wp_sow_campaign_daily_stats (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  network              VARCHAR(40)  NOT NULL,          -- provider code (wp_sow_providers.code)
  campaign_type        VARCHAR(10)  NOT NULL,          -- 'offer' | 'survey'
  network_campaign_id  BIGINT       NOT NULL,          -- offer.id or survey's network_survey_id
  campaign_name        VARCHAR(255) NULL,              -- denormalized offer_name, set on first increment
  day                  DATE         NOT NULL,
  clicks               INT          NOT NULL DEFAULT 0, -- 'clicked' impressions that day
  conversions          INT          NOT NULL DEFAULT 0, -- credit transactions that day
  chargebacks          INT          NOT NULL DEFAULT 0, -- chargeback transactions that day
  reward_usd           DECIMAL(14,4) NOT NULL DEFAULT 0, -- earnings credited to users (our cost)
  payout_usd           DECIMAL(14,4) NOT NULL DEFAULT 0, -- provider payout to us (our revenue)
  updated_at           DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_campaign_day (network, network_campaign_id, day),
  KEY idx_day (day),
  KEY idx_name (campaign_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

#### 5.15.3 The increment (atomic upsert, race-free)

All writes go through `StatsService::increment()`. One statement, no read-modify-write, no transaction needed — `ON DUPLICATE KEY UPDATE col = col + VALUES(col)` is atomic in InnoDB:

```php
final class StatsService {
    /** Global daily counter(s). e.g. increment('today', ['signups' => 1]) */
    public function incrementDaily(array $deltas): void {
        $day = current_time('Y-m-d');                      // site timezone, matches WP admin
        $sets = implode(', ', array_map(
            fn($col) => "{$col} = {$col} + VALUES({$col})",
            array_keys($deltas)
        ));
        $GLOBALS['wpdb']->query(
            "INSERT INTO {$GLOBALS['wpdb']->prefix}sow_daily_stats (day, " . implode(',', array_keys($deltas)) . ", updated_at)
             VALUES ('{$day}', " . implode(',', array_map([$this, 'val'], $deltas)) . ", NOW())
             ON DUPLICATE KEY UPDATE {$sets}, updated_at = NOW()"
        );
    }

    /** Campaign daily counter(s) — same atomic upsert keyed on (network, campaign, day). */
    public function incrementCampaign(string $network, string $type, int $campaignId,
                                       ?string $campaignName, array $deltas): void;
}
```

(Negative deltas handle reversals: a chargeback increments `chargebacks` by 1 and adds negative amounts to `reward_usd`/`payout_usd`, so the day's totals net out like the ledger does.)

#### 5.15.4 Where each increment fires (the tracked events)

| Event (code location) | `wp_sow_daily_stats` | `wp_sow_campaign_daily_stats` |
| --- | --- | --- |
| User registers — `AuthService::register()` (§7.1) | `signups += 1` | — |
| User logs in — `AuthService::login()` (§7.2) | `logins += 1` | — |
| Survey opened — `POST /surveys/{id}/open` (§10.3) | `clicks += 1` | `clicks += 1` (survey campaign) |
| Offer clicked — `POST /offers/{id}/open` (§10.5.5) | `clicks += 1` | `clicks += 1` (offer campaign) |
| Conversion credited — `PostbackService::handle()` (§11.3) | `conversions += 1`, `reward_usd += r`, `payout_usd += p` | `conversions += 1`, `reward_usd += r`, `payout_usd += p` |
| Chargeback — `PostbackService::handleChargeback()` (§11.4) | `chargebacks += 1`, `reward_usd -= r`, `payout_usd -= p` | `chargebacks += 1`, `reward_usd -= r`, `payout_usd -= p` |
| Manual credit / clawback — `UsersService::grantReward()` (§14.6) | `manual_credits += 1`, `reward_usd ± amount` | — |
| Payout requested — `PayoutService::create()` (§12.2) | `payout_requests += 1`, `payout_requested_usd += amount` | — |
| Payout marked paid — admin `mark-paid` (§12.3) | `payout_paid += 1`, `payout_paid_usd += amount` | — |
| Fraud event logged — `FraudService::logEvent()` (§8) | `fraud_events += 1` | — |
| Ticket submitted — `TicketService::create()` (§5.16) | `tickets_opened += 1` | — |
| Ticket resolved (grant or reject) — `TicketService::resolve()` (§5.16) | `tickets_resolved += 1`; on grant also `manual_credits += 1`, `reward_usd += amount`, `tickets_granted_usd += amount` | — |
| Shoutbox message posted — `ShoutboxService::post()` (§5.17) | `shoutbox_messages += 1` | — |

Rule: the increment is part of the same code path that performs the event (right after the insert into the raw table), so the stats table and the raw ledger can't get out of order. If an event's raw write fails, the increment never happens.

#### 5.15.5 Reads (all admin stats)

* Dashboard period cards (§14.5): `SELECT SUM(signups) FROM wp_sow_daily_stats WHERE day BETWEEN ...` — today / yesterday / 7d / 30d vs the equivalent previous window. Days with zero events have no row; `StatsService` zero-fills gaps in PHP when building a day series for a chart.
* `/admin/stats/overview` counters: same table (plus a `COUNT(*)` on `wp_sow_users`/`wp_sow_payouts` only for "total accounts" / "pending payout queue" which are current-state, not daily).
* Campaigns page (§14.7): campaign list and per-day rows read **only** from `wp_sow_campaign_daily_stats`.

#### 5.15.6 Reconciliation (safety net, not the primary mechanism)

Event-driven counters can drift if a code path ever misses an increment (a new event type added without a hook, a bug, a partial write). A **daily** cron `sow_reconcile_stats` (§15.4) recomputes yesterday's rows from the raw tables (`wp_sow_users`, `wp_sow_offer_impressions`, `wp_sow_transactions`, `wp_sow_payouts`) with the same atomic upsert, and writes any difference to the log. If drift is found, the cron self-heals the row and logs an `audit_log` entry — the admin sees a "stats reconciled: +2 conversions" note on the dashboard. Today's row is never touched by reconciliation (still receiving live increments).

### 5.16 `wp_sow_support_tickets`

Users submit a simple support ticket — typically "I completed this offer/survey but wasn't credited" — and an admin reviews it and either grants a reward (which reuses the §14.6 grant-reward pipeline) or rejects with a written response.

```sql
CREATE TABLE wp_sow_support_tickets (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             BIGINT UNSIGNED NOT NULL,
  category            VARCHAR(20)  NOT NULL,     -- missing_reward|payout|account|other
  subject             VARCHAR(191) NOT NULL,
  message             TEXT         NOT NULL,
  status              VARCHAR(20)  NOT NULL DEFAULT 'open',   -- open|in_review|resolved_granted|resolved_rejected|closed
  -- context the user can attach (all optional, pre-filled by the SPA)
  transaction_id      BIGINT UNSIGNED NULL,     -- FK wp_sow_transactions.id the user believes is wrong
  network             VARCHAR(40)  NULL,        -- related provider code
  network_campaign_id BIGINT       NULL,        -- related offer/survey
  amount_claimed_usd  DECIMAL(14,4) NULL,       -- what the user says they're owed
  -- admin resolution
  admin_response      TEXT NULL,
  granted_reward_usd  DECIMAL(14,4) NULL,       -- set when resolved_granted
  granted_tx_id       BIGINT UNSIGNED NULL,     -- FK wp_sow_transactions.id (the adjustment row)
  resolved_by         BIGINT UNSIGNED NULL,     -- wp_users.id (admin)
  resolved_at         DATETIME NULL,
  created_at          DATETIME NOT NULL,
  updated_at          DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_status (status, created_at),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Lifecycle:**

```
user POST /me/tickets ──▶ open
admin "start review"  ──▶ in_review
admin grant-reward    ──▶ resolved_granted  (adjustment tx created, balance credited, emails sent)
admin reject          ──▶ resolved_rejected (admin_response required)
admin close (dup/spam)──▶ closed             (admin_response optional)
```

**Grant flow (`TicketService::resolveAsGranted()`)** — one method, mirrors §14.6: validates the ticket is `open|in_review`, calls `UsersService::grantReward($userId, $amount, $reason)` (which creates the `adjustment` transaction, increments `balance` + `lifetime_earned`, writes `audit_log` + `fraud_event('manual_credit')`, bumps the stats counters), stores `granted_reward_usd` + `granted_tx_id` + `resolved_by` + `resolved_at` + `admin_response` on the ticket, and emails the user. Reject stores the response and resolves without touching money. Both write `audit_log` entries and bump `tickets_resolved` in `wp_sow_daily_stats` (§5.15.4).

**Fraud controls on tickets (they're a reward-farming vector):**

* Velocity (§8.3): max 3 tickets per user per 24h; max 1 ticket per user per campaign per 24h.
* A seeded admin rule (Appendix A): `review` when a user already has ≥ 2 `resolved_granted` tickets in the last 30 days — grants still possible, but the ticket is flagged for a second look.
* The admin ticket detail page (§14.8) shows the full context before granting: the claimed transaction, the campaign's click/conversion history for this user (did they actually click it?), the user's devices/IPs/VPN flags, and prior tickets + prior grants.

**Emails (via `wp_mail`):** new ticket → the admin `admin_email` setting; resolution (granted or rejected) → the user, including the response text and, on grant, the credited amount. All mail sends are fire-and-forget (queued via WP-cron) so a broken mailer never blocks the resolution.

### 5.17 `wp_sow_shoutbox_messages` (public chat with earned posting privileges)

A single public conversation visible to **all** logged-in users, but writable only by users who meet admin-adjustable eligibility thresholds — account age and lifetime earnings — plus moderation (hide message, mute user). New users see the conversation read-only, with an explicit "how to unlock chat" hint; the thresholds are the retention lever.

```sql
CREATE TABLE wp_sow_shoutbox_messages (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    BIGINT UNSIGNED NOT NULL,
  message    VARCHAR(280) NOT NULL,           -- 1–280 chars, trimmed, profanity-filtered (server-side)
  is_hidden  TINYINT(1) NOT NULL DEFAULT 0,   -- moderation: hidden messages are excluded from the user feed
  hidden_by  BIGINT UNSIGNED NULL,             -- wp_users.id (admin)
  hidden_at  DATETIME NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_visible (is_hidden, id)              -- the user feed cursor scan
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Posting eligibility (`ShoutboxService::canPost(User $u): Eligibility`)** — evaluated server-side on every POST (never trusted from the client) and returned in the feed response so the SPA knows to render the composer or the unlock hint:

| Condition | Source | Admin setting (§14.1) |
| --- | --- | --- |
| Account age ≥ N days | `created_at` of `wp_sow_users` | `shoutbox_min_days` (default 7) |
| Lifetime earnings ≥ N USD | `lifetime_earned` of `wp_sow_users` | `shoutbox_min_lifetime_earned_usd` (default 5.00) |
| Not muted | `shoutbox_muted_until > NOW()` blocks posting | mute set per-user by admin (§14.9) |
| Not banned | `status = 'active'` | — |

The eligibility object returned to the SPA also includes the current values and the missing amounts — `"days_left": 3, "earned_left": 1.20` — so the unlock hint reads "Earn $1.20 more and be a member 3 more days to join the chat". **Reading is never gated**: every authed user can view the conversation regardless of eligibility, age, or balance.

**Posting rules:** message length 1–280 chars (trimmed); rate limit 10 messages per user per hour (§8.3 velocity); a server-side profanity/URL filter (admin-editable word list, URLs stripped or blocked per setting) runs before insert; HTML is never rendered (SPA prints as text, §16 XSS rules). Blocked/muted/rate-limited posts return a friendly message, and each rejection writes a `shoutbox_rate_limited` or `shoutbox_muted` `fraud_event`.

**Sender identity in the feed:** messages are shown with a masked email (`jo***n@gmail.com` — computed at read time, never the raw address) plus a stable per-user avatar color derived from `user_id` (hash → hue). No `external_identifier`, raw email, or balance is ever exposed to other users.

**Feed:** cursor-paginated — `GET /me/shoutbox?before=<id>&limit=50` returns the newest-first page in reverse; hidden messages are excluded for users, included (flagged) for admins (§6.2). Messages are append-only; edits are not supported. Hidden (not deleted) so moderation is reversible and audited.

### 5.18 Indexes summary & expected cardinality

* `wp_sow_users`: ~10⁵–10⁶ rows. Index on `email_normalized`, `external_identifier`.
* `wp_sow_providers`: ~5–20 rows (one per registered adapter). Effectively static; read on every request path — cached in a static in-memory array per request after first load.
* `wp_sow_user_devices`: ~5× users; index on `fingerprint_hash` for dedup checks.
* `wp_sow_transactions`: append-only, 10⁶+ rows/year. `uniq_network_tid` enforces idempotency. Partition by `created_at` yearly when reaching 10⁷.
* `wp_sow_offers`: ~10³–10⁴ active rows per network at any time (the full ayetstudios catalog is in the low thousands). `uniq_network_offer` makes cron upserts idempotent.
* `wp_sow_offer_impressions`: append-only, 10⁶+ rows/year. Prune to 90 days via cron.
* `wp_sow_daily_stats`: one row per day — ~365 rows/year; keep forever (tiny).
* `wp_sow_campaign_daily_stats`: rows = campaigns × days ≈ 10³–10⁴ × 365 — compact; keep 24 months, prune older.
* `wp_sow_support_tickets`: ~1–5% of DAU per day; prune `closed`/`resolved_*` older than 24 months, keep the rest for fraud history.
* `wp_sow_shoutbox_messages`: 10³–10⁵ rows/year depending on community size; prune older than 12 months (hidden included — the audit copy of hidden messages moves to `fraud_events`/`audit_log` on hide).
* `wp_sow_fraud_events`: append-only, prune to 12 months via cron.

---

## 6. WP REST API reference

All routes live under the namespace `simpleofferwall/v1` (WP Bones vendor folder, see §4.2) and are registered in `src/API/route.php` using the WP Bones `Route::` facade — e.g. `Route::get('/surveys', '\SimpleOfferwall\API\SurveysController@list', [...])` maps to `GET /wp-json/simpleofferwall/v1/surveys`. Permission callbacks are summarised in §6.4.

### 6.1 User-facing routes (the SPA calls these)

| Method | Path | Body / Query | Returns | Notes |
| --- | --- | --- | --- | --- |
| POST | `/auth/register` | `email`, `password`, `fingerprint`, `client_hints`, `language` | `{token, user}` | Anonymous. Creates user, device, session. |
| POST | `/auth/login` | `email`, `password`, `fingerprint`, `client_hints`, `language` | `{token, user}` | Anonymous. Records device; runs fraud rules. |
| POST | `/auth/logout` | — | 204 | Requires `Authorization: Bearer <token>`. |
| GET  | `/me` | — | `{user, balance, pending_balance, …}` | Auth required. |
| GET  | `/me/profile-questions` | — | `[{question_id, kind, label, options?}]` | Returns cached `survey_profilers` for the active adslot. |
| POST | `/me/profile-answers` | `[{question_id, answer}]` | `{ok, missing_profiler_qualifications}` | Persists answers; runs `AyetstudiosAdapter::validateProfileHash()` dry-run. |
| GET  | `/surveys` | `?sort=cr&min_payout=0.44&num=20` | `wp_sow_surveys[]` shape (see §5.5) | Proxies `GET /surveywall_api/{adslot}` server-side with profiling hash. |
| POST | `/surveys/{id}/open` | — | `{redirect_url}` | Records `opened_at`; returns `survey.url` for the SPA to `window.location` to. |
| GET  | `/offers` | `?network=&category=&conversion_type=&sort=epc&num=20` | `{offers: Offer[], filters: {...}}` | Returns cached offers from every enabled `static_api`/`offerwall_api` network, filtered to the user's country + device + age + gender (see §10.5.4). Survey cards and offer cards are different endpoints so the SPA can render them in separate sections. |
| POST | `/offers/{id}/open` | — | `{redirect_url}` | Records `clicked` impression, substitutes the user's `external_identifier` into the offer's `tracking_link_tpl`, appends `custom_1..5` (incl. `user_device_id`), returns the final URL for the SPA to redirect to (§10.5.5). |
| GET  | `/me/transactions` | `?page&per_page&type` | paginated `wp_sow_transactions` | Auth required. |
| GET  | `/me/payouts` | — | `wp_sow_payouts[]` | Auth required. |
| POST | `/me/payouts` | `{method, amount_usd, destination}` | `wp_sow_payouts` | Auth required. Validates minimum payout, balance, velocity. |
| GET  | `/me/payout-methods` | — | `[{method, label, fee_pct, min_amount, is_enabled}]` | Drives the dropdown in the SPA. |
| GET  | `/me/devices` | — | `wp_sow_user_devices[]` | User can see and revoke their own devices. |
| POST | `/me/devices/{id}/revoke` | — | 204 | Marks device banned for the user only. |
| POST | `/me/tickets` | `{subject, message, category, transaction_id?, network?, network_campaign_id?, amount_claimed_usd?}` | `wp_sow_support_tickets` | Auth required. Creates an `open` ticket; enforces the §8.3 ticket velocity limits (3/day, 1 per campaign/day); pre-fills offer/survey context from the SPA; emails the admin. |
| GET  | `/me/tickets` | `?status=&page` | own `wp_sow_support_tickets[]` | Auth required. User sees only their own tickets. |
| GET  | `/me/tickets/{id}` | — | own ticket incl. `admin_response` + `granted_reward_usd` | Auth required, ownership enforced (404 for other users' tickets). |
| GET  | `/me/shoutbox` | `?before=<id>&limit=50` | `{messages: [{id, sender_masked, sender_color, message, created_at}], can_post, eligibility: {ok, days_left, earned_left, muted_until}}` | Auth required — **viewing is allowed for every authed user**; `can_post`/`eligibility` tell the SPA whether to render the composer or the unlock hint (§5.17). |
| POST | `/me/shoutbox` | `{message}` | `{message}` | Auth required + **posting eligibility** (§5.17): account age ≥ `shoutbox_min_days`, `lifetime_earned` ≥ `shoutbox_min_lifetime_earned_usd`, not muted, not banned. Enforces 1–280 chars, the 10/hour velocity limit, and the profanity/URL filter. Ineligible users get 403 with the same eligibility object. |

### 6.2 Admin routes (mounted under `/wp-json/simple-offerwall/v1/admin/*`, requires `manage_options`)

| Method | Path | Purpose |
| --- | --- | --- |
| GET  | `/admin/settings` | Returns plugin settings (with secrets masked). |
| PUT  | `/admin/settings` | Updates plugin settings (endpoints, API key, adslot, reward share, currency, theme). |
| GET  | `/admin/themes` | Returns the list of themes registered via the `simpleofferwall_themes` filter. |
| PUT  | `/admin/active-theme` | Switches the active theme (writes `simpleofferwall_active_theme` option). |
| GET  | `/admin/users` | Paginated users list with balance, pending, lifetime, device count, status, signup date; searchable by email / external_identifier / ip; filterable by status, country. |
| POST | `/admin/users` | **Create a new user** (admin-created): `email`, `password`, optional `country_code`, `payout_method`, `note`. Runs the same `AuthService` pipeline minus the client fingerprint (device row created with `device_id = null`, `user_agent = 'admin-created'`); sets a `created_by_admin` audit entry. |
| GET  | `/admin/users/{id}` | User detail — **Overview tab**: profile, status, `external_identifier`, balances, lifetime earned/paid, country, signup IP/date, last login. |
| PUT  | `/admin/users/{id}` | Update status (block/unblock with reason), payout method override, profile fields. |
| POST | `/admin/users/{id}/grant-reward` | **Grant a reward manually**: `{amount_usd, reason}`. Creates an `adjustment` transaction (`direction=in`, `type=adjustment`, `network='admin'`, `network_transaction_id='manual-<uuid>'`), increments `balance` + `lifetime_earned`, writes `audit_log` and a `fraud_event` (`event_type='manual_credit'`) for traceability. Negative amounts allowed for clawback (creates `direction=out`). |
| GET  | `/admin/users/{id}/tab/offers-clicked` | **Clicked offers tab**: rows joined from `wp_sow_offer_impressions` + `wp_sow_offers` + `wp_sow_surveys` — offer/survey name, network, event (shown/clicked), clicked_at, device, ip, conversion status, reward. |
| GET  | `/admin/users/{id}/tab/earnings` | **Earnings tab**: `wp_sow_transactions` filtered to `direction=in` (credit + adjustment) with network, offer name, reward_usd, status, created_at. |
| GET  | `/admin/users/{id}/tab/payouts` | **Payouts tab**: all `wp_sow_payouts` for the user with status, method, amount, destination, timestamps, rejection reason. |
| GET  | `/admin/users/{id}/tab/devices` | **Devices tab**: all `wp_sow_user_devices` — fingerprint hash, UA, client hints, ip, country, VPN flag, first/last seen, banned flag. |
| GET  | `/admin/users/{id}/tab/ip-addresses` | **IP addresses tab**: distinct IPs with first/last seen, source (devices / sessions / transactions), country, VPN flag, and whether the IP is shared with other accounts (the §8.1 duplicate check). |
| GET  | `/admin/users/{id}/tab/fraud` | Fraud tab: `wp_sow_fraud_events` for the user. |
| GET  | `/admin/users/{id}/tab/sessions` | Sessions tab: active/revoked sessions with device, ip, last_used_at. |
| GET  | `/admin/stats/signups` | Signup stats: `?period=today\|yesterday\|7d\|30d` → `{count, previous_count, delta_pct, direction: more\|less\|same, series: [daily counts]}` — **read from `wp_sow_daily_stats`** (§5.15.5), never a `COUNT(*)` on `wp_sow_users`. `previous_count` = the equivalent previous period (yesterday for today, the day before for yesterday, days 8–14 for 7d, days 31–60 for 30d). |
| GET  | `/admin/stats/overview` | Dashboard counters **read from `wp_sow_daily_stats`**: users total/active/banned (current-state `COUNT`), conversions today + delta, pending payouts count + total, fraud alerts today. |
| GET  | `/admin/campaigns` | Campaign list from `wp_sow_campaign_daily_stats`: name, network, type, totals for the selected range, latest-day H/M/L indicator per metric. Sortable, paginated, searchable. |
| GET  | `/admin/campaigns/{network}/{campaign_id}/stats` | `?days=30&metric=clicks\|reward_usd\|payout_usd` → daily datatable rows `{day, clicks, conversions, chargebacks, reward_usd, payout_usd, indicator}` + sparkline series + H/M/L indicator per day. |
| GET  | `/admin/tickets` | Ticket queue: `?status=open\|in_review\|resolved_granted\|resolved_rejected\|closed&user_id=&page` — with category, subject, age, claimed amount, related network/campaign. |
| GET  | `/admin/tickets/{id}` | Full ticket context: message + attachments-free context block, the claimed `wp_sow_transactions` row, the user's click history for that campaign (from `wp_sow_offer_impressions`), the user's fraud snapshot (devices, IPs, VPN flags, prior granted tickets) — everything the admin needs to decide. |
| POST | `/admin/tickets/{id}/review` | Move `open → in_review` (signals another admin is handling it). |
| POST | `/admin/tickets/{id}/grant-reward` | `{amount_usd, response}` — resolves as `resolved_granted` via `TicketService::resolveAsGranted()` (§5.16): creates the adjustment transaction, credits the user, emails them. |
| POST | `/admin/tickets/{id}/reject` | `{response}` (required) — resolves as `resolved_rejected`; no money moves. |
| POST | `/admin/tickets/{id}/close` | Close without resolution (duplicate/spam), optional response. |
| GET  | `/admin/shoutbox` | Moderation feed: `?before=<id>&include_hidden=1` — messages with sender email + user_id link, hidden flag + who hid it; filter by user. |
| POST | `/admin/shoutbox/{id}/hide` | Hide a message from the user feed (reversible; writes `audit_log`). |
| POST | `/admin/shoutbox/{id}/unhide` | Restore a hidden message. |
| POST | `/admin/users/{id}/mute-shoutbox` | `{days}` (1–365) — sets `wp_sow_users.shoutbox_muted_until`; 0 lifts the mute. Writes `audit_log` + `fraud_event('shoutbox_muted')`. |
| GET  | `/admin/shoutbox/settings` | Current thresholds: `shoutbox_enabled`, `shoutbox_min_days`, `shoutbox_min_lifetime_earned_usd`, `shoutbox_rate_per_hour`, `shoutbox_max_length`, profanity list. |
| PUT  | `/admin/shoutbox/settings` | Update the thresholds (validated: min_days 0–365, min_earnings ≥ 0, rate 1–100, length 1–500). |
| GET  | `/admin/transactions` | All transactions with filters. |
| POST | `/admin/transactions/{id}/reverse` | Manual reversal (creates `chargeback` row + audit log). |
| GET  | `/admin/payouts` | Payout queue. |
| POST | `/admin/payouts/{id}/approve` | Approve a payout request. |
| POST | `/admin/payouts/{id}/reject` | Reject with reason. |
| POST | `/admin/payouts/{id}/mark-paid` | Mark paid (PayPal batch id, manual crypto tx hash, or assigned gift card code). |
| POST | `/admin/payouts/paypal-export` | Generates a PayPal Payouts API CSV / batch file. |
| GET  | `/admin/gift-cards` | Available gift card codes per brand. |
| POST | `/admin/gift-cards/import` | Bulk upload gift card codes (CSV). |
| GET  | `/admin/fraud/rules` | Rules list. |
| POST | `/admin/fraud/rules` | Create rule. |
| PUT  | `/admin/fraud/rules/{id}` | Update rule. |
| GET  | `/admin/fraud/events` | Fraud event log with filters. |
| GET  | `/admin/fraud/whitelist-ips` | Cached postback IPs per network + last refresh date. |
| POST | `/admin/fraud/refresh-whitelist` | Force-refresh the IP whitelist for one (`?network=`) or all networks. |
| GET  | `/admin/networks` | List all registered adapters: code, display name, integration mode, is_enabled, is_configured, per-network reward share, last postback received, last error. |
| GET  | `/admin/networks/{code}` | Per-network settings (credentials masked), postback URL (read-only, for copy/paste), IP whitelist, integration mode, status. |
| PUT  | `/admin/networks/{code}` | Update per-network settings: enable/disable, credentials, reward share %, profiling hash (survey_api mode only), app id / offerwall id (iframe mode only). |
| POST | `/admin/networks/{code}/test-postback` | Send a synthetic postback from the admin's IP for dry-run validation (writes no transaction). |
| GET  | `/admin/networks/{code}/whitelist-ips` | Cached postback IPs for that network. |
| POST | `/admin/networks/{code}/refresh-whitelist` | Force-refresh that network's IP whitelist. |

### 6.3 Public postback routes (one per enabled network)

A single `PostbackController::dispatch($hash)` routes to the provider whose `provider_hash` matches. Each provider has its own hash-based endpoint so the admin can paste a network-specific URL into each network's dashboard, and so the endpoint can't be guessed by provider code name.

| Method | Path | Source | Verification |
| --- | --- | --- | --- |
| GET/POST | `/postback/ayet12` | ayeT-Studios servers | IP whitelist (no HMAC) — `ayet12` is the provider hash for `code='ayetstudios'` |
| GET/POST | `/postback/<hash>` | PrimeEarn servers | IP whitelist + PrimeEarn `{hash}` HMAC |
| GET/POST | `/postback/<hash>` | TimeWall servers | IP whitelist + TimeWall `{hash}` HMAC with placement secret |
| GET/POST | `/postback/<hash>` | Any registered provider | Adapter's `verifyPostbackSignature()` |

The `<hash>` in each row is the provider's unique 6-char `wp_sow_providers.provider_hash` (§5.12); the actual value is random per install, shown in the admin Networks page.

### 6.4 Auth & permission model

* The SPA sends `Authorization: Bearer <token>` for every user route. The token is the raw session token; we hash it on the server and look it up in `wp_sow_user_sessions`.
* Admin routes use the standard WP REST nonce/cookie auth — the admin SPA is mounted inside `/wp-admin/` and uses `wp.apiFetch` with `X-WP-Nonce`.
* The `/postback/<provider_hash>` routes are **anonymous** (no WP auth) but IP-restricted to each provider's whitelist and unguessable by design (6-char random hash, §5.12).

---

## 7. Authentication & session flow

### 7.1 Registration

```
SPA POST /auth/register
  ├─ email, password, fingerprint{ua, screen, tz, canvas, client_hints}, language
  ▼
AuthService::register()
  ├─ normalize email (lowercase, trim)
  ├─ check uniqueness against wp_sow_users.email_normalized
  ├─ run FraudService::evaluate('signup', {...}) — see §8
  │     ├─ duplicate fingerprint check across users
  │     ├─ duplicate IP check (cooldown 30 days)
  │     ├─ VPN/proxy lookup (cached)
  │     └─ if BLOCK → reply 403, write fraud_event, do not create user
  ├─ hash password with password_hash($pwd, PASSWORD_ARGON2ID)
  ├─ INSERT wp_sow_users (external_identifier = ExternalIdentifier::forUser($newUser), …)
  ├─ INSERT wp_sow_user_devices (fingerprint_hash, ip, ip_country, ip_is_vpn, …, is_first_device=1)
  ├─ INSERT wp_sow_user_sessions (token_hash, expires_at = now+30d)
  └─ return raw token + minimal user object
```

### 7.2 Login

```
SPA POST /auth/login
  ├─ email, password, fingerprint
  ▼
AuthService::login()
  ├─ lookup user by email_normalized, status='active'
  ├─ password_verify + rehash on algo upgrade
  ├─ FraudService::evaluate('login', {...})
  │     ├─ new device? INSERT wp_sow_user_devices
  │     ├─ new IP for this user? log event
  │     └─ if BLOCK → reply 403, write fraud_event
  ├─ INSERT wp_sow_user_sessions
  └─ UPDATE wp_sow_users.last_login_at
```

### 7.3 Session token handling

* Token = 32 bytes from `random_bytes()` → hex string (64 chars).
* Stored as `hash('sha256', $token)` in `wp_sow_user_sessions.token_hash`.
* Sent to the browser only once on login/register. The SPA stores it in `sessionStorage` (so it dies when the tab closes) — admins can opt into `localStorage`-based “remember me” via a settings flag (default off).
* `expires_at` defaults to 30 days; sliding, refreshed on every authenticated call by `AuthMiddleware`.
* Logout revokes the session row (`revoked_at = NOW()`).

### 7.4 Auth middleware (sketch)

```php
final class AuthMiddleware {
    public function authenticate(\WP_REST_Request $req): \WP_Error|\WP_User|null {
        $hdr = $req->get_header('authorization');
        if (!preg_match('#^Bearer\s+([a-f0-9]{64})$#i', (string)$hdr, $m)) {
            return null; // anonymous
        }
        $tokenHash = hash('sha256', $m[1]);
        $sess = (new SessionRepository())->findActiveByToken($tokenHash);
        if (!$sess || $sess->isExpired()) {
            return new \WP_Error('sow_unauthorized', 'Session expired', ['status' => 401]);
        }
        $user = (new UserRepository())->findById($sess->user_id);
        if (!$user || $user->status !== 'active') {
            return new \WP_Error('sow_forbidden', 'Account not active', ['status' => 403]);
        }
        (new SessionRepository())->touch($sess->id);
        $req->set_param('sow_user', $user);
        $req->set_param('sow_session', $sess);
        return null; // continue
    }
}
```

---

## 8. Device fingerprinting & fraud prevention

The plugin implements **four layers** of fraud prevention per the chosen scope.

### 8.1 Layer 1 — Device + IP log

On every signup and login the SPA sends `fingerprint`:

```js
{
  ua: navigator.userAgent,
  screen: `${screen.width}x${screen.height}x${screen.colorDepth}`,
  tz: Intl.DateTimeFormat().resolvedOptions().timeZone,
  language: navigator.languages.join(','),
  canvas: '<sha256 of canvas-rendered string>',
  clientHints: navigator.userAgentData ? await navigator.userAgentData.getHighEntropyValues([...]) : null,
}
```

The backend computes:

```php
$fingerprintHash = hash('sha256', json_encode([
  'ua'         => $fp['ua'],
  'screen'     => $fp['screen'],
  'tz'         => $fp['tz'],
  'canvas'     => $fp['canvas'],
  'brands'     => $fp['client_hints']['brands'] ?? [],
  'platform'   => $fp['client_hints']['platform'] ?? '',
  'model'      => $fp['client_hints']['model'] ?? '',
]));
```

* Compare `fingerprint_hash` across `wp_sow_user_devices`: if it already exists for a **different** user within a 30-day cooldown window, log `duplicate_fp` and block the signup.
* Compare `ip` across `wp_sow_user_devices` for different users within 30 days: log `duplicate_ip`, but **soft-block** (allow signup, queue for manual review) — same household NAT is common.

### 8.2 Layer 2 — VPN / proxy detection

On every signup we call a free IP reputation API:

* Primary: `https://ipapi.co/<ip>/json/` — returns `country`, `region`, `asn`, `org`. We treat ASNs containing `hosting`, `vpn`, `datacenter`, `ovh`, `digitalocean`, `amazon` as VPN.
* Cache result in `wp_sow_user_devices.ip_is_vpn` and in a `wp_sow_ip_reputation` cache (transient, 30 days).
* On VPN: log `vpn_detected`, **block the signup** unless the user solves a Google reCAPTCHA v3 (admin-configurable threshold 0.7).

Admin can override per-country: VPN block can be disabled for selected countries (default: enforce everywhere).

### 8.3 Layer 3 — Velocity limits

Per-user rolling limits enforced in `FraudService::evaluate('postback')` and `FraudService::evaluate('payout')`:

| Scope | Metric | Default | Admin-configurable |
| --- | --- | --- | --- |
| signup | signups per IP per hour | 3 | yes |
| login | distinct devices per user per 24h | 5 | yes |
| survey opens | per user per hour | 20 | yes |
| survey opens | per user per day | 100 | yes |
| pending USD | per user per day | 50 | yes |
| pending USD | per user lifetime | 200 (triggers manual review) | yes |
| payout requests | per user per 24h | 1 | yes |
| payout amount | per request | min $5, max $250 | yes |
| support tickets | per user per 24h | 3 | yes |
| support tickets | per user per campaign per 24h | 1 | yes |
| shoutbox messages | per user per hour | 10 | yes |

Violations create a `velocity_breach` `fraud_event` and:
* Hard-block the action if `severity = critical`.
* Queue for manual review if `severity = warning`.

### 8.4 Layer 4 — Admin rules engine

`wp_sow_fraud_rules.expression` is a JSON expression tree:

```json
{
  "and": [
    {"field": "country_code", "op": "==", "value": "RU"},
    {"or": [
      {"field": "ip_is_vpn", "op": "==", "value": true},
      {"field": "user.lifetime_earned", "op": ">", "value": 100}
    ]}
  ]
}
```

Supported operators: `==`, `!=`, `>`, `<`, `in`, `not_in`, `contains`.
Supported actions: `block`, `flag`, `review`, `void`.
Supported scopes: `signup`, `login`, `postback`, `payout`.

Evaluation is short-circuited. Every match writes a `rule_match` `fraud_event` with `rule_id` and the matched expression snapshot.

### 8.5 Postback fraud handling

On every incoming postback we additionally cross-check:

* `device_uuid` and `advertising_id` from the postback against `wp_sow_user_devices` for the user — if the device isn’t one we logged, log `unexpected_device` and **hold** the credit (status `pending`, requires admin review).
* Velocity: if the user has > $X pending in the last hour, hold the credit.
* Chargeback: immediately decrement `balance` (or `pending_balance` if not yet confirmed) and write a `chargeback` transaction referencing the original `network_transaction_id` (with `r-` prefix).

---

## 9. Network adapter layer

```php
interface NetworkAdapterInterface {
    public function getAdslot(): int;
    public function getNetworkCode(): string;                       // 'ayetstudios'
    public function getSurveyList(SurveyRequest $req): SurveyListResponse;
    public function validateProfileHash(array $profileParams, string $hash): bool;
    public function normalizePostback(array $raw): NormalizedPostback;
    public function getPostbackWhitelistIps(): array;
}
```

### 9.1 AyetstudiosAdapter (skeleton)

```php
final class AyetstudiosAdapter implements NetworkAdapterInterface {
    public function __construct(
        private readonly HttpClient $http,
        private readonly SettingsRepository $settings,
    ) {}

    public function getNetworkCode(): string { return 'ayetstudios'; }

    public function getSurveyList(SurveyRequest $req): SurveyListResponse {
        $url = 'https://www.ayetstudios.com/surveys/surveywall_api/' . $req->adslotId;
        $params = [
            'external_identifier' => $req->externalIdentifier,
            'ip'                  => $req->ip,
            'language'            => $req->language,
            'user_agent'          => $req->userAgent,
            'num_surveys'         => $req->numSurveys ?? 20,
            'survey_sorting'      => $req->sort ?? 'cr',
        ];
        if ($req->clientHints)    $params['client_hints'] = $req->clientHints;
        if ($req->targeting)      $params['targeting']    = $req->targeting;
        if ($req->minimumPayout)  $params['minimum_payout'] = $req->minimumPayout;
        foreach ($req->profileAnswers as $qid => $answer) {
            $params['q' . $qid] = $answer;
        }
        if (!empty($req->profileAnswers)) {
            $params['hash'] = $this->signProfile($params);
        }
        // custom_1..5
        if ($req->deviceId) $params['custom_1'] = (string)$req->deviceId;

        ksort($params); // ayetstudios signs sorted params excluding hash
        $resp = $this->http->get($url, $params);
        return SurveyListResponse::fromApiResponse($resp);
    }

    private function signProfile(array $params): string {
        unset($params['hash']);
        ksort($params);
        return hash_hmac(
            'sha256',
            http_build_query($params),
            $this->settings->get('ayetstudios_profiling_data_validation_hash')
        );
    }

    public function validateProfileHash(array $params, string $hash): bool {
        return hash_equals($this->signProfile($params), $hash);
    }

    public function normalizePostback(array $raw): NormalizedPostback {
        return new NormalizedPostback(
            networkTransactionId: $raw['transaction_id'] ?? '',
            externalIdentifier:   $raw['external_identifier'] ?? '',
            payoutUsd:            (float)($raw['payout_usd'] ?? 0),
            currencyAmount:       (float)($raw['currency_amount'] ?? 0),
            currencyIdentifier:   $raw['currency_identifier'] ?? '',
            isChargeback:         (int)($raw['is_chargeback'] ?? 0) === 1,
            chargebackReason:     $raw['chargeback_reason'] ?? null,
            callbackType:         $raw['callback_type'] ?? 'survey',
            callbackTs:           (int)($raw['callback_ts'] ?? time()),
            offerId:              (int)($raw['offer_id'] ?? 0),
            offerName:            $raw['offer_name'] ?? '',
            adslotId:             (int)($raw['adslot_id'] ?? 0),
            deviceUuid:           $raw['device_uuid'] ?? null,
            advertisingId:        $raw['advertising_id'] ?? null,
            ip:                   $raw['ip'] ?? '0.0.0.0',
            custom1:              $raw['custom_1'] ?? null,  // our user_device_id
            raw:                  $raw,
        );
    }

    public function getPostbackWhitelistIps(): array {
        // From options cache, refreshed weekly by wp-cron.
        return get_option('sow_ayetstudios_ip_whitelist', [
            '51.79.101.241', '158.69.185.134', '158.69.185.154',
            '35.165.166.40', '35.166.159.131', '52.40.3.140',
        ]);
    }
}
```

Note (see §5.12): the IP whitelist, the adapter's credentials, and the adapter's enabled state all live in the `wp_sow_providers` table, not in `wp_options`. The adapter's `getPostbackWhitelistIps()` reads `wp_sow_providers.ip_whitelist` for its own `code` (falling back to the hard-coded defaults above until the first whitelist refresh cron runs).

### 9.2 Multiple networks running at the same time

The plugin is designed for **several networks to be live simultaneously**, not a single active one. Each registered adapter can be enabled/disabled independently in the admin *Networks* page (see §14.4). The user-facing `/surveys` page then merges cards from every enabled `survey_api`-mode adapter (e.g. ayetstudios) plus one card per enabled `iframe`-mode adapter (e.g. PrimeEarn, TimeWall). Each network owns its own postback endpoint, its own IP whitelist, and its own per-network `external_identifier` derivation, so a leak on one network cannot be used to correlate or impersonate users on another.

**Adapter integration modes**

| Mode | Example networks | Inventory fetch | Targeting | How the user sees offers | How we receive conversions |
| --- | --- | --- | --- | --- | --- |
| `survey_api` | ayeT-Studios Surveywall | per-user, real-time | network does it | Server-side proxy returns a JSON list; SPA renders native cards | Postback `{callback_type=survey}` |
| `offerwall_api` | ayeT-Studios Offerwall | per-user, real-time, cached 60s | network does it | Server-side proxy returns a JSON list; SPA renders native cards (with CPE task breakdown) | Postback `{callback_type=conversion\|installation\|optional\|iap\|iaa}` |
| `static_api` | ayeT-Studios Static | cron-fetched catalog (every 10 min, admin-configurable) | **we do it** (see §10.5.4) | Cards rendered from the cached `wp_sow_offers` table, filtered to the user's country + device + age + gender | Postback `{callback_type=conversion\|survey}` |
| `iframe` | PrimeEarn, TimeWall | n/a | n/a | One card per network; click opens the network's hosted offerwall URL in an iframe/new tab | Postback from the network when the user redeems |
| `redirect` | (reserved for future networks that just give a URL the user opens in a new tab) | n/a | n/a | Same as iframe but without embedding | Same as iframe |

**`NetworkAdapterInterface` (extended)**

```php
interface NetworkAdapterInterface {
    public function getNetworkCode(): string;                       // 'ayetstudios' | 'primeearn' | 'timewall' | ...
    public function getIntegrationMode(): string;                   // 'survey_api' | 'offerwall_api' | 'static_api' | 'iframe' | 'redirect'
    public function getDisplayName(): string;                      // 'ayeT-Studios Surveywall'
    public function getAdminSettingsSchema(): array;               // fields the admin Networks page renders

    // survey_api mode
    public function getSurveyList(SurveyRequest $req): SurveyListResponse;
    public function validateProfileHash(array $p, string $h): bool;

    // offerwall_api mode (per-user, real-time)
    public function getOfferList(User $user, OfferListRequest $req): OfferListResponse;

    // static_api mode (catalog fetch; parser maps the network response into the canonical OfferRow[] shape)
    public function fetchOfferCatalog(): array;                    // returns OfferRow[] ready for upsert into wp_sow_offers
    public function getCatalogRefreshIntervalSec(): int;            // default 600 (10 min); admin-configurable, min 300

    // iframe / redirect mode
    public function buildOfferwallUrl(User $user, array $opts = []): string;

    // both modes
    public function normalizePostback(array $raw): NormalizedPostback;
    public function verifyPostbackSignature(array $raw, array $settings): bool; // per-network hash check
    public function getPostbackWhitelistIps(): array;
    public function getPostbackEndpoint(): string;                 // '/postback/<provider_hash>' e.g. '/postback/ayet12'

    // postback mapping (default; admin can override per provider via wp_sow_providers.postback_param_map, see §11.6)
    public function getDefaultPostbackMap(): ?array;              // null = the map is fully admin-defined
}
```

**`external_identifier` derivation (single format for every network)**

Every adapter uses the same canonical format defined in §2.2: `ExternalIdentifier::forUser($user)` returns `<prefix>-<user_id>`, e.g. `sowpl-4287`. The same string is sent to ayetstudios (as `external_identifier=` on the survey/offer request), to PrimeEarn (as `?uuid=`), to TimeWall (as `?uid=`), and to any future network. Lookup on postback uses `ExternalIdentifier::parse($extId)`.

```php
// survey_api / offerwall_api / static_api modes (server-side request body)
$params['external_identifier'] = ExternalIdentifier::forUser($user);

// iframe / redirect modes (URL the browser opens)
public function buildOfferwallUrl(User $user, array $opts): string {
    $extId = ExternalIdentifier::forUser($user);     // 'sowpl-4287'
    return $this->baseUrl . '?app=' . $this->appId . '&uuid=' . urlencode($extId);
}
```

No per-network secret, no HMAC, no lookup table. The admin-defined 5-char prefix (§14.1) is the only namespacing we need for v1; if a future network disallows custom id formats we add a per-network fallback at that point.

**Adding a new network later**

1. Create `includes/Network/<Name>Adapter.php` implementing `NetworkAdapterInterface` (pick the right `getIntegrationMode()`).
2. Register it via `add_filter('simpleofferwall_networks', fn($n) => $n['<code>'] = [<Name>Adapter::class, 'display_name' => '...'])`.
3. The admin *Networks* page (§14.4) automatically shows it; the admin enables it, fills in the per-network credentials, copies the per-network postback URL into the network's dashboard, and (optionally) sets a per-network reward share %.

---

## 10. Survey fetch & profiling flow (server-side proxy)

The SPA never calls ayetstudios directly. All survey requests go through our REST endpoint `/surveys`, which lets us:

* Keep the user’s `external_identifier` secret from the browser.
* Inject profiling answers from `wp_sow_user_profile_answers`.
* Sign the request server-side with the Profiling Data Validation Hash.
* Cache responses for 60 seconds per (user, adslot, sort) to limit upstream calls.
* Log a `shown` row in `wp_sow_surveys` for every survey displayed.

### 10.1 Request flow

```
SPA GET /surveys?sort=cr&min_payout=0.44&num=20
  ▼
SurveysController::list()
  ├─ require auth (sow_user)
  ├─ load user.profile_answers (if profile_completed_at null, redirect SPA to /profile first)
  ├─ build SurveyRequest{ adslotId, externalIdentifier = ExternalIdentifier::forUser($user), ip = client_ip,
  │     language=Accept-Language, userAgent=client UA, clientHints=header X-Client-Hints,
  │     profileAnswers={q5:'1995-05-31', q6:20500, q7:8}, custom_1=device_id }
  ├─ SurveyService::list($user, $req)
  │     ├─ check 60s transient cache sow_surveys_<user>_<hash>
  │     ├─ $adapter->getSurveyList($req)
  │     ├─ foreach survey: upsert wp_sow_surveys (status='shown', shown_at=now)
  │     └─ return normalized list
  └─ JSON
```

### 10.2 Profiling questions

On first visit, the SPA calls `GET /me/profile-questions`. The plugin returns the cached list of `survey_profilers` for the active adslot. The list is refreshed weekly via `wp-cron` by calling the ayetstudios dashboard API (or, when not available, by an admin-pasted JSON).

The SPA renders a multi-step form (one question per screen, with progress bar). On submit, the SPA `POST /me/profile-answers`. The backend:

1. Validates each answer against the question kind.
2. Persists to `wp_sow_user_profile_answers`.
3. Sets `wp_sow_users.profile_completed_at = NOW()`.
4. **Optionally** makes a dry-run `getSurveyList` call to verify the hash matches and `profiler.missing_profiler_qualifications == 0` — if not, surfaces the missing question ids to the SPA.

### 10.3 Survey-open flow

When the user clicks a survey card, the SPA `POST /surveys/{id}/open` and then redirects to the returned `redirect_url`. The backend:

1. Updates `wp_sow_surveys.opened_at = NOW()`.
2. Logs a `survey_opened` fraud_event (used by velocity rules).
3. Returns the original `survey.url` (the ayetstudios URL already carries our `external_identifier` so the postback can route back to us).

### 10.5 Offer catalog (static_api + offerwall_api) and user targeting

This section covers the full flow for offer-mode networks. It applies to every adapter whose `getIntegrationMode()` returns `static_api` or `offerwall_api`. The first concrete implementation is the ayetstudios Offerwall API (`/offers/offerwall_api/{adslot}`) and the ayetstudios Static API (`/offers/get/{adslot}?apiKey=...`).

#### 10.5.1 Canonical offer schema (modelled on ayeT-Studios offerwall_api CPE offer)

The canonical schema is the union of every network's offer object, modelled on the ayeT-Studios offerwall_api CPE offer response (the richest). Each adapter's parser (§10.5.2) maps the network's response fields into this shape; any field a given network doesn't provide is left `NULL`. This schema is what gets written into `wp_sow_offers` (§5.13).

```json
{
  "id": 61,
  "store_id": "",
  "landing_page": "https://www.external-campaign.com/redirect?sub1={click_id}",
  "icon": "https://d1vurj8zt1ctkj.cloudfront.net/custom_icon/5e8f02f3f11bf-61.png",
  "icon_large": "",
  "video_url": "",
  "video_url_vp9": "",
  "screenshots": ["https://lh3.googleusercontent.com/screen1.png"],
  "name": "Engagement Test Campaign",
  "description": "Earn 697 Coins by completing the following task:",
  "tags": {"tab": "tasks", "tasks": ["install"], "categories": ["games_racing","games"]},
  "platform": "web",
  "platforms": ["android","ios"],
  "devices": ["phone","tablet"],
  "category": "incent",
  "conversion_type": "cpe",
  "conversion_time": 300,
  "max_conversion_time": 17340,
  "payout": 697,
  "payout_base": 697,
  "payout_name": "697 Coins",
  "payout_usd": null,
  "currency_amount": null,
  "currency_name": "Coins",
  "epc": null,
  "rating": "4.5",
  "button_text": "+697",
  "countries": [],
  "state_targeting": null,
  "min_android_version": null,
  "max_android_version": null,
  "min_ios_version": null,
  "max_ios_version": null,
  "browser_requirements": [],
  "devices_whitelist": [],
  "devices_blacklist": [],
  "daily_cap": null,
  "require_reservation": true,
  "has_installation_callback": true,
  "payment_required": false,
  "offer_owner": 0,
  "score": 0,
  "priority": 0,
  "offer_complexity": "",
  "offer_status": "new",
  "offer_status_days_left": null,
  "start_date": "2020-04-09 00:00:00",
  "end_date": "2025-04-09 00:00:00",
  "created_at": "2020-04-09 12:53:57",
  "tracking_link": "https://www.ayetstudios.com/s2s/go/.../61/100000085/...?pub_id=P-1&sub_id_int=P-10&adslot_id=20",
  "impression_url": "https://www.ayetstudios.com/offers/shown/...?external_identifier=YOUR_VALUE",
  "support_url": "https://support.ayet.io/offers/61?externalIdentifier=EXTERNAL-IDENT-001&placementId=458",
  "introduction": null,
  "rules_requirements": null,
  "conversion_instructions_short": "Genieße dieses großartige Spiel und erhalte mehrere Belohnungen",
  "conversion_instructions_long": "<div> ... </div>",
  "i18n": {"en": {...}, "de": {...}},
  "cpe_instructions": [
    {"name":"Register", "uuid":"dff19bdd-...", "event_name":"ev_reg001",
     "payout_base":56, "payout":56, "multi_limit":1, "currency":"Coins",
     "completed":false, "type":"normal", "bonus_task":false,
     "status":"available", "remaining_time":null, "max_conversion_time":null},
    ...
  ],
  "cpe_total_rewards_currency_name": "Coins",
  "cpe_progressbar_percentage": "5",
  "tasks": null,
  "kpi": {"arpu_d1":null,"arpu_d7":null,...},
  "raw_payload": { /* full upstream offer object, for audit / future fields */ }
}
```

Field-by-field mapping (network field → canonical field) is in the parser section below.

#### 10.5.2 Per-adapter parsers

Each `static_api` / `offerwall_api` adapter ships its own parser that converts the network's raw response into the canonical `OfferRow[]` shape. The parser is a pure function, no DB access, no I/O — easy to unit test with canned fixtures.

```php
interface OfferParserInterface {
    /**
     * @param array $rawOffer  one offer object from the network's response
     * @param int   $adslotId   the adslot the request was made for
     * @return OfferRow          the canonical row ready for upsert into wp_sow_offers
     */
    public function parseOffer(array $rawOffer, int $adslotId): OfferRow;
}
```

**AyetstudiosOfferwallApiParser** (for `/offers/offerwall_api/{adslot}`)

Every field is taken verbatim from the upstream offer object. Fields the offerwall_api doesn't return are NULL.

| Canonical field | Upstream field | Notes |
| --- | --- | --- |
| `network` | 'ayetstudios' | hardcoded |
| `network_offer_id` | `id` | |
| `adslot_id` | request's adslot id | |
| `name`, `description`, `icon`, `icon_large`, `video_url`, `video_url_vp9`, `screenshots` | same | |
| `landing_page` | `landing_page` | |
| `category` | `category` | |
| `conversion_type` | `conversion_type` | cpi\|cpe\|cpa\|... |
| `conversion_time`, `max_conversion_time` | same | |
| `payout`, `payout_base`, `payout_name` | same | virtual currency |
| `payout_usd`, `currency_amount` | NULL | offerwall_api doesn't return USD |
| `currency_name` | `cpe_total_rewards_currency_name` \|\| first task's `currency` | |
| `epc` | `epc` | |
| `rating`, `button_text` | same | |
| `platform` | `platform` | scalar |
| `platforms`, `devices` | same | arrays |
| `countries`, `state_targeting` | same | offerwall_api returns these but the call is already targeted per-user, so this is informational |
| `min/max_android_version`, `min/max_ios_version`, `browser_requirements`, `devices_whitelist`, `devices_blacklist` | same | |
| `daily_cap` | NULL | not returned by offerwall_api |
| `require_reservation`, `has_installation_callback`, `payment_required` | same | |
| `offer_owner`, `score`, `priority`, `offer_complexity` | same | |
| `offer_status`, `offer_status_days_left` | same | |
| `start_date`, `end_date`, `created_at` | same | |
| `tracking_link_tpl` | `tracking_link` | stored verbatim (offerwall_api links don't contain `{external_identifier}`; the user's id is already in the URL when we proxy the request) |
| `impression_url`, `support_url` | same | |
| `i18n`, `tags` | same | |
| `cpe_instructions`, `cpe_total_rewards_currency_name`, `cpe_progressbar_percentage` | same | |
| `tasks` | NULL | offerwall_api uses cpe_instructions, not tasks |
| `kpi` | same | |
| `raw_payload` | full upstream offer | for audit |

**AyetstudiosStaticApiParser** (for `/offers/get/{adslot}?apiKey=...`)

Static_api returns the same fields as offerwall_api **plus** USD-side fields and `tasks` for CPE; it omits some per-user fields (`cpe_instructions` with `completed`/`status`).

| Canonical field | Upstream field | Notes |
| --- | --- | --- |
| `payout_usd` | `payout_usd` | the network's USD payout |
| `currency_amount` | `currency_amount` | the virtual currency amount shown to the user |
| `reward_usd` | computed at refresh time | `payout_usd * reward_share_pct / 100` |
| `daily_cap` | `daily_cap` | |
| `introduction`, `rules_requirements` | same | static_api returns these; offerwall_api doesn't |
| `i18n` | `i18n` | static_api returns a richer per-language object |
| `tasks` | `tasks` | static_api's CPE task breakdown (different shape from cpe_instructions) |
| `cpe_instructions` | NULL | static_api doesn't return this; the SPA renders CPE tasks from `tasks` instead |
| `tracking_link_tpl` | `tracking_link` | static_api links contain a literal `{external_identifier}` placeholder; we substitute at click time (§10.5.5) |
| `payout`, `payout_base`, `payout_name`, `button_text` | NULL | static_api doesn't return virtual-currency-side fields |
| `offer_status`, `offer_status_days_left`, `priority`, `require_reservation` | NULL | not returned by static_api |
| All other common fields | same as offerwall_api | |

**Adding a new offer-mode network later**

Write `<Network>OfferParser` implementing `OfferParserInterface`, register it via `add_filter('simpleofferwall_offer_parsers', fn($p) => $p['<network>'] = <ParserClass>::class)`. The cron job (§10.5.3) picks it up automatically.

#### 10.5.3 Catalog refresh (cron-driven, for `static_api` networks)

For each enabled + configured `static_api` provider, `wp-cron` runs `sow_refresh_offers` (a single job that iterates providers) and refreshes each provider's catalog every `catalog_refresh_interval_sec` seconds (default 600, admin-configurable, min 300).

```
Cron: sow_refresh_offers (iterates wp_sow_providers WHERE integration_mode='static_api' AND is_enabled=1 AND is_configured=1)
  ▼
OfferCatalogService::refresh($network)
  ├─ adapter = NetworkRegistry::get($network)              // from wp_sow_providers row (§5.12)
  ├─ rawOffers = adapter->fetchOfferCatalog()             // GET /offers/get/{adslot}?apiKey=...
  ├─ parser   = OfferParserRegistry::get($network)
  ├─ rows     = array_map(fn($r) => $parser->parseOffer($r, $adslotId), $rawOffers)
  ├─ rewardShare = provider->reward_share_pct ?? global default          // from wp_sow_providers
  ├─ foreach rows: row.reward_usd = row.payout_usd * rewardShare / 100
  ├─ OfferRepository::upsertMany($rows)                  // INSERT ... ON DUPLICATE KEY UPDATE; uses uniq(network, network_offer_id)
  ├─ OfferRepository::markGoneAsExpired($network, $adslotId, $seenIds)  // any row in our table not in this response → offer_status='expired'
  └─ ProviderRepository::updateRefreshState($network, [   // writes to wp_sow_providers, not wp_options
        'last_refresh_at' => now(), 'last_refresh_count' => count($rows), 'last_error' => null,
      ])
```

A separate daily cron `sow_expire_old_offers` marks offers whose `end_date` has passed as `ended`, and hard-deletes offers whose `last_refreshed_at` is older than 14 days (admin-configurable).

#### 10.5.4 User-targeting matcher (for `static_api` offers)

`GET /offers` returns offers from every enabled `static_api` network, filtered to the user's context. All matching happens in PHP — JSON columns don't index well, and the catalog is small enough (a few thousand rows) that a linear scan per request is fine. If the catalog grows beyond ~50k active offers we add a denormalized targeting index table; out of scope for v1.

```
GET /offers?category=&conversion_type=&sort=epc&num=20
  ▼
OffersController::list()
  ├─ require auth (sow_user)
  ├─ resolve user context:
  │     ├─ country = user.country_code ?? GeoIp::country($req->ip)
  │     ├─ state   = user.state ?? null
  │     ├─ platform  = DeviceDetector::platform($req->userAgent, $req->clientHints)   // android|ios|desktop|web
  │     ├─ device    = DeviceDetector::deviceType(...)                                  // phone|tablet
  │     ├─ osVer    = DeviceDetector::osVersion(...)
  │     ├─ browser  = DeviceDetector::browser(...)
  │     ├─ make     = $req->clientHints['model'] ? DeviceDetector::makeFromHints(...) : null
  │     ├─ model    = $req->clientHints['model'] ?? null
  │     ├─ age      = user.profile_age    // optional
  │     └─ gender   = user.profile_gender // optional
  ├─ OfferService::listForUser($user, $req)
  │     ├─ offers = OfferRepository::findActiveForNetworks(enabled_static_api_networks)
  │     ├─ filter:
  │     │     matchesCountry(o, country)      // [] → all; else in_array(country, o.countries)
  │     │     matchesState(o, state)          // null → all; else in_array(state, o.state_targeting)
  │     │     matchesPlatform(o, platform)    // [] → all; else in_array(platform, o.platforms)
  │     │     matchesDevice(o, device)        // [] → all; else in_array(device, o.devices)
  │     │     matchesOsVersion(o, osVer)       // null → all; else version_in_range(osVer, min, max)
  │     │     matchesBrowser(o, browser)      // [] → all; else match browser name + version range
  │     │     matchesDeviceList(o, make, model) // whitelist/blacklist check
  │     │     notAlreadyOpened(o, user.id)      // exclude offers where wp_sow_offer_impressions has 'clicked' for this user
  │     │     notCappedToday(o)                 // count today's 'clicked' events for this offer_id; if >= daily_cap, hide
  │     │     matchesAdminOverrides(o, user)    // admin can hide entire categories or conversion_types per user/country
  │     ├─ sort by req.sort (epc|payout_usd|reward_usd|conversion_time|rating) — default epc
  │     └─ limit to req.num (default 20, max 100)
  └─ JSON { offers: [...], filters: {...} }
```

For `offerwall_api` networks, no catalog is stored — the adapter's `getOfferList()` is called per-user, real-time, cached 60s per (user, network, sort), exactly like the surveywall flow in §10.1. The response is normalised into the same canonical shape and returned alongside the static_api offers, but never written to `wp_sow_offers` (the per-user personalisation means caching the catalog would be wrong).

The SPA renders offers from both sources in a single "Offers" section, with a small badge per card showing the source network.

#### 10.5.5 Offer-click flow (substitute `{external_identifier}`, append `custom_1..5`)

When the user clicks an offer card, the SPA calls `POST /offers/{id}/open`. The backend:

```php
public function open(int $offerId, User $user): array {
    $offer = OfferRepository::findById($offerId);
    if (!$offer || $offer->offer_status !== 'active') {
        throw new NotFound('offer not active');
    }
    $extId = ExternalIdentifier::forUser($user);     // 'sowpl-4287'
    $url = $offer->tracking_link_tpl;
    if (str_contains($url, '{external_identifier}')) {
        $url = str_replace('{external_identifier}', urlencode($extId), $url);   // static_api links
    } else {
        $url .= (str_contains($url, '?') ? '&' : '?') . 'external_identifier=' . urlencode($extId);  // offerwall_api links
    }
    // append our own custom_1..5 so the postback can be attributed back to this user+device+offer
    $sep = str_contains($url, '?') ? '&' : '?';
    $url .= $sep . http_build_query([
        'custom_1' => $user->activeDeviceId,        // for the unexpected_device fraud check
        'custom_2' => $user->id,
        'custom_3' => $offer->adslot_id,
        'custom_4' => $offer->network_offer_id,
        'custom_5' => $offer->id,                    // our internal wp_sow_offers.id
    ]);
    OfferImpressionsRepository::record($user->id, $offerId, 'clicked', $user->activeDeviceId, $req->ip);
    FraudService::logEvent('offer_clicked', $user->id, ['offer_id' => $offerId]);
    return ['redirect_url' => $url];
}
```

The SPA does `window.location = redirect_url`. The upstream network tracks the click, the user completes the offer, the network fires the postback to `/postback/<network>`, `PostbackService::handle()` looks up the user via `external_identifier` and credits the reward. The same `wp_sow_transactions` table is used — the postback's `offer_id` and `offer_name` are matched against `wp_sow_offers` to enrich the dashboard.

---

## 11. Postback / callback handler

### 11.1 Route registration

With WP Bones (§4.2) all routes live in `src/API/route.php`. One route pattern per registered provider, keyed on the unique 6-char provider hash, all pointing at the same dispatcher:

```php
use SimpleOfferwall\WPBones\Routing\API\Route;

foreach (ProviderRegistry::all() as $provider) {
    Route::request(['GET', 'POST'], '/postback/' . $provider->provider_hash,
        '\SimpleOfferwall\API\PostbackController@dispatch',
        ['permission_callback' => '__return_true',     // IP + signature restricted inside the controller
          'args'                => ['hash' => $provider->provider_hash]]);
}
```

### 11.2 Controller skeleton

```php
final class PostbackController {
    public function dispatch(string $hash, \WP_REST_Request $req): \WP_REST_Response {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $ip = trim(explode(',', $ip)[0]); // first hop only if XFF trusted

        $provider = ProviderRepository::findByProviderHash($hash);   // wp_sow_providers row (§5.12), by unique 6-char hash
        if (!$provider || !$provider->is_enabled) {
            return new \WP_REST_Response(['status' => 'not_found'], 410);  // unknown hash: 410, don't reveal existence
        }
        $adapter = NetworkRegistry::instantiate($provider);          // adapter_class + credentials_encrypted

        // 1. IP whitelist check (per provider)
        if (!in_array($ip, $adapter->getPostbackWhitelistIps(), true)) {
            (new FraudService())->logEvent('postback_ip_blocked', $provider->id, ['ip' => $ip, 'raw' => $req->get_params()]);
            return new \WP_REST_Response(['status' => 'ignored'], 200);
        }

        // 2. Signature check (adapter-specific algorithm, hash param location from the map)
        $map = $provider->postback_param_map ?? $adapter->getDefaultPostbackMap();
        if ($map['signature']['type'] !== 'none' && !$adapter->verifyPostbackSignature($req->get_params(), $map['signature'])) {
            (new FraudService())->logEvent('postback_signature_failed', $provider->id, ['provider' => $provider->code, 'raw' => $req->get_params()]);
            return new \WP_REST_Response(['status' => 'bad_signature'], 200);
        }

        // 3. Map the raw request onto NormalizedPostback using the per-provider param map (§11.6)
        $postback = (new PostbackParamMapper($map))->apply($req);
        $postback->network = $provider->code;                        // canonical code, not the hash

        // 4. Business logic (unchanged for every provider)
        $svc = new PostbackService($adapter);
        $result = $svc->handle($postback, $ip);

        // 5. Ack in the format this provider expects
        $ack = $map['ack'] ?? ['status' => 200, 'body' => 'OK'];
        return new \WP_REST_Response($ack['body'], $ack['status']);
    }
}
```

The key change from earlier drafts: **`normalizePostback()` is no longer hard-coded per adapter in the hot path.** The controller loads the provider's `postback_param_map` (or the adapter's default) and the generic `PostbackParamMapper` does the extraction, so adding a provider whose parameter names we can't control is a configuration change, not a code change.

### 11.3 PostbackService::handle (skeleton)

```php
public function handle(NormalizedPostback $p, string $ip): HandleResult {
    $txRepo = new TransactionRepository();
    $userRepo = new UserRepository();
    $fraud = new FraudService();

    // 1. Idempotency
    if ($txRepo->existsByNetworkTid($p->networkTransactionId, $p->network)) {
        return new HandleResult('ALREADY_PROCESSED');
    }

    // 2. User lookup
    $user = $userRepo->findByExternalIdentifier($p->externalIdentifier);
    if (!$user) {
        $fraud->logEvent('postback_unknown_user', null, ['external' => $p->externalIdentifier, 'raw' => $p->raw]);
        return new HandleResult('USER_NOT_FOUND'); // still 200
    }

    // 3. Fraud rules (admin engine + velocity + unexpected_device)
    $decision = $fraud->evaluate('postback', [
        'user' => $user, 'postback' => $p, 'ip' => $ip,
    ]);
    if ($decision->action === 'block') {
        $fraud->logEvent('postback_blocked', $user->id, ['rule_id' => $decision->ruleId, 'raw' => $p->raw]);
        return new HandleResult('BLOCKED');
    }

    // 4. Chargeback handling
    if ($p->isChargeback) {
        return $this->handleChargeback($user, $p);
    }

    // 5. Compute reward
    $rewardUsd = $this->rewardCalculator->compute($user, $p); // admin % of payout_usd, min payout floor, etc.

    // 6. Insert transaction (status = pending for new conversions, confirmed for direct surveys)
    $status = $p->callbackType === 'survey' ? 'confirmed' : 'pending';
    $txId = $txRepo->insert([
        'user_id' => $user->id, 'network' => $p->network,
        'network_transaction_id' => $p->networkTransactionId,
        'external_identifier' => $p->externalIdentifier,
        'type' => 'credit', 'direction' => 'in',
        'payout_usd' => $p->payoutUsd, 'reward_usd' => $rewardUsd,
        'currency_amount' => $p->currencyAmount, 'currency_identifier' => $p->currencyIdentifier,
        'offer_id' => $p->offerId, 'offer_name' => $p->offerName,
        'adslot_id' => $p->adslotId, 'callback_type' => $p->callbackType,
        'callback_ts' => $p->callbackTs, 'raw_payload' => $p->raw,
        'status' => $status,
    ]);

    // 7. Update balances
    if ($status === 'confirmed') {
        $userRepo->incrementBalance($user->id, $rewardUsd);
    } else {
        $userRepo->incrementPending($user->id, $rewardUsd);
    }
    $userRepo->incrementLifetimeEarned($user->id, $rewardUsd);

    return new HandleResult('OK');
}
```

### 11.4 Chargeback reversal

```php
private function handleChargeback(User $user, NormalizedPostback $p): HandleResult {
    $origTid = preg_replace('/^r-/', '', $p->networkTransactionId);
    $orig = $this->txRepo->findByNetworkTid($p->network, $origTid);
    if (!$orig) {
        // unknown chargeback; log and ignore
        return new HandleResult('NO_ORIGINAL_TX');
    }
    // Reverse the original credit
    $this->txRepo->insert([
        'user_id' => $user->id, 'network' => $p->network,
        'network_transaction_id' => $p->networkTransactionId, // 'r-...'
        'type' => 'chargeback', 'direction' => 'out',
        'payout_usd' => -$orig->payoutUsd, 'reward_usd' => -$orig->rewardUsd,
        'currency_amount' => -$p->currencyAmount,
        'is_chargeback' => 1, 'chargeback_reason' => $p->chargebackReason,
        'raw_payload' => $p->raw, 'status' => 'reversed',
    ]);
    if ($orig->status === 'confirmed') {
        $this->userRepo->decrementBalance($user->id, $orig->rewardUsd);
    } else {
        $this->userRepo->decrementPending($user->id, $orig->rewardUsd);
    }
    return new HandleResult('CHARGED_BACK');
}
```

### 11.5 Pending → confirmed promotion

Some `callback_type` values (e.g. `optional` for partial milestones) shouldn’t confirm a payout yet. We rely on a second `conversion` callback to confirm. The `PostbackService::handle()` decision tree:

| `callback_type` | Status of inserted transaction | Effect on balance |
| --- | --- | --- |
| `survey` | `confirmed` | `balance += reward_usd` immediately |
| `conversion` | `confirmed` | `balance += reward_usd` immediately |
| `installation` | `pending` | `pending_balance += reward_usd` |
| `optional` (milestone) | `pending` | `pending_balance += reward_usd` |
| `iap` / `iaa` | `confirmed` (after 7-day admin hold) | `pending_balance += reward_usd`, scheduled confirm |

Admin can configure per-`callback_type` the hold window (default 7 days) and auto-confirm cron.

### 11.6 Per-provider postback parameter mapping (`wp_sow_providers.postback_param_map`)

Some providers (ayeT-Studios, TimeWall, PrimeEarn) let us fully define the postback URL in their dashboard, so the incoming parameter names are ours and the mapping is the identity. **Other providers send postbacks with fixed parameter names we cannot rename — or POST a JSON body with fixed keys.** For those, we need a per-provider mapping that tells the plugin which incoming parameter feeds which canonical `NormalizedPostback` field.

That mapping lives in `wp_sow_providers.postback_param_map` (JSON). Precedence: **provider row's map (admin-edited) → adapter's `getDefaultPostbackMap()` → error**. So an adapter ships a working default, and the admin can tweak it per provider without touching code.

#### 11.6.1 Map structure

```json
{
  "transport": "get_query | post_form | post_json",
  "fields": {
    "<canonical_field>": "<param_name>"
      | { "param": "<param_name>", "cast": "int|float|bool", "optional": true, "default": <value> }
      | { "json": "<dot.path.into.body>" }
  },
  "chargeback": {
    "mode": "bool_field | value_map | prefix",
    "field": "<param_name>",
    "true_values": ["1", "true"],
    "value_map": { "chargeback": true, "conversion": false },
    "prefix": "r-",
    "reason_field": "<param_name>",
    "date_field": "<param_name>"
  },
  "signature": {
    "type": "none | param_hash",
    "param": "<param_name the hash arrives in>",
    "algorithm": "hmac_sha256 | sha256 | md5",
    "secret_ref": "<key inside credentials_encrypted>",
    "include": ["<canonical fields included in the signed string, in signed order>"]
  },
  "ack": { "status": 200, "body": "OK", "content_type": "text/plain" }
}
```

**Canonical fields the mapper can fill** (targets of `fields`): `network_transaction_id`, `external_identifier`, `payout_usd`, `currency_amount`, `currency_identifier`, `currency_conversion_rate`, `offer_id`, `offer_name`, `adslot_id`, `placement_identifier`, `sub_id`, `ip`, `device_uuid`, `device_make`, `device_model`, `advertising_id`, `store_id`, `event_name`, `event_value`, `task_name`, `task_uuid`, `callback_type`, `callback_ts`, `click_date`, `custom_1` … `custom_5`, `chargeback_reason`, `chargeback_date`.

**Chargeback modes:**

| Mode | Meaning | Example |
| --- | --- | --- |
| `bool_field` | a dedicated param is `1`/`0` | ayeT-Studios `is_chargeback=1` |
| `value_map` | a type param whose values map to true/false | TimeWall `type=chargeback` vs `type=conversion` |
| `prefix` | the transaction id is prefixed | ayeT-Studios `r-<tid>` |

`bool_field` and `prefix` can be combined (ayetstudios uses both); the mapper runs `bool_field`/`value_map` first, then `prefix` on the extracted `network_transaction_id`.

#### 11.6.2 The mapper service

```php
final class PostbackParamMapper {
    public function __construct(private readonly array $map) {}

    public function apply(\WP_REST_Request $req): NormalizedPostback {
        $raw = $this->extractRaw($req);           // query params, form body, or json-decoded body per transport
        $n = new NormalizedPostback();
        foreach ($this->map['fields'] as $canonical => $spec) {
            $value = is_string($spec)
                ? ($raw[$spec] ?? null)
                : ($spec['json'] ?? null ? data_get($raw, $spec['json']) : ($raw[$spec['param']] ?? $spec['default'] ?? null));
            $n->{$canonical} = $this->cast($value, $spec['cast'] ?? null);
        }
        $n->isChargeback = $this->deriveChargeback($raw);
        if ($n->isChargeback) {
            $n->chargebackReason = $raw[$this->map['chargeback']['reason_field']] ?? null;
            $n->chargebackDate   = $raw[$this->map['chargeback']['date_field']] ?? null;
        }
        $n->raw = $raw;
        return $n;
    }
}
```

#### 11.6.3 Concrete default maps

**ayeT-Studios** — we control the URL, so the map is identity; chargeback is a bool field + `r-` prefix; signature is IP-whitelist only.

```json
{
  "transport": "get_query",
  "fields": {
    "network_transaction_id": "transaction_id",
    "external_identifier": "external_identifier",
    "payout_usd": { "param": "payout_usd", "cast": "float" },
    "currency_amount": { "param": "currency_amount", "cast": "float" },
    "currency_identifier": "currency_identifier",
    "currency_conversion_rate": { "param": "currency_conversion_rate", "cast": "float", "optional": true },
    "offer_id": { "param": "offer_id", "cast": "int" },
    "offer_name": "offer_name",
    "adslot_id": { "param": "adslot_id", "cast": "int" },
    "placement_identifier": { "param": "placement_identifier", "optional": true },
    "sub_id": { "param": "sub_id", "optional": true },
    "ip": { "param": "ip", "optional": true },
    "device_uuid": { "param": "device_uuid", "optional": true },
    "device_make": { "param": "device_make", "optional": true },
    "device_model": { "param": "device_model", "optional": true },
    "advertising_id": { "param": "advertising_id", "optional": true },
    "store_id": { "param": "store_id", "optional": true },
    "event_name": { "param": "event_name", "optional": true },
    "event_value": { "param": "event_value", "cast": "float", "optional": true },
    "task_name": { "param": "task_name", "optional": true },
    "task_uuid": { "param": "task_uuid", "optional": true },
    "callback_type": "callback_type",
    "callback_ts": { "param": "callback_ts", "cast": "int" },
    "click_date": { "param": "click_date", "optional": true },
    "custom_1": { "param": "custom_1", "optional": true },
    "custom_2": { "param": "custom_2", "optional": true },
    "custom_3": { "param": "custom_3", "optional": true },
    "custom_4": { "param": "custom_4", "optional": true },
    "custom_5": { "param": "custom_5", "optional": true }
  },
  "chargeback": { "mode": "bool_field", "field": "is_chargeback", "prefix": "r-", "true_values": ["1", "true"], "reason_field": "chargeback_reason", "date_field": "chargeback_date" },
  "signature": { "type": "none" },
  "ack": { "status": 200, "body": "OK" }
}
```

**TimeWall-style** — fixed macro names arrive even if the URL is ours; chargeback is a value_map on `type`; HMAC-SHA256 signature in the `hash` param.

```json
{
  "transport": "get_query",
  "fields": {
    "network_transaction_id": "transactionID",
    "external_identifier": "userID",
    "payout_usd": { "param": "revenue", "cast": "float" },
    "currency_amount": { "param": "currencyAmount", "cast": "float" },
    "callback_type": "type",
    "offer_id": { "param": "offerID", "cast": "int", "optional": true },
    "custom_1": { "param": "withdrawid", "optional": true }
  },
  "chargeback": { "mode": "value_map", "field": "type", "value_map": { "chargeback": true, "conversion": false, "survey": false } },
  "signature": { "type": "param_hash", "param": "hash", "algorithm": "hmac_sha256", "secret_ref": "secret", "include": ["network_transaction_id", "external_identifier", "payout_usd", "currency_amount"] },
  "ack": { "status": 200, "body": "OK" }
}
```

**JSON-body provider** (fixed keys, nothing renamable) — e.g. a network that POSTs `{"txid":"...","uid":"...","reward":"0.42","status":"completed","sig":"..."}`:

```json
{
  "transport": "post_json",
  "fields": {
    "network_transaction_id": { "json": "txid" },
    "external_identifier": { "json": "uid" },
    "payout_usd": { "json": "reward", "cast": "float" },
    "offer_id": { "json": "offer.id", "cast": "int", "optional": true },
    "offer_name": { "json": "offer.name", "optional": true },
    "callback_type": { "json": "status", "default": "conversion" }
  },
  "chargeback": { "mode": "value_map", "field": "status", "value_map": { "reversed": true, "chargeback": true, "completed": false } },
  "signature": { "type": "param_hash", "param": "sig", "algorithm": "sha256", "secret_ref": "api_secret" },
  "ack": { "status": 200, "body": "OK" }
}
```

#### 11.6.4 Admin UI (in the Networks page, per provider)

The per-provider settings drawer (§14.4) gains a **Postback mapping** tab:

* A generated form: one row per canonical field with a text input for the source param name (or dot-path when transport is `post_json`), a cast dropdown, and an "optional" checkbox. Pre-filled from the adapter's `getDefaultPostbackMap()`.
* A chargeback section: mode radio (bool field / value map / prefix), the field name, and the value map rows.
* A signature section: type (none / param hash), param name, algorithm dropdown, which credential field holds the secret, and the signed-field order (for providers that sign a specific concatenation).
* An ack section: status code (default 200), body (default `OK`; some networks want `1` or `OK`).
* Raw JSON view for power users, with validation on save (unknown canonical fields rejected, required fields — `network_transaction_id`, `external_identifier`, `payout_usd` — must be mapped).
* The **Test postback** button (§14.4) runs the mapper against a sample payload and shows the resulting `NormalizedPostback` before the dry-run `PostbackService::handle()`.

---

## 12. Payout system (PayPal + gift cards + crypto)

### 12.1 Methods registry (admin-configurable)

Each method is registered via a `simpleofferwall_payout_methods` filter:

```php
add_filter('simpleofferwall_payout_methods', function (array $methods) {
    $methods['paypal']   = PaypalPayoutMethod::class;
    $methods['giftcard'] = GiftCardPayoutMethod::class;
    $methods['crypto']   = CryptoPayoutMethod::class;
    return $methods;
});
```

Each `PayoutMethodInterface`:

```php
interface PayoutMethodInterface {
    public function getCode(): string;
    public function getLabel(): string;
    public function getFeePercent(): float;
    public function getMinAmount(): float;
    public function getMaxAmount(): float;
    public function isEnabledForUser(User $user): bool;
    public function validateDestination(string $destination): bool|string;
    public function initiate(Payout $payout): PayoutResult;
}
```

### 12.2 Request flow

```
SPA POST /me/payouts { method, amount_usd, destination }
  ▼
PayoutController::create()
  ├─ require auth, validate input
  ├─ FraudService::evaluate('payout', ...)
  │     ├─ velocity: max 1 request / 24h
  │     ├─ min $5, max $250 (admin)
  │     └─ user account older than 7 days? (admin-configurable)
  ├─ PayoutService::create($user, $method, $amount, $destination)
  │     ├─ check user.balance >= amount
  │     ├─ deduct amount from balance immediately (escrow), add fee_usd
  │     ├─ if giftcard: reserve a code in wp_sow_gift_card_codes (atomic UPDATE ... WHERE status='available' ... LIMIT 1)
  │     ├─ INSERT wp_sow_payouts (status='requested')
  │     └─ audit log
  └─ return payout object
```

### 12.3 Admin fulfilment

* **PayPal**: admin opens the payout queue, selects N pending payouts, clicks *Export PayPal CSV*. The plugin generates a PayPal Payouts API mass-pay CSV (`recipient_email, amount, currency, note, sender_item_id`). Admin uploads it to PayPal; once PayPal returns the batch result, the admin marks each payout as `paid` and pastes the PayPal transaction id.
* **PayPal API (optional)**: if admin enables the PayPal Payouts API integration (client id + secret), the plugin can directly create the batch via PayPal API and poll for status.
* **Gift card**: payout request automatically reserves a code at creation time. Admin just clicks *Approve*; the code is revealed to the user via the SPA dashboard.
* **Crypto**: admin reviews the destination address, sends the funds from the platform wallet, then pastes the on-chain tx hash into `external_payout_id` and marks `paid`.

### 12.4 Atomic code reservation

```php
$pdo = $wpdb->dbh; // raw PDO for transaction
$pdo->beginTransaction();
try {
    $codeId = $pdo->query("SELECT id FROM wp_sow_gift_card_codes
        WHERE brand = 'amazon' AND face_value_usd = {$amount}
          AND status = 'available'
        ORDER BY id LIMIT 1 FOR UPDATE")->fetchColumn();
    if (!$codeId) throw new \RuntimeException('no_code_available');
    $pdo->exec("UPDATE wp_sow_gift_card_codes
        SET status='reserved', reserved_for_payout_id={$payoutId}
        WHERE id={$codeId}");
    $pdo->commit();
} catch (\Throwable $e) { $pdo->rollBack(); throw $e; }
```

---

## 13. React SPA build & theme override system

### 13.1 Vite SPA build pipeline

Each SPA (`user` and `admin`) is a separate Vite project under `resources/react/user/` and `resources/react/admin/` (inside the WP Bones skeleton, §4.2). They build to `assets/dist/{user,admin}/`. WP Bones ships a webpack + React/TypeScript pipeline; we keep **Vite** because only the emitted bundle matters — WP Bones' asset enqueue service provider registers whatever files land in `assets/dist/`.

`vite.config.ts` (user SPA, abridged):

```ts
export default defineConfig({
  plugins: [react()],
  build: {
    outDir: '../../assets/dist/user',
    manifest: 'manifest.json',
    rollupOptions: { input: 'src/main.tsx' },
  },
  server: { port: 5173, proxy: { '/wp-json': 'http://localhost:8080' } },
});
```

### 13.2 Bootstrap on a custom endpoint

`/surveys` (and its sub-routes `/dashboard`, `/profile`, `/payout`) serves a single HTML bootstrap that mounts the React SPA. The bootstrap is generated by a PHP template that:

1. Reads the active theme from `simpleofferwall_active_theme` option.
2. If a theme is registered and present, loads its `index.php` template (which prints the `<div id="sow-root">` and enqueues the theme’s CSS + the SPA bundle).
3. Otherwise falls back to the default `assets/themes/default/index.php`.

### 13.3 Theme registration via filter

Themes register themselves:

```php
// In a theme's functions.php or in a small companion plugin:
add_filter('simpleofferwall_themes', function (array $themes) {
    $themes['dark-mint'] = [
        'name'        => 'Dark Mint',
        'description' => 'Mint green accents on dark background.',
        'screenshot'  => plugin_dir_url(__FILE__) . 'screenshot.png',
        'template'    => __DIR__ . '/index.php',   // prints <div id="sow-root"> + enqueues CSS
        'assets_url'  => plugin_dir_url(__FILE__),
    ];
    return $themes;
});
```

The admin settings page calls `apply_filters('simpleofferwall_themes', [])`, lists every registered theme with its screenshot, and writes the selected slug to `simpleofferwall_active_theme`.

### 13.4 Theme contract

A theme must:

1. Print `<div id="sow-root"></div>` (the SPA mounts here).
2. Enqueue the SPA bundle (`wp_enqueue_script('sow-user-bundle', $assetsUrl . 'main.js', [], $ver, true)`). The bundle URL is provided to the theme via `apply_filters('simpleofferwall_user_bundle_url', $defaultUrl)`, so a theme can override the React bundle too (advanced).
3. Enqueue its own stylesheet.
4. Optionally override CSS custom properties the SPA exposes:
   ```css
   :root {
     --sow-primary: #d45097;
     --sow-tag: #3c3c3b;
     --sow-payout-prefix: "$";
     --sow-payout-suffix: " Coins";
   }
   ```
   This mirrors the ayetstudios SDK theme object so a theme can look identical to the ayetstudios surveywall UI.

### 13.5 Admin SPA

Mounted under `/survey/admin` (default; admin-configurable). Built the same way but in a separate Vite project. Uses `wp.apiFetch` with `X-WP-Nonce` and standard WP REST auth for `/admin/*` routes. It does **not** use the user theme system.

### 13.6 Routing inside the SPA

We use `react-router` with a `basename` set from `window.SOW_CONFIG.userBaseUrl` so that `/surveys`, `/surveys/dashboard`, `/surveys/profile` all work. The WP rewrite rule (see §15) maps `/surveys(/.*)?` to a single PHP page handler.

---

## 14. Admin settings & theme selection

### 14.1 Settings stored in `wp_options` (single option `simpleofferwall_settings`)

```json
{
  "external_identifier_prefix": "sowpl",
  "user_endpoint": "/surveys",
  "admin_endpoint": "/survey/admin",
  "network": "ayetstudios",
  "ayetstudios_adslot_id": 17330,
  "ayetstudios_profiling_data_validation_hash": "********",
  "reward_share_pct": 70,
  "min_payout_usd": 5,
  "max_payout_usd": 250,
  "currency": "USD",
  "currency_name_singular": "Coin",
  "currency_name_plural": "Coins",
  "payout_hold_days": 7,
  "admin_email": "support@example.com",
  "shoutbox_enabled": true,
  "shoutbox_min_days": 7,
  "shoutbox_min_lifetime_earned_usd": 5.00,
  "shoutbox_rate_per_hour": 10,
  "shoutbox_max_length": 280,
  "shoutbox_block_urls": true,
  "shoutbox_profanity_list": ["***"],
  "active_theme": "dark-mint",
  "vpn_block_countries": ["*"],
  "recaptcha_site_key": "...",
  "recaptcha_secret_key": "...",
  "paypal_client_id": "",
  "paypal_secret": "",
  "gift_card_encryption_key_ref": "defuse-key-id-1",
  "fraud_rules_enabled": true,
  "ip_whitelist_last_refresh": "2026-12-14T00:00:00Z"
}
```

Secrets (`ayetstudios_profiling_data_validation_hash`, `paypal_secret`, `recaptcha_secret_key`) are encrypted at rest with `Defuse\Crypto` using a key stored in `wp-config.php` constant `SOW_ENCRYPTION_KEY` (documented in the install instructions).

### 14.2 Settings UI

Built with React inside the admin SPA. Sections:

1. **General** — endpoints, currency, default reward share (used when a network has no per-network override), min/max payout, hold days, **`external_identifier_prefix`** (5-char alphanumeric; default `sowpl`; field disabled with a warning once any `wp_sow_transactions` row exists, see §2.2).
2. **Networks** — see §14.4. Dedicated page for managing multiple offerwall/survey providers simultaneously.
3. **Payouts** — toggle PayPal API on/off, PayPal credentials, gift card brand list, crypto wallet notes.
4. **Themes** — gallery of registered themes with screenshot, *Activate* button.
5. **Fraud** — link to the fraud rules engine UI, IP whitelist info per network, VPN block country overrides.
6. **Integrations** — reCAPTCHA site/secret keys, email transport (default WP `wp_mail`).

### 14.3 Theme selector page

* Calls `GET /admin/themes` (REST).
* Renders a grid of screenshots.
* Clicking *Activate* calls `PUT /admin/active-theme {slug}` which writes the option and flushes rewrite rules.

### 14.4 Networks management page (`/wp-admin/admin.php?page=simple-offerwall-networks`)

Dedicated page for managing multiple offerwall / survey providers in parallel. It reads and writes the `wp_sow_providers` table (§5.12) — that table is the single source of truth for which providers exist, which are enabled, how they're configured, and their operational state. Rows are synced from the `simpleofferwall_networks` filter (§9.2); the admin edits them here.

**Columns / cards**

| Field | Description |
| --- | --- |
| Network | Display name (`getDisplayName()`) + adapter code + the unique 6-char **provider hash** (e.g. `ayet12`) with a copy button. |
| Mode | Badge: `survey_api`, `iframe`, or `redirect`. |
| Enabled | Toggle. Disabled networks don't appear in the SPA's `/surveys` feed and their postback endpoint returns 410. |
| Status | One of `not_configured` / `configured` / `live` (live = enabled + configured + at least one postback received in last 24h). |
| Reward share | Per-network override of the global default (e.g. 70% for ayetstudios, 60% for TimeWall, 65% for PrimeEarn). Empty = use global default. |
| Postback URL | Read-only, copy-to-clipboard, built from the provider hash: `https://example.com/wp-json/simple-offerwall/v1/postback/ayet12`. A *Regenerate hash* action next to it (confirm dialog: the URL configured in the network's dashboard must be updated after regenerating). |
| Whitelist IPs | Read-only, with last-refreshed date; *Refresh now* button. |
| Last postback | Timestamp + status (200/failed). |
| Last error | Last `verifyPostbackSignature` failure or 401 from the network's API; "Clear" button. |

**Per-network settings drawer** (click a network's row)

Different fields are shown depending on `getIntegrationMode()`:

* `survey_api` (ayetstudios): adslot id, API key, Profiling Data Validation Hash, default sort, min payout.
* `offerwall_api` (ayetstudios): adslot id, API key, default sort, min payout, `include_mobile_offers` toggle, age/gender pass-through toggle. No catalog refresh — per-user real-time.
* `static_api` (ayetstudios): adslot id, static API key, refresh interval (default 10 min, min 5 min), country pre-filter (optional array of ISO2 codes), platform pre-filter, conversion type filter, "Force refresh now" button, last refresh timestamp + count of cached offers + last error.
* `iframe` (primeearn, timewall): app id / offerwall id, placement secret (used for `{hash}` HMAC verification), iframe sandbox flags, fallback `target=_blank` mode.
* `redirect`: same as iframe minus sandbox flags.

Every provider's drawer also has a **Postback mapping** tab (§11.6.4): the per-provider parameter map that tells `PostbackParamMapper` which incoming parameter feeds which canonical `NormalizedPostback` field, how chargeback is derived, where the signature hash arrives, and what ack body to reply. Pre-filled from the adapter's `getDefaultPostbackMap()`; fully admin-editable for providers whose parameter names we can't control.

Secrets are stored encrypted at rest (see §16) and displayed masked; the admin clicks *Reveal* to see them for 30 seconds (writes an `audit_log` entry).

**Test postback button**

For each enabled network, an admin can fire a synthetic postback (pre-filled with the network's documented example payload) from their own IP. The plugin first runs `PostbackParamMapper` against the payload and shows the resulting `NormalizedPostback` (so mapping mistakes are visible immediately), then runs the full `PostbackService::handle()` flow in dry-run mode and shows the would-be result: user lookup, idempotency check, fraud rule decisions, computed `reward_usd`, balance delta. No transaction is written; an `audit_log` entry is.

**Aggregate stats**

Header of the page shows, for the selected date range: total conversions, total `payout_usd` received, total `reward_usd` credited, chargeback rate, by-network breakdown bar chart. (Data comes from `wp_sow_transactions` grouped by `network`.)

### 14.5 Dashboard signup stats (with previous-period comparison)

The main dashboard (`admin.php?page=simple-offerwall`) shows a row of stat cards, each backed by `GET /admin/stats/signups` (§6.2):

| Period | Count shown | Compared against (previous same period) |
| --- | --- | --- |
| Today | signups since 00:00 site time | yesterday (same full day) |
| Yesterday | full-day signups | the day before yesterday |
| Last 7 days | rolling 7-day signups | the prior 7 days (days 8–14) |
| Last 30 days | rolling 30-day signups | the prior 30 days (days 31–60) |

Each card renders: the big number, the delta as `+12.4%` / `-3.1%`, an up/down/same arrow, and a mini bar series of daily counts inside the period. **All numbers come from `wp_sow_daily_stats`** (§5.15) — the counters were already incremented at the moment each user registered, so the card is a `SUM` over ≤31 tiny rows, not a scan of the users table. Zero-event days are zero-filled in PHP for the bar series. The comparison rule is fixed (`direction: more | less | same`, `delta_pct` rounded to one decimal; `same` when the previous count is 0 and current is 0, or |delta| < 0.05). Identical cards (same periods, same comparison rule) exist for conversions and payout volume — all three share the `StatsService::periodCard($metric, $period)` helper.

### 14.6 Users management page (`/wp-admin/admin.php?page=simple-offerwall-users`)

**Users list** — server-side paginated datatable (`GET /admin/users`): columns email, `external_identifier`, status (active/banned/locked, colour chip), balance, pending, lifetime earned, lifetime paid out, country, device count, signup date, last login. Toolbar: free-text search (email / `external_identifier` / signup IP), status filter, country filter, date-range filter, CSV export. Row actions: *View* (detail page), *Block* / *Unblock* (asks for a reason, writes `audit_log` + `fraud_event`), *Grant reward*, *Create payout* (shortcut to §12 flow).

**Create user dialog** — `POST /admin/users`: email, generated-or-typed password ("email credentials to user" checkbox), optional country, payout method, internal note. Runs the normal registration pipeline without a browser fingerprint; the device row is created with `user_agent='admin-created'` so the fraud dashboard can distinguish admin-created accounts.

**Grant reward dialog** — `POST /admin/users/{id}/grant-reward`: amount (USD), reason (required, free text), optional internal note. Creates the `adjustment` transaction, updates balances, and shows a confirmation with the new balance. Negative amounts are allowed (clawback) as long as they don't push `balance` below 0 unless the admin ticks "allow negative balance".

**User detail page** — tabs, each lazily loaded from its own REST route (§6.2) so no tab blocks the others:

| Tab | Contents |
| --- | --- |
| **Overview** | profile, `external_identifier` (copy button), status + ban reason, balances, lifetime earned/paid, country, signup IP + date, last login, created-by-admin flag |
| **Clicked offers** | every offer/survey the user opened: name, network, campaign type, event (shown → clicked), timestamp, device, IP, whether it converted, resulting `reward_usd` |
| **Earnings** | all incoming transactions (credit + adjustment): network, campaign name, `payout_usd`, `reward_usd`, status, `callback_type`, timestamp |
| **Payouts** | every payout request with method, amount, fee, destination, status timeline (requested → approved → paid / rejected + reason) |
| **Devices** | every logged device: fingerprint hash, UA, client hints (platform/model), IPs seen, country, VPN flag, first/last seen, per-device ban toggle |
| **IP addresses** | every IP the user appeared from: first/last seen, source table (device / session / transaction), country, VPN flag, and "shared with N other accounts" (duplicate-IP signal from §8.1) |
| **Fraud** | the user's `wp_sow_fraud_events` with severity and JSON detail |
| **Sessions** | sessions with device, IP, created/last-used, revoked flag, active-session revoke button |
| **Tickets** | the user's `wp_sow_support_tickets` (§5.16): subject, category, status, claimed amount, admin response, granted reward, age — with a *Open ticket* shortcut into the §14.8 detail view |

All tabs are read-only; destructive actions (block, revoke session, grant reward) live in the toolbar with confirm dialogs and always write `audit_log` entries.

### 14.7 Campaign analytics page (`/wp-admin/admin.php?page=simple-offerwall-campaigns`)

Per-campaign performance: one campaign = one upstream offer or survey (`(network, campaign_type, network_campaign_id)` in `wp_sow_campaign_daily_stats`, §5.15.2). Every row is maintained by event-driven increments (§5.15.4) — a click bumps `clicks`, a conversion postback bumps `conversions`/`reward_usd`/`payout_usd` — so the page reads **only** the stats table and never aggregates raw transactions on the fly. A daily reconciliation cron (§5.15.6) self-heals any drift.

**Campaign list** — `GET /admin/campaigns?range=30d&sort=payout_usd`:

| Column | Source |
| --- | --- |
| Campaign | name + network badge + type badge (offer/survey) + campaign id |
| Clicks (range total) | `SUM(clicks)` |
| Conversions / chargebacks | `SUM(conversions)` / `SUM(chargebacks)` |
| Earnings | `SUM(reward_usd)` — what users earned (our cost) |
| Payouts | `SUM(payout_usd)` — what the provider paid us (our revenue) |
| Margin | `payout_usd - reward_usd` (and %) |
| Today's indicator | H/M/L chip per metric vs the campaign's own trailing distribution |

**Campaign detail** — `GET /admin/campaigns/{network}/{id}/stats?days=30`: a daily **datatable** (day, clicks, conversions, chargebacks, earnings, payouts, indicator per row) plus a **small chart per metric** — a 30-day sparkline (line, ~120×36 px) for clicks, `reward_usd`, and `payout_usd`, rendered client-side in the admin SPA (no external chart service).

**High / Medium / Low indicator rule** — for each campaign × metric, classify each day against that campaign's own trailing distribution:

1. Take the metric's daily values for the trailing 30 days ending yesterday (min 10 data days required; otherwise "—", no indicator).
2. Compute the 33rd and 66th percentiles (tertiles) of that distribution.
3. Today's value ≥ 66th percentile → **High** (red for cost metrics — `reward_usd` — since high cost is a warning; green for revenue/clicks). Between 33rd and 66th → **Medium** (amber). Below 33rd → **Low** (grey).
4. Zero-activity days count as 0 in the distribution; a flat-zero distribution yields "—" (not enough signal).

The tertile thresholds are returned by the REST route (`indicator: 'high'|'medium'|'low'|null` plus `p33`, `p66`) so the frontend stays dumb and the rule is unit-testable. Admin can switch the classification window (7 / 14 / 30 / 60 days) in the page header.

### 14.8 Support tickets page (`/wp-admin/admin.php?page=simple-offerwall-tickets`)

The admin side of the §5.16 support flow: users submit simple tickets (mostly "I completed this offer/survey but wasn't credited") and the admin decides whether to **grant a reward** or **reject**.

**Ticket queue** (`GET /admin/tickets`) — status-filtered list (default `open` + `in_review`): ticket id, category chip (missing_reward / payout / account / other), subject, user (email + link to §14.6 detail), claimed amount, related network + campaign, age (red when > 48h), status. Toolbar: status filter, user filter, sort by age/amount, and counters (open / in review / resolved today — from `wp_sow_daily_stats`).

**Ticket detail** (`GET /admin/tickets/{id}`) — one screen with everything the admin needs to decide, no tab hopping:

| Block | Contents |
| --- | --- |
| Ticket | subject, message, category, claimed amount, created_at, current status |
| Claimed transaction | the `wp_sow_transactions` row the user points at (if provided): network, offer name, payout, reward, status, callback_type, `raw_payload` excerpt |
| Click evidence | the user's `wp_sow_offer_impressions` / `wp_sow_surveys` history for that campaign — did they actually click it, when, from which device/IP |
| User fraud snapshot | status, devices count, distinct IPs, VPN flags, prior tickets, prior granted rewards (the "≥ 2 grants in 30 days" flag from Appendix A renders as a warning banner) |

**Actions** (all with confirm dialogs, all writing `audit_log`):

* *Start review* → `in_review` (prevents two admins resolving the same ticket).
* **Grant reward** → dialog pre-filled with `amount_claimed_usd` (editable) + required response; calls `POST /admin/tickets/{id}/grant-reward`, which reuses `UsersService::grantReward()` — the same `adjustment` transaction, balance credit, `manual_credit` fraud event, and stats increments as a direct §14.6 grant — then marks the ticket `resolved_granted` and emails the user the response + credited amount.
* **Reject** → required response text, marks `resolved_rejected`, no money moves, emails the user.
* *Close* → for duplicates/spam; optional response; no money moves.

**User side (SPA, §13):** `/surveys/dashboard/support` — a simple form (category dropdown, subject, message, optional "related earnings entry" picker that pre-fills `transaction_id` / network / campaign / claimed amount from the user's history), plus a "My tickets" list with status and admin responses. The 3-per-day / 1-per-campaign velocity limits return friendly errors ("You've already opened a ticket for this offer today").

### 14.9 Shoutbox (public chat with earned posting privileges)

The user-facing side (§5.17) renders on the dashboard (`/surveys/dashboard`, right rail or a `/surveys/shoutbox` section): the message feed (masked sender names, avatar colors, relative timestamps), and either the composer or — for users below the thresholds — a locked composer with the unlock hint built from `eligibility.days_left` / `earned_left` ("Earn $1.20 more and be a member 3 more days to join the chat"). The SPA polls or long-polls the cursor feed every 15–30s while visible; posting optimistically appends and rolls back on error.

**Admin controls** (settings live in §14.1 `shoutbox_*` keys, edited on the settings page and via `PUT /admin/shoutbox/settings`):

| Setting | Default | Meaning |
| --- | --- | --- |
| `shoutbox_enabled` | true | master toggle — off removes the panel from the SPA |
| `shoutbox_min_days` | 7 | minimum account age in days to post |
| `shoutbox_min_lifetime_earned_usd` | 5.00 | minimum `lifetime_earned` in USD to post |
| `shoutbox_rate_per_hour` | 10 | posts per user per hour (velocity §8.3) |
| `shoutbox_max_length` | 280 | max characters per message |
| `shoutbox_block_urls` | true | strip/block links (anti-spam) |
| `shoutbox_profanity_list` | editable | server-side word filter |

**Moderation** (from the admin shoutbox feed, §6.2): hide/unhide any message (hidden messages vanish from the user feed but stay in the table + audit log — reversible), and **mute a user for N days** (sets `shoutbox_muted_until`; the mute action is also available in the §14.6 user-detail toolbar). Mutes and hides always write `audit_log` entries and `fraud_event`s, so the §14.4/§14.6 fraud views surface repeat offenders.

---

## 15. WP integration

### 15.1 Custom endpoints (rewrite rules)

```php
add_action('init', function () {
    $s = get_option('simpleofferwall_settings');
    $userBase = trim($s['user_endpoint'] ?? '/surveys', '/');
    $adminBase = trim($s['admin_endpoint'] ?? '/survey/admin', '/');
    add_rewrite_rule("^{$userBase}/?$", 'index.php?sow_page=user_home', 'top');
    add_rewrite_rule("^{$userBase}/(.+)?$", 'index.php?sow_page=user_app&sow_path=$matches[1]', 'top');
    add_rewrite_rule("^{$adminBase}/?$", 'index.php?sow_page=admin_home', 'top');
    add_rewrite_rule("^{$adminBase}/(.+)?$", 'index.php?sow_page=admin_app&sow_path=$matches[1]', 'top');
});

add_filter('query_vars', fn($v) => array_merge($v, ['sow_page', 'sow_path']));

add_action('template_redirect', function () {
    $page = get_query_var('sow_page');
    if (!$page) return;
    status_header(200);
    $template = new SowTemplateRouter();
    $template->serve($page, get_query_var('sow_path'));
    exit;
});
```

When settings change, the plugin calls `flush_rewrite_rules()` on the `admin_init` hook (only once, gated by an option flag).

### 15.2 Asset enqueuing

```php
add_action('wp_enqueue_scripts', function () {
    if (get_query_var('sow_page') === 'user_home' || get_query_var('sow_page') === 'user_app') {
        $theme = (new ThemeService())->active();
        $theme->enqueueAssets();
    }
});
```

### 15.3 Activation / deactivation

* On activation: WP Bones runs all pending migrations automatically (§4.2 / §5) — one per `wp_sow_*` table plus a seeder migration for the default fraud rules — then the plugin seeds default settings, flushes rewrite rules, and schedules the `sow_*` cron jobs from a service provider. No `CREATE TABLE IF NOT EXISTS` code is needed; the migration layer already guarantees once-per-site execution. Bump the plugin `Version` header in `simple-offerwall.php` and WP Bones re-checks for new migrations on the next load.
* On deactivation: leave data in place. Only flush rewrite rules and unschedule the cron. The plugin never drops tables automatically — and WP Bones migrations intentionally have no `down()` — so an admin *uninstall* route (with a typed confirmation) handles data removal.
* Dev/staging: `php bones migrate` runs pending migrations from the CLI and lists them (exit code 1 + reason on failure); `php bones tinker` gives a REPL with WordPress loaded for postback dry-runs.

### 15.4 Cron jobs

| Hook | Schedule | Purpose |
| --- | --- | --- |
| `sow_refresh_ayet_whitelist` | weekly | For each enabled provider with an IP whitelist: re-fetch the network's postback IPs and write them to `wp_sow_providers.ip_whitelist`. |
| `sow_promote_pending_tx` | hourly | Promote `pending` transactions past the hold window to `confirmed` and move the reward from `pending_balance` to `balance`. |
| `sow_prune_fraud_events` | daily | Delete `wp_sow_fraud_events` older than 12 months. |
| `sow_prune_sessions` | daily | Delete expired / revoked sessions. |
| `sow_refresh_profilers` | daily | Re-fetch the catalog of `survey_profilers` for the active adslot. |
| `sow_refresh_offers` | every 10 min (per-provider interval from `wp_sow_providers.catalog_refresh_interval_sec`, min 5 min) | Iterates every enabled + configured `static_api` provider in `wp_sow_providers`, fetches its offer catalog, parses via its parser, upserts into `wp_sow_offers`, marks gone offers as expired, updates the provider row's refresh state. See §10.5.3. |
| `sow_expire_old_offers` | daily | Mark offers whose `end_date` has passed as `ended`; hard-delete offers whose `last_refreshed_at` is older than 14 days. |
| `sow_prune_impressions` | daily | Delete `wp_sow_offer_impressions` older than 90 days (keep enough for dedup + daily-cap enforcement). |
| `sow_reconcile_stats` | daily | Safety net for the event-driven stats tables (§5.15.6): recompute yesterday's `wp_sow_daily_stats` + `wp_sow_campaign_daily_stats` rows from the raw tables; upsert any difference and log it. Not the primary write path — events increment the tables in real time. |
| `sow_prune_campaign_stats` | daily | Delete `wp_sow_campaign_daily_stats` rows older than 24 months. |

---

## 16. Security considerations

* **Argon2id** for password hashing. On PHP < 7.3 (no Argon2id) fall back to `PASSWORD_BCRYPT` with cost 12 and log a warning to the admin.
* **Constant-time comparisons** (`hash_equals`) for session tokens and hash signatures.
* **CSRF**: the user SPA uses bearer tokens (no cookies), so CSRF is not applicable. The admin SPA uses the standard WP nonce.
* **XSS**: every React component uses JSX; no `dangerouslySetInnerHTML`. Survey descriptions, offer names, etc. are passed as plain text.
* **SQL injection**: every repository uses `$wpdb->prepare()`. No raw string concatenation.
* **Postback IP allowlist**: enforced before any other processing.
* **Unguessable postback endpoints**: each provider's postback URL is keyed on a unique 6-char random `provider_hash` (§5.12), not the provider code, so `/postback/ayetstudios` probing and provider enumeration fail with an identical 410 response. The hash is defense-in-depth — IP whitelist + per-provider signature remain the primary verification. Never expose provider hashes through any public REST route; only the admin Networks page shows them.
* **Idempotency**: `wp_sow_transactions.uniq_network_tid` prevents double crediting from retries.
* **Secrets at rest**: encrypted with `Defuse\Crypto`, key in `wp-config.php`.
* **Rate limiting**: on `/auth/register` and `/auth/login` per-IP (60s window) via transients.
* **PII minimisation**: we never store raw gift card codes in plain; only their encrypted form and hash.
* **Audit trail**: every admin action writes to `wp_sow_audit_log`.

---

## 17. Testing strategy

### 17.1 Unit tests (PHPUnit)

* `AyetstudiosAdapter::signProfile()` — known input → known HMAC output, using a fixed test secret.
* `AyetstudiosAdapter::validateProfileHash()` — tampered params must fail.
* `FraudService::evaluate()` — each built-in rule + a couple of admin-rule expressions.
* `PostbackService::handle()` — happy path, idempotency, unknown user, chargeback reversal, velocity hold.
* `PayoutService::create()` — balance check, fee math, atomic gift card reservation.
* `RewardCalculator::compute()` — admin share, min payout, currency conversion.
* `AyetstudiosOfferwallApiParser::parseOffer()` — fixture from the offerwall_api example response (CPE offer with cpe_instructions) → canonical OfferRow; assert every field including cpe_instructions maps verbatim and `payout_usd` is NULL.
* `AyetstudiosStaticApiParser::parseOffer()` — fixture from the static_api example response (CPI + CPE offers with `tasks` and `i18n`) → canonical OfferRow; assert `payout_usd` and `tasks` are populated and `cpe_instructions` is NULL.
* `OfferService::listForUser()` — given a small fake `wp_sow_offers` set + a user in DE on android phone, assert only offers with `countries=[]` or `countries=["DE"]` and `devices=[]` or `devices=["phone"]` are returned; assert offers with `daily_cap` reached are hidden; assert already-clicked offers are excluded.
* `OfferClickService::open()` — given an offer with `tracking_link_tpl` containing `{external_identifier}`, assert the returned URL has `external_identifier=sowpl-4287` and `custom_1..5` appended; assert a `clicked` row is inserted into `wp_sow_offer_impressions`.
* `PostbackParamMapper::apply()` with the ayeT-Studios identity map — given the Appendix C.1 request, assert every canonical field extracts correctly, `is_chargeback=false`, and `network_transaction_id='ayt_5f8a3c2b9d'`.
* `PostbackParamMapper::apply()` with the ayeT-Studios identity map on the Appendix C.2 chargeback — assert `is_chargeback=true`, the `r-` prefix is stripped from the lookup id but preserved on `network_transaction_id`, and `chargeback_reason`/`chargeback_date` populate.
* `PostbackParamMapper::apply()` with a value_map chargeback (TimeWall-style map) — `type=chargeback` yields `is_chargeback=true`; `type=conversion` yields false; an unmapped type yields false + a `fraud_event` for manual review.
* `PostbackParamMapper::apply()` with a `post_json` transport — dot-paths (`offer.id`, `offer.name`) extract from the JSON body; missing optional paths yield null; `default` values apply.
* Map validation — saving a map missing `network_transaction_id`, `external_identifier`, or `payout_usd` is rejected; unknown canonical field names are rejected.
* `StatsService::periodCard('signups', '7d')` — given a `wp_sow_daily_stats` fixture with known daily rows, assert `count`, `previous_count` (days 8–14), `delta_pct`, and `direction` (more/less/same) for each period, including the previous-count-is-zero edge cases; assert zero-filled series for gap days.
* `AuthService::adminCreate()` — admin-created user gets an `external_identifier`, a device row with `user_agent='admin-created'`, an audit_log entry, and no fraud VPN block (no IP to check).
* `UsersService::grantReward()` — positive amount creates an `adjustment` transaction with `direction=in`, increments `balance` + `lifetime_earned`; negative amount creates `direction=out` and decrements; reason is mandatory; both write `audit_log` + `fraud_event('manual_credit')`.
* `CampaignStatsService::rollupDay()` — given fake impressions + transactions for one day, assert one `wp_sow_campaign_daily_stats` row per campaign with correct sums; re-running the same day produces the same rows (idempotent upsert).
* `StatsService::incrementDaily()` — the atomic upsert: first call for a day INSERTs the row, second call increments in place; concurrent simulation (two processes, same day) yields the summed value, not a lost update.
* `StatsService::incrementCampaign()` — same atomicity for the campaign table, keyed on `(network, campaign_id, day)`; negative deltas (chargeback) net the day's `reward_usd`/`payout_usd` down, never below the raw ledger's actual sums.
* Event wiring — registering a user bumps `daily.signups`; a survey/offer click bumps `daily.clicks` + the campaign row; `PostbackService::handle()` bumps conversions + money columns on both tables; `grantReward()` bumps `manual_credits`; payout create/mark-paid bump the payout columns. A failing raw write skips the increment (they share the code path).
* `CampaignStatsService::reconcileDay()` — seed drifted stats rows (e.g. conversions short by 2), run reconciliation, assert the row is corrected and an `audit_log` entry is written.
* `CampaignStatsService::indicator()` — given a 30-day series, assert tertile classification: a value at/above p66 → 'high', between → 'medium', below → 'low'; fewer than 10 data days → null; flat zeros → null.
* `TicketService::create()` — creates an `open` ticket with the user's context; enforces velocity (4th ticket in 24h rejected, 2nd ticket for the same campaign in 24h rejected); bumps `tickets_opened` in the daily stats.
* `TicketService::resolveAsGranted()` — marks the ticket `resolved_granted`, creates exactly one `adjustment` transaction via `UsersService::grantReward()` with `granted_tx_id` linked, credits `balance`, bumps `tickets_resolved` + `manual_credits` + `tickets_granted_usd` in the stats; the ticket can't be resolved twice (second call returns an error); a `resolved_rejected` ticket never touches money.
* `TicketService::reject()` — requires `admin_response`, sets `resolved_rejected`, bumps only `tickets_resolved`.
* `ShoutboxService::canPost()` — boundary conditions: age exactly at `shoutbox_min_days` passes (≥ semantics), earnings exactly at the threshold passes, `days_left`/`earned_left` computed correctly for failing users; muted user fails with `muted_until` set; banned user fails.
* `ShoutboxService::post()` — ineligible user gets 403 with the eligibility object (no row inserted); eligible user's message is trimmed, profanity/URL filtered, inserted, and bumps `shoutbox_messages`; 11th message in the hour is rejected with a `shoutbox_rate_limited` fraud event; 281-char message rejected; empty-after-trim rejected.
* `ShoutboxService::feed()` — hidden messages excluded for users, included with the flag for admins; cursor pagination returns newest-first and stops at the boundary; sender identities are masked (raw email never appears in the payload).

### 17.2 Integration tests

* Spin up a test WP install, hit `/auth/register` → `/me` → `/me/profile-answers` → `/surveys` with a mocked ayetstudios response.
* Replay a real postback payload (sanitized) against `/postback/ayet12` (the provider hash of the enabled ayetstudios provider) from a whitelisted IP and confirm the balance is incremented.
* Unknown-hash probing: hitting `/postback/aaaaaa`, `/postback/ayetstudios` (by code name), and a disabled provider's hash all return 410 with an identical body, so providers can't be enumerated.
* End-to-end offer flow: seed `wp_sow_offers` from a static_api fixture, hit `GET /offers` as a DE/Android user, click an offer, hit `POST /offers/{id}/open`, follow the redirect, then fire a synthetic postback with `external_identifier=sowpl-<id>` and `custom_5=<offer_id>` and confirm `wp_sow_transactions` gets a `credit` row linked to that offer.

### 17.3 Frontend tests

* React Testing Library for the user SPA: profile form, survey list, dashboard, payout form.
* Playwright smoke test: full e2e flow register → profile → open survey → simulated postback → balance shown → request payout.

### 17.4 Postback dry-run

A dev-only route `POST /admin/postback/dry-run` that accepts a raw postback payload, validates it, and reports what the handler *would* do without writing anything.

---

## 18. Implementation roadmap (suggested, 6 weeks)

| Week | Deliverables |
| --- | --- |
| 1 | WP Bones scaffold (`php bones install` + `rename "Simple Offerwall" SimpleOfferwall`), all `wp_sow_*` table migrations via `bones migrate:create`, settings storage + admin settings UI shell (Blade + React), custom rewrite rules via a service provider. |
| 2 | Auth (register / login / sessions), `FraudService` layer 1 (device + IP log) + layer 2 (VPN), user SPA login/register/profile screens. |
| 3 | `AyetstudiosAdapter`, `SurveyService`, `/me/profile-questions` + `/me/profile-answers`, `/surveys` listing, survey open redirect, theme system + default theme. |
| 4 | Postback handler with idempotency, chargeback reversal, hold-window promotion cron, fraud velocity (layer 3) + admin rules engine (layer 4). |
| 5 | Payouts: PayPal CSV export, gift card upload + atomic reservation, crypto manual flow, payout dashboard + admin queue. |
| 6 | Hardening: rate limiting, secret encryption, audit log, PHPUnit + Playwright tests, `php bones deploy` for the production build, docs, beta release. |

---

## 19. Open questions / placeholders

| # | Question | Default placeholder |
| --- | --- | --- |
| Q1 | Final brand name and logo | `SimpleOfferwall`, no logo |
| Q2 | Whether PayPal Payouts API integration is in MVP or only CSV export | CSV export in MVP, API in week 5 if time allows |
| Q3 | Which gift card brands to support at launch | Amazon US/DE, Google Play, iTunes — admin editable |
| Q4 | Which crypto at launch | USDT (TRC-20), BTC, ETH — admin editable, manual fulfilment |
| Q5 | Free VPN-detection provider quota | ipapi.co free tier (10k/month). If exceeded, admin-configurable switch to ipinfo.io token. |
| Q6 | Whether profiling-question catalog is auto-synced or admin-pasted | Auto-sync weekly via ayetstudios dashboard endpoint; admin-pasted fallback. |
| Q7 | Default reward share percentage | 70% of `payout_usd`. |
| Q8 | reCAPTCHA enforcement | v3 invisible on signup and payout, threshold 0.7. |

---

## Appendix A — Default fraud rules seeded on activation

```json
[
  {"scope":"signup","name":"Block signup from VPN","expression":{"field":"ip_is_vpn","op":"==","value":true},"action":"block"},
  {"scope":"signup","name":"Block duplicate fingerprint (30d)","expression":{"field":"duplicate_fp_30d","op":"==","value":true},"action":"block"},
  {"scope":"signup","name":"Soft-block duplicate IP (30d)","expression":{"field":"duplicate_ip_30d","op":"==","value":true},"action":"review"},
  {"scope":"postback","name":"Hold high pending USD/day","expression":{"field":"user.pending_today_usd","op":">","value":50},"action":"review"},
  {"scope":"postback","name":"Block banned device","expression":{"field":"device.is_banned","op":"==","value":true},"action":"void"},
  {"scope":"payout","name":"Block account < 7d old","expression":{"field":"user.age_days","op":"<","value":7},"action":"block"},
  {"scope":"payout","name":"Block country blacklist","expression":{"field":"user.country_code","op":"in","value":["RU","IR","KP"]},"action":"block"},
  {"scope":"ticket","name":"Flag repeat reward-grant claimers","expression":{"field":"user.tickets_granted_last_30d","op":">=","value":2},"action":"review"}
]
```

## Appendix B — Survey response → SPA shape (normalised)

The REST endpoint `/surveys` returns this to the SPA (after stripping ayetstudios-specific fields and adding ours):

```json
{
  "filters": {
    "targeting": "desktop",
    "language": ["de","en"],
    "num_surveys": 20,
    "survey_sorting": "cr",
    "minimum_payout": 0
  },
  "surveywall": {
    "currency_name_singular": "Coin",
    "currency_name_plural": "Coins",
    "currency_sale": false,
    "currency_sale_multiplier": 1
  },
  "profiler": {
    "missing_profiler": false,
    "missing_profiler_qualifications": 0
  },
  "surveys": [
    {
      "id": 6232459,
      "reward_usd": 0.94,
      "reward_display": "0.94 Coins",
      "loi_minutes": 17,
      "category": "miscellaneous",
      "category_icon_svg": "https://cdn.ayet.io/sw-icons/Other.svg",
      "remaining_completes": 2,
      "is_new": false,
      "cr": 0.341,
      "rating_average": null,
      "rating_count": null,
      "missing_qualifications": 0,
      "open_url": "/wp-json/simple-offerwall/v1/surveys/6232459/open"
    }
  ]
}
```

The SPA never sees the upstream `survey.url` directly — it only sees our internal `open_url`, which the SPA hits and follows the `redirect_url` returned.

## Appendix C — Postback examples (hosted on `example.com`)

These three examples show real request URLs ayeT-Studios would send to a site running SimpleOfferwall at `example.com`, and the plugin's expected behaviour for each.

### C.1 Conversion — survey completed (user earns a reward)

ayeT-Studios calls our REST endpoint with every macro substituted as a query parameter. The source IP must be one of the whitelisted ayeT-Studios IPs (e.g. `51.79.101.241`).

```
GET https://example.com/wp-json/simple-offerwall/v1/postback/ayet12
    ?transaction_id=ayt_5f8a3c2b9d
    &external_identifier=sowpl-4287
    &user_id=900112
    &placement_identifier=offerwall_main
    &adslot_id=17330
    &sub_id=PL-1
    &ip=203.0.113.44
    &offer_id=6232459
    &offer_name=Technology%20survey%20Q4
    &store_id=
    &device_uuid=8a1c2d3e4f5e6d7c8b9a0f1e2d3c4b5a
    &device_make=Google
    &device_model=Pixel%207
    &advertising_id=38400000-8cf0-11bd-b23e-10b96e40000d
    &sha1_android_id=
    &sha1_imei=
    &is_chargeback=0
    &callback_type=survey
    &callback_ts=1734249600
    &click_date=2026-12-14%2010:32:11
    &payout_usd=1.34
    &currency_amount=32.21
    &currency_identifier=Coins
    &currency_conversion_rate=24.04
    &custom_1=4287-dev-12
    &custom_2=
    &custom_3=
    &custom_4=
    &custom_5=
```

Plugin behaviour:

1. Verify the source IP (`51.79.101.241`) is in the ayeT-Studios whitelist cached by the plugin (see §3.4). Any other IP is logged as `postback_ip_blocked` and the request is ignored with a 200 reply.
2. Normalise the payload via `AyetstudiosAdapter::normalizePostback()`.
3. Look up `external_identifier=sowpl-4287` in `wp_sow_users` (or `ExternalIdentifier::parse()` to get the int id, then `UserRepository::findById(4287)`). Unknown user → log `postback_unknown_user`, reply 200, do nothing.
4. Idempotency: check `wp_sow_transactions` for `(network='ayetstudios', network_transaction_id='ayt_5f8a3c2b9d')`. Already present → reply `200 {"status":"ALREADY_PROCESSED"}`.
5. Fraud rules: `FraudService::evaluate('postback', …)` runs the admin rules engine, velocity checks, and `unexpected_device` check against `wp_sow_user_devices` for the user. A `block` decision logs `postback_blocked` and replies `200 {"status":"BLOCKED"}` without crediting.
6. Compute `reward_usd = payout_usd * reward_share_pct / 100 = 1.34 * 70 / 100 = 0.94` (reward share configurable in plugin settings).
7. Insert a `wp_sow_transactions` row with `type='credit'`, `direction='in'`, `status='confirmed'` (because `callback_type=survey`), and store the entire raw payload in `raw_payload` for audit.
8. Update the user: `balance += 0.94`, `lifetime_earned += 0.94`.
9. Update `wp_sow_surveys` row for `(user_id=4287, network_survey_id=6232459)`: `status='completed'`, `completed_at=NOW()`.
10. Reply `HTTP 200 {"status":"OK"}`.

### C.2 Chargeback — survey disqualified after the fact

A chargeback reuses the original `transaction_id` prefixed with `r-`. `payout_usd` and `currency_amount` are negative.

```
GET https://example.com/wp-json/simple-offerwall/v1/postback/ayet12
    ?transaction_id=r-ayt_5f8a3c2b9d
    &external_identifier=sowpl-4287
    &adslot_id=17330
    &offer_id=6232459
    &is_chargeback=1
    &chargeback_reason=quality_disqualification
    &chargeback_date=2026-12-15%2008:14:00
    &payout_usd=-1.34
    &currency_amount=-32.21
    &callback_type=chargeback
    &callback_ts=1734336000
```

Plugin behaviour:

1. IP whitelist + user lookup as above.
2. Idempotency check on `transaction_id='r-ayt_5f8a3c2b9d'` — if we've already processed this chargeback, reply `ALREADY_PROCESSED`.
3. Strip the `r-` prefix → original tid `ayt_5f8a3c2b9d`; find the original `credit` transaction. If not found, log `NO_ORIGINAL_TX` and reply `200`.
4. Insert a mirrored `wp_sow_transactions` row: `type='chargeback'`, `direction='out'`, `payout_usd=-1.34`, `reward_usd=-0.94`, `currency_amount=-32.21`, `is_chargeback=1`, `chargeback_reason='quality_disqualification'`, `status='reversed'`.
5. Decrement the user's `balance` by `0.94` (or `pending_balance` if the original was still pending). Do not let `balance` go below 0 — if the user already withdrew the funds, the balance goes to negative and the admin sees a `negative_balance` fraud event for manual recovery.
6. Update `wp_sow_surveys.status='charged_back'`.
7. Reply `HTTP 200 {"status":"CHARGED_BACK"}`.

### C.3 What the admin configures in the ayeT-Studios dashboard

In the ayeT-Studios publisher dashboard, edit the placement's conversion callback URL and paste the following template. `ayet12` is the provider hash — the unique 6-character string from the plugin's Networks page (§5.12); substitute your own value. The macros in curly braces are substituted by ayeT-Studios at call time; the rest are literal.

```
https://example.com/wp-json/simple-offerwall/v1/postback/ayet12?transaction_id={transaction_id}&external_identifier={external_identifier}&payout_usd={payout_usd}&currency_amount={currency_amount}&currency_identifier={currency_identifier}&is_chargeback={is_chargeback}&chargeback_reason={chargeback_reason}&chargeback_date={chargeback_date}&callback_type={callback_type}&callback_ts={callback_ts}&click_date={click_date}&offer_id={offer_id}&offer_name={offer_name_sanitized}&adslot_id={adslot_id}&sub_id={sub_id}&placement_identifier={placement_identifier}&ip={ip}&device_uuid={device_uuid}&device_make={device_make}&device_model={device_model}&advertising_id={advertising_id}&custom_1={custom_1}&custom_2={custom_2}&custom_3={custom_3}&custom_4={custom_4}&custom_5={custom_5}
```

Notes:

* `offer_name_sanitized` is used because the unsanised version can contain characters that break URL parsing; the plugin re-validates and escapes everything server-side anyway.
* The same callback URL is used for both conversions and chargebacks — ayeT-Studios sets `is_chargeback` and the `r-` prefix automatically for chargebacks.
* Always reply `HTTP 200` for every accepted postback, even on fraud/unknown-user/no-original-tx cases; otherwise ayeT-Studios retries up to 12 times over 1 hour.

## Appendix D — WP Bones implementation mapping

This appendix maps every plan concept onto its WP Bones 3.x equivalent, with code examples for the critical pieces. Docs: https://wpbones.com/docs/.

### D.1 Concept mapping

| Plan concept (sections §5–§15) | WP Bones implementation |
| --- | --- |
| Plugin bootstrap (`simple-offerwall.php`) | WP Bones main plugin file (header + `Version`), bootstraps the framework and service providers |
| `includes/Rest/*Controller.php` | `src/API/*Controller.php` extending `SimpleOfferwall\WPBones\Routing\API\RestController`; routes declared in `src/API/route.php` with the `Route::` facade |
| REST namespace `simple-offerwall/v1` | WP Bones vendor folder `simpleofferwall/v1` → URLs are `/wp-json/simpleofferwall/v1/...` |
| `includes/Repository/*Repository.php` | `src/Models/*` extending `SimpleOfferwall\WPBones\Database\Model` (query-builder + WP prefix handling); Eloquent (`Illuminate\Database\Eloquent\Model`) where relationships pay off |
| `CREATE TABLE` DDL in §5 | one migration per table: `php bones migrate:create <Name>` → `database/migrations/<ts>_create_<name>_table.php`, anonymous class + `$this->create()` (see D.2) |
| Fraud-rules seed (Appendix A) | seeder-style migration inserting default `wp_sow_fraud_rules` rows |
| Admin pages (§1.3) | `config/menus.php` items with `'route' => ['get' => 'Http\Controllers\SettingsController@index']` + Blade views in `resources/views` (see D.4) |
| Admin SPA (§13.5) | Vite project in `resources/react/admin`, mounted inside a Blade-rendered admin page |
| User SPA (§13) | Vite project in `resources/react/user`, bundle enqueued by an asset service provider; default theme in `assets/themes/default` |
| Cron jobs (§15.4) | a service provider registers each `sow_*` hook with `wp_schedule_event` on activation |
| Rewrite rules (§15.1) | service provider hooking `init` / `query_vars` / `template_redirect` |
| `Settings::get()` / options | `wp_options` via `SimpleOfferwall()` helper / WP Bones options API in `config/plugin.php` |
| Logging | `logger()` helper (WP Bones) → plugin log file; used in postback + adapter error paths |
| `get_option('sow_…')` legacy keys | superseded by `wp_sow_providers` columns (§5.12) |

### D.2 Example migration — `wp_sow_users` (`database/migrations/2026_12_14_100000_create_users_table.php`)

```php
<?php
if (! defined('ABSPATH')) {
  exit;
}
use SimpleOfferwall\WPBones\Database\Migration;

/*
 * Runs once on every site, in file name order, the first time the plugin loads after it
 * arrives (php bones migrate runs it on this site now). Once released, leave it as it is:
 * a change to the table goes in a new migration.
 */
return new class extends Migration
{
  public function up()
  {
    $this->create('sow_users', "(
      id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      external_identifier VARCHAR(64)  NOT NULL,
      email             VARCHAR(191) NOT NULL,
      email_normalized  VARCHAR(191) NOT NULL,
      password_hash     VARCHAR(255) NOT NULL,
      password_algo     VARCHAR(16)  NOT NULL DEFAULT 'argon2id',
      status            VARCHAR(20)  NOT NULL DEFAULT 'active',
      ban_reason        VARCHAR(255) NULL,
      balance           DECIMAL(14,4) NOT NULL DEFAULT 0,
      pending_balance   DECIMAL(14,4) NOT NULL DEFAULT 0,
      lifetime_earned   DECIMAL(14,4) NOT NULL DEFAULT 0,
      lifetime_paid_out DECIMAL(14,4) NOT NULL DEFAULT 0,
      country_code      CHAR(2)  NULL,
      signup_ip         VARCHAR(45) NOT NULL,
      signup_device_id  BIGINT UNSIGNED NULL,
      email_verified_at DATETIME NULL,
      profile_completed_at DATETIME NULL,
      payout_method    VARCHAR(20) NOT NULL DEFAULT 'paypal',
      payout_address   VARCHAR(255) NULL,
      payout_method_verified_at DATETIME NULL,
      created_at       DATETIME NOT NULL,
      updated_at       DATETIME NOT NULL,
      last_login_at    DATETIME NULL,
      PRIMARY KEY (id),
      UNIQUE KEY uniq_external (external_identifier),
      UNIQUE KEY uniq_email (email_normalized),
      KEY idx_status (status),
      KEY idx_country (country_code)
    ) {$this->charsetCollate}");
  }
};
```

Notes: `$this->create('sow_users', ...)` prepends the site's `$wpdb->prefix` (so `wp_sow_users` on a `wp_` install) and `{$this->charsetCollate}` emits the correct charset/collation clause. Set `protected $usePrefix = false;` only for tables that must live outside the WP prefix — we never do. All other §5 tables follow the same pattern, one migration each. Later schema changes (e.g. new columns) are new migration files calling raw SQL via `$wpdb`/the query builder — never edit a released migration.

### D.3 Example Model — `src/Models/Users.php`

```php
<?php
namespace SimpleOfferwall\Models;

use SimpleOfferwall\WPBones\Database\Model;

class Users extends Model
{
  /** The table associated with the model — prefix is added automatically. */
  protected $table = 'sow_users';

  protected $primaryKey = 'id';

  public function devices()
  {
    return $this->hasMany(UserDevices::class, 'user_id');
  }

  /** Example from §7.3: find a user by their canonical external identifier. */
  public static function findByExternalIdentifier(string $extId): ?self
  {
    return self::where('external_identifier', $extId)->first();
  }
}
```

Usage in services (query-builder API):

```php
use SimpleOfferwall\Models\Users;

$user = Users::where('status', 'active')->where('id', '>', 100)->orderBy('created_at')->limit(10)->get();
$user = Users::findByExternalIdentifier('sowpl-4287');
```

For transaction-heavy operations (the §12.4 atomic gift-card reservation `SELECT … FOR UPDATE`), drop to `\wpdb` / `DB::transaction()` inside the Model — the query builder does not own transactions exclusively.

### D.4 Example admin route — `config/menus.php` + controller + Blade view

```php
// config/menus.php
return [
  'simple_offerwall' => [
    'page_title' => 'SimpleOfferwall',
    'menu_title' => 'SimpleOfferwall',
    'capability' => 'manage_options',
    'icon'      => 'dashicons-money-alt',
    'items'     => [
      ['page_title' => 'Settings', 'route' => ['get' => 'Settings\SettingsController@index']],
      ['page_title' => 'Networks', 'route' => ['get' => 'Networks\NetworksController@index']],
      ['page_title' => 'Users',    'route' => ['get' => 'Users\UsersController@index']],
    ],
  ],
];
```

```php
// src/Http/Controllers/Networks/NetworksController.php
namespace SimpleOfferwall\Http\Controllers\Networks;

use SimpleOfferwall\Http\Controllers\Controller;

class NetworksController extends Controller
{
  public function index()
  {
    // renders resources/views/networks/index.blade.php
    return view('networks.index');
  }
}
```

The Blade view mounts the React admin SPA (from `resources/react/admin`) and passes it the REST base (`/wp-json/simpleofferwall/v1`) and nonce via `wp_localize_script` / `wp_add_inline_script`.

### D.5 Example REST route + controller (`src/API/route.php` + `src/API/PostbackController.php`)

```php
// src/API/route.php
use SimpleOfferwall\WPBones\Routing\API\Route;

// user-facing
Route::post('/auth/register', '\SimpleOfferwall\API\AuthController@register',
  ['permission_callback' => '__return_true']);
Route::get('/surveys', '\SimpleOfferwall\API\SurveysController@list',
  ['permission_callback' => '__return_true']);      // bearer-token auth inside the controller
Route::get('/offers', '\SimpleOfferwall\API\OffersController@list',
  ['permission_callback' => '__return_true']);

// admin (WP cookie + nonce auth)
Route::get('/admin/networks', '\SimpleOfferwall\API\Admin\NetworksController@index',
  ['permission_callback' => fn() => current_user_can('manage_options')]);

// postback — one per provider hash, see §11.1
foreach (\SimpleOfferwall\Models\Providers::all() as $provider) {
  Route::request(['GET', 'POST'], '/postback/' . $provider->provider_hash,
    '\SimpleOfferwall\API\PostbackController@dispatch',
    ['permission_callback' => '__return_true']);
}
```

```php
// src/API/PostbackController.php (abridged — full logic in §11.2)
namespace SimpleOfferwall\API;

use SimpleOfferwall\WPBones\Routing\API\RestController;

class PostbackController extends RestController
{
  public function dispatch($request = null)
  {
    $req = $request ?? $this->request;
    // ... §11.2: provider lookup by hash, IP whitelist, signature,
    // PostbackParamMapper, PostbackService::handle(), ack ...
    return $this->response(['status' => 'OK'], 200);
  }
}
```

### D.6 bones CLI commands used in this project

| Command | Where used |
| --- | --- |
| `php bones install` | one-time scaffold setup (composer install) |
| `php bones rename "Simple Offerwall" SimpleOfferwall` | one-time plugin naming (name/namespace/slug/vars/id/main file) |
| `php bones make:api <Name>Controller` | scaffold each REST controller in `src/API/` |
| `php bones make:controller <Name>` | scaffold admin-page controllers in `src/Http/Controllers/` |
| `php bones make:eloquent-model <Name>` | scaffold Eloquent models when needed |
| `php bones migrate:create <Name>` | scaffold one migration per `wp_sow_*` table + the fraud-rules seeder |
| `php bones migrate` | dev/staging: run pending migrations, list them, exit 1 on failure |
| `php bones tinker` | REPL with WordPress loaded — postback dry-runs, fraud-rule evaluation, balance checks |
| `php bones deploy` | production build (composer + frontend, strips dev deps) |

### D.7 Deviations from stock WP Bones

* **Vite instead of webpack for the SPAs** (§13.1): WP Bones' default React pipeline is webpack-based; we keep Vite because it's faster and only the emitted `assets/dist/{user,admin}/main.js` bundle matters to the enqueue service provider.
* **No CPT/taxonomy usage:** everything is custom tables (§5) — WP Bones' CPT service provider is unused.
* **`Database\Model` + occasional Eloquent:** plain query-builder Models are the default for `wp_sow_*` tables; Eloquent is opt-in per model where relationships (users → devices → sessions) justify it.
* **Blade only for admin chrome:** the user-facing UI is the React SPA on custom endpoints (§13.2); Blade renders the admin page wrappers and the SPA bootstrap shells.

## Appendix E — References

* Surveywall API: https://docs.ayetstudios.com/v/product-docs/publisher-api-reference/surveywall-api/surveywall-api
* Profiling answers: https://docs.ayet.io/publishers/surveywall/api/#pass-profiling-answers-optional
* Offerwall callbacks (same params used by surveywall postbacks): https://docs.ayetstudios.com/v/product-docs/callbacks-and-testing/callbacks/offerwall-callbacks
* Postback IP whitelist: https://docs.ayetstudios.com/v/product-docs/callbacks-and-testing/callbacks/ip-whitelist
* Surveywall JS SDK reference: https://cdn.ayet.io/offerwall/js/ayetsurveywallapisdk.min.js (unminified: `ayetsurveywallapisdk_source.js`)
* Working SDK example: https://jsbin.com/nizusojeke/edit?html,output
* Publisher OpenAPI doc: https://www.ayetstudios.com/openapi/publisher-doc
