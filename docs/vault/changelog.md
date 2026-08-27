# Changelog

### 2026-08-27 — Đóng nốt Audit Phase 7 (#11, #16, bảng giá model)

- **Files:** `includes/auto-translate/acf/fields/term/*.php`, `includes/cross-site-sync/server/*.php`, `includes/class-settings.php`, `includes/auto-translate/core/class-core-auto-translate.php`
- **Type:** fix
- **Note:** #11 parity entity-sync-policy cho term (helper `should_skip_entity_fields()` ở base class, skip ở processor/group/repeater, route taxonomy parse policy, importer lưu term meta). #16 xác minh full mode khớp Polylang `PLL_Sync_Metas::copy($sync = false)` — giữ nguyên, thêm comment giải thích. `format_model_info()` derive từ `get_default_models()`. 115 test pass / 2 skip, phpstan + phpcs sạch.

### 2026-08-27 — Áp fix Audit Phase 7

- **Files:** `includes/cross-site-sync/server/*.php`, `includes/auto-translate/acf/**`, `includes/helpers.php`, `includes/class-settings.php`, `tests/**`
- **Type:** fix
- **Note:** 16 fix. HIGH: fatal `\PLGT_ACF_Post_Blocker_Manager::is_translating()`; `return`→`continue` ở repeater updater; REST auth chỉ dùng key pinned (fail closed 403 nếu chưa cấu hình — BREAKING); ownership check `target_post_id`/`target_term_id`; redact header RSA theo tên đã canonicalize. MED/LOW: `$require_host` opt-in cho `plgt_is_safe_remote_media_url()`, thread `$allowed_host` qua 17 call site media phía term, default model `gpt-5.5`, `array_merge`→`+`, xoá file trùng. Test 115 pass/2 skip, phpstan + phpcs sạch.

### 2026-08-27 — Audit Phase 7: quét bug toàn project

- **Files:** `docs/audit-phase-7-report.md`
- **Type:** docs
- **Note:** 5 agent review song song + verify thủ công. 1 CRITICAL (API key lộ trên GitHub commit `a816214`), 5 HIGH (REST auth bypass `class-sync-rest-api.php:466-476`, ghi đè post tuỳ ý `class-data-importer.php:34`, fatal class không tồn tại `class-post-translation-handler.php:545`, `return` thay `continue` `class-post-repeater-updater.php:241`, log header RSA không redact `class-sync-rest-api.php:393-402`), 5 MED, 4 LOW. Chưa sửa code.

### 2026-08-27 — Viết lại CLAUDE.md (/init)

- **Files:** `CLAUDE.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Thêm phần Autoloading (classmap trong composer.json mới là cơ chế load class thật, PSR-4 không khớp tên file kebab-case), luồng auto-translate 2 hook, phân tầng ACF post/term song song, auth thủ công của REST `plgt/v1`, và 3 tầng test.

### 2026-08-24 — Fix fatal error trên front-end (PLGT_Public::enqueue_assets)

- **Files:** `includes/class-public.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** `PLGT_Public::init_hooks()` đăng ký `wp_enqueue_scripts` trỏ tới `enqueue_assets` nhưng method chưa từng được định nghĩa, khiến mọi request front-end fatal `call_user_func_array(): Argument #1 ($callback) must be a valid callback`. Bổ sung method; bỏ qua `assets/css/public.css` và `assets/js/public.js` khi file rỗng để không tốn request thừa.

### 2026-05-23 — Fix ACF new translation mode

- **Files:** `includes/auto-translate/core/class-core-auto-translate.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Changed new translation creation to run full ACF translation so copied target meta does not cause text fields to be skipped as already non-empty.

### 2026-05-23 — WordPress MCP trigger note

- **Files:** `CLAUDE.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Added repository guidance for using WordPress MCP only when live WordPress state, data writes, ACF runtime registration, or database-dependent verification is needed.

### 2026-05-23 — AI batch translation implementation

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/auto-translate/acf/helpers/class-acf-batch-translation-helper.php`, `includes/auto-translate/acf/helpers/class-complex-field-helpers.php`, `includes/class-settings.php`, `templates/settings.php`, `composer.json`, `vendor/composer/autoload_classmap.php`, `vendor/composer/autoload_static.php`, `phpstan-plugin-stubs.php`, `tests/Unit/BatchTranslationTest.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** feat
- **Note:** Added configurable batch translation for ACF text/textarea fields in complex fields, configurable provider `max_tokens`, and unit coverage for batch response validation.

### 2026-05-23 — AI batch translation plan

- **Files:** `docs/ai-batch-translation-plan.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Added implementation plan for batching multiple ACF text/textarea translations into AI requests with configurable batch token limit, configurable provider `max_tokens`, and fallback to single-field translation.

### 2026-05-22 — WordPress integration test harness

- **Files:** `phpunit-wp.xml.dist`, `tests/bootstrap/wp.php`, `bin/install-wp-tests.sh`, `tests/WPIntegration/CrossSiteSyncRestApiWpTest.php`, `tests/WPIntegration/YoastTermOptionMergeWpTest.php`, `tests/WPIntegration/GptApiWpTest.php`, `tests/WPIntegration/RelationshipFieldWpTest.php`, `composer.json`, `tests/README.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** test
- **Note:** Added separate WordPress PHPUnit harness and runtime tests for REST auth/routes, Yoast term option merge, GPT HTTP seam, and Polylang relationship linking when runtime exists; `composer test:wp` remains gated on WP test DB setup.

### 2026-05-22 — Phase 6 final closure

- **Files:** `docs/audit-phase-6-report.md`, `docs/audit-phase-6-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Closed Phase 6 performance/logging/test strategy audit, recorded final verification results, and documented WordPress integration test harness as next action.

### 2026-05-22 — Phase 6 GPT provider audit

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `docs/audit-phase-6-report.md`, `docs/audit-phase-6-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Audited GPT/provider and WYSIWYG media side-effect paths, fixed blocker restore around image sideload with `try/finally`, and verified relevant tests/static checks.

### 2026-05-22 — Phase 6 SEO edge-case audit

- **Files:** `docs/audit-phase-6-report.md`, `docs/audit-phase-6-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Audited RankMath/Yoast post and term SEO matrix, verified existing tests/static checks, and deferred Yoast term option merge E2E to a real WordPress harness.

### 2026-05-22 — Phase 6 ACF correctness audit

- **Files:** `includes/auto-translate/acf/helpers/class-relationship-helpers.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php`, `includes/auto-translate/acf/fields/term/class-term-group-handler.php`, `tests/Unit/CloneStorageStrategyTest.php`, `docs/audit-phase-6-report.md`, `docs/audit-phase-6-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Audited ACF clone/relationship/media/term nested correctness, added clone key unit coverage, and redacted raw relationship/text previews from ACF logs.

### 2026-05-22 — Phase 6 cross-site REST audit

- **Files:** `includes/cross-site-sync/server/class-data-importer.php`, `includes/cross-site-sync/server/class-translation-service.php`, `docs/audit-phase-6-report.md`, `docs/audit-phase-6-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Audited cross-site REST auth/replay/import integrity and redacted remaining raw title, term name, URL, image/link payload previews from sync logs.

### 2026-05-22 — Extended REST auth and SEO tests

- **Files:** `tests/Unit/CrossSiteSyncRestApiTest.php`, `tests/Unit/SeoFieldMatrixTest.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** test
- **Note:** Extended unit behavior tests for REST auth failure paths and RankMath SEO post/term meta collection plus default settings.

### 2026-05-22 — Cross-site and SEO behavior tests

- **Files:** `tests/Unit/CrossSiteSyncRestApiTest.php`, `tests/Unit/SeoFieldMatrixTest.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** test
- **Note:** Added unit behavior tests for cross-site sync header redaction and payload validation plus Yoast SEO translate/copy/key-mapping matrix.

### 2026-05-22 — Static tooling cleanup

- **Files:** `composer.json`, `composer.lock`, `phpstan.neon`, `phpcs.xml`, `phpstan-plugin-stubs.php`, `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/auto-translate/acf/fields/post/class-acf-post-field-processor.php`, `includes/auto-translate/acf/fields/post/processors/class-post-media-processor.php`, `includes/auto-translate/acf/services/class-acf-post-translation-service.php`, `includes/auto-translate/acf/integration/class-acf-integration.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Configured PHPStan/PHPCS for the legacy WordPress plugin, fixed PHPStan-discovered blocker restore and PHP 8.4 nullable/void-return issues, and got analyse/cs/audit/tests passing.

### 2026-05-22 — Static tool dependency maintenance

- **Files:** `composer.json`, `composer.lock`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** chore
- **Note:** Added local PHPStan/PHPCS dev dependencies, bumped PHPUnit to a patched 9.6 release, increased PHPStan memory, and documented remaining analyse/cs blockers.

### 2026-05-22 — Phase 5 test coverage audit

- **Files:** `tests/Integration/RelationshipFieldTest.php`, `tests/Unit/MetaKeyBuilderTest.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** test
- **Note:** Added behavior tests for relationship ID conversion and ACF meta-key construction, and documented static-check blockers for missing `phpstan`/`phpcs` tools.

### 2026-05-22 — Phase 5 ACF logging hot path cleanup

- **Files:** `includes/auto-translate/acf/loggers/class-post-logger.php`, `includes/auto-translate/acf/loggers/class-acf-term-logger.php`, `includes/auto-translate/acf/handlers/class-post-translation-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-simple-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php`, `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`, `includes/auto-translate/acf/fields/post/class-post-group-updater.php`, `includes/auto-translate/acf/fields/post/processors/class-post-relationship-processor.php`, `includes/auto-translate/acf/fields/post/processors/class-post-structure-copier.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** ACF diagnostic and nested field logs now record metadata instead of raw field content, URLs, clone arrays, relationship values, and row summaries.

### 2026-05-22 — Phase 5 GPT provider cleanup

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/class-settings.php`, `includes/ajax/handlers/class-settings-handler.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** GPT/provider flow now validates API status capability, handles invalid model-test JSON, fixes refresh quota endpoint, and logs metadata instead of raw GPT content or media URLs.

### 2026-05-22 — Phase 5 SEO logging cleanup

- **Files:** `includes/auto-translate/acf/integration/class-rankmath-integration.php`, `includes/auto-translate/acf/integration/class-yoast-post-handler.php`, `includes/auto-translate/acf/integration/class-yoast-term-handler.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** RankMath and Yoast logs now record metadata instead of raw SEO field values and previews.

### 2026-05-22 — Phase 5 option page flow cleanup

- **Files:** `includes/admin/metaboxes/class-option-page-metabox.php`, `includes/auto-translate/acf/fields/option/class-option-page-field-processor.php`, `includes/auto-translate/acf/fields/option/class-option-page-group-handler.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Option page flow now preserves all target slugs, validates AJAX targets against configured mappings, and logs metadata instead of raw option field previews.

### 2026-05-22 — Phase 5 ACF complex logging cleanup

- **Files:** `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php`, `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** ACF complex field debug logs now record metadata instead of raw URL/content/JSON previews in nested and repeater paths.

### 2026-05-22 — Phase 5 cross-site ACF import cleanup

- **Files:** `includes/cross-site-sync/server/class-data-importer.php`, `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Cross-site ACF import now always removes entity-blocking hooks and logs only value metadata instead of raw imported content.

### 2026-05-22 — Audit phase 5 planning docs

- **Files:** `docs/audit-phase-5-report.md`, `docs/audit-phase-5-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Added Vietnamese Phase 5 audit plan covering end-to-end data flow, cross-site integrity, ACF complex fields, option pages, SEO coverage, GPT/provider compatibility, performance/logging, and test gaps.

### 2026-05-22 — Phase 4 ACF debug log redaction

- **Files:** `includes/auto-translate/acf/fields/post/class-post-group-updater.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** ACF group debug logs now record value metadata instead of raw translated content previews.

### 2026-05-22 — Phase 4 RankMath term SEO copy

- **Files:** `includes/auto-translate/acf/integration/class-rankmath-integration.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** RankMath term social image meta is now collected and copied during full term translation, matching the only-empty sync path.

### 2026-05-22 — Phase 4 ACF term repeater guard

- **Files:** `includes/auto-translate/acf/updaters/class-acf-term-field-updater.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Normalized ACF term repeater values and initialized success state to avoid undefined returns for scalar or null translated values.

### 2026-05-22 — Phase 4 GPT provider validation

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Hardened GPT provider handling by validating JSON encoding, HTTP status, empty bodies, invalid JSON, and malformed stream chunks before returning translated content.

### 2026-05-22 — Phase 4 ACF nested repeater guard

- **Files:** `includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Normalized nested repeater values before counting and iterating to avoid PHP 8 fatal errors when ACF returns scalar or null edge-case values.

### 2026-05-22 — Phase 4 P0/P1 fixes

- **Files:** `includes/cross-site-sync/server/class-sync-settings.php`, `includes/auto-translate/acf/managers/class-acf-post-blocker-manager.php`, `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Sanitize cross-site sync checkbox settings, require capability when deleting stored client keys, and unregister the ACF post update blocker after translation runs.

### 2026-05-22 — Audit phase 4 planning docs

- **Files:** `docs/audit-phase-4-report.md`, `docs/audit-phase-4-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Bổ sung tài liệu tiếng Việt cho phạm vi audit Phase 4 và thứ tự hành động đề xuất về security, data flow, translation logic, cross-site sync, ACF, và tối ưu.

### 2026-05-22 — Compact model cards

- **Files:** `templates/settings.php`, `assets/js/settings.js`, `assets/css/admin.css`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** refactor
- **Note:** Reduced model card size and removed the separate Model Information box from settings UI.

### 2026-05-22 — 9router-style model test

- **Files:** `includes/class-settings.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** refactor
- **Note:** Updated model testing to use a 9router-style chat completion probe with latency, provider error extraction, and choices validation.

### 2026-05-22 — Model delete and test controls

- **Files:** `includes/class-settings.php`, `templates/settings.php`, `assets/js/settings.js`, `assets/css/admin.css`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** feat
- **Note:** Added custom model deletion and AJAX model testing for default, custom, and modal-entered provider model IDs.

### 2026-05-22 — Classic WordPress model UI

- **Files:** `templates/settings.php`, `assets/css/admin.css`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** refactor
- **Note:** Restyled the model cards and Add Model modal to use classic WordPress admin UI patterns.

### 2026-05-22 — Model cards and custom models

- **Files:** `includes/class-settings.php`, `templates/settings.php`, `assets/js/settings.js`, `assets/css/admin.css`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** feat
- **Note:** Replaced the model dropdown with selectable default model cards and an Add Model modal that persists custom provider model IDs.

### 2026-05-22 — AJAX log redaction

- **Files:** `includes/ajax/handlers/class-sync-handler.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Translate sync AJAX debug logging now records POST key metadata instead of raw request payloads.

### 2026-05-22 — Scoped cache cleanup

- **Files:** `includes/ajax/handlers/class-sync-handler.php`, `includes/ajax/handlers/class-translate-handler.php`, `includes/auto-translate/core/class-core-auto-translate.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Replaced broad `wp_cache_flush()` calls with scoped post/term cache cleanup in sync and auto-translation flows.

### 2026-05-22 — Same-post ACF sync guard

- **Files:** `includes/auto-translate/acf/handlers/class-post-translation-handler.php`, `includes/cross-site-sync/server/class-translation-service.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Same-post cross-site ACF translation now respects `acf_entity_sync_policy` across top-level and clone updates, cleans transient policy meta after translation, and replaces unsafe `unserialize()` with `maybe_unserialize()`.

### 2026-05-22 — ACF entity sync policy

- **Files:** `includes/cross-site-sync/server/class-sync-rest-api.php`, `includes/cross-site-sync/server/class-data-importer.php`, `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`, `includes/auto-translate/acf/fields/post/class-post-group-updater.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Added explicit `acf_entity_sync_policy` defaulting to `skip`, with `import` allowing cross-site ACF entity/reference fields to bypass hardcoded skips.

### 2026-05-22 — Provider model endpoint

- **Files:** `includes/class-settings.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Settings model refresh and API key check now derive the models endpoint from configured provider base URL instead of direct OpenAI models calls.

### 2026-05-22 — Remove legacy GPT hardcode

- **Files:** `includes/functions.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Legacy `plgt_gpt_translate()` now returns original text if the GPT handler is unavailable instead of calling hardcoded OpenAI credentials/endpoint.

### 2026-05-22 — Fix PHPUnit bootstrap

- **Files:** `tests/bootstrap/autoload.php`, `tests/Integration/PostTranslationTest.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Added `get_option()` bootstrap mock and corrected Empty Field class assertions so full PHPUnit runs clean with expected skips.

### 2026-05-22 — Audit phase 3

- **Files:** `docs/audit-phase-3-report.md`, `docs/audit-phase-3-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Ghi lại phase 3 findings cho test bootstrap, GPT/provider consistency, ACF entity/reference policy, same-post sync mutation, cache/log cleanup và coverage gaps.

### 2026-05-22 — Taxonomy sync policy

- **Files:** `includes/cross-site-sync/server/class-sync-rest-api.php`, `includes/cross-site-sync/server/class-data-importer.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Replaced hardcoded taxonomy skip with explicit `taxonomy_sync_policy` defaulting to `skip`, with `import` enabling taxonomy assignment.

### 2026-05-22 — Sync response consistency

- **Files:** `includes/cross-site-sync/server/class-sync-rest-api.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Sync post/taxonomy responses now return warnings and HTTP 207 when language assignment or translation fails instead of unconditional success.

### 2026-05-22 — Translation failure semantics

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** GPT failure now returns original text/content instead of writing fake `[TRANSLATED FROM ...]` markers; chunk failures fail closed to original content.

### 2026-05-22 — Secure media downloads

- **Files:** `includes/helpers.php`, `includes/cross-site-sync/server/class-data-importer.php`, `includes/cross-site-sync/server/class-translation-service.php`, `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`, `includes/auto-translate/acf/fields/post/helpers/class-group-media-handler.php`, `includes/auto-translate/acf/services/class-acf-post-media-copier.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Thêm guard URL media dùng chung, chặn private/reserved IP và source-host mismatch, bỏ insecure TLS override, sửa PHP 8.5 nullable deprecation.

### 2026-05-22 — Audit phase 2

- **Files:** `docs/audit-phase-2-report.md`, `docs/audit-phase-2-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Ghi lại audit sâu phase 2 cho sync data-flow, ACF/taxonomy policy, media security, failure semantics, provider config, logs/cache và tests.

### 2026-05-22 — Implement audit fixes

- **Files:** `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/class-settings.php`, `templates/settings.php`, `includes/ajax/class-ajax-base.php`, `includes/ajax/handlers/class-translate-handler.php`, `includes/ajax/handlers/class-sync-handler.php`, `includes/cross-site-sync/server/class-sync-rest-api.php`, `includes/cross-site-sync/server/class-data-importer.php`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** fix
- **Note:** Gỡ GPT config hardcoded, thêm AJAX permission checks, redact REST auth headers, đổi nonce replay order và sửa undefined `$data` trong importer.

### 2026-05-22 — Tạo audit report và suggested actions

- **Files:** `docs/audit-project-report.md`, `docs/audit-suggested-actions.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Ghi lại findings audit project và thứ tự xử lý đề xuất cho GPT config, AJAX permissions, REST auth, importer và tests.

### 2026-05-22 — Rút gọn CLAUDE.md dưới 100 dòng

- **Files:** `CLAUDE.md`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Rút gọn project instructions xuống 99 dòng, giữ các phần quan trọng cho Claude Code.

### 2026-05-22 — Tích hợp Vault Obsidian auto-update

- **Files:** `CLAUDE.md`, `.claude/rules/vault-obsidian.md`, `.claude/hooks/suggest-validation.py`, `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`
- **Type:** docs
- **Note:** Thêm rule và vault notes để future Claude cập nhật `docs/vault/` sau task có thay đổi file quan trọng.
