# Báo cáo audit Phase 4

Ngày: 2026-05-22
Trạng thái: Đã lập phạm vi audit / chưa sửa code

## Mục tiêu

Phase 4 tập trung rà soát plugin để tìm lỗi logic, lỗi luồng dữ liệu, vấn đề bảo mật ở boundary, điểm dễ hỏng khi dịch dữ liệu, và cơ hội tối ưu trước khi tiếp tục sửa code.

## Phạm vi audit

### 1. Bootstrap và runtime wiring

Files:

- `polylang-gpt-translate.php`
- `includes/class-loader.php`
- `includes/class-admin.php`
- `includes/class-settings.php`

Cần kiểm tra:

- Thứ tự boot plugin và load dependency.
- Điều kiện tồn tại Polylang/ACF.
- Side effect khi activation/deactivation.
- Admin assets và dữ liệu AJAX được localize.

### 2. Boundary AJAX và admin

Files:

- `includes/class-ajax.php`
- `includes/ajax/class-ajax-base.php`
- `includes/ajax/handlers/*.php`
- `templates/*.php`
- `assets/js/*.js`

Cần kiểm tra:

- Mọi AJAX action có nonce check.
- Mọi luồng ghi dữ liệu có capability check.
- Input boundary được sanitize/type validate: ID, language slug, taxonomy, option, array.
- Output trong admin template được escape.
- JS gửi đúng nonce/action và hiển thị lỗi rõ.

### 3. Core auto-translation và GPT API

Files:

- `includes/auto-translate/core/*.php`
- `includes/auto-translate/api/class-gpt-api-handler.php`

Cần kiểm tra:

- Mapping source language → target language.
- Điều kiện skip khi thiếu entity, sai lang, text rỗng, thiếu Polylang.
- Payload gửi provider và cách parse response.
- Timeout, lỗi provider, response sai format.
- Logging không lộ secret.
- Idempotency khi chạy dịch nhiều lần.

### 4. ACF post translation

Files:

- `includes/auto-translate/acf/handlers/*`
- `includes/auto-translate/acf/fields/post/**`
- `includes/auto-translate/acf/helpers/*`
- `includes/auto-translate/acf/services/class-acf-post-translation-service.php`
- `includes/auto-translate/acf/managers/*`

Cần kiểm tra:

- Xử lý các state `translate`, `copy`, `copy_once`, `ignore`, và state rỗng.
- Build meta key cho nested group/clone/repeater.
- Normalize media value cho image/file/gallery/link.
- Mapping relationship, post object, taxonomy sang entity đã dịch.
- Hook guard tránh recursive save.
- Ghi đúng ACF field reference meta `_field_name`.

Ghi chú rủi ro ban đầu từ CodeGraph:

- Nested field helpers có nhiều entry point tên `handle()`, cần trace kỹ row/index/key.
- `Group_Nested_Repeater_Handler::handle()` ghi `count($nested_sub_value)`, cần kiểm tra khi value không phải array.
- `Group_Nested_Media_Handler::handle()` đọc raw meta từ original post bằng nested field key; cần xác minh nested row key đúng.

### 5. ACF term và option page

Files:

- `includes/auto-translate/acf/fields/term/**`
- `includes/auto-translate/acf/handlers/class-acf-term-handler.php`
- `includes/auto-translate/acf/services/class-acf-term-translation-service.php`
- `includes/auto-translate/acf/updaters/*`
- `includes/auto-translate/acf/translators/*`
- `includes/auto-translate/acf/integration/class-acf-option-page-integration.php`

Cần kiểm tra:

- Format lưu term meta cho ACF.
- Mapping term language và translation relation.
- Path cho repeater/nested term field.
- Hành vi option page theo từng ngôn ngữ.
- Guard khi save hook.

### 6. Tích hợp SEO

Files:

- `includes/auto-translate/acf/integration/class-rankmath-integration.php`
- `includes/auto-translate/acf/integration/class-yoast*.php`

Cần kiểm tra:

- Danh sách SEO meta key có đủ và còn đúng không.
- Tách đúng post SEO và term SEO.
- Không dịch sai canonical/URL field.
- Có cần rebuild indexable không.
- Khoảng trống test coverage.

### 7. Cross-site sync server

Files:

- `includes/cross-site-sync/server/class-sync-rest-api.php`
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/cross-site-sync/server/class-translation-service.php`
- `includes/cross-site-sync/server/class-rsa-key-manager.php`
- `includes/cross-site-sync/server/class-sync-settings.php`

Cần kiểm tra:

- REST auth được verify trước mọi data write.
- Payload canonical khi verify RSA signature có ổn định không.
- Timestamp skew và nonce replay protection.
- Validate IP whitelist.
- Sanitize dữ liệu import post/term/media.
- Gán language và tạo relation đúng.
- Duplicate detection và trạng thái khi import/translate lỗi một phần.

### 8. Logging và diagnostics

Files:

- `includes/class-logger.php`
- `includes/logger-helpers.php`
- Bất kỳ handler nào log request/API payload.

Cần kiểm tra:

- Không log API key, bearer token, private key, raw signature, request body nhạy cảm.
- Error message không expose secret hoặc server internals không cần thiết.
- Log level phù hợp hot path/vận hành.

### 9. Tests và static checks

Lệnh kiểm tra mục tiêu:

```bash
php -l <changed-or-reviewed-php-file>
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit tests/Integration/GptApiTest.php
vendor/bin/phpunit tests/Integration/ComplexFieldTest.php
vendor/bin/phpunit tests/Integration/MediaFieldTest.php
vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php
vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php
vendor/bin/phpunit tests/Integration/PostTranslationTest.php
vendor/bin/phpunit tests/Integration/TermTranslationTest.php
vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php
composer analyse
composer cs
```

## Format ghi nhận issue

| Priority | Area | File:line | Issue | Impact | Fix proposal | Verify |
|---|---|---|---|---|---|---|

Mức ưu tiên:

- P0: lỗi bảo mật hoặc mất dữ liệu.
- P1: lỗi đúng/sai của translation hoặc sync.
- P2: edge case gây runtime bug.
- P3: tối ưu, cleanup, hoặc thiếu coverage.

## Findings đã xử lý trong lượt này

| Priority | Area | File:line | Issue | Impact | Fix | Verify |
|---|---|---|---|---|---|---|
| P1 | Cross-site sync settings | `includes/cross-site-sync/server/class-sync-settings.php:63` | `plgt_sync_store_client_keys` chưa có sanitize callback. | Option checkbox có thể lưu giá trị ngoài `0/1`. | Thêm `sanitize_checkbox()`. | `php -l includes/cross-site-sync/server/class-sync-settings.php`; `php vendor/bin/phpunit --testsuite Unit` |
| P1 | Cross-site sync settings | `includes/cross-site-sync/server/class-sync-settings.php:73` | `plgt_sync_enable_logging` chưa có sanitize callback. | Option checkbox có thể lưu giá trị ngoài `0/1`. | Dùng chung `sanitize_checkbox()`. | `php -l includes/cross-site-sync/server/class-sync-settings.php`; `php vendor/bin/phpunit --testsuite Unit` |
| P0 | Cross-site sync key management | `includes/cross-site-sync/server/class-sync-settings.php:221` | Delete client key chỉ kiểm nonce, thiếu explicit capability check trong action. | Admin POST bị phụ thuộc nonce, chưa khóa rõ bằng capability ở write boundary. | Thêm `current_user_can('manage_options')` và `wp_unslash()` trước sanitize. | `php -l includes/cross-site-sync/server/class-sync-settings.php`; `php vendor/bin/phpunit --testsuite Unit` |
| P1 | ACF post blocker lifecycle | `includes/auto-translate/acf/managers/class-acf-post-blocker-manager.php:42` | `end_translation()` không gỡ `acf/update_value` blocker và không reset `$blocker_registered`. | Hook blocker có thể tồn tại sau run, gây block sai ở request tiếp theo. | Thêm `unregister_acf_blocker()` và gọi khi end translation. | `php -l includes/auto-translate/acf/managers/class-acf-post-blocker-manager.php`; `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php` |
| P2 | ACF nested repeater | `includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php:80` | `count($nested_sub_value)` chạy trực tiếp trên giá trị có thể không phải array. | PHP 8 có thể fatal `count()` khi ACF trả scalar/null cho nested repeater edge case. | Normalize `$nested_sub_value` về array trước khi count và iterate. | `php -l includes/auto-translate/acf/fields/post/helpers/class-group-nested-repeater-handler.php`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php`; `php vendor/bin/phpunit tests/Integration/MediaFieldTest.php` |
| P1 | GPT provider handling | `includes/auto-translate/api/class-gpt-api-handler.php:140` | API call không kiểm JSON encode failure, HTTP status, empty body, invalid JSON, và stream chunk decode type. | Provider 4xx/5xx hoặc response lỗi có thể bị parse như success/fail không rõ, gây silent fallback khó debug và xử lý sai edge case. | Dùng `wp_json_encode()`, reject non-2xx/empty body, validate JSON decode result, reject invalid stream chunks. | `php -l includes/auto-translate/api/class-gpt-api-handler.php`; `php vendor/bin/phpunit tests/Integration/GptApiTest.php`; `php vendor/bin/phpunit --testsuite Unit` |
| P2 | ACF term repeater | `includes/auto-translate/acf/updaters/class-acf-term-field-updater.php:80` | Repeater term field chỉ set `$success` khi value là array; non-array value khiến return dùng biến chưa khởi tạo. | Edge case ACF term repeater scalar/null có thể gây warning/error và không lưu trạng thái rõ ràng. | Khởi tạo `$success = false` và normalize repeater value về array trước khi gọi repeater updater. | `php -l includes/auto-translate/acf/updaters/class-acf-term-field-updater.php`; `php vendor/bin/phpunit tests/Integration/TermTranslationTest.php`; `php vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php` |
| P2 | RankMath term SEO | `includes/auto-translate/acf/integration/class-rankmath-integration.php:73` | Term reader và full term translation path thiếu `rank_math_facebook_image` / `rank_math_twitter_image`, trong khi only-empty path có copy fields này. | Social image meta của term có thể bị bỏ sót khi dịch full, gây lệch hành vi giữa full translation và sync only-empty. | Thêm 2 image meta keys vào term reader và copy fields cho full term translation. | `php -l includes/auto-translate/acf/integration/class-rankmath-integration.php`; `php vendor/bin/phpunit tests/Integration/TermTranslationTest.php`; `php vendor/bin/phpunit --testsuite Unit`; Aikido scan sạch |
| P3 | ACF debug logging | `includes/auto-translate/acf/fields/post/class-post-group-updater.php:381` | Debug logs ghi preview/raw translated values cho nested/group fields. | Nội dung dịch có thể chứa dữ liệu nhạy cảm và tạo log lớn trong hot path. | Thay raw value/preview bằng metadata: length, type, count, keys. | `php -l includes/auto-translate/acf/fields/post/class-post-group-updater.php`; `php vendor/bin/phpunit tests/Integration/ComplexFieldTest.php`; `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php`; Aikido scan sạch |

## Trạng thái hiện tại

Đã xử lý batch đầu P0/P1, edge case P2 cho ACF nested/term repeaters, GPT provider response validation, RankMath term SEO copy, và giảm raw content trong ACF debug logs. Còn cần tiếp tục audit performance và coverage gaps.
