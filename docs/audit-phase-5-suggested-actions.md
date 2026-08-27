# Hành động đề xuất cho audit Phase 5

Ngày: 2026-05-22
Trạng thái: Đang xử lý theo batch

## Thứ tự thực hiện đề xuất

1. Trace luồng end-to-end post translation và cross-site sync data integrity.
2. Audit ACF complex fields còn thiếu coverage.
3. Audit option page multilingual flow.
4. Audit SEO matrix + index/cache behavior.
5. Audit GPT/provider compatibility + rate/timeout behavior.
6. Audit performance/logging hot paths.
7. Audit test/static coverage gaps.

## Action 1 — Trace post translation + cross-site sync data integrity

Priority: P0/P1

Việc cần làm:

- Trace save hook → translation service → ACF/SEO/meta update → cache cleanup.
- Trace REST sync → auth verify → import post/term/media → assign language → translate.
- Kiểm tra duplicate detection, partial failure, cleanup transient/meta policy.
- Kiểm tra retry/error response có đủ trạng thái.

Output mong muốn:

- Sequence diagram dạng text hoặc bullet.
- Findings có `file:line`.
- Fix proposal chỉ cho lỗi chắc chắn.

Verify:

```bash
php -l includes/auto-translate/core/class-core-auto-translate.php
php -l includes/cross-site-sync/server/class-sync-rest-api.php
php -l includes/cross-site-sync/server/class-data-importer.php
php -l includes/cross-site-sync/server/class-translation-service.php
php vendor/bin/phpunit tests/Integration/PostTranslationTest.php
```

## Action 2 — Audit ACF complex fields còn thiếu coverage

Priority: P1/P2

Việc cần làm:

- Matrix field type: text, wysiwyg, image, file, gallery, link, group, clone, repeater, flexible-like path nếu có, relationship, post_object, page_link, taxonomy.
- Kiểm tra nested group/repeater/clone key construction.
- Kiểm tra return format media theo ACF config.
- Kiểm tra relationship/taxonomy mapping sang translated entity.
- Kiểm tra `copy_once` không overwrite target đã có.

Output mong muốn:

- Matrix expected vs actual.
- Test gap cụ thể theo test file.
- Fix nhỏ nếu thấy fatal/sai data.

Verify:

```bash
php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php
php vendor/bin/phpunit tests/Integration/MediaFieldTest.php
php vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php
php vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php
```

## Action 3 — Audit option page multilingual flow

Priority: P1/P2

Việc cần làm:

- Rà soát metabox UI và AJAX mapping option pages.
- Kiểm tra sanitize/escape cho source option, target option, lang slug.
- Kiểm tra ACF option field reference meta.
- Kiểm tra target missing/error path không ghi vào source.

Output mong muốn:

- Findings correctness + security boundary.
- Test gaps cho mapping nhiều target languages.

Verify:

```bash
php -l includes/ajax/handlers/class-option-page-handler.php
php -l includes/auto-translate/acf/integration/class-acf-option-page-integration.php
php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php
```

## Action 4 — Audit SEO matrix + index/cache behavior

Priority: P2/P3

Việc cần làm:

- Lập matrix RankMath/Yoast post/term fields.
- Xác nhận canonical/URL/image/robots copy-only.
- Kiểm tra Yoast term option array merge không xóa data khác.
- Xác định có cần indexable/cache rebuild hooks không.
- Đề xuất dedicated SEO tests.

Output mong muốn:

- Matrix translate/copy/skip.
- Findings nếu có data overwrite/drop.
- Test files cần thêm.

Verify:

```bash
php -l includes/auto-translate/acf/integration/class-rankmath-integration.php
for file in includes/auto-translate/acf/integration/class-yoast*.php; do php -l "$file"; done
php vendor/bin/phpunit tests/Integration/TermTranslationTest.php
```

## Action 5 — Audit GPT/provider compatibility + rate/timeout behavior

Priority: P1/P2

Việc cần làm:

- Kiểm tra base URL normalization cho provider OpenAI-compatible.
- Kiểm tra model listing/test model response parsing.
- Kiểm tra rate-limit, timeout, malformed JSON, stream chunk edge cases.
- Kiểm tra chunk splitting với HTML, shortcode, Gutenberg block content.
- Kiểm tra logging không lộ prompt/content quá mức.

Output mong muốn:

- Provider compatibility findings.
- Error-handling/test gaps.
- Không thêm retry/backoff nếu chưa có lỗi cụ thể.

Verify:

```bash
php -l includes/auto-translate/api/class-gpt-api-handler.php
php -l includes/class-settings.php
php -l includes/ajax/handlers/class-settings-handler.php
php vendor/bin/phpunit tests/Integration/GptApiTest.php
php vendor/bin/phpunit --testsuite Unit
```

## Action 6 — Audit performance/logging hot paths

Priority: P2/P3

Việc cần làm:

- Tìm meta/entity lookups lặp trong loops.
- Tìm debug logs per-row/per-field quá lớn.
- Tìm raw content hoặc large arrays trong logs.
- Tìm cache invalidation broad hoặc thiếu scoped cleanup.
- Tìm GPT calls có thể skip khi input unchanged/empty.

Output mong muốn:

- Findings sắp theo user-visible impact.
- Fix proposal surgical.
- Không refactor speculative.

Verify:

```bash
composer analyse
composer cs
php vendor/bin/phpunit --testsuite Unit
```

## Action 7 — Audit test/static coverage gaps

Priority: P3

Việc cần làm:

- Phân loại tests hiện có: smoke vs behavior.
- Tìm missing tests cho cross-site auth/replay/import partial failure.
- Tìm missing tests cho SEO meta matrix.
- Tìm missing tests cho ACF clone/nested relationship mapping.
- Chạy static checks để gom blockers.

Output mong muốn:

- Test gap list theo priority.
- Đề xuất test nhỏ, không build test framework mới.

Verify:

```bash
php vendor/bin/phpunit --testsuite Unit
php vendor/bin/phpunit --testsuite Integration
composer analyse
composer cs
```

## Cách chia batch fix đề xuất

Batch 1: P0/P1 data integrity và security boundary.

Batch 2: P1/P2 translation correctness cho ACF/cross-site sync/GPT.

Batch 3: P2 SEO/option/provider edge cases.

Batch 4: P3 performance/logging/test coverage cleanup.

Không gộp fix không liên quan vào cùng một commit.

## Trạng thái thực hiện

Đã hoàn tất Batch 1:

- Trace post translation và cross-site sync data integrity.
- Fix ACF import blocker cleanup bằng `try/finally`.
- Gỡ raw ACF value preview/content khỏi cross-site importer logs, chỉ giữ metadata.
- Verify pass: `php -l includes/cross-site-sync/server/class-data-importer.php`, `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php`, `php vendor/bin/phpunit --testsuite Unit`, Aikido scan sạch.

Đã hoàn tất Batch 2:

- Audit ACF complex fields logging trong nested group/clone, nested handler, repeater updater.
- Gỡ raw URL/content/JSON preview khỏi per-field/per-row debug logs, chỉ giữ metadata type/count/length.
- Verify pass: `php -l` cho 3 file đã sửa, `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php`, `MediaFieldTest.php`, `RelationshipFieldTest.php` (1 skipped do thiếu classes/functions trong test env), `TaxonomyFieldTest.php`, Aikido scan sạch.

Đã hoàn tất Batch 3:

- Audit option page multilingual flow, metabox UI, AJAX target mapping, và option field logging.
- Fix target slug list bị rơi phần tử do array union trong metabox.
- Chặn AJAX translate option page nếu target không thuộc mapping `_pll_option_translates`.
- Gỡ raw source/translated option field preview khỏi logs, chỉ giữ metadata type/length.
- Verify pass: `php -l` cho option metabox, option field processor, option group handler, option AJAX handler, option integration; `php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch.

Đã hoàn tất Batch 4:

- Audit SEO matrix và index/cache behavior cho RankMath/Yoast post + term paths.
- Confirm canonical/image/robots copy-only field lists đang đúng với phase trước.
- Gỡ raw original/translated/copy/final SEO field values khỏi RankMath và Yoast logs, chỉ giữ metadata type/length/count/keys.
- Verify pass: `php -l` cho RankMath, Yoast post, Yoast term handlers; `php vendor/bin/phpunit tests/Integration/TermTranslationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch.

Đã hoàn tất Batch 5:

- Audit GPT/provider compatibility, model test response handling, AJAX API status boundary, quota refresh endpoint, và GPT/media logging.
- Thêm `manage_options` guard cho AJAX API status trước khi dùng saved API key gọi provider.
- Model test giờ fail rõ khi encode request JSON lỗi hoặc provider trả invalid JSON.
- Sửa refresh quota dùng cùng OpenAI `/v1/dashboard/billing/credit_grants` endpoint với check quota.
- Gỡ raw GPT original/translated previews và raw WYSIWYG image URLs khỏi logs, chỉ giữ length/host metadata.
- Verify pass: `php -l` cho GPT API handler, settings class, settings AJAX handler; `php vendor/bin/phpunit tests/Integration/GptApiTest.php` (1 skipped do cần API key/network); `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch.

Đã hoàn tất Batch 6:

- Audit performance/logging hot paths trong ACF post/term diagnostic loggers, group/nested/repeater/relationship handlers, clone reconstruction, and simple relationship/structure processors.
- Gỡ raw content/URL/array previews khỏi per-field/per-row debug logs, bao gồm `formatted_value`, `value_preview`, `translated_preview`, raw clone values, raw relationship values, and raw meta snippets.
- Logs giờ giữ metadata `value_type`, `value_length`, `value_count`, keys/count, và summary không chứa content.
- Verify pass: `php -l` cho 12 PHP files đã sửa; `php vendor/bin/phpunit --testsuite Unit`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php tests/Integration/RelationshipFieldTest.php tests/Integration/PostTranslationTest.php tests/Integration/TaxonomyFieldTest.php`; Aikido scan sạch.

Đã hoàn tất Batch 7:

- Audit test/static coverage gaps: integration tests hiện pass nhưng nhiều test vẫn là smoke/class-exists, chưa bao phủ đầy đủ cross-site auth/replay/import partial failure, SEO matrix, và post/term/option behavior.
- Thêm behavior tests nhỏ cho relationship ID conversion và meta-key builder để giảm gap chắc chắn, không cần WordPress runtime.
- Static checks ban đầu bị block do thiếu dev tools; dependency-maintenance đã thêm `phpstan/phpstan`, `squizlabs/php_codesniffer`, nâng PHPUnit lên `^9.6.33`, thêm WordPress/plugin stubs, và cấu hình PHPStan/PHPCS phù hợp legacy WordPress plugin.
- Static-tooling batch fix thêm lỗi thật do PHPStan phát hiện: restore ACF blocker sau WYSIWYG media sideload, explicit nullable constructor params cho PHP 8.4+, và bỏ return từ void delegates.
- Verify pass: `php -l` cho các PHP file đã sửa, `composer analyse`, `composer cs`, `composer audit`, `php vendor/bin/phpunit --testsuite Unit`, `php vendor/bin/phpunit --testsuite Integration` (2 skipped hiện hữu: GPT API network/key và relationship WP runtime), Aikido scan sạch từ batch trước.

Tiếp theo:

- Phase 5 batch chính, dependency-maintenance, static-tooling batch, và behavior-test batch nhỏ đã hoàn tất.
- Nếu tiếp tục, phần còn lại nên dùng WordPress test harness thật cho REST request/auth replay/import partial failure end-to-end, thay vì thêm mock sâu trong bootstrap hiện tại.

Đã hoàn tất behavior-test batch:

- Thêm `tests/Unit/CrossSiteSyncRestApiTest.php` để cover auth header redaction, missing auth headers, stale timestamp rejection, và sync payload validation.
- Thêm `tests/Unit/SeoFieldMatrixTest.php` để cover Yoast post/term translate/copy matrix, disabled setting groups, key mapping, RankMath post/term meta collection, và RankMath default settings.
- Verify pass: `php -l` cho test mới, focused PHPUnit, `composer analyse`, `composer cs`, `composer audit`, `php vendor/bin/phpunit --testsuite Unit` (37 tests), `php vendor/bin/phpunit --testsuite Integration` (2 skipped hiện hữu).

## Tiêu chí hoàn thành

- Mọi finding có `file:line`, impact, fix proposal, và verify command.
- P0/P1 được fix hoặc defer có lý do rõ.
- Tests/lint liên quan pass cho vùng đã sửa.
- `docs/vault/project-snapshot.md` và `docs/vault/changelog.md` được cập nhật sau thay đổi docs/code.
