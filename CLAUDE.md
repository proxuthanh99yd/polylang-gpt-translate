# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Working principles

- Think first: state assumptions, ask when ambiguous, present options instead of choosing silently.
- Simplicity first: minimum code, no unrequested abstractions/features/config, direct WordPress/PHP patterns.
- Surgical changes: touch only needed files/lines, avoid unrelated refactors/reformatting, match existing style.
- Goal-driven execution: every change needs verification. Bugs need reproduction/check first; refactors need before/after verification.
- Push back on complexity. Prefer small diffs and clarification before mistakes.

Plan multi-step work as: `1. Change X → verify: Y`.

## Project overview

WordPress plugin auto-translating Polylang posts, terms, ACF fields, and SEO metadata (RankMath/Yoast) via GPT/OpenAI-compatible chat completions. Also ships a "Web B" cross-site sync server that receives RSA-signed REST requests, imports content, assigns Polylang language, then translates imported posts/terms.

Requires WordPress + Polylang, PHP >= 8.1. ACF, RankMath, Yoast are conditional integrations (guarded by `class_exists`/`function_exists`).

## Commands

```bash
composer install
composer dump-autoload            # REQUIRED after adding/moving/renaming any class file (see Autoloading)

composer test                     # phpunit.xml → Unit + Integration (no WordPress runtime)
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit tests/Unit/LoggerTest.php
vendor/bin/phpunit --filter testMethodName tests/Unit/LoggerTest.php
vendor/bin/phpunit --coverage-html coverage/

# WordPress runtime tests (separate config, not part of `composer test`)
bash bin/install-wp-tests.sh <db-name> <db-user> <db-auth> <db-host> latest
WP_TESTS_DIR=/tmp/wordpress-tests-lib composer test:wp

composer analyse                  # phpstan level 0 over includes/
composer cs                       # phpcs — only Generic.PHP.Syntax, i.e. syntax check, not style
composer test:all                 # test + test:wp + analyse + cs + audit
php -l <file>                     # fastest per-file check after an edit
```

Static analysis is intentionally loose (phpstan level 0, phpcs syntax-only). Do not rely on it to catch logic or type errors — cover behavior with tests instead.

## Autoloading (important)

`composer.json` declares PSR-4 `PLGT\ => includes/`, but files use WordPress kebab-case names (`class-foo-bar.php`), so PSR-4 almost never resolves. **The `classmap` array in `composer.json` is what actually loads every class** and it is currently exhaustive.

Adding a new class file therefore requires two steps or it fatals at runtime:
1. Append the file path to the `classmap` array in `composer.json`.
2. Run `composer dump-autoload`.

## Architecture

### Boot

`polylang-gpt-translate.php` defines `PLGT_PATH`/`PLGT_URL`/`PLGT_VERSION`, loads Composer autoload, `require_once`s the six cross-site-sync server files explicitly, registers activation/deactivation on `PLGT_Loader`, then instantiates `PLGT_Loader` on `plugins_loaded`.

`includes/class-loader.php` branches: `is_admin()` → `PLGT_Admin` + `PLGT_ACF_Option_Page_Metabox`; else `PLGT_Public`. `DOING_AJAX` → `PLGT_Ajax`. Always → `PLGT_Auto_Translate_Loader::init()` + `PLGT_Taxonomy_Columns`.

### Translation flow (the core path)

Only two WordPress hooks start automatic translation, both in `PLGT_Core_Auto_Translate::init_hooks()` (`includes/auto-translate/core/class-core-auto-translate.php`):

- `pll_save_post` → `auto_translate_post()` — **only fires when `$_GET['from_post']` and `$_GET['new_lang']` are present**, i.e. the Polylang "create translation" admin flow. It also guards against re-entry with an `$is_translating` flag.
- `created_term` → `auto_translate_term()`, plus a second `created_term` at priority 20 → `PLGT_ACF_Integration::acf_term_translate_on_save_callback` (registered in `PLGT_Auto_Translate_Loader::init()`).

After title/content update, the same method chains, in order: ACF fields → RankMath (if `plgt_enable_rankmath_translation`) → Yoast (if `plgt_enable_yoast_translation`). Each SEO step is skipped when the post/term update returned `WP_Error`.

GPT calls all funnel through static methods on `PLGT_GPT_API_Handler` (`includes/auto-translate/api/class-gpt-api-handler.php`): `gpt_translate()`, `gpt_translate_batch()`, `translate_editor()` (WYSIWYG + image handling), over `call_gpt_api()`.

### ACF subsystem (`includes/auto-translate/acf/`)

This is the largest and most intricate part; ~80 of the ~106 PHP files live here. Layering, outermost first:

- `integration/class-acf-integration.php` — thin static facade; everything outside ACF calls this, never the internals.
- `handlers/` — post vs term vs only-empty-field entry points.
- `services/`, `managers/`, `updaters/`, `translators/`, `utils/`, `loggers/` — per-entity (post/term) mirrored implementations.
- `fields/post|term|option/` — per-field-type processing. Post side goes through `fields/post/helpers/class-field-type-dispatcher.php`, which switches on `relationship | nested | repeater | media | simple` and delegates to a matching `class-group-*-handler.php`.

Post and term have deliberately parallel, near-duplicated class families (`PLGT_ACF_Post_*` vs `PLGT_ACF_Term_*`). When fixing a bug on one side, check whether the mirror class needs the same fix.

Re-entrancy is controlled by `*_Sync_Guard` / `*_Blocker_Manager` classes — ACF `save_post`/`acf/save_post` hooks are temporarily disabled while the plugin writes translated values. Any new write path into ACF meta must respect these guards or it will recurse.

Both `class-data-importer.php` (163K) and `class-translation-service.php` (40K) in cross-site-sync, plus `class-gpt-api-handler.php` (32K) and `class-settings.php` (34K), are very large — read the relevant method, not the file.

### Cross-site sync server (`includes/cross-site-sync/server/`)

The only namespaced subsystem: `PLGT\CrossSiteSync\Server` (`Sync_REST_API`, `Data_Importer`, `Translation_Service`, `Sync_Settings`, `RSA_Key_Manager`, `Sync_Server_Init`).

Routes under `plgt/v1`: `POST /sync`, `POST /sync-taxonomy`, `GET /sync/public-key`. All three use `'permission_callback' => '__return_true'` **on purpose** — auth happens inside the handler via `verify_authentication()`: `X-Timestamp` (±300s), `X-Nonce` (transient `plgt_sync_nonce_*` replay guard), `X-Signature` (RSA verify over `timestamp . nonce . body`), optional IP whitelist. Never "fix" the permission callback without moving that logic; never log the sensitive headers (`get_safe_headers_for_log()` strips them).

Design docs: `docs/cross-site-sync-*.md`.

### Admin / AJAX / settings

- AJAX: `includes/class-ajax.php` is a facade that only registers `wp_ajax_plgt_*` actions and delegates to `includes/ajax/handlers/`. Add request logic to a handler, not the facade. Shared capability/nonce/language guards live in `includes/ajax/class-ajax-base.php` (`require_capability()`, `require_term_capability()`, `validate_languages()`) — use them instead of re-implementing.
- One AJAX action is registered outside the facade: `wp_ajax_plgt_translate_option_page` in `includes/admin/metaboxes/class-option-page-metabox.php`.
- Settings: `includes/class-settings.php` + `templates/settings.php`. All options are prefixed `plgt_` (`plgt_openai_api_key`, `plgt_openai_base_url`, `plgt_openai_model`, `plgt_auto_translate_post_types`, `plgt_auto_translate_taxonomies`, `plgt_ai_batch_token_limit`, `plgt_sync_*`, `plgt_rankmath_*`, `plgt_yoast_*`).
- Logging: `PLGT\PLGT_Logger` (Monolog) with fixed channels — `acf_post`, `acf_term`, `gpt_api`, `acf_field_helpers`, `option_page`, `general`, `cross_site_sync`. Use the channel method, not `error_log`.

### Naming conventions

Legacy/global code uses `PLGT_*` class names in the global namespace. Only cross-site-sync and a few ACF post-field helpers are namespaced. Match the surrounding file rather than introducing namespaces into global-namespace areas.

## Tests

Three tiers, deliberately separate:

- `tests/Unit/` — no WordPress. `tests/bootstrap/autoload.php` defines `ABSPATH` and stubs a handful of WP functions (`__`, `get_option`, `plugin_dir_path`, `wp_upload_dir`, …).
- `tests/Integration/` — same mock bootstrap; ACF/Polylang/GPT workflows, skipping where real WP runtime is required.
- `tests/WPIntegration/` — real WordPress PHPUnit bootstrap (`tests/bootstrap/wp.php`), needs `WP_TESTS_DIR` and a test DB. Run only via `composer test:wp` / `phpunit-wp.xml.dist`.

`PLGT_TESTING` is defined `true` in both PHPUnit configs. Coverage excludes `includes/admin`, `includes/ajax`, `includes/auto-translate/core`, `class-loader.php`.

## CodeGraph usage

Project has `.codegraph/`. Use CodeGraph first for structural questions; use grep/read only for literal text or after CodeGraph narrows the target. Given the file count and duplication between post/term families, `codegraph_impact` before editing a shared helper is worth it.

| Need | Prefer |
|---|---|
| Find symbol | `codegraph_search` |
| Find callers/callees | `codegraph_callers` / `codegraph_callees` |
| Check affected code | `codegraph_impact` |
| Inspect symbol | `codegraph_node` |
| File tree / health | `codegraph_files` / `codegraph_status` |

Useful CLI: `codegraph status`, `codegraph sync`, `codegraph query <search>`, `codegraph files`, `codegraph context <task>`, `codegraph affected <files...>`. If `.codegraph/` is missing, ask before `codegraph init -i`.

## WordPress MCP usage

Use the WordPress MCP server only when the task needs live WordPress state or WordPress data writes, not for normal code edits.

Trigger MCP WordPress when:
- Reading live site data: posts/pages, terms, users, media, menus, options, WooCommerce data, ACF values.
- Creating/updating/deleting WordPress content: posts/pages, terms, media, menus, options, coupons, order notes, stock, ACF field values.
- Registering ACF field groups/options pages through WordPress runtime.
- Verifying behavior that depends on current WordPress database state.

Before risky writes/deletes, ask explicit confirmation. Do not use direct SQL or WP-CLI writes unless the user explicitly asks.

## Agent Memory usage

Use Agent Memory for durable context not derivable from code, git history, or this file.

- Recall when the user references prior conversations, remembered decisions, or stable preferences.
- Save only explicit remember requests or non-obvious durable user/project/reference/workflow facts.
- Do not save code architecture, file paths, conventions, temporary task state, recent diffs, secrets, credentials, or anything already documented.
- Verify memory that names files/symbols/commands/settings against current code before acting.

## Vault Obsidian auto-update

After completing any task that changes code, config, dependencies, or important docs, update `docs/vault/`.

Skip for read-only explanations, brainstorming, cancelled work, or no file changes.

Update:
- `docs/vault/project-snapshot.md` — prepend to `## Trạng thái gần nhất` with date/time, task summary, changed files, current git branch.
- `docs/vault/changelog.md` — prepend newest entry.
- `docs/vault/features/<feature>.md` — update/create only for a specific feature.

Snapshot format:
```markdown
## [YYYY-MM-DD HH:MM] — <short task name>
**Thay đổi:**
- <created/modified/deleted files>
**Lý do:**
- <1-2 sentence reason>
**Trạng thái:** ✅ Hoàn thành | ⚠️ Còn việc | 🔄 Đang làm
```

Changelog format:
```markdown
### YYYY-MM-DD — <task summary>
- **Files:** `path/to/file.php`
- **Type:** feat | fix | refactor | docs | chore
- **Note:** <short note>
```
