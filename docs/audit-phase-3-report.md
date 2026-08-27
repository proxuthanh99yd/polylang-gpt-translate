# Audit Phase 3 Report — Polylang GPT Translate

Ngày: 2026-05-22
Phạm vi: ACF entity/reference flow, same-post sync mutation, GPT/provider consistency, cache/log cleanup, REST consistency, test bootstrap.

## Tổng quan

Phase 3 tập trung các điểm còn rủi ro sau các batch đã xử lý. Kết quả chính: còn một số hardcode legacy, test bootstrap fail, policy ACF entity/reference chưa rõ, cache flush quá rộng, và log debug còn raw `$_POST`.

## Findings

### P1 — Full PHPUnit đang fail ngay bootstrap

- **File:** `phpunit.xml` / test bootstrap hiện tại
- **Bằng chứng:** chạy `php vendor/bin/phpunit` trả `Error: Call to undefined function get_option()`.
- **Tác động:** không thể dùng full suite làm regression gate. Các batch hiện chỉ verify được subset test.
- **Nguyên nhân khả dĩ:** bootstrap load file cần WordPress functions trước khi mock/stub `get_option()`.
- **Đề xuất:** chuẩn hóa test bootstrap: mock các WP functions tối thiểu trước khi load plugin files hoặc tách unit bootstrap khỏi integration bootstrap.

### P1 — PostTranslationTest check sai namespace cho Empty Field classes

- **File:** `tests/Integration/PostTranslationTest.php:58`, `tests/Integration/PostTranslationTest.php:66`
- **Bằng chứng:** test expect:
  - `PLGT\AutoTranslate\ACF\Handlers\EmptyField\Empty_Field_Processor`
  - `PLGT\AutoTranslate\ACF\Handlers\EmptyField\Empty_Field_Dispatcher`
- **Thực tế:** code định nghĩa global classes:
  - `PLGT_Empty_Field_Processor` tại `includes/auto-translate/acf/handlers/empty-field/class-empty-field-processor.php:20`
  - `PLGT_Empty_Field_Dispatcher` tại `includes/auto-translate/acf/handlers/empty-field/class-empty-field-dispatcher.php:17`
- **Tác động:** `PostTranslationTest` fail 2 assertions dù code có class đúng theo hiện trạng.
- **Đề xuất:** sửa test về global class names hoặc đổi production class sang namespace có autoload alias rõ ràng. Ưu tiên sửa test nếu không muốn refactor runtime.

### P1 — Legacy GPT function còn hardcoded API placeholder và endpoint

- **File:** `includes/functions.php:16`, `includes/functions.php:42`
- **Bằng chứng:** fallback dùng `YOUR_OPENAI_API_KEY` và `https://api.openai.com/v1/chat/completions` trực tiếp.
- **Tác động:** nếu `PLGT_GPT_API_Handler` chưa load, code gọi endpoint hardcoded, không dùng base URL config, và placeholder key có thể tạo request sai.
- **Đề xuất:** bỏ legacy HTTP implementation; fallback nên return original/empty hoặc gọi config `plgt_openai_base_url` giống handler mới.

### P2 — Model fetch vẫn hardcode OpenAI models endpoint

- **File:** `includes/class-settings.php:100`
- **Bằng chứng:** `wp_remote_get('https://api.openai.com/v1/models', ...)`.
- **Tác động:** user cấu hình OpenAI-compatible provider qua `plgt_openai_base_url` nhưng model refresh vẫn gọi OpenAI thật.
- **Đề xuất:** derive models URL từ configured base URL hoặc thêm option riêng `plgt_openai_models_url`; nếu không hợp lệ thì fallback default models.

### P2 — ACF entity/reference policy vẫn hardcoded skip/block

- **Files:**
  - `includes/cross-site-sync/server/class-sync-rest-api.php:96`
  - `includes/cross-site-sync/server/class-data-importer.php:309-399`
  - `includes/cross-site-sync/server/class-data-importer.php:390-391`
  - `includes/auto-translate/acf/fields/post/class-post-group-updater.php:288-289`
  - `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php:196-197`
- **Bằng chứng:** request luôn set `skip_acf_entity_fields = true`; importer và field updaters block `post_object`, `relationship`, `page_link`, `taxonomy` trong cross-site sync.
- **Tác động:** entity fields không sync được ngay cả khi target có translated entities. User mất relationship/taxonomy ACF data sau import/translate.
- **Đề xuất:** thêm `acf_entity_sync_policy` với default `skip`, options `preserve`, `map_translations`, `import_raw` nếu thật cần. Bắt đầu bằng `preserve` và `map_translations` cho post/term IDs đã có translation.

### P2 — Same-post cross-site ACF translation dễ mutation dữ liệu import

- **File:** `includes/cross-site-sync/server/class-translation-service.php:473`
- **Bằng chứng:** gọi `translate_acf_fields_for_post($post_id, $post_id, $source_lang, $target_lang)`.
- **Tác động:** source và target cùng ID làm nhiều handler suy luận cross-site sync bằng `$original_id === $post_id`, dễ trigger skip/block hoặc overwrite cùng meta vừa import.
- **Đề xuất:** tách concept `source_post_id` ngoài site và `target_post_id` trong site. Không truyền cùng ID như original/target nếu handler kỳ vọng 2 post trong cùng WP.

### P2 — Cache flush quá rộng sau auto-translate

- **File:** `includes/auto-translate/core/class-core-auto-translate.php:195-196`, `includes/auto-translate/core/class-core-auto-translate.php:336-337`
- **Bằng chứng:** dùng `wp_cache_flush()` sau post/term translation.
- **Tác động:** flush toàn site cache, ảnh hưởng performance và có thể xóa cache không liên quan.
- **Đề xuất:** thay bằng `clean_post_cache($post_id)`, `clean_post_cache($original_id)`, `clean_term_cache([$term_id, $original_id], $taxonomy)`, và ACF store clear scoped nếu cần.

### P2 — AJAX sync debug log raw `$_POST`

- **File:** `includes/ajax/handlers/class-sync-handler.php:21-22`
- **Bằng chứng:** log toàn bộ `$_POST`.
- **Tác động:** log nonce, IDs, language values và có thể chứa payload khác nếu request mở rộng; noisy và không cần thiết.
- **Đề xuất:** log whitelist fields sau sanitize; không log nonce/raw payload.

### P3 — ACF importer log còn nhãn HARDCODED/BLOCKING cũ gây nhiễu

- **File:** `includes/cross-site-sync/server/class-data-importer.php:313`, `includes/cross-site-sync/server/class-data-importer.php:323`, `includes/cross-site-sync/server/class-data-importer.php:392`
- **Bằng chứng:** message `IMPORT_ACF_FIELDS CALLED - VERSION 4 - HARDCODED BLOCKING`, `ENABLED ACF entity field blocking...`.
- **Tác động:** vận hành khó đọc log, tưởng code vẫn hardcoded dù policy có thể đổi trong tương lai.
- **Đề xuất:** đổi log message trung tính theo policy thực tế.

### P3 — Term/post relationship mapping có logic tốt ở term translator nhưng chưa áp dụng cross-site importer

- **File:** `includes/auto-translate/acf/translators/class-acf-term-translator.php:79-117`
- **Bằng chứng:** term translator có `link_or_copy_relationship()` dùng helper map relationship theo language.
- **Tác động:** logic mapping đang phân mảnh: auto-translate có mapping, cross-site import thì skip.
- **Đề xuất:** tái dùng helper mapping cho `acf_entity_sync_policy=map_translations`, thay vì thêm mapper riêng.

## Verification đã chạy trong Phase 3 audit

- `php vendor/bin/phpunit` → fail bootstrap `get_option()` undefined.
- `php vendor/bin/phpunit tests/Integration/PostTranslationTest.php ...` trước đó fail do namespace class mismatch.
- `grep`/`Read` xác nhận các hotspot nêu trên.
