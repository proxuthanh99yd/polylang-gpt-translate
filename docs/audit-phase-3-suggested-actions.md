# Audit Phase 3 Suggested Actions

Ngày: 2026-05-22
Mục tiêu: xử lý các issue Phase 3 theo batch nhỏ, mỗi batch code → lint/test → fix tiếp nếu fail.

## Batch 1 — Sửa test bootstrap và PostTranslationTest

**Mục tiêu:** full PHPUnit chạy được hoặc ít nhất fail vì assertion thật, không fail bootstrap.

**Files:**
- `tests/bootstrap.php` hoặc bootstrap hiện tại trong `phpunit.xml`
- `tests/Integration/PostTranslationTest.php`

**Việc làm:**
1. Mock/stub WordPress functions tối thiểu trước khi load files cần `get_option()`.
2. Sửa expected class names:
   - `PLGT_Empty_Field_Processor`
   - `PLGT_Empty_Field_Dispatcher`
3. Chạy:
   - `php -l tests/Integration/PostTranslationTest.php`
   - `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php`
   - `php vendor/bin/phpunit`

## Batch 2 — Gỡ legacy GPT hardcode

**Mục tiêu:** không còn fallback hardcoded API key/endpoint.

**Files:**
- `includes/functions.php`
- có thể `tests/Integration/GptApiTest.php`

**Việc làm:**
1. Nếu `PLGT_GPT_API_Handler` chưa load, return original text hoặc `''` thay vì gọi HTTP legacy.
2. Nếu vẫn giữ HTTP fallback, dùng `plgt_openai_base_url` và không dùng default `YOUR_OPENAI_API_KEY`.
3. Chạy:
   - `php -l includes/functions.php`
   - `php vendor/bin/phpunit tests/Integration/GptApiTest.php`
   - Aikido scan file này.

## Batch 3 — Provider model URL consistency

**Mục tiêu:** settings model fetch không gọi OpenAI hardcoded khi user dùng provider compatible khác.

**Files:**
- `includes/class-settings.php`
- `templates/settings.php` nếu thêm field models URL

**Việc làm:**
1. Derive `/models` URL từ `plgt_openai_base_url` hoặc thêm `plgt_openai_models_url`.
2. Sanitize/escape option mới nếu thêm.
3. Không log response body raw khi model endpoint fail.
4. Chạy:
   - `php -l includes/class-settings.php`
   - settings/GPT tests nếu có
   - Aikido scan.

## Batch 4 — ACF entity/reference sync policy

**Mục tiêu:** thay hardcoded skip bằng policy explicit.

**Files:**
- `includes/cross-site-sync/server/class-sync-rest-api.php`
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/auto-translate/acf/fields/post/class-post-group-updater.php`
- `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`
- helper relationship/taxonomy nếu cần

**Việc làm:**
1. Thêm `acf_entity_sync_policy`, default `skip`.
2. Implement `preserve`: không overwrite target entity fields.
3. Implement `map_translations`: map post/term IDs sang target language nếu tồn tại.
4. Không implement `import_raw` trừ khi có yêu cầu sản phẩm rõ.
5. Chạy:
   - lint modified files
   - relationship/taxonomy/complex field tests
   - Aikido snippets/full where possible.

## Batch 5 — Same-post cross-site mutation cleanup

**Mục tiêu:** giảm nhầm lẫn `$post_id === $original_id` trong cross-site translation.

**Files:**
- `includes/cross-site-sync/server/class-translation-service.php`
- ACF post handlers nếu cần

**Việc làm:**
1. Truyền context riêng cho cross-site mode thay vì dùng cùng ID làm original/target.
2. Đảm bảo ACF translation không overwrite field vừa import nếu policy preserve/skip.
3. Response phải cảnh báo nếu translate partial.
4. Chạy post/ACF integration tests.

## Batch 6 — Scoped cache cleanup

**Mục tiêu:** bỏ `wp_cache_flush()` toàn site.

**Files:**
- `includes/auto-translate/core/class-core-auto-translate.php`
- `includes/ajax/handlers/class-sync-handler.php` nếu còn flush rộng

**Việc làm:**
1. Post: dùng `clean_post_cache($post_id)` và `$original_id`.
2. Term: dùng `clean_term_cache([$term_id, $original_id], $taxonomy)`.
3. ACF: clear ACF values store scoped nếu project đang cần.
4. Chạy post/term tests.

## Batch 7 — Redact noisy AJAX logs

**Mục tiêu:** không log raw `$_POST` hoặc nonce.

**Files:**
- `includes/ajax/handlers/class-sync-handler.php`
- có thể các handler khác nếu thấy raw payload

**Việc làm:**
1. Thay raw `post_data => $_POST` bằng whitelist sanitized fields.
2. Không log nonce/token/key/content lớn.
3. Chạy lint và AJAX-related smoke tests nếu có.

## Batch 8 — Add coverage for Phase 1–4 fixes

**Mục tiêu:** khóa regression cho các fix đã làm.

**Tests đề xuất:**
- media URL guard blocks private/reserved IP.
- GPT failure returns original content.
- sync response returns 207 + warnings on language/translation fail.
- taxonomy policy `skip` không set terms, `import` có set terms.
- test bootstrap validates full PHPUnit can start.

## Ưu tiên

1. Batch 1 vì đang chặn full regression gate.
2. Batch 2–3 vì hardcoded provider/security config.
3. Batch 4–5 vì ảnh hưởng data correctness lớn.
4. Batch 6–7 vì performance/log hygiene.
5. Batch 8 để khóa lại hành vi.
