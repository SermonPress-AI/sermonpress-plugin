# SermonPress AI

> Connect a SermonAudio broadcaster to WordPress, browse and filter its sermon catalog, import sermons with Gutenberg-ready AI transcripts, and keep everything in sync automatically in the background.

SermonPress AI is a WordPress plugin that imports sermons from [SermonAudio](https://www.sermonaudio.com/) into the **Church Content – Sermons, Events and More** plugin (`ctc_sermon` post type). Each imported sermon gets its audio/video embeds, PDF, featured image, speaker/series/book/topic/tag taxonomies, and an optional full transcript rendered as native Gutenberg blocks.

| | |
| --- | --- |
| **Version** | 1.0.0 |
| **Requires WordPress** | 5.8+ |
| **Requires PHP** | 8.2+ (with the OpenSSL extension) |
| **Required plugin** | [Church Content – Sermons, Events and More](https://wordpress.org/plugins/church-theme-content/) |
| **License** | MIT |
| **Text domain** | `sermonpress-ia` |
| **REST namespace** | `sermonpress-ia/v1` |

---

## Table of contents

1. [Features](#features)
2. [Requirements](#requirements)
3. [Installation](#installation)
4. [Configuration](#configuration)
5. [Using the admin dashboard](#using-the-admin-dashboard)
6. [How importing works](#how-importing-works)
7. [Background jobs](#background-jobs)
8. [Auto-sync scheduler](#auto-sync-scheduler)
9. [Data stored by the plugin](#data-stored-by-the-plugin)
10. [Capabilities & permissions](#capabilities--permissions)
11. [REST API reference](#rest-api-reference)
12. [Security](#security)
13. [Architecture](#architecture)
14. [Development & testing](#development--testing)
15. [Uninstall / deactivation](#uninstall--deactivation)
16. [License](#license)

---

## Features

- **Broadcaster connection**: paste a SermonAudio broadcaster URL or ID plus your API key. The plugin checks the connection and caches the broadcaster profile (name, location, image, sermon count).
- **Catalog browser**: page through the broadcaster's sermons with search (optionally inside transcripts) and filters for speaker, series, Bible book, event type, year, date range, and media type (audio, video, PDF). You can sort the results. Sermons you have already imported are marked as imported, with or without a transcript.
- **One-click import** of a single sermon as `publish` or `draft`.
- **Bulk background imports**: import a set of selected sermons or a whole date range. Imports run as resumable background jobs through WP-Cron, and you can pause, resume or cancel them.
- **AI transcripts as Gutenberg blocks**: SermonAudio transcripts arrive as plain text, JSON, or SRT/VTT subtitles. The plugin turns them into clean paragraphs inside a `core/group` block.
- **Safe re-imports**: when a sermon is already in WordPress, choose to skip it, add only a missing transcript (your editorial blocks stay untouched), or overwrite it.
- **Church Content integration**: fills the native `_ctc_sermon_*` meta and the speaker, series, book, topic and tag taxonomies, then runs Church Content's own `ctc_correct_sermon()`.
- **Featured images** are downloaded from the SermonAudio thumbnail into the Media Library. The URL goes through an SSRF check first.
- **Auto-sync**: a scheduled job that checks SermonAudio 1–24 times a day and imports new sermons from a lookback window.
- **Zero-build admin UI**: plain JavaScript and CSS organized with Atomic Design. No Node or webpack step.

---

## Requirements

- WordPress **5.8** or newer.
- PHP **8.2** or newer with **OpenSSL**, which encrypts the stored API key.
- **Church Content – Sermons, Events and More** (`church-theme-content`), installed and active. Without it the dashboard shows a dependency gate with one-click **Install** / **Activate** links, and imports and auto-sync are blocked.
- A **SermonAudio API key** and a **broadcaster ID**.
- A working **WP-Cron** (or a real system cron calling `wp-cron.php`) for background jobs and auto-sync.

---

## Installation

1. Copy the plugin folder into `wp-content/plugins/sermonpress-ia/`, or clone it there:
   ```bash
   cd wp-content/plugins
   git clone https://github.com/SermonPress-AI/sermonpress-plugin.git sermonpress-ia
   ```
2. Install and activate **Church Content – Sermons, Events and More**.
3. Activate **SermonPress AI** from **Plugins**.
4. Open **SermonPress AI** in the WordPress admin menu (microphone icon).

On activation the plugin:
- grants every SermonPress capability to the **Administrator** role,
- creates the background-job database tables,
- stores the schema version options.

Schema upgrades also run on `init` (priority 5), driven by version options. Deployments that replace files without firing the activation hook still upgrade correctly.

---

## Configuration

Go to **SermonPress AI → Connection & Settings**.

| Setting | Description | Default |
| --- | --- | --- |
| **Broadcaster** | A SermonAudio broadcaster URL (e.g. `https://www.sermonaudio.com/broadcasters/your-id`) or the bare broadcaster ID. The ID is extracted and validated automatically. | — |
| **API key** | Your SermonAudio API key. Stored encrypted; after saving, only a masked hint (`••••••••abcd`) is shown. | — |
| **Default post status** | `publish` or `draft` for imported sermons. | `publish` |
| **Include transcripts** | Download and embed the AI transcript when one is available. | On |
| **Existing sermon behavior** | What to do when a sermon was already imported (see below). | `inject_missing_transcript` |
| **Import featured image** | Download the sermon thumbnail as the post's featured image (only if the post has none). | On |
| **Map taxonomies** | Assign Church Content speaker, series, book, topic and tag terms. | On |

Use **Test connection** to verify the broadcaster and key before saving. A successful test refreshes the cached broadcaster profile.

### Existing sermon behavior

| Mode | Effect |
| --- | --- |
| `skip` | Leave the existing post untouched. |
| `inject_missing_transcript` | If the post has no transcript yet, append a separator and the transcript group. All existing content stays as it is. Otherwise the post is left alone. |
| `overwrite` | Rebuild the post content from SermonAudio (intro + transcript) and refresh meta and taxonomies. |

### Defining the API key in `wp-config.php` (recommended)

Instead of storing the key in the database, define it as a constant:

```php
define( 'SPIA_SERMONAUDIO_API_KEY', 'your-sermonaudio-api-key' );
```

When this constant is set and not empty, it **always takes precedence** over the stored option, and the UI shows that the key comes from configuration.

### Local-only overrides

In environments where `wp_get_environment_type()` returns `local`, the plugin loads `local-config.php` from the plugin root if that file exists. Use it for developer-only constants. The file is git-ignored and must never be committed.

---

## Using the admin dashboard

The **SermonPress AI** page is a single-page admin app with four tabs:

### 1. Browse & Import Sermons
- Search, filter and page through the broadcaster's catalog (up to 100 per page).
- Each row shows whether the sermon is already in WordPress, whether that post has a transcript, and links to edit or view it.
- **Import** one sermon right away, or tick several and **queue them as a background job**.
- **Import date range**: queue every sermon preached between two dates. Leave both dates empty to import the full catalog.

### 2. Background Jobs
- Lists recent jobs with status, a progress bar, counters (imported / updated / skipped / failed), the sermon being processed, and the last error.
- Open a job to see each item's result.
- **Pause**, **Resume** and **Cancel** controls.
- While a job is running and this page is open, the dashboard also nudges it forward by calling the `tick` endpoint, so progress continues even when WP-Cron is slow.

### 3. Auto-Sync Cron
- Turn scheduled syncing on or off and set how often it runs, the preferred anchor time, the lookback window, post status, transcripts, and existing-sermon behavior.
- Shows the next and last run in the site's timezone, plus the result of the last run.
- **Run now** starts an evaluation immediately.

### 4. Connection & Settings
- Broadcaster and API key setup, connection test, and the import defaults described above.

---

## How importing works

For each sermon, `SermonImportService` (single imports) and `BackgroundImportService` (jobs) follow these steps:

1. **Pre-flight checks.** Church Content must be active (otherwise HTTP 409) and an API key must be configured (otherwise HTTP 400).
2. **Fetch the sermon** from `GET https://api.sermonaudio.com/v2/node/sermons/{id}?lite=false` with the `X-Api-Key` header.
3. **Look for an existing post.** The lookup matches the `_spia_sermonaudio_id` meta on `ctc_sermon` posts and ignores trashed posts.
4. **Apply the existing-sermon behavior** (skip / inject missing transcript / overwrite).
5. **Download and parse the transcript**, if enabled. `TranscriptParser` handles:
   - plain text,
   - JSON payloads (common transcript text fields),
   - SRT / WebVTT subtitles (timestamps and cue numbers are removed).

   It strips the BOM and control characters, normalizes whitespace, and splits very long blocks into readable paragraphs at sentence boundaries. If the transcript fails to download, the error is logged and the sermon is still imported without it.
6. **Build Gutenberg content** with `GutenbergBlockBuilder`:
   - an **intro group** (`.spia-sermon-intro`) with a metadata line (speaker · date · Bible text …) and the sermon description,
   - a `core/separator`,
   - a **transcript group** (`.spia-sermon-transcript`, `id="sermon-transcript"`) with a "Sermon Transcript" heading and one `core/paragraph` per paragraph.

   All text is HTML-escaped.
7. **Resolve post dates** from the SermonAudio preach date and publish timestamp, converted to the site timezone (`post_date` and `post_date_gmt`).
8. **Save the post** with `wp_insert_post` or `wp_update_post`.
9. **Write Church Content meta:**
   - `_ctc_sermon_audio`: SermonAudio audio embed
   - `_ctc_sermon_video`: SermonAudio video embed
   - `_ctc_sermon_pdf`: PDF URL
   - `_ctc_sermon_has_full_text`: `1` when a transcript is present
10. **Write tracking meta** (see [Data stored](#data-stored-by-the-plugin)).
11. **Map taxonomies**, if enabled. Each term is assigned only when its Church Content taxonomy exists.

    | SermonAudio field | Taxonomy |
    | --- | --- |
    | Speaker name | `ctc_sermon_speaker` |
    | Series title | `ctc_sermon_series` |
    | Bible text → book names (via `BibleBookExtractor`, which recognizes common abbreviations) | `ctc_sermon_book` |
    | Event type | `ctc_sermon_topic` |
    | Keywords (split on `,` / `;`, max 15) | `ctc_sermon_tag` |
12. **Sideload the featured image**, if enabled and the post has none yet. The thumbnail URL must pass `SsrfGuard`.
13. **Call `ctc_correct_sermon($postId)`** so Church Content can apply its own media and enclosure fixes.

---

## Background jobs

Bulk imports are stored as **jobs** in two custom tables and processed in small batches through WP-Cron.

### Job types

| Type | Created by |
| --- | --- |
| `selection` | Queuing hand-picked sermons from the catalog browser. |
| `date_range` | Queuing a date range (or the full catalog). |
| `auto_sync` | The auto-sync scheduler. |

### Lifecycle

`pending → running → completed`. A job can also end as `paused` (resumable), `cancelled` or `failed`.

### Processing model

- Each batch processes **5 sermons** (`DEFAULT_BATCH_SIZE`).
- Date-range jobs walk the SermonAudio catalog **100 sermons per API page**, using a stored cursor (`cursor_page`, `cursor_done`). A new page is fetched only after the current page's items are used up, so even very large catalogs never load into memory at once.
- The API request uses a date window padded by **24 hours** on each side, so broadcasters in any timezone are covered. Results are then filtered precisely by the sermon's date in the site timezone.
- After each batch the next one is scheduled through the single event `spia_process_import_job` (2-second delay). When work is queued, `spawn_cron()` is called to start it immediately.
- A per-job **lock (55 s)** stops overlapping cron runs and dashboard ticks from processing the same job twice.
- Every item records its own status, post ID and error message, and the job keeps running totals for imported, updated, skipped and failed sermons.

---

## Auto-sync scheduler

When enabled, the WP-Cron hook `spia_auto_sync_evaluate` runs on a custom interval (`spia_auto_sync_interval`) of `86400 / times_per_day` seconds, with a minimum of 1 hour.

| Setting | Range | Default |
| --- | --- | --- |
| `enabled` | on / off | off |
| `times_per_day` | 1 – 24 | 2 |
| `preferred_time` | `HH:MM`, site timezone | `06:00` |
| `lookback_days` | 0 – 3650 (`0` = full catalog) | 14 |
| `post_status` | `publish` / `draft` | `publish` |
| `include_transcripts` | on / off | on |
| `existing_behavior` | `skip` / `inject_missing_transcript` / `overwrite` | `inject_missing_transcript` |

The next run is lined up with the preferred time. `CronNextRunCalculator` finds the next slot in the series `preferred_time + n × interval` that is strictly in the future, in the site timezone.

Each evaluation:
1. Skips with a recorded reason if Church Content is inactive or SermonAudio is not connected.
2. Otherwise queues an `auto_sync` background job covering `today − lookback_days … today`, using the scheduler's own import options.
3. Records `last_run_at`, `last_run_status` (`queued`, `skipped`, `error`), the message and the job ID.

Saving the schedule re-registers the cron event right away. Disabling it clears the event.

> **Tip:** On low-traffic sites WP-Cron only fires on page visits. For reliable syncing, disable WP-Cron in `wp-config.php` (`define('DISABLE_WP_CRON', true);`) and call `wp-cron.php` from a system cron every few minutes.

---

## Data stored by the plugin

### Options

| Option | Autoload | Content |
| --- | --- | --- |
| `spia_connection_settings` | no | Connection and import settings (normalized array). |
| `spia_sermonaudio_api_key` | no | Encrypted API key (`gcm1:` / `cbc1:` prefixed). |
| `spia_schedule_settings` | no | Auto-sync settings and last-run state. |
| `spia_caps_version` | yes | Capability registration version. |
| `spia_settings_db_version` | yes | Settings schema version. |
| `spia_importer_db_version` | yes | Importer tables schema version. |
| `spia_scheduler_db_version` | yes | Scheduler schema version. |

### Custom tables

- **`{prefix}spia_import_jobs`**: one row per job. It holds the type, status, broadcaster, import options, date range, counters, pagination cursor, current sermon, last error and timestamps.
- **`{prefix}spia_import_job_items`**: one row per sermon in a job. It holds the sermon ID, title, preach date, status, the WordPress post ID, the error message and the processed time.

### Post meta on `ctc_sermon` posts

| Meta key | Content |
| --- | --- |
| `_spia_sermonaudio_id` | SermonAudio sermon ID (used for deduplication). |
| `_spia_broadcaster_id` | Source broadcaster. |
| `_spia_preach_date` | Original preach date. |
| `_spia_publish_timestamp` | SermonAudio publish timestamp. |
| `_spia_sermonaudio_url` | Public sermon page on sermonaudio.com. |
| `_spia_audio_url` / `_spia_video_url` | Best available media URLs. |
| `_spia_last_synced_at` | Unix time of the last import/update. |

### Cron hooks

- `spia_process_import_job` (single events, argument: job ID)
- `spia_auto_sync_evaluate` (recurring, schedule `spia_auto_sync_interval`)

---

## Capabilities & permissions

| Capability | Allows |
| --- | --- |
| `spia_view_sermons` | Open the dashboard, browse the catalog, view jobs, schedule and settings state. |
| `spia_import_sermons` | Import sermons, queue, tick, pause, resume and cancel jobs. |
| `spia_manage_settings` | Change the connection settings and API key, and test the connection. |
| `spia_manage_schedule` | Change the auto-sync schedule and use "Run now". |

All four are granted to **Administrator** on activation (and re-checked on `init`). To give an Editor import rights without settings access, for example:

```php
get_role( 'editor' )->add_cap( 'spia_view_sermons' );
get_role( 'editor' )->add_cap( 'spia_import_sermons' );
```

The UI hides controls based on a capability map it receives. That map is advisory only: **every REST endpoint enforces its capability on the server**.

---

## REST API reference

Base: `/wp-json/sermonpress-ia/v1`. Every endpoint needs an authenticated user with the listed capability: a cookie plus the `X-WP-Nonce` header, or an Application Password.

### Settings

| Method | Route | Capability | Description |
| --- | --- | --- | --- |
| `GET` | `/settings` | view_sermons or manage_settings | Current settings, masked key state, dependency status. |
| `POST` | `/settings` | manage_settings | Save settings. Body: `broadcaster_input`, `api_key`, `clear_api_key`, `default_post_status`, `include_transcripts`, `existing_behavior`, `import_featured_image`, `map_taxonomies`. |
| `POST` | `/settings/test-connection` | manage_settings | Verify a broadcaster and key. Body: `broadcaster_input`, `api_key`, `persist`. |

### Importer

| Method | Route | Capability | Description |
| --- | --- | --- | --- |
| `GET` | `/importer/sermons` | view_sermons | Browse the catalog. Query: `page`, `page_size` (1–100), `search`, `search_transcripts`, `speaker`, `series`, `book`, `event_type`, `year`, `date_from`, `date_to`, `require_audio`, `require_video`, `require_pdf`, `sort_by`. |
| `GET` | `/importer/filters` | view_sermons | Filter options (speakers, series, books, event types, years). |
| `POST` | `/importer/import` | import_sermons | Import one sermon now. Body: `sermon_id` (required), `post_status`. |
| `POST` | `/importer/jobs/selection` | import_sermons | Queue a job for selected sermons. |
| `POST` | `/importer/jobs/date-range` | import_sermons | Queue a job for a date range. |
| `GET` | `/importer/jobs` | view_sermons | List recent jobs. |
| `GET` | `/importer/jobs/{id}` | view_sermons | Job details with items. |
| `POST` | `/importer/jobs/{id}/tick` | import_sermons | Process the next batch right away. |
| `POST` | `/importer/jobs/{id}/pause` | import_sermons | Pause a job. |
| `POST` | `/importer/jobs/{id}/resume` | import_sermons | Resume a paused job. |
| `POST` | `/importer/jobs/{id}/cancel` | import_sermons | Cancel a job. |

### Scheduler

| Method | Route | Capability | Description |
| --- | --- | --- | --- |
| `GET` | `/scheduler` | view_sermons or manage_schedule | Schedule settings, next/last run, site timezone. |
| `POST` | `/scheduler` | manage_schedule | Save the schedule. Body: `enabled`, `times_per_day`, `preferred_time`, `lookback_days`, `post_status`, `include_transcripts`, `existing_behavior`. |
| `POST` | `/scheduler/run-now` | manage_schedule | Run an auto-sync evaluation now. |

Changes return `{ "message": "...", ...updatedState }`, so the UI can refresh without a second request. Domain errors come back as `WP_Error` with a safe message and a fitting HTTP status (400 / 404 / 409 / 422). Unexpected errors are logged on the server and are never shown to the client.

---

## Security

- **Direct access guard**: every PHP file starts with `if (!defined('ABSPATH')) exit;`.
- **Capability checks** on every REST route (`permission_callback`). No route uses `__return_true`.
- **Encrypted credentials**: the API key is encrypted at rest with AES-256-GCM, or AES-256-CBC + HMAC-SHA256 where GCM is unavailable. The key is derived with HKDF from `wp_salt('auth')`, and each write uses a random IV. The saved key is never rendered back into HTML or passed to JavaScript; it can be supplied through the `SPIA_SERMONAUDIO_API_KEY` constant instead.
- **SSRF protection** (`SsrfGuard`): outgoing transcript and thumbnail URLs must be `http`/`https`. The guard blocks `localhost`, `*.local`, `*.internal`, and private, reserved, loopback and link-local addresses, including hostnames that resolve to them.
- **Input normalization**: settings go through declarative schemas (`ConnectionSettingsSchema`, `ScheduleSettingsSchema`). Unknown keys are dropped and invalid values fall back to safe defaults.
- **SQL**: every dynamic query uses `$wpdb->prepare()`.
- **Output escaping**: Gutenberg content is HTML-escaped, and admin output uses `esc_*` functions.

---

## Architecture

The plugin is built from **vertical slices** following **Domain-Driven Design**. Each feature module is self-contained, and dependencies point inward: `infrastructure → application → domain`.

```text
sermonpress-ia/
├── sermonpress-ia.php        # Plugin header, constants, loads bootstrap.php
├── bootstrap.php             # Constants, shared autoloader, module loading, activation/deactivation hooks
├── shared/                   # Small cross-module kernel
│   ├── Capabilities.php      # Capability catalog
│   ├── Crypto.php            # Authenticated encryption for the API key
│   ├── SsrfGuard.php         # Outbound URL validation
│   ├── Clock.php / WordPressClock.php           # Time abstraction (site timezone)
│   └── Sanitizers.php / WordPressSanitizers.php # Sanitization port + WP adapter
├── modules/
│   ├── settings/             # SermonAudio connection, API key, defaults, Church Content dependency check
│   ├── importer/             # Catalog browsing, single import, background jobs, transcripts, Gutenberg
│   ├── scheduler/            # Auto-sync settings and WP-Cron integration
│   └── admin/                # Admin menu page, asset loader, Atomic Design UI
└── tests/                    # CLI tests that run without WordPress
```

### Inside a module

```text
modules/<feature>/
├── <feature>.php             # Module PSR-4 autoloader + Module::instance()->boot()
├── domain/                   # Pure PHP: models, schemas, services, exceptions, repository/gateway interfaces
├── application/service/      # Use cases that orchestrate domain objects through interfaces
└── infrastructure/
    ├── Module.php            # Lazy composition root (the only place concrete classes are wired)
    ├── controller/           # Thin REST controllers
    ├── router/Router.php     # REST route registration, args and permission callbacks
    ├── repository/           # wp_options / $wpdb / post implementations
    ├── gateway/              # SermonAudio HTTP client, verifiers
    └── wordpress/            # Installer, CronHooks, AdminPage, AssetLoader, dependency checker
```

Key rules:
- `domain/` contains **no WordPress calls**, no `$wpdb` and no I/O, so it can be unit-tested with plain PHP.
- Object graphs are built **lazily**: REST services only inside `rest_api_init`, admin assets only when `is_admin()`. Front-end page views pay almost nothing for this plugin.
- Each module registers its own autoloader, so the plugin does not need a Composer `vendor/` directory.

### Admin UI (zero-build Atomic Design)

`modules/admin/ui/` is a vanilla JS single-page app organized by layers. Each layer may depend only on the layers before it:

```text
ui.js → foundation → atoms → molecules → organisms → templates → pages
```

| Layer | Components |
| --- | --- |
| foundation | `tokens` (CSS variables), `dom` (`h()` helper), `api` (fetch client with `X-WP-Nonce`), `format` |
| atoms | `badge`, `button`, `input`, `spinner`, `toggle` |
| molecules | `empty-state`, `field`, `notice`, `tab-nav` |
| organisms | `dependency-gate`, `jobs-monitor`, `page-header`, `schedule-panel`, `sermons-browser`, `settings-panel` |
| templates | `page-shell` |
| pages | `dashboard` |

`AssetLoader.php` discovers `ui/{layer}/*/*.{js,css}` on its own, loads each layer after the previous one, versions every file by its modification time so browsers never use a stale copy, and passes `api_base`, `nonce` and the user's capability map to the page.

### SermonAudio API endpoints used

| Purpose | Endpoint |
| --- | --- |
| List/search sermons | `GET /v2/node/sermons` |
| Sermon detail | `GET /v2/node/sermons/{id}?lite=false` |
| Filter options | `GET /v2/node/broadcasters/{id}/filter_options` |
| Transcript | Download URL provided in the sermon detail (SSRF-checked) |

All requests go to `https://api.sermonaudio.com` with the `X-Api-Key` header.

---

## Development & testing

The domain and application layers have no WordPress dependencies, so the tests are plain PHP scripts with in-memory fakes:

```bash
php tests/settings-test.php
php tests/importer-test.php
php tests/scheduler-test.php
```

Each script prints `OK: <name> passed` on success and exits non-zero on failure.

Before committing a change:
1. Run `php -l` on every PHP file you created or changed.
2. Run all three test scripts.
3. Make sure no `ABSPATH` guard, capability check, nonce, `$wpdb->prepare()` or escaping call was dropped.
4. Make sure `infrastructure/Module.php` does not build admin or REST dependencies on front-end requests.

`agent.md` contains the full architecture and engineering guide for contributors and AI coding agents.

---

## Uninstall / deactivation

On **deactivation** the plugin removes every scheduled `spia_process_import_job` and `spia_auto_sync_evaluate` event. Settings, the job tables and imported sermon posts are kept, so reactivating picks up where you left off.

Imported sermons are ordinary Church Content `ctc_sermon` posts. They stay on the site even if SermonPress AI is removed.

---

## License

Released under the [MIT License](LICENSE). © 2026 SermonPress AI.

- Website: <https://sermonpress.ai/>
- Support: <https://sermonpress.ai/contact-us/>
- GitHub: <https://github.com/SermonPress-AI>
