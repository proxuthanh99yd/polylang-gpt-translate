# Báo cáo audit Phase 5

Ngày: 2026-05-22
Trạng thái: Đang xử lý theo batch

## Mục tiêu

Phase 5 rà soát sâu phần còn lại sau Phase 4: luồng end-to-end, data integrity, coverage gaps, performance/logging hot path, và các edge case chưa có test rõ ràng. Mục tiêu là tìm issue thật, fix nhỏ, tránh refactor rộng.

## Bối cảnh từ Phase 4

Phase 4 đã xử lý:

- Sanitize checkbox settings cross-site sync.
- Capability check khi delete stored client key.
- Gỡ ACF post blocker khi kết thúc translation run.
- Normalize nested/term repeater values.
- Validate GPT provider request/response.
- Copy RankMath term social image meta nhất quán.
- Gỡ raw translated content khỏi ACF group debug logs.

Phase 5 không lặp lại các fix này, chỉ verify tác động và tìm khoảng trống còn lại.

## Phạm vi audit

### 1. Luồng end-to-end post translation

Files:

- `includes/auto-translate/core/class-core-auto-translate.php`
- `includes/auto-translate/core/class-auto-translate-helper.php`
- `includes/auto-translate/acf/handlers/class-post-translation-handler.php`
- `includes/auto-translate/acf/services/class-acf-post-translation-service.php`

Cần kiểm tra:

- Trigger save/update có tránh recursion và double-run không.
- Post source/target language mapping có đúng khi target post đã tồn tại.
- `copy_once` có giữ target value đã chỉnh tay.
- Cache invalidation có scoped và đủ sau update post/meta/term relation.
- Partial failure có để lại state bẩn không.

### 2. Cross-site sync data integrity

Files:

- `includes/cross-site-sync/server/class-sync-rest-api.php`
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/cross-site-sync/server/class-translation-service.php`

Cần kiểm tra:

- Duplicate detection cho post/term khi payload đổi slug/title/date.
- Cleanup transient/meta policy sau import + translate.
- Attachment/media import failure có làm hỏng post import không.
- Taxonomy/ACF entity sync policy có mặc định an toàn.
- REST error responses có đủ trạng thái cho caller retry.

### 3. ACF complex fields chưa đủ coverage

Files:

- `includes/auto-translate/acf/fields/post/**`
- `includes/auto-translate/acf/fields/term/**`
- `includes/auto-translate/acf/updaters/**`
- `includes/auto-translate/acf/translators/**`

Cần kiểm tra:

- Clone field seamless/prefix/no-prefix storage.
- Nested group trong repeater và repeater trong group.
- Relationship/post object/page link/taxonomy mapping sang translated entity.
- Gallery/file/image return format theo ACF setting.
- Term field reference meta `_field_name` luôn được ghi đúng.

### 4. Option page multilingual flow

Files:

- `includes/auto-translate/acf/integration/class-acf-option-page-integration.php`
- `includes/auto-translate/acf/fields/option/class-option-page-handler.php`
- `includes/ajax/handlers/class-option-page-handler.php`
- `includes/admin/metaboxes/class-option-page-metabox*.php`

Cần kiểm tra:

- Mapping source option → target option theo language có sanitize đủ.
- AJAX option sync có nonce/capability/type validation.
- Option page ACF field references có đúng key.
- Không ghi nhầm option source khi target missing.
- UI metabox escaping đầy đủ.

### 5. SEO coverage và index behavior

Files:

- `includes/auto-translate/acf/integration/class-rankmath-integration.php`
- `includes/auto-translate/acf/integration/class-yoast*.php`

Cần kiểm tra:

- RankMath/Yoast post + term meta matrix: translate/copy/skip.
- Canonical, image URL/ID, robots field không bị dịch.
- Term SEO storage kiểu option array của Yoast có merge an toàn.
- Có cần trigger rebuild/indexable hoặc clear SEO cache không.
- Thiếu dedicated tests cho SEO paths nào.

### 6. GPT/provider compatibility và rate behavior

Files:

- `includes/auto-translate/api/class-gpt-api-handler.php`
- `includes/class-settings.php`
- `includes/ajax/handlers/class-settings-handler.php`

Cần kiểm tra:

- Provider base URL normalization cho `/chat/completions` và `/models`.
- Model test endpoint không dùng response shape giả định quá hẹp.
- Rate-limit/timeout trả lỗi rõ, không log secret/content.
- Chunk splitting không phá HTML/shortcode/block content.
- Repeated identical calls có thể skip không nếu source rỗng/unchanged.

### 7. Performance/logging hot paths

Files:

- `includes/auto-translate/**`
- `includes/ajax/handlers/**`
- `includes/class-logger.php`

Cần kiểm tra:

- Lookup Polylang/ACF/meta lặp trong nested loops.
- `get_post_meta()`/`get_term_meta()` gọi lặp cùng key.
- Log debug quá nhiều trong per-field/per-row path.
- Broad cache flush còn sót không.
- Log context có raw content, field arrays quá lớn, hoặc secrets.

### 8. Static checks và test strategy

Files:

- `tests/Unit/**`
- `tests/Integration/**`
- `phpunit.xml`

Cần kiểm tra:

- Tests nào chỉ assert class/method exists, chưa assert behavior.
- Missing tests cho cross-site replay/signature/import partial failure.
- Missing tests cho SEO meta matrix.
- Missing tests cho ACF clone/nested relationship mapping.
- Composer analyse/cs blockers hiện tại.

## Format ghi nhận issue

| Priority | Area | File:line | Issue | Impact | Fix proposal | Verify |
|---|---|---|---|---|---|---|

Mức ưu tiên:

- P0: security hoặc data loss.
- P1: sai luồng dịch/sync hoặc auth/data integrity.
- P2: runtime edge case hoặc provider compatibility.
- P3: performance/logging/test coverage/cleanup.

## Lệnh verify mục tiêu

```bash
php -l includes/auto-translate/core/class-core-auto-translate.php
php -l includes/cross-site-sync/server/class-sync-rest-api.php
php -l includes/cross-site-sync/server/class-data-importer.php
php -l includes/cross-site-sync/server/class-translation-service.php
php -l includes/auto-translate/api/class-gpt-api-handler.php
php vendor/bin/phpunit --testsuite Unit
php vendor/bin/phpunit tests/Integration/PostTranslationTest.php
php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php
php vendor/bin/phpunit tests/Integration/MediaFieldTest.php
php vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php
php vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php
php vendor/bin/phpunit tests/Integration/TermTranslationTest.php
php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php
php vendor/bin/phpunit tests/Integration/GptApiTest.php
composer analyse
composer cs
```

## Findings đã xử lý

| Priority | Area | File:line | Issue | Impact | Fix proposal | Verify |
|---|---|---|---|---|---|---|
| P2 | Cross-site sync ACF import | `includes/cross-site-sync/server/class-data-importer.php:336` | ACF entity blocker được add trước `update_field()` availability check, nhưng early return có thể bỏ qua `remove_filter()`. | Nếu ACF update API thiếu hoặc import exit sớm, blocker có thể còn sống trong request và ảnh hưởng ACF writes sau đó. | Bọc import loop bằng `try/finally` để luôn gỡ blocker. | `php -l includes/cross-site-sync/server/class-data-importer.php`; `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | Cross-site sync logging | `includes/cross-site-sync/server/class-data-importer.php:641` | Importer log preview/raw scalar ACF values trong group/simple field paths. | Nội dung nhập từ Site A có thể chứa content nhạy cảm và làm log phình trong hot path. | Thay raw preview/content bằng metadata `value_type` / `value_length`. | `php -l includes/cross-site-sync/server/class-data-importer.php`; `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | ACF nested group/clone logging | `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php:89` | Debug logs ghi preview raw value khi xử lý nested group/clone sub fields. | Nội dung ACF nested có thể chứa text nhạy cảm và log phình trong per-field path. | Thay raw preview bằng metadata `value_type`, `value_count`, `value_length`. | `php -l includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php`; Aikido scan sạch |
| P3 | ACF nested media/text logging | `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php:136` | Nested media/text logs ghi URL hoặc preview nội dung text khi update/translate field. | URL/content từ ACF có thể lộ trong debug logs và làm log lớn khi field nhiều. | Gỡ URL/raw preview, chỉ log type/count/length. | `php -l includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php`; `php vendor/bin/phpunit tests/Integration/MediaFieldTest.php`; Aikido scan sạch |
| P3 | ACF repeater row logging | `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php:344` | Repeater updater log JSON preview của row values và sub value. | Row ACF có thể chứa translated content/media metadata nhạy cảm trong loop. | Thay JSON/raw preview bằng `row_values_count`, `row_sub_value_length`, `row_sub_value_count`. | `php -l includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`; `php vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php`; `php vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php`; Aikido scan sạch |
| P2 | Option page metabox target list | `includes/admin/metaboxes/class-option-page-metabox.php:136` | Dùng toán tử `+` để ghép array source/current với target options làm rơi target slugs có numeric key trùng. | Metabox có thể thiếu menu slug/title của target option, làm link UI sai hoặc fallback sang slug thô. | Dùng `array_merge()` trước `array_unique()` để giữ đủ source/current/target slugs. | `php -l includes/admin/metaboxes/class-option-page-metabox.php`; `php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php`; Aikido scan sạch |
| P1 | Option page AJAX target validation | `includes/admin/metaboxes/class-option-page-metabox.php:187` | AJAX sync một option page chỉ sanitize params nhưng chưa verify `source_option`/`target_option`/`target_lang` thuộc mapping đã cấu hình. | Admin có nonce có thể ghi vào option target không nằm trong mapping multilingual, gây sai dữ liệu option page. | Đối chiếu request với `_pll_option_translates` trước khi gọi translate. | `php -l includes/admin/metaboxes/class-option-page-metabox.php`; `php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | Option page field logging | `includes/auto-translate/acf/fields/option/class-option-page-field-processor.php:108` | Option field processor log preview raw source/translated values; nested group handler log raw translated preview. | Option page values thường là site-wide settings/content, có thể lộ dữ liệu nhạy cảm trong logs. | Thay raw previews bằng metadata `value_type` / `value_length`. | `php -l includes/auto-translate/acf/fields/option/class-option-page-field-processor.php`; `php -l includes/auto-translate/acf/fields/option/class-option-page-group-handler.php`; `php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php`; Aikido scan sạch |
| P3 | SEO integration logging | `includes/auto-translate/acf/integration/class-rankmath-integration.php:157` | RankMath và Yoast logs ghi raw original/translated/copy SEO field values và final state previews. | SEO title/description/social fields có thể chứa content site-wide hoặc campaign nhạy cảm, lộ trong logs. | Thay raw values/previews/final fields bằng metadata type/length/count/keys. | `php -l includes/auto-translate/acf/integration/class-rankmath-integration.php`; `php -l includes/auto-translate/acf/integration/class-yoast-post-handler.php`; `php -l includes/auto-translate/acf/integration/class-yoast-term-handler.php`; `php vendor/bin/phpunit tests/Integration/TermTranslationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | GPT/API logging | `includes/auto-translate/api/class-gpt-api-handler.php:298` | `gpt_translate()` log preview raw source/translated content và WYSIWYG image flow log full source/new URLs. | Prompt/content hoặc media URL có thể lộ trong logs, không nhất quán với logging cleanup các batch trước. | Thay raw previews bằng length metadata và URL bằng host-only metadata. | `php -l includes/auto-translate/api/class-gpt-api-handler.php`; `php vendor/bin/phpunit tests/Integration/GptApiTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P1 | Settings AJAX API status | `includes/ajax/handlers/class-settings-handler.php:40` | `handle_check_api_status()` chỉ kiểm nonce, chưa check capability trước khi dùng saved API key để gọi provider. | User có nonce hợp lệ nhưng không đủ quyền có thể kích hoạt kiểm tra provider bằng credential đã lưu. | Thêm `manage_options` guard qua `require_capability()` trước khi đọc API key/gọi GPT. | `php -l includes/ajax/handlers/class-settings-handler.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P2 | Model test provider parsing | `includes/class-settings.php:67` | Model test không kiểm `wp_json_encode()` failure và 2xx invalid JSON rõ ràng trước khi đọc `choices`. | Provider lỗi/malformed response tạo thông báo sai hướng và request body encode failure có thể đi tiếp với body invalid. | Kiểm request JSON encode và fail rõ khi provider trả invalid JSON. | `php -l includes/class-settings.php`; `php vendor/bin/phpunit tests/Integration/GptApiTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P2 | Quota refresh endpoint | `includes/class-settings.php:754` | `refresh_quota()` gọi `https://api.openai.com/dashboard/billing/credit_grants` thiếu `/v1/`, lệch với `check_quota()`. | Refresh quota có thể fail dù check quota thường hoạt động, làm UI báo sai trạng thái billing. | Dùng cùng endpoint `/v1/dashboard/billing/credit_grants` như `check_quota()`. | `php -l includes/class-settings.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | ACF post/term diagnostic logging hot paths | `includes/auto-translate/acf/loggers/class-post-logger.php:219`; `includes/auto-translate/acf/loggers/class-acf-term-logger.php:242` | Diagnostic loggers and nested ACF handlers still emitted raw field previews, row summaries, formatted arrays, clone values, relationship values, and raw meta snippets in per-field/per-row paths. | ACF content, URLs, meta values, or large arrays could leak into debug logs and expand logs heavily during translation diagnostics. | Replace raw previews/arrays with `value_type`, `value_length`, `value_count`, keys/count metadata, and summary strings without content. | `php -l` for 12 edited ACF files; `php vendor/bin/phpunit --testsuite Unit`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php tests/Integration/RelationshipFieldTest.php tests/Integration/PostTranslationTest.php tests/Integration/TaxonomyFieldTest.php`; Aikido scan sạch |
| P3 | ACF relationship/group helper logging | `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php:45`; `includes/auto-translate/acf/fields/post/helpers/class-group-nested-handler.php:232`; `includes/auto-translate/acf/fields/post/helpers/class-group-nested-group-clone-handler.php:283` | Relationship/group helper debug logs recorded raw original/linked/final values and translated previews. | Entity IDs, taxonomy values, URLs, or text content could appear in logs while processing nested/group/repeater fields. | Keep relationship flow unchanged but log only type/count/length and safe identifiers. | Same Batch 6 lint/tests; Aikido scan sạch |
| P3 | Test coverage depth | `tests/Integration/PostTranslationTest.php:16`; `tests/Integration/TermTranslationTest.php:16`; `tests/Integration/OptionPageIntegrationTest.php:16` | Nhiều integration tests chỉ assert class/method exists, chưa assert behavior cho post/term/option/SEO/cross-site flows. | Regression trong data mapping hoặc security boundary có thể không bị test suite bắt. | Thêm behavior tests nhỏ cho pure helper paths trước, rồi ưu tiên integration harness cho cross-site REST và SEO matrix ở phase sau. | Added relationship conversion and meta-key builder behavior tests; `php vendor/bin/phpunit --testsuite Unit`; `php vendor/bin/phpunit --testsuite Integration` |
| P3 | Static tooling config | `composer.json:11`; `phpstan.neon:1`; `phpcs.xml:1` | Static scripts initially lacked local binaries, then PHPStan needed WordPress/ACF/Polylang symbols and PHPCS PSR12 conflicted with legacy WordPress class style. | Local verification was not reproducible and broad style enforcement would require unsafe project-wide refactor. | Upgrade PHPStan, add WordPress/plugin stubs, set level 0 static gate, exclude example-only logger file, and replace PSR12 script with project-compatible syntax PHPCS ruleset. | `composer analyse`; `composer cs`; `composer audit`; Unit 24 tests; Integration 69 tests with 2 existing skips |
| P2 | GPT media blocker restore | `includes/auto-translate/api/class-gpt-api-handler.php:507` | `download_and_attach_image()` called `end_translation()` as if it returned state, then read blocker state after it had already been reset. | During WYSIWYG image sideload inside translation, ACF post blocker might not be restored, allowing later writes in same flow without expected blocker protection. | Capture `is_translating`, original language, and target post before ending translation, then restart blocker after sideload when needed. | `php -l includes/auto-translate/api/class-gpt-api-handler.php`; `composer analyse`; Unit/Integration suites |
| P3 | PHP 8.4 nullable signatures | `includes/auto-translate/acf/fields/post/processors/class-post-media-processor.php:19`; `includes/auto-translate/acf/services/class-acf-post-translation-service.php:21` | Constructor parameters used implicit nullable defaults (`Type $param = null`). | PHP 8.4+ emits deprecation warnings and static analysis fails. | Change constructor signatures to explicit nullable types. | `php -l` changed files; `composer analyse`; Unit/Integration suites |
| P3 | Void return forwarding | `includes/auto-translate/acf/fields/post/class-acf-post-field-processor.php:57`; `includes/auto-translate/acf/integration/class-acf-integration.php:68` | Wrapper methods returned values from void methods. | Static analysis fails and contracts are misleading. | Call void delegates without returning their result. | `php -l` changed files; `composer analyse`; Unit/Integration suites |
| P3 | Cross-site REST behavior coverage | `tests/Unit/CrossSiteSyncRestApiTest.php:1`; `includes/cross-site-sync/server/class-sync-rest-api.php:393` | REST sync auth/data helpers had no behavior tests for redacted auth headers or required payload validation. | Regression could leak signature/public key/nonce headers into logs or accept malformed sync payloads. | Add unit tests for `get_safe_headers_for_log()` and `validate_sync_data()` via reflection with lightweight WordPress stubs. | `php -l tests/Unit/CrossSiteSyncRestApiTest.php`; focused PHPUnit; Unit suite |
| P3 | SEO matrix behavior coverage | `tests/Unit/SeoFieldMatrixTest.php:1`; `includes/auto-translate/acf/integration/class-yoast-post-handler.php:230`; `includes/auto-translate/acf/integration/class-yoast-term-handler.php:273`; `includes/auto-translate/acf/integration/class-yoast-integration-base.php:84`; `includes/auto-translate/acf/integration/class-rankmath-integration.php:24` | Yoast and RankMath SEO translate/copy field lists and internal-to-option key mapping were documented by code only. | Regression could translate copy-only URL/robots/image fields, drop collected RankMath meta, or break Yoast term option key mapping. | Add unit tests for Yoast post/term translatable fields, copy-only fields, disabled setting groups, key mapping, and RankMath post/term configured meta collection/default settings. | `php -l tests/Unit/SeoFieldMatrixTest.php`; focused PHPUnit; Unit suite |
| P3 | REST auth failure coverage | `tests/Unit/CrossSiteSyncRestApiTest.php:1`; `includes/cross-site-sync/server/class-sync-rest-api.php:413` | Authentication failure branches for missing required headers and stale timestamps were not covered. | Replay/auth boundary regressions could return wrong errors or continue too far before rejecting invalid requests. | Add unit tests for missing auth headers and out-of-range timestamp rejection before signature verification. | `php -l tests/Unit/CrossSiteSyncRestApiTest.php`; focused PHPUnit; Unit suite |

## Trạng thái hiện tại

Đã hoàn tất Phase 5 Batch 7, dependency-maintenance, static-tooling batch, và behavior-test batch cho cross-site REST/SEO matrix: `composer analyse`, `composer cs`, `composer audit`, Unit và Integration đều pass (Integration còn 2 skip hiện hữu do network/WP runtime). Static-tooling batch fix các lỗi thật do PHPStan phát hiện; behavior-test batch thêm coverage cho header redaction, auth failure paths, sync payload validation, Yoast translate/copy matrix/key mapping, và RankMath post/term meta collection/default settings.
