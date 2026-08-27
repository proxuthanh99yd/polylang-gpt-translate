# Báo cáo audit Phase 6

Ngày: 2026-05-22
Trạng thái: Hoàn thành Phase 6

## Mục tiêu

Phase 6 rà soát sâu các luồng còn rủi ro sau Phase 5: REST sync end-to-end, ACF nested/clone/media/relationship correctness, SEO edge cases, GPT/provider side effects, performance/logging, và test strategy. Mục tiêu là tìm lỗi thật, fix nhỏ, không refactor rộng.

## Batch 1 — Cross-site REST auth/replay/import integrity

### Trace luồng post sync

1. `Sync_REST_API::handle_sync_request()` nhận REST request, log safe headers qua `get_safe_headers_for_log()`.
2. `verify_authentication()` kiểm tra header bắt buộc, public key, timestamp ±5 phút, nonce replay, RSA signature, IP whitelist, rồi mới lưu nonce transient.
3. Body JSON được parse và validate qua `validate_sync_data()`.
4. Sync policies được normalize: `taxonomy_sync_policy` và `acf_entity_sync_policy` chỉ nhận `skip|import`, mặc định `skip`.
5. `Data_Importer::import_post()` tạo/cập nhật post, lưu source meta, import featured image/ACF/Yoast/taxonomy theo policy.
6. Post language được set nếu Polylang có target language hợp lệ; warning trả về HTTP 207 nếu lỗi language/translation.
7. `Translation_Service::translate_post()` dịch title/content/excerpt, ACF, Yoast; lỗi translate thành warning ở REST response.

### Trace luồng taxonomy sync

1. `Sync_REST_API::handle_sync_taxonomy_request()` dùng cùng `verify_authentication()`.
2. Payload phải có `term_data.taxonomy`.
3. `Data_Importer::import_taxonomy_term()` tìm term theo target/source meta hoặc tạo mới, import term meta và Yoast term fields.
4. Term language và translation được xử lý, warning trả về HTTP 207 nếu lỗi.

### Findings

| ID | File | Impact | Finding | Fix |
|---|---|---|---|---|
| P6-B1-01 | `includes/cross-site-sync/server/class-sync-rest-api.php:455-524` | Replay/integrity | Nonce replay order đúng: nonce chỉ được lưu sau timestamp, signature, và IP whitelist pass. Không cần fix. | Defer full REST replay E2E tới WordPress test harness thật. |
| P6-B1-02 | `includes/cross-site-sync/server/class-sync-rest-api.php:219-242`, `includes/cross-site-sync/server/class-sync-rest-api.php:379-390` | Caller correctness | Partial failures đang trả `success=false`, warning list, HTTP 207 cho post/term sync. Không thấy false success trong path audit. | Không đổi behavior. |
| P6-B1-03 | `includes/cross-site-sync/server/class-data-importer.php:36-41`, media/log paths, term import paths | Privacy/logging | Một số cross-site importer logs còn ghi raw title, term name, media URL, image/link payload preview. | Đã đổi sang metadata-only: length/count/keys/host, không log raw content/URL/payload. |
| P6-B1-04 | `includes/cross-site-sync/server/class-translation-service.php:232-236`, media download logs | Privacy/logging | Translation service còn log raw original/translated term name và image URLs. | Đã đổi sang length/host metadata. |

### Verify dự kiến

```bash
php -l includes/cross-site-sync/server/class-sync-rest-api.php
php -l includes/cross-site-sync/server/class-data-importer.php
php -l includes/cross-site-sync/server/class-translation-service.php
php vendor/bin/phpunit tests/Unit/CrossSiteSyncRestApiTest.php
composer analyse
composer cs
composer audit
```

## Trạng thái Batch 1

Đã audit và fix logging privacy trong cross-site importer + translation service. Chưa claim REST/import E2E vì current lightweight test bootstrap không chạy WordPress REST stack thật.

## Batch 2 — ACF nested/clone/media/relationship correctness

### Matrix hành vi đã kiểm

| Field/path | Mode | Expected DB/meta behavior | Kết quả |
|---|---|---|---|
| Clone seamless không prefix | copy/translate theo sub field | Meta key dùng trực tiếp sub field name, ví dụ `title`. | Covered bằng unit test `CloneStorageStrategyTest`. |
| Clone seamless có prefix | copy/translate theo sub field | Meta key dùng clone field name + sub field, ví dụ `hero_clone_title`. | Covered bằng unit test `CloneStorageStrategyTest`. |
| Clone display group trong parent group | copy/translate theo parent path | Meta key dùng parent field name + sub field, ví dụ `parent_group_title`. | Covered bằng unit test `CloneStorageStrategyTest`. |
| Relationship/post_object/page_link | relationship linking | Ưu tiên translated post ID/object; nếu không có translation thì copy original theo ID format trừ khi caller yêu cầu keep current. | Existing relationship conversion tests pass; full linking vẫn skip khi thiếu WP runtime. |
| Media image/file/gallery/link nested paths | copy/copy_once | Copy media qua media copier, giữ ACF reference meta, không log raw URL/payload. | Existing media integration tests pass. |
| Taxonomy/entity fields | relationship/taxonomy | Lưu ID/array ID đã normalize, giữ field reference meta. | Existing taxonomy integration tests pass. |
| Term nested group text | translate | Lưu translated value vào term meta, log length thay vì raw preview. | Syntax/test suite pass. |

### Findings

| ID | File | Impact | Finding | Fix |
|---|---|---|---|---|
| P6-B2-01 | `includes/auto-translate/acf/fields/post/helpers/class-clone-storage-strategy.php:17-33` | Meta correctness | Clone storage strategy đúng cho seamless/no-prefix, seamless/prefix, group clone parent path, nhưng chưa có pure unit coverage riêng. | Added `tests/Unit/CloneStorageStrategyTest.php`. |
| P6-B2-02 | `includes/auto-translate/acf/helpers/class-relationship-helpers.php:57-64`, `includes/auto-translate/acf/helpers/class-relationship-helpers.php:112-116` | Privacy/logging | Relationship helper còn hardcoded `error_log()` debug và unsupported-type log có thể ghi raw value. | Removed `error_log()` calls; log chỉ còn type/length/acf_type. |
| P6-B2-03 | `includes/auto-translate/acf/fields/post/helpers/class-group-relationship-handler.php` | Privacy/logging | Group relationship/taxonomy debug logs còn ghi raw final value IDs/arrays. | Replaced with type/count metadata while keeping actual saved value unchanged. |
| P6-B2-04 | `includes/auto-translate/acf/fields/term/class-term-group-handler.php:158-164` | Privacy/logging | Term nested group debug log còn raw translated value preview. | Replaced preview with `value_length`. |

### Verify đã chạy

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

Kết quả pass. `RelationshipFieldTest::testRelationshipFieldLinking` vẫn skip do thiếu WordPress runtime/classes trong bootstrap nhẹ; không claim full ACF runtime E2E.

## Trạng thái Batch 2

Đã audit và fix logging privacy trong ACF relationship/clone/term nested paths, thêm unit coverage cho clone storage strategy, và giữ nguyên behavior lưu meta/ACF hiện hữu.

## Batch 3 — SEO RankMath/Yoast post/term edge cases

### Matrix hành vi đã kiểm

| Integration | Field group | Expected behavior | Kết quả |
|---|---|---|---|
| RankMath post | `rank_math_title`, `rank_math_description`, `rank_math_focus_keyword`, social title/description | Translate khi setting tương ứng bật. | Existing `SeoFieldMatrixTest` cover default settings và field collection. |
| RankMath post | `rank_math_robots`, `rank_math_canonical_url`, `rank_math_advanced_robots`, social images | Copy-only, không translate. | Code path đúng; metadata-only logs hiện hữu. |
| RankMath term | title/description/focus/social text | Translate khi setting bật. | Existing term field collection test cover configured meta. |
| RankMath term | robots/canonical/social images | Copy-only, không translate. | Code path đúng; no concrete bug found. |
| Yoast post | title/metadesc/focus/breadcrumb/social text | Translate khi setting bật. | `SeoFieldMatrixTest` cover translatable matrix và disabled groups. |
| Yoast post | canonical/robots/opengraph image/image-id/twitter image/image-id | Copy-only, không translate. | `SeoFieldMatrixTest` cover copy matrix. |
| Yoast term | `wpseo_*` option-array keys | Translate/copy theo term option key matrix. | `SeoFieldMatrixTest` cover key matrix and internal-key mapping. |
| Yoast term option merge | `wpseo_taxonomy_meta[taxonomy][term_id]` | Preserve unrelated taxonomies/terms/settings while updating target term field. | Code updates nested field on current option array. Full merge E2E deferred to WordPress harness because bootstrap `get_option()` is immutable. |

### Findings

| ID | File | Impact | Finding | Fix |
|---|---|---|---|---|
| P6-B3-01 | `includes/auto-translate/acf/integration/class-rankmath-integration.php:120-143`, `includes/auto-translate/acf/integration/class-rankmath-integration.php:295-317` | SEO correctness | RankMath text fields and copy-only robots/canonical/image fields are separated correctly for post and term. | No code change. Covered by existing unit field-collection/default-settings tests. |
| P6-B3-02 | `includes/auto-translate/acf/integration/class-yoast-post-handler.php:230-269` | SEO correctness | Yoast post translatable fields and copy-only canonical/robots/image/image-id fields match expected matrix. | No code change. Existing unit tests cover matrix and disabled translate groups. |
| P6-B3-03 | `includes/auto-translate/acf/integration/class-yoast-term-handler.php:273-312`, `includes/auto-translate/acf/integration/class-yoast-integration-base.php:84-116` | SEO correctness | Yoast term option keys and internal-to-term key mapping match expected `wpseo_*` shape. | No code change. Existing unit tests cover matrix and key mapping. |
| P6-B3-04 | `includes/auto-translate/acf/integration/class-yoast-term-handler.php:217-268` | Test gap | Yoast term option merge preserves outer option array by updating current `wpseo_taxonomy_meta`, but current unit bootstrap cannot mutate `get_option()`/`update_option()` without deep WordPress mocking. | Defer full merge behavior test to WordPress test harness; do not fake with deep mocks. |

### Verify đã chạy

```bash
php -l includes/auto-translate/acf/integration/class-rankmath-integration.php
php -l includes/auto-translate/acf/integration/class-yoast-post-handler.php
php -l includes/auto-translate/acf/integration/class-yoast-term-handler.php
php vendor/bin/phpunit tests/Unit/SeoFieldMatrixTest.php
php vendor/bin/phpunit tests/Integration/TermTranslationTest.php
composer analyse
composer cs
```

Kết quả pass. Composer hiển thị PHP 8.5 deprecation từ dependency trong Composer PHAR, không phải project error.

## Trạng thái Batch 3

Đã audit SEO matrix RankMath/Yoast post/term. Không thấy bug code chắc chắn cần sửa; còn test gap Yoast term option merge E2E được defer tới WordPress harness thật.

## Batch 4 — GPT/provider và media side-effect paths

### Findings

| ID | File | Impact | Finding | Fix |
|---|---|---|---|---|
| P6-B4-01 | `includes/class-settings.php:44-143` | Provider compatibility | Model test validates capability/nonce, sanitizes model/base URL, handles invalid JSON, provider status/error payloads, and missing choices. | No code change. |
| P6-B4-02 | `includes/class-settings.php:204-217`, `includes/class-settings.php:222-240` | Provider compatibility | Models endpoint derives from configured chat completion base URL instead of hardcoded OpenAI URL. | No code change. |
| P6-B4-03 | `includes/auto-translate/api/class-gpt-api-handler.php:140-247`, `includes/auto-translate/api/class-gpt-api-handler.php:258-354`, `includes/auto-translate/api/class-gpt-api-handler.php:570-678` | Failure semantics | GPT failures return `false` from API caller and caller returns original text/content. Chunk failures fail closed to original content. | No code change. |
| P6-B4-04 | `includes/auto-translate/api/class-gpt-api-handler.php:506-523` | Side effect / blocker restore | WYSIWYG image sideload disabled ACF post blocker before `media_handle_sideload()`, but restore/cleanup was not protected by `finally`. Exception could leave blocker disabled and temp file leaked. | Wrapped sideload in `try/finally` to always restore blocker and unlink temp file. |
| P6-B4-05 | `includes/auto-translate/api/class-gpt-api-handler.php:392-408`, `includes/auto-translate/api/class-gpt-api-handler.php:461-485` | Privacy/logging | WYSIWYG media logs record URL host/count/error metadata, not raw URL/content/API secret. | No code change. |

### Verify đã chạy

```bash
php -l includes/auto-translate/api/class-gpt-api-handler.php
php -l includes/class-settings.php
php -l includes/ajax/handlers/class-settings-handler.php
php vendor/bin/phpunit tests/Integration/GptApiTest.php
php vendor/bin/phpunit tests/Integration/MediaFieldTest.php
composer analyse
composer cs
```

Kết quả pass. `GptApiTest::testGptTranslateReturnsString` vẫn skip vì cần API key/network thật.

## Trạng thái Batch 4

Đã audit GPT/provider + WYSIWYG media side effects, fix blocker restore bằng `try/finally`, và xác nhận provider parsing/fail-closed/log-redaction không cần sửa thêm.

## Batch 5 — Performance/logging và test strategy closure

### Findings

| ID | Area | Impact | Finding | Next action |
|---|---|---|---|---|
| P6-B5-01 | Logging hot paths | Privacy | Phase 6 removed remaining raw content/URL/value previews found in audited REST, ACF, GPT/media, and SEO paths. Logs now use length/count/keys/host/type metadata in changed areas. | Continue metadata-only rule for future features. |
| P6-B5-02 | Performance | Low risk | No new repeated meta/entity lookup hotspot worth changing surgically in this batch. Existing Yoast term only-empty path already caches current fields before loop. | Do not add speculative cache layer. Profile real WordPress runtime first if performance issues appear. |
| P6-B5-03 | Test strategy | Coverage gap | Current Unit suite covers pure helpers/matrix/auth branches. Integration suite is still lightweight smoke/behavior; 2 skips remain: relationship linking needs WP/Polylang runtime and GPT translate needs API/network. | Next major step should be a real WordPress test harness, not deeper mocks. |
| P6-B5-04 | Final verification | Release readiness | Unit, Integration, PHPStan, PHPCS, and Composer audit all pass. Composer emits PHP 8.5 deprecations from Composer PHAR dependencies only. | No project fix needed. |

### Final verify

```bash
php vendor/bin/phpunit --testsuite Unit
php vendor/bin/phpunit --testsuite Integration
composer analyse
composer cs
composer audit
```

Kết quả:

- Unit: `OK (41 tests, 82 assertions)`.
- Integration: `OK` với 69 tests, 76 assertions, 2 skips expected.
- PHPStan: `No errors`.
- Composer audit: no vulnerability advisories.
- PHPCS command completed without project errors.

## Kết luận Phase 6

Phase 6 hoàn thành 5 batch. Các fix thực hiện là surgical: logging privacy redaction, ACF clone coverage, relationship/term log cleanup, và WYSIWYG sideload blocker restore. Không claim REST/import/ACF/GPT E2E beyond current lightweight bootstrap; remaining high-value next step là WordPress integration test harness thật.
