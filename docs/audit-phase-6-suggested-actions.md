# Hành động đề xuất cho audit Phase 6

Ngày: 2026-05-22
Trạng thái: Hoàn thành Phase 6

## Thứ tự thực hiện đề xuất

1. Audit cross-site REST auth/replay/import integrity.
2. Audit ACF nested/clone/media/relationship correctness.
3. Audit SEO RankMath/Yoast post/term edge cases.
4. Audit GPT/provider và media side-effect paths.
5. Audit performance/logging và test strategy closure.

## Action 1 — Cross-site REST auth/replay/import integrity

Priority: P0/P1

Việc cần làm:

- Trace `/sync` và `/sync-taxonomy`: auth headers → timestamp/nonce/signature → import → language assignment → translation → response status.
- Verify nonce replay ordering: nonce chỉ lưu sau signature/IP pass.
- Verify partial failure semantics: language/translation warning trả HTTP 207 thay vì false success.
- Check duplicate detection và policy meta/transient cleanup.
- Fix logging privacy nếu còn raw content/URL/payload trong hot path.

Output mong muốn:

- Findings có `file:line`, impact, fix proposal.
- Fix nhỏ nếu lỗi chắc chắn.
- Không claim REST/import E2E nếu chưa có WordPress test harness thật.

Verify:

```bash
php -l includes/cross-site-sync/server/class-sync-rest-api.php
php -l includes/cross-site-sync/server/class-data-importer.php
php -l includes/cross-site-sync/server/class-translation-service.php
php vendor/bin/phpunit tests/Unit/CrossSiteSyncRestApiTest.php
composer analyse
composer cs
composer audit
```

## Action 2 — ACF nested/clone/media/relationship correctness

Priority: P1

Việc cần làm:

- Validate clone storage key resolution cho seamless/no-prefix, prefixed, nested parent names.
- Validate relationship helper ID/object/string/page_link conversion và fallback behavior.
- Validate media normalization cho image/file/gallery/link nested paths.
- Check logging privacy trong group/repeater/clone/term nested paths.

Output đã có:

- Added `tests/Unit/CloneStorageStrategyTest.php` cho clone key matrix.
- Removed hardcoded relationship `error_log()` debug.
- Redacted raw relationship/taxonomy values and term nested text previews from logs.
- Kept current ACF/meta write behavior unchanged; no broad dispatcher refactor.

Verify:

```bash
php -l includes/auto-translate/acf/helpers/class-relationship-helpers.php
php -l includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php
php -l includes/auto-translate/acf/fields/term/class-term-group-handler.php
php -l tests/Unit/CloneStorageStrategyTest.php
php vendor/bin/phpunit tests/Unit/CloneStorageStrategyTest.php
php vendor/bin/phpunit tests/Unit/MetaKeyBuilderTest.php
php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php
php vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php
php vendor/bin/phpunit tests/Integration/MediaFieldTest.php
php vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php
php vendor/bin/phpunit --testsuite Unit
composer analyse
composer cs
```

## Trạng thái thực hiện

Đã hoàn tất Batch 1:

- Trace post sync và taxonomy sync qua REST auth, import, language assignment, translation, response warning.
- Confirm nonce replay ordering đúng: nonce transient chỉ lưu sau timestamp/signature/IP whitelist pass.
- Confirm partial language/translation failures trả warning + HTTP 207 cho post/term sync.
- Fix logging privacy trong `Data_Importer` và `Translation_Service`: gỡ raw title/term name/media URL/image/link payload previews khỏi logs, chỉ giữ metadata length/count/keys/host.
- Defer REST/import end-to-end replay/import tests tới WordPress test harness thật; current unit tests chỉ cover pure auth/helper branches.

Đã hoàn tất Batch 2:

- Added unit coverage cho clone storage strategy.
- Confirm relationship/meta conversion tests pass trong bootstrap hiện tại; full relationship linking vẫn skip vì thiếu WordPress runtime.
- Fix logging privacy trong relationship helper, post group relationship handler, và term nested group handler.
- Confirm `composer analyse` và `composer cs` pass sau thay đổi.

Đã hoàn tất Batch 3:

- Confirm RankMath post/term translate-vs-copy matrix: title/description/focus/social text translatable; robots/canonical/social images copy-only.
- Confirm Yoast post copy-only matrix cho canonical/robots/opengraph image/image-id/twitter image/image-id.
- Confirm Yoast term `wpseo_*` option-array matrix và internal key mapping coverage.
- Defer Yoast term option merge E2E tới WordPress test harness thật vì bootstrap hiện tại không có mutable `get_option()`/`update_option()`.
- Confirm `SeoFieldMatrixTest`, `TermTranslationTest`, `composer analyse`, và `composer cs` pass.

Đã hoàn tất Batch 4:

- Confirm model test path validates capability/nonce, handles invalid JSON/provider status/error/no choices, and returns latency/status metadata.
- Confirm models endpoint derives from configured provider base URL.
- Confirm GPT API failures and chunk failures fail closed to original text/content.
- Fixed WYSIWYG image sideload blocker restore with `try/finally` so blocker and temp cleanup survive exceptions.
- Confirm WYSIWYG media logs avoid raw URLs/content/secrets.
- Confirm `GptApiTest`, `MediaFieldTest`, `composer analyse`, và `composer cs` pass.

Đã hoàn tất Batch 5:

- Confirm không có repeated meta/entity lookup hotspot cần surgical fix trong batch này.
- Confirm changed/audited hot-path logs giữ metadata-only shape.
- Classify remaining test gaps: relationship linking cần WP/Polylang runtime; GPT translate cần API key/network.
- Final verify pass: Unit, Integration, PHPStan, PHPCS, Composer audit.

## Tiêu chí hoàn thành Phase 6

- Mọi finding có `file:line`, impact, fix/defer rõ.
- Tests/lint liên quan pass cho vùng sửa.
- Không thêm mock sâu để giả vờ có REST/import E2E coverage.
- `docs/vault/project-snapshot.md` và `docs/vault/changelog.md` được cập nhật sau thay đổi code/docs.

## Next actions sau Phase 6

1. Dựng WordPress integration test harness thật để cover REST/import replay, ACF runtime linking, Yoast term option merge, và GPT/network seam bằng HTTP mocks chuẩn WP.
2. Chạy profile trong WordPress runtime nếu có performance report thật; không thêm cache layer trước khi có số đo.
3. Theo dõi Composer PHAR/PHP 8.5 deprecation upstream; hiện không phải project failure.
