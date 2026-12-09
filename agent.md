# WordPress Plugin Architecture & Engineering Guide (`AGENTS.md` Template)

> **How to use this file in a new plugin project:**
> 1. Copy this file to the root of your new plugin repository as `AGENTS.md` (and/or `.agents/rules/architecture.md`).
> 2. Replace the placeholders in **§0 Project Identity** with your plugin's slug, PHP namespace, prefix, and REST namespace.
> 3. Keep this file under 24 KB so AI coding agents load it in full.

---

## 0. Project Identity (Fill In Per Plugin)

| Setting | Value | Example |
| --- | --- | --- |
| **Plugin Slug** | `[PLUGIN_SLUG]` | `acme-crm` |
| **Root Namespace** | `[NAMESPACE_ROOT]` | `Acme\Crm` |
| **Function / Option / Table Prefix** | `[PREFIX]` | `acmecrm_` |
| **REST Namespace** | `[REST_NAMESPACE]` | `acme-crm/v1` |
| **Text Domain** | `[TEXT_DOMAIN]` | `acme-crm` |
| **Minimum PHP / WordPress** | `PHP 8.2+` / `WP 5.8+` | `PHP 8.2+` / `WP 6.0+` |

---

## 1. Core Architectural Principles

1. **Vertical Slicing by Feature / Bounded Context.**
   Each feature lives as a self-contained slice under `modules/<feature>/` (admin/public/cron features) or `api/v1/<context>/` (standalone REST integrations). Never organize a plugin by global technical folders like `includes/models/`, `includes/controllers/`, `includes/views/`.
2. **DDD with Strict Inward Dependencies.**
   Inside each slice:
   - `domain/` is **pure PHP**: zero WordPress functions (`get_option`, `wp_kses_post`, `current_user_can`, etc.), zero `$wpdb`, zero `WP_REST_Request`, zero I/O.
   - `application/` orchestrates use cases using only `domain/` models, schemas, policies, and `domain/repository/` + `domain/gateway/` interfaces.
   - `infrastructure/` implements those interfaces with WordPress adapters (options, `$wpdb` tables, `wp_mail`, `wp_remote_*`, REST routers/controllers, admin menus, asset loaders).
   - Dependency direction: `infrastructure → application → domain ← (interfaces) ← infrastructure`.
3. **Lazy Composition Root (`infrastructure/Module.php`).**
   `Module.php` is the **only** file in a slice where concrete classes are instantiated and wired together. Graphs must be built **lazily** for the current request context:
   - Front-end page views must not build admin, import, or REST service graphs.
   - REST graphs are built only inside `rest_api_init`.
   - Admin screens/assets are registered only when `is_admin()` is true.
4. **Pragmatism Over Ceremony.**
   Match complexity to the slice. A simple shortcode or small hook adapter does not need 15 empty directories, but **never** leak WordPress globals/`$wpdb`/HTTP I/O into `domain/`, and **never** skip validation, capability checks, or tests.

---

## 2. Plugin Root & Directory Layout

```text
[PLUGIN_SLUG]/
├── [PLUGIN_SLUG].php          # WP Plugin Header + ABSPATH guard + MAIN_FILE constant + require bootstrap.php
├── index.php                  # "<?php // Silence is golden."
├── bootstrap.php              # Constants, local-config override, ordered slice requires, activation/deactivation hooks
├── shared/                    # Minimal cross-slice kernel (Crypto, SsrfGuard, Clock, Capability helpers) — keep tiny
├── modules/                   # Feature vertical slices (each self-contained)
│   ├── permissions/           # (Optional) Granular capability catalog & role matrix (boot first if used)
│   └── <feature>/             # Feature vertical slice (see §3)
├── api/                       # (Optional) Standalone REST v1 vertical slices if decoupled from modules/
│   ├── register-api.php
│   └── v1/
│       └── <context>/
│           ├── register-<context>.php
│           ├── domain/
│           ├── application/
│           └── infrastructure/
├── templates/                 # (Optional) Overridable PHP email / front-end templates
└── tests/                     # Standalone CLI PHP unit & contract tests (runnable without WP runtime)
    └── <feature>-test.php
```

### 2.1 Root Bootstrap Rules
- Keep `[PLUGIN_SLUG].php` minimal (header + `defined('ABSPATH') || exit;` + `define('[PREFIX_UPPER]_MAIN_FILE', __FILE__);` + `require_once __DIR__ . '/bootstrap.php';`).
- In `bootstrap.php`:
  - Only load `local-config.php` (gitignored) when `wp_get_environment_type() === 'local' && file_exists(...)`.
  - Load permission/capability modules **before** other slices if menus call capability helpers at registration time.
  - Register activation/deactivation hooks against `[PREFIX_UPPER]_MAIN_FILE`, never against `bootstrap.php` or slice files.
  - Always unschedule every WP-Cron hook registered by the plugin on `register_deactivation_hook`.

---

## 3. Anatomy of a Feature Vertical Slice

```text
modules/<feature>/
├── <feature>.php              # Scoped PSR-4 autoloader + Module::instance(__FILE__)->boot()
├── config/                    # Declarative PHP arrays (schemas, capabilities, static catalogs) — zero side effects
├── domain/
│   ├── exception/             # DomainException subclasses carrying safe message + HTTP status (400/404/409/422)
│   ├── gateway/               # Outbound port interfaces (Clock, CachePurger, Notifier, ExternalClient)
│   ├── model/                 # Pure entities & value objects (final class, strict types, with*() mutators, toArray())
│   ├── policy/                # Pure authorization or eligibility rules (e.g., GrantPolicy)
│   ├── repository/            # Persistence port interfaces (EntityRepository, RateLimiter, StatsRepository)
│   ├── schema/                # Declarative field specs + SettingsNormalizer + Sanitizers interface
│   └── service/               # Pure multi-object domain services / matchers (e.g., DisplayPolicy, PageRuleMatcher)
├── application/
│   ├── mapper/                # Pure data/legacy mappers
│   └── service/               # Use-case services (orchestrate domain + repositories + gateways)
├── infrastructure/
│   ├── Module.php             # Lazy composition root (per-request $shared memoization via ??=)
│   ├── controller/            # Thin REST/AJAX controllers (AdminController, PublicController)
│   ├── rendering/             # Server-side HTML/CSS renderers (esc_* enforced)
│   ├── repository/            # WordPress implementations (Option*Repository, Table*Repository, TransientRateLimiter)
│   ├── router/                # Router.php registering rest_api_init routes + args + permission_callback
│   └── wordpress/             # WP hooks: AdminPage, AssetLoader, Installer, Frontend, WordPressClock, Sanitizers
├── public/                    # (If visitor-facing) Vanilla JS/CSS — zero jQuery, defer, edge-cache friendly
└── ui/                        # (If admin screen) Zero-build Atomic Design SPA (see §5)
    ├── ui.js
    ├── foundation/
    ├── atoms/
    ├── molecules/
    ├── organisms/
    ├── templates/
    └── pages/
```

### 3.1 Slice Bootstrap & Autoloading (`<feature>.php`)
Every slice registers its own lightweight PSR-4-style autoloader so no Composer vendor directory is required in production unless explicitly desired:

```php
<?php
if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(function (string $class): void {
    $prefix = '[NAMESPACE_ROOT]\\<Feature>\\';
    if (0 !== strpos($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

function [prefix]_[feature](): \[NAMESPACE_ROOT]\<Feature>\infrastructure\Module
{
    return \[NAMESPACE_ROOT]\<Feature>\infrastructure\Module::instance(__FILE__);
}

[prefix]_[feature]()->boot();
```

### 3.2 Lazy Composition Root (`infrastructure/Module.php`)
- `boot()` registers only lightweight hooks (`Installer::register()`, `rest_api_init`, `is_admin()` → `AdminPage::register()`, else `wp` → `Frontend::register()`).
- Build `Router` + controllers + write services **inside** the `rest_api_init` closure.
- Memoize shared dependencies per request with `$this->shared[__FUNCTION__] ??= ...`.
- **Never** instantiate concrete repositories or services inside controllers or application services — inject everything through constructors.

### 3.3 Domain & Schema Rules
- **Normalize on write, trust on read.** Define a declarative schema in `domain/schema/*Schema.php` and pass untrusted input (REST body, imports, stored options) through a `SettingsNormalizer` (using a `domain\schema\Sanitizers` port implemented in `infrastructure\wordpress\WordPressSanitizers`). Unknown keys are dropped; invalid values fall back to safe defaults.
- **No magic arrays without shapes.** Model core concepts as `final class` value objects/entities in `domain/model/` with explicit typed properties, domain predicates (`isEnabled()`, `name()`), and `with*()` methods returning new instances.
- **Domain exceptions** (`domain/exception/<Feature>Exception.php`) carry a safe user-facing message and HTTP code (`400`, `403`, `404`, `409`, `422`). Controllers catch them and convert them to `WP_Error` / `WP_REST_Response`; unexpected `\Throwable` errors are logged once server-side and never leak internals to the client.

---

## 4. WordPress, Database & Performance Standards

### 4.1 Database Migrations (`infrastructure/wordpress/Installer.php`)
- **Do not rely on `register_activation_hook` for schema changes.** Managed hosts, CLI deployments, zip uploads, and custom auto-updaters often replace files without firing activation.
- Store an autoloaded schema version option (`[prefix]<feature>_db_version`) and check it on `init` (priority `5`). Return immediately when it matches `SCHEMA_VERSION` (cost: 1 autoloaded option lookup).
- Use `require_once ABSPATH . 'wp-admin/includes/upgrade.php';` and `dbDelta(...)`:
  - Two spaces after `PRIMARY KEY` (`PRIMARY KEY  (id)`).
  - One field/index definition per line.
  - Always append `$wpdb->get_charset_collate()`.
  - Prefix all custom tables with `{$wpdb->prefix}[prefix]<feature>_<entity>`.

### 4.2 Options & Autoload Discipline
- Pass `autoload = true` **only** for small, hot-path options needed on front-end requests or `init` (e.g., active front-end settings, `db_version`).
- Pass `autoload = false` for large payloads, scan results, logs, import histories, or admin-only configurations.

### 4.3 REST API Conventions (`infrastructure/router/Router.php` + `controller/`)
- Version every route under `[REST_NAMESPACE]/<feature>/...`.
- Validate route params with WordPress `args` (`type`, `required`, `minimum`, `enum`, `sanitize_callback`, `validate_callback`).
- Admin mutations should return `{ "message": "...", ...updatedState }` so the UI updates optimistically/directly without a second round-trip GET.
- For external integrations (webhooks, n8n, headless scripts), use standard WordPress authentication (Application Passwords via HTTP Basic Auth) or cryptographic request signatures — never invent custom username/password body auth.

### 4.4 Front-End Runtime Performance
- **Zero cost when unused:** On `wp`, check whether any active rule/feature applies to the current request before enqueueing scripts or styles.
- **No jQuery on the public front end:** Write modern vanilla JS (`defer`), CSS using transform/opacity animations (avoid layout shifts/CLS), and keep inline critical CSS minimal.
- **Edge-cache compatibility:** Keep visitor-specific or time-dependent display logic (schedules, cookies/localStorage dismissals, countdowns, device/viewport checks) in client-side JS so full-page HTML stays cacheable on Cloudflare / WP Cloud / Nginx FastCGI.

---

## 5. Admin UI Architecture (Zero-Build Atomic Design)

Avoid heavy Node/Webpack/Vite build pipelines inside WordPress plugins unless a complex rich app truly demands it. Use the zero-build layered Atomic Design architecture:

```text
ui/
├── ui.js                      # Declares window.[prefix][Feature]UI = { foundation:{}, atoms:{}, molecules:{}, organisms:{}, templates:{}, pages:{} }
├── foundation/                # tokens (CSS vars), dom helper (h()), api client (fetch + X-WP-Nonce), form binding, formatters
├── atoms/                     # button, toggle, badge, icon, select, text-input, color-input, spinner
├── molecules/                 # field, form-field, notice, tab-nav, empty-state, repeater, search-field
├── organisms/                 # modal-dialog, confirm-dialog, save-bar, page-header, feature-specific editors/tables
├── templates/                 # page-shell, two-pane
└── pages/                     # <feature>/<feature>.php (mount shell only) + <feature>.js + <feature>.css
```

### 5.1 Asset Loading & Layer Rules
- **Component convention:** Every component lives in `ui/<layer>/<component>/<component>.js` (and optional `<component>.css`).
- **Strict layer dependency:** `ui.js → foundation → atoms → molecules → organisms → templates → pages`.
  - A component may only reference lower layers at load time, and sibling components only inside function bodies (call time).
- **`AssetLoader.php`:** Auto-discovers `ui/{layer}/*/*.{js,css}` sorted alphabetically, enqueues each layer with `$deps` set to the previous layer's handles, sets version to `(string) filemtime($file)` (never stale caches), and calls `wp_localize_script()` on the root `ui.js` handle with:
  - `api_base`: `rest_url('[REST_NAMESPACE]/<feature>')`
  - `nonce`: `wp_create_nonce('wp_rest')`
  - `can`: associative map of `current_user_can(...)` booleans for UI gating (advisory only — backend still enforces every capability).
- **API Client (`foundation/api/api.js`):** Build URLs with `new URL(base + path, window.location.origin)` and `searchParams` so both pretty permalinks (`/wp-json/...`) and plain permalinks (`?rest_route=...`) work seamlessly. Always send `'X-WP-Nonce': config().nonce` and `credentials: 'same-origin'`.
- **WordPress Look & Feel:** Wrap core wp-admin classes (`.wrap`, `.button`, `.button-primary`, `.notice`, `.spinner`) in module-scoped BEM classes (`[prefix]-<slug>-*`) to prevent style collisions with WordPress core or other plugins.

---

## 6. Security Non-Negotiables (WordPress Hardening)

Every slice and PR must satisfy **all** of the following:

1. **Direct Access Guard:** Every PHP file starts with `if (!defined('ABSPATH')) { exit; }`.
2. **Authorization & Object-Level Access Control (No IDOR):**
   - Every REST route must define a strict `permission_callback` checking a granular capability (`current_user_can('[prefix]edit_<feature>')`), **never** `__return_true` on private or mutating routes. (If a route uses cryptographic signature verification in the callback or is intentionally public, document that explicitly in `Router.php`.)
   - Object mutations/reads on posts/CPTs must check object-level capabilities (`current_user_can('edit_post', $postId)` / `current_user_can('read_post', $postId)`), not just generic `edit_posts`.
   - Public GET endpoints must **never** return `draft`, `pending`, `private`, or `trash` content to unauthenticated callers.
   - Admin AJAX handlers (`wp_ajax_*`) must verify **both** `check_ajax_referer(...)` and `current_user_can(...)`. Do not register `wp_ajax_nopriv_*` unless an intentionally public unauthenticated endpoint is required, and rate-limit/honeypot it.
   - Define granular `[prefix]<action>_<feature>` capabilities in one source-of-truth config rather than overloading `manage_options`.
3. **Sanitization & Output Escaping:**
   - Sanitize all inputs at the infrastructure boundary (`sanitize_text_field`, `sanitize_key`, `sanitize_email`, `esc_url_raw`, `absint`, `wp_kses_post` for allowed HTML) or via `SettingsNormalizer`.
   - Escape all outputs at render time (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`, `wp_kses_post`, `wp_json_encode`).
   - Database queries: **always** use `$wpdb->prepare(...)` for dynamic values; never concatenate user input or variables into SQL strings. For `LIKE`, escape with `$wpdb->esc_like()`.
4. **Secrets, Encryption & Client Exposure:**
   - **Never** hardcode API keys, tokens, or secrets in plugin source. Read server secrets from a `wp-config.php` constant first, or an encrypted `wp_options` entry as fallback.
   - Encrypt secrets at rest (e.g., OpenSSL `aes-256-gcm` or `aes-256-cbc` + HMAC, key derived from `wp_salt('auth')`, random IV per write). Never re-render saved secrets in admin HTML inputs; show a masked/configured state instead.
   - **Never** pass server-side tokens or credentials via `wp_localize_script()`. Proxy external authenticated requests through a server-side REST/AJAX endpoint.
5. **CSRF & SSRF Protection:**
   - External OAuth flows must generate a cryptographically random `state` token (stored per user/transient) and verify it with `hash_equals()` on callback.
   - Any endpoint or feature fetching a remote URL (`wp_safe_remote_get` / sideloading) must enforce `http`/`https` schemes and reject private, loopback, link-local, and cloud metadata IPs (`127.0.0.0/8`, `10.0.0.0/8`, `169.254.0.0/16`, `172.16.0.0/12`, `192.168.0.0/16`, `::1`, `fc00::/7`, `fe80::/10`).
6. **Public Form & Event Abuse Prevention:**
   - Public endpoints (lead forms, analytics beacons) that cannot use nonces on cached pages must validate payloads strictly, include a honeypot field, and enforce IP/visitor rate limiting (e.g., via `TransientRateLimiter` behind a `RateLimiter` domain interface).

---

## 7. Testing & Verification Workflow

### 7.1 Zero-WP-Bootstrap CLI Tests (`tests/<feature>-test.php`)
Because `domain/` and `application/` have zero WordPress dependencies, test them directly with plain PHP CLI scripts:

```php
<?php
// php tests/<feature>-test.php
define('ABSPATH', __DIR__ . '/');

// Require domain/application classes (or slice autoloader) and inject in-memory fakes
// implementing domain/repository/* and domain/gateway/* interfaces.
```

- Test every `SettingsNormalizer` field, boundary, and unknown-key drop.
- Test every domain `Policy`, `Matcher`, `Model`, and `ApplicationService` edge case (404s, 409s, rate limits, date/timezone boundaries).
- Keep infrastructure/WP adapter logic thin enough that bugs cannot hide outside domain/application.

### 7.2 Mandatory Agent Checks Before Finishing Any Change
1. Run `php -l` on every created or modified PHP file.
2. Run every relevant test script (`php tests/<feature>-test.php`) and confirm 0 failures.
3. Verify no `ABSPATH` guards, capability checks, nonces, `$wpdb->prepare()`, or escaping calls were omitted.
4. Check `Module.php` to confirm front-end requests do not eagerly instantiate admin or REST dependencies.

---

## 8. Step-by-Step Checklist: Adding a New Vertical Slice

1. **Capabilities & Config (`config/`):** Define `[prefix]*` capabilities (and register them in your central capability catalog if present) plus declarative schemas/defaults.
2. **Domain (`domain/`):** Create models, schema definitions, repository/gateway interfaces, domain exceptions, and pure policies/services. Verify zero `wp_*` or `$wpdb` symbols exist in `domain/`.
3. **Unit Tests (`tests/<feature>-test.php`):** Write CLI tests with in-memory fakes covering domain rules, normalization, and application services.
4. **Application (`application/`):** Implement use-case services and mappers consuming only domain ports.
5. **Infrastructure (`infrastructure/`):**
   - Implement `repository/` and `wordpress/` adapters (`Installer.php` if custom tables are needed, `AdminPage.php`, `AssetLoader.php`).
   - Implement `controller/` and `router/Router.php` with strict `permission_callback` and `args`.
   - Wire everything lazily in `infrastructure/Module.php`.
6. **UI / Public (`ui/`, `public/`):** Build Atomic Design layers (`foundation → atoms → molecules → organisms → templates → pages`) with no build step, or lightweight vanilla JS/CSS in `public/`.
7. **Wire & Verify:** Require `modules/<feature>/<feature>.php` in `bootstrap.php`, register any deactivation cleanup hooks, run `php -l` on all PHP files, and run `php tests/<feature>-test.php`.
