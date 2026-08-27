# Project Snapshot

## Trạng thái gần nhất

## [2026-08-27 15:45] — Audit Phase 7: đóng nốt #11, #16, bảng giá model

**Thay đổi:**
- modified `includes/cross-site-sync/server/class-sync-rest-api.php`, `class-data-importer.php`
- modified `includes/auto-translate/acf/fields/term/class-term-handler-base.php`, `class-term-group-handler.php`, `class-term-repeater-handler.php`, `class-term-field-processor.php`
- modified `includes/class-settings.php`, `includes/auto-translate/core/class-core-auto-translate.php`
- modified `docs/audit-phase-7-report.md`

**Lý do:**
- #11: mirror `_plgt_acf_entity_sync_policy` sang term family (route taxonomy parse policy, importer lưu term meta, skip entity field ở 3 tầng xử lý).
- #16: đối chiếu source Polylang xác nhận full mode là đúng (Polylang chép hết lúc tạo bản dịch, `$sync = false`) — giữ nguyên code, ghi lý do thành comment.
- `format_model_info()` lấy `get_default_models()` làm nguồn chuẩn nên `gpt-5.5`/`gpt-5.4` không còn rơi vào giá generic.

**Trạng thái:** ✅ Hoàn thành phần code. Ngoài code vẫn phải revoke API key ở commit a816214 và điền `plgt_sync_web_a_public_key` trên Web B trước khi deploy.

**Branch:** `main`

## [2026-08-27 15:10] — Audit Phase 7: áp 16 fix bug

**Thay đổi:**
- modified `includes/auto-translate/acf/handlers/class-post-translation-handler.php`, `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`, `includes/auto-translate/acf/updaters/class-acf-term-field-updater.php`
- modified `includes/cross-site-sync/server/class-sync-rest-api.php`, `class-sync-settings.php`, `class-data-importer.php`, `class-translation-service.php`
- modified `includes/helpers.php`, `includes/auto-translate/api/class-gpt-api-handler.php`, `includes/class-settings.php`
- modified `tests/Unit/CrossSiteSyncRestApiTest.php`, `tests/bootstrap/autoload.php`
- deleted `includes/auto-translate/acf/fields/term/class-acf-term-field-processor.php`

**Lý do:**
- Áp toàn bộ fix từ docs/audit-phase-7-report.md: 1 fatal ACF, 1 mất data repeater, 1 wipe repeater term, REST auth bypass (fail closed theo key pinned), ownership check target_post_id/target_term_id, redact header RSA trong log, SSRF fail-closed opt-in cho đường cross-site sync, đồng bộ default model.

**Trạng thái:** ⚠️ Còn việc — chưa commit. Còn #11 (parity entity-sync-policy cho term), #16 (xác nhận full mode ở class-core-auto-translate.php:131). Ngoài code: phải revoke API key lộ ở commit a816214 và điền `plgt_sync_web_a_public_key` trên Web B trước khi deploy.

**Branch:** `main`

## [2026-08-27 14:30] — Audit Phase 7: quét bug toàn project

**Thay đổi:**
- created `docs/audit-phase-7-report.md`
- modified `docs/vault/project-snapshot.md`, `docs/vault/changelog.md`

**Lý do:**
- Rà soát toàn bộ 137 file PHP bằng 5 agent song song (validation, security, ACF, core flow, cross-site sync), mọi finding được verify thủ công. Ghi lại 15 bug + 1 mục cần xác nhận chủ ý, kèm thứ tự xử lý.

**Trạng thái:** ⚠️ Còn việc — mới báo cáo, chưa sửa code. Ưu tiên: revoke API key lộ trên GitHub, fix fatal `class-post-translation-handler.php:545`, fix mất data `class-post-repeater-updater.php:241`.

**Branch:** `main`

## [2026-08-27 14:14] — Viết lại CLAUDE.md (/init)

**Thay đổi:**
- Modified `CLAUDE.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- CLAUDE.md cũ chỉ liệt kê đường dẫn; bổ sung lệnh test/analyse thật (`composer test:wp`, `phpunit-wp.xml.dist`, `--filter`), quy tắc classmap autoload bắt buộc, luồng dịch qua `pll_save_post`/`created_term`, guard re-entrancy ACF, và lý do `permission_callback => __return_true` ở REST sync.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-08-24 11:07] — Fix fatal error trên front-end (PLGT_Public::enqueue_assets)

**Thay đổi:**
- Modified `includes/class-public.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Hook `wp_enqueue_scripts` trỏ tới `PLGT_Public::enqueue_assets` nhưng method không tồn tại (có từ commit `init`), làm mọi pageload front-end trả HTTP 500. Bug chỉ bung ở nhánh non-admin nên trước đây không lộ.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-05-23 13:58] — Fix ACF new translation mode

**Thay đổi:**
- Modified `includes/auto-translate/core/class-core-auto-translate.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- New Polylang translation posts can be prefilled with copied ACF meta before plugin translation runs; full ACF translation prevents text fields from being skipped as already non-empty.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-05-23 08:57] — WordPress MCP trigger note

**Thay đổi:**
- Modified `CLAUDE.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Added guidance for when to use WordPress MCP tools for live WordPress reads, data writes, ACF runtime registration, and database-dependent verification.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-05-23 08:48] — AI batch translation implementation

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Created `includes/auto-translate/acf/helpers/class-acf-batch-translation-helper.php`
- Modified `includes/auto-translate/acf/helpers/class-complex-field-helpers.php`
- Modified `includes/class-settings.php`
- Modified `templates/settings.php`
- Modified `composer.json`
- Modified `vendor/composer/autoload_classmap.php`
- Modified `vendor/composer/autoload_static.php`
- Modified `phpstan-plugin-stubs.php`
- Created `tests/Unit/BatchTranslationTest.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Implemented configurable AI batch translation for ACF text/textarea fields inside complex fields, plus configurable provider `max_tokens` and batch token limit settings.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-05-23 08:33] — AI batch translation plan

**Thay đổi:**
- Created `docs/ai-batch-translation-plan.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Documented proposed batching design for translating multiple ACF text/textarea fields in one AI request, including configurable batch token limit and provider `max_tokens` setting.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 23:16] — WordPress integration test harness

**Thay đổi:**
- Created `phpunit-wp.xml.dist`, `tests/bootstrap/wp.php`, `bin/install-wp-tests.sh`.
- Created `tests/WPIntegration/CrossSiteSyncRestApiWpTest.php`, `tests/WPIntegration/YoastTermOptionMergeWpTest.php`, `tests/WPIntegration/GptApiWpTest.php`, `tests/WPIntegration/RelationshipFieldWpTest.php`.
- Modified `composer.json` and `tests/README.md`.

**Lý do:**
- Added separate WordPress PHPUnit harness for runtime REST route/auth, Yoast term option merge, GPT HTTP seam, and Polylang relationship E2E when runtime is available without making `composer test` require a database.

**Git branch:** none / not a git repository

**Trạng thái:** ⚠️ Còn việc — `composer test:wp` cần `WP_TESTS_DIR` và test DB; chưa chạy install script vì có thể tạo/drop DB và cần user approve.


## [2026-05-22 23:03] — Phase 6 final closure

**Thay đổi:**
- Modified `docs/audit-phase-6-report.md`
- Modified `docs/audit-phase-6-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 6 Batch 5 closed performance/logging/test strategy audit, recorded final verification results, and documented next step as a real WordPress integration test harness.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 23:01] — Phase 6 GPT provider audit

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `docs/audit-phase-6-report.md`
- Modified `docs/audit-phase-6-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 6 Batch 4 audited GPT/provider and WYSIWYG media side-effect paths, fixed ACF post blocker restore around image sideload with `try/finally`, and verified relevant tests/static checks.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:59] — Phase 6 SEO edge-case audit

**Thay đổi:**
- Modified `docs/audit-phase-6-report.md`
- Modified `docs/audit-phase-6-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 6 Batch 3 audited RankMath/Yoast post and term SEO matrix, confirmed current tests/static checks pass, and documented Yoast term option merge E2E as WordPress harness backlog.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:55] — Phase 6 ACF correctness audit

**Thay đổi:**
- Modified `includes/auto-translate/acf/helpers/class-relationship-helpers.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php`
- Modified `includes/auto-translate/acf/fields/term/class-term-group-handler.php`
- Created `tests/Unit/CloneStorageStrategyTest.php`
- Modified `docs/audit-phase-6-report.md`
- Modified `docs/audit-phase-6-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 6 Batch 2 audited ACF clone/relationship/media/term nested correctness, added clone key coverage, and removed remaining raw relationship/text previews from ACF logs.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:42] — Phase 6 cross-site REST audit

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `includes/cross-site-sync/server/class-translation-service.php`
- Created `docs/audit-phase-6-report.md`
- Created `docs/audit-phase-6-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 6 Batch 1 audited cross-site REST auth/replay/import integrity and removed remaining raw title, term name, URL, image/link payload previews from sync logs.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:17] — Extended REST auth and SEO tests

**Thay đổi:**
- Modified `tests/Unit/CrossSiteSyncRestApiTest.php`
- Modified `tests/Unit/SeoFieldMatrixTest.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Extended behavior coverage for cross-site REST auth failure paths and RankMath SEO field collection/default settings within the current lightweight PHPUnit bootstrap.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:09] — Cross-site and SEO behavior tests

**Thay đổi:**
- Created `tests/Unit/CrossSiteSyncRestApiTest.php`
- Created `tests/Unit/SeoFieldMatrixTest.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Added behavior coverage for cross-site REST auth header redaction, sync payload validation, and Yoast SEO translate/copy/key-mapping matrix without requiring a full WordPress runtime.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 22:03] — Static tooling cleanup

**Thay đổi:**
- Modified `composer.json`
- Modified `composer.lock`
- Created `phpstan.neon`
- Created `phpcs.xml`
- Created `phpstan-plugin-stubs.php`
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `includes/auto-translate/acf/fields/post/class-acf-post-field-processor.php`
- Modified `includes/auto-translate/acf/fields/post/processors/class-post-media-processor.php`
- Modified `includes/auto-translate/acf/services/class-acf-post-translation-service.php`
- Modified `includes/auto-translate/acf/integration/class-acf-integration.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Static analysis and code-style scripts now run locally with project-compatible configuration, and PHPStan-discovered correctness issues were fixed without broad legacy style refactors.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 17:38] — Static tool dependency maintenance

**Thay đổi:**
- Modified `composer.json`
- Modified `composer.lock`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Local static scripts now have declared dev dependencies, PHPUnit is bumped to a patched 9.6 release, and remaining analyse/cs blockers are documented as tool/config backlog rather than broad code refactors.

**Git branch:** none / not a git repository

**Trạng thái:** ⚠️ Còn việc


## [2026-05-22 17:31] — Phase 5 test coverage audit

**Thay đổi:**
- Modified `tests/Integration/RelationshipFieldTest.php`
- Created `tests/Unit/MetaKeyBuilderTest.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 5 coverage audit now adds behavior tests for pure relationship conversion and meta-key construction, and records current static-check blockers caused by missing `phpstan` and `phpcs` binaries.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 17:00] — Phase 5 ACF logging hot path cleanup

**Thay đổi:**
- Modified `includes/auto-translate/acf/loggers/class-post-logger.php`
- Modified `includes/auto-translate/acf/loggers/class-acf-term-logger.php`
- Modified `includes/auto-translate/acf/handlers/class-post-translation-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-simple-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-group-updater.php`
- Modified `includes/auto-translate/acf/fields/post/processors/class-post-relationship-processor.php`
- Modified `includes/auto-translate/acf/fields/post/processors/class-post-structure-copier.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- ACF post/term diagnostic and nested field logs no longer expose raw field content, URLs, clone arrays, relationship values, or row summaries in hot paths; logs now keep metadata only.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 16:32] — Phase 5 GPT provider cleanup

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `includes/class-settings.php`
- Modified `includes/ajax/handlers/class-settings-handler.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- GPT/provider flow now checks AJAX capability before using saved credentials, handles malformed model-test JSON explicitly, fixes refresh quota endpoint consistency, and logs metadata instead of raw GPT content or media URLs.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 16:10] — Phase 5 SEO logging cleanup

**Thay đổi:**
- Modified `includes/auto-translate/acf/integration/class-rankmath-integration.php`
- Modified `includes/auto-translate/acf/integration/class-yoast-post-handler.php`
- Modified `includes/auto-translate/acf/integration/class-yoast-term-handler.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- SEO integration logs no longer expose raw RankMath/Yoast original, translated, copied, or final field values; logs now keep metadata only.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 16:10] — Phase 5 option page flow cleanup

**Thay đổi:**
- Modified `includes/admin/metaboxes/class-option-page-metabox.php`
- Modified `includes/auto-translate/acf/fields/option/class-option-page-field-processor.php`
- Modified `includes/auto-translate/acf/fields/option/class-option-page-group-handler.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Option page multilingual flow now keeps all target slugs in metabox links, validates AJAX translation targets against configured mappings, and avoids raw option field previews in logs.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 16:10] — Phase 5 ACF complex logging cleanup

**Thay đổi:**
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- ACF complex field debug logs no longer expose raw URL/content/JSON previews in nested group/clone, nested media/text, and repeater row paths; logs now keep only metadata.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành


## [2026-05-22 15:25] — Phase 5 cross-site ACF import cleanup

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `docs/audit-phase-5-report.md`
- Modified `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Cross-site ACF import now always removes entity-blocking hooks with `try/finally` and logs only value metadata instead of raw imported content.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:21] — Audit phase 5 planning docs

**Thay đổi:**
- Created `docs/audit-phase-5-report.md`
- Created `docs/audit-phase-5-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 5 audit now has Vietnamese planning docs for end-to-end data flow, cross-site integrity, ACF complex fields, option pages, SEO coverage, GPT/provider compatibility, performance/logging, and test gaps.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:20] — Phase 4 ACF debug log redaction

**Thay đổi:**
- Modified `includes/auto-translate/acf/fields/post/class-post-group-updater.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- ACF group debug logs now avoid raw translated content and store only metadata such as length, type, count, and keys to reduce content exposure and log size in hot paths.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:19] — Phase 4 RankMath term SEO copy

**Thay đổi:**
- Modified `includes/auto-translate/acf/integration/class-rankmath-integration.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- RankMath term social image meta now copies consistently in full term translation and only-empty sync paths, avoiding dropped Facebook/Twitter image values.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:18] — Phase 4 ACF term repeater guard

**Thay đổi:**
- Modified `includes/auto-translate/acf/updaters/class-acf-term-field-updater.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- ACF term repeater updates now normalize non-array translated values and initialize success state so scalar/null edge cases cannot return an undefined variable.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:18] — Phase 4 GPT provider validation

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- GPT API calls now reject JSON encode failures, non-2xx provider responses, empty bodies, invalid JSON, and invalid stream chunks instead of silently parsing malformed provider responses.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:17] — Phase 4 ACF nested repeater guard

**Thay đổi:**
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Nested repeater values are now normalized before counting and iterating so scalar/null ACF edge cases cannot trigger PHP 8 `count()` fatal errors.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:17] — Phase 4 P0/P1 fixes

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-sync-settings.php`
- Modified `includes/auto-translate/acf/managers/class-acf-post-blocker-manager.php`
- Modified `docs/audit-phase-4-report.md`
- Modified `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Batch đầu Phase 4 fix sanitize checkbox settings, capability check khi xóa client key, và lifecycle cleanup cho ACF post blocker để tránh write boundary yếu và hook blocker tồn tại sau translation run.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:17] — Audit phase 4 planning docs

**Thay đổi:**
- Created `docs/audit-phase-4-report.md`
- Created `docs/audit-phase-4-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Phase 4 audit đã có tài liệu tiếng Việt về phạm vi rà soát và thứ tự hành động đề xuất cho security boundary, luồng dữ liệu, logic dịch, cross-site sync, ACF, và tối ưu.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 15:06] — Compact model cards

**Thay đổi:**
- Modified `templates/settings.php`
- Modified `assets/js/settings.js`
- Modified `assets/css/admin.css`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Model cards are now smaller and the separate Model Information box was removed to reduce visual clutter in the settings UI.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 14:58] — 9router-style model test

**Thay đổi:**
- Modified `includes/class-settings.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Model testing now follows the 9router chat-completions probe pattern: `hi`, `max_tokens: 1`, 15s timeout, latency reporting, provider error extraction, and `choices` validation.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 14:54] — Model delete and test controls

**Thay đổi:**
- Modified `includes/class-settings.php`
- Modified `templates/settings.php`
- Modified `assets/js/settings.js`
- Modified `assets/css/admin.css`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Models UI now supports testing configured provider models through AJAX and deleting custom model IDs before saving settings.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 14:09] — Classic WordPress model UI

**Thay đổi:**
- Modified `templates/settings.php`
- Modified `assets/css/admin.css`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Models UI now uses classic WordPress admin styling for cards and Add Model modal instead of dark custom app styling.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 14:02] — Model cards and custom models

**Thay đổi:**
- Modified `includes/class-settings.php`
- Modified `templates/settings.php`
- Modified `assets/js/settings.js`
- Modified `assets/css/admin.css`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Settings Models now shows selectable default model cards and supports adding custom provider model IDs while keeping `plgt_openai_model` as the saved translation model.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 12:13] — AJAX log redaction

**Thay đổi:**
- Modified `includes/ajax/handlers/class-sync-handler.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Translate sync AJAX no longer logs raw `$_POST`; debug logs now keep only request key names and count.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 12:08] — Scoped cache cleanup

**Thay đổi:**
- Modified `includes/ajax/handlers/class-sync-handler.php`
- Modified `includes/ajax/handlers/class-translate-handler.php`
- Modified `includes/auto-translate/core/class-core-auto-translate.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Replaced remaining broad `wp_cache_flush()` calls with scoped `clean_post_cache()` or `clean_term_cache()` for affected post/term translation flows.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 12:04] — Same-post ACF sync guard

**Thay đổi:**
- Modified `includes/auto-translate/acf/handlers/class-post-translation-handler.php`
- Modified `includes/cross-site-sync/server/class-translation-service.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Same-post cross-site ACF translation now respects `acf_entity_sync_policy` in top-level and clone paths, and removes transient policy meta after translation to avoid stale mutation behavior.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:26] — ACF entity sync policy

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-sync-rest-api.php`
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-group-updater.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Cross-site sync dùng policy explicit `acf_entity_sync_policy` với default `skip`; request `import` có thể bỏ skip entity/reference fields thay vì hardcoded blocking.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:20] — Provider model endpoint

**Thay đổi:**
- Modified `includes/class-settings.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Settings model refresh và API key check dùng models endpoint suy ra từ `plgt_openai_base_url` thay vì gọi trực tiếp OpenAI models URL.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:12] — Remove legacy GPT hardcode

**Thay đổi:**
- Modified `includes/functions.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Legacy `plgt_gpt_translate()` không còn dùng placeholder API key hoặc hardcoded OpenAI endpoint khi handler mới chưa load.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:10] — Fix PHPUnit bootstrap

**Thay đổi:**
- Modified `tests/bootstrap/autoload.php`
- Modified `tests/Integration/PostTranslationTest.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Full PHPUnit không còn fail bootstrap `get_option()` và `PostTranslationTest` dùng đúng global Empty Field class names.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:06] — Audit phase 3

**Thay đổi:**
- Created `docs/audit-phase-3-report.md`
- Created `docs/audit-phase-3-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Audit sâu các rủi ro còn lại: test bootstrap, legacy GPT hardcode, model provider consistency, ACF entity policy, same-post sync mutation, cache flush và raw AJAX logs.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 11:00] — Taxonomy sync policy

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-sync-rest-api.php`
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Thay hardcoded skip taxonomy bằng policy explicit `taxonomy_sync_policy` với default `skip` và option `import` cho request cần sync taxonomy.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 10:57] — Sync response consistency

**Thay đổi:**
- Modified `includes/cross-site-sync/server/class-sync-rest-api.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Cross-site sync không còn báo success tuyệt đối khi set language hoặc translation fail; response trả warnings và HTTP 207 cho trạng thái partial.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 10:53] — Translation failure semantics

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Khi GPT API fail, không ghi marker giả `[TRANSLATED FROM ...]` vào content; trả lại nội dung gốc để tránh dữ liệu dịch sai.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 10:50] — Secure media downloads

**Thay đổi:**
- Modified `includes/helpers.php`
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `includes/cross-site-sync/server/class-translation-service.php`
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`
- Modified `includes/auto-translate/acf/fields/post/helpers/class-group-media-handler.php`
- Modified `includes/auto-translate/acf/services/class-acf-post-media-copier.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Chặn SSRF/private IP khi tải media từ URL ngoài, bỏ `sslverify => false`, và sửa deprecation nullable parameter trong media copier.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 10:28] — Audit phase 2

**Thay đổi:**
- Created `docs/audit-phase-2-report.md`
- Created `docs/audit-phase-2-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Audit sâu phase 2 cho cross-site sync data-flow, ACF/taxonomy policy, media download boundary, translation failure semantics, provider config, logging/cache và test gaps.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 10:06] — Implement audit fixes

**Thay đổi:**
- Modified `includes/auto-translate/api/class-gpt-api-handler.php`
- Modified `includes/class-settings.php`
- Modified `templates/settings.php`
- Modified `includes/ajax/class-ajax-base.php`
- Modified `includes/ajax/handlers/class-translate-handler.php`
- Modified `includes/ajax/handlers/class-sync-handler.php`
- Modified `includes/cross-site-sync/server/class-sync-rest-api.php`
- Modified `includes/cross-site-sync/server/class-data-importer.php`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Sửa hardcoded GPT credential/endpoint, thêm capability checks cho AJAX write actions, làm sạch REST auth logging/replay order, và fix undefined `$data` trong importer.

**Git branch:** main

**Trạng thái:** ✅ Hoàn thành

## [2026-05-22 09:39] — Tạo audit report và suggested actions

**Thay đổi:**
- Created `docs/audit-project-report.md`
- Created `docs/audit-suggested-actions.md`
- Modified `docs/vault/project-snapshot.md`
- Modified `docs/vault/changelog.md`

**Lý do:**
- Lưu kết quả audit project thành tài liệu markdown riêng, kèm thứ tự xử lý đề xuất để sửa các rủi ro bảo mật, logic và test coverage.

**Git branch:** none / not a git repository

**Trạng thái:** ✅ Hoàn thành
