# Suggested actions sau audit

Ngày tạo: 2026-05-22

Mục tiêu: ưu tiên sửa lỗi theo rủi ro, giữ diff nhỏ, mỗi bước có verify riêng.

## Thứ tự đề xuất

### Bước 1 — Gỡ hardcoded GPT credential/config

**Việc cần làm:**
- Xóa bearer token hardcoded trong `PLGT_GPT_API_Handler::call_gpt_api()`.
- Dùng `plgt_openai_api_key` từ settings.
- Dùng model từ `plgt_openai_model`.
- Thêm option base URL nếu plugin cần OpenAI-compatible endpoint.
- Validate base URL và không mặc định về localhost trong production.

**Verify:**
- Unit test/mock `wp_remote_post()` để assert URL, Authorization header và model đúng theo option.
- Chạy `php -l includes/auto-translate/api/class-gpt-api-handler.php`.
- Chạy `vendor/bin/phpunit tests/Integration/GptApiTest.php` sau khi test được nâng cấp.

### Bước 2 — Thêm capability check cho AJAX handlers

**Việc cần làm:**
- `handle_translate_post_acf()`: check `current_user_can('edit_post', $post_id)`.
- `handle_translate_term_acf()`, `handle_translate_taxonomy()`, sync taxonomy: check quyền edit term/taxonomy phù hợp.
- Text/HTML/API status actions: dùng `manage_options` hoặc capability admin plugin đang dùng.
- Sync post: check quyền edit target post và source post.

**Verify:**
- Test user không đủ quyền nhận JSON error.
- Test admin/editor đủ quyền chạy được.
- Chạy lint các handler đã sửa.

### Bước 3 — Làm sạch REST auth logging và nonce replay

**Việc cần làm:**
- Redact `X-Signature`, `X-Public-Key`, `X-Nonce` khỏi log.
- Không log raw headers ở request received.
- Move `set_transient($nonce_transient_key...)` xuống sau signature + IP whitelist pass.

**Verify:**
- Test invalid signature không consume nonce.
- Test valid request consume nonce.
- Test second valid request cùng nonce bị reject.

### Bước 4 — Fix undefined `$data` trong Data_Importer

**Việc cần làm:**
- Thêm param `$skip_acf_entity_fields` cho `import_acf_fields()` hoặc bỏ log `$data[...]`.
- Đồng bộ caller `import_post()` truyền flag rõ ràng nếu cần.

**Verify:**
- Chạy `php -l includes/cross-site-sync/server/class-data-importer.php`.
- Thêm test/import scenario không phát sinh warning.

### Bước 5 — Quyết định chính sách taxonomy và ACF entity sync

**Cần quyết định:**
- Preserve target relationship/taxonomy field hay map source → target?
- Taxonomy import luôn skip hay theo setting?
- Cross-site sync có cần tạo term mới khi thiếu target mapping không?

**Hướng khuyến nghị:**
- Không hardcode skip.
- Có setting/mode rõ: `preserve`, `map_existing`, `create_missing`.
- Mặc định an toàn: `preserve` cho relationship; `map_existing` cho taxonomy nếu target term translation tồn tại.

**Verify:**
- Integration test post có taxonomy + relationship.
- Resync không làm mất field target đã chọn tay.

### Bước 6 — Đổi fallback translation failure

**Việc cần làm:**
- Không ghi `[TRANSLATED FROM ...]` vào content.
- API failure trả `false`/`WP_Error`.
- Caller giữ original content và report field fail.

**Verify:**
- Mock API failure.
- Assert content không chứa fallback marker.
- Assert response/log báo lỗi rõ.

### Bước 7 — Giảm cache flush và timeout risk

**Việc cần làm:**
- Thay `wp_cache_flush()` bằng cache clean cụ thể hoặc bỏ nếu WP API đã invalidate.
- Với nhiều GPT calls, thêm progress/error summary theo field.
- Cân nhắc queue/background job cho sync lớn.

**Verify:**
- Manual test translate post/term.
- Kiểm tra cache không flush toàn site.
- Kiểm tra partial failure có report rõ.

### Bước 8 — Nâng test coverage

**Test nên thêm:**
- GPT request config không hardcode.
- AJAX permissions cho từng handler chính.
- REST auth: missing headers, invalid signature, replay nonce, IP whitelist.
- Data importer: ACF flags, taxonomy policy, entity field policy.
- Term translation: GPT empty/false output không tạo term.

**Verify tổng:**
- `composer test`
- `composer analyse`
- Lint các file PHP thay đổi.

## Ưu tiên commit

Theo instruction project/user, nên tách commit nhỏ:

1. `fix: remove hardcoded GPT credentials`
2. `fix: enforce AJAX capabilities`
3. `fix: harden sync REST authentication logging`
4. `fix: clean cross-site importer ACF flags`
5. `refactor: make sync taxonomy entity policy explicit`
6. `fix: avoid writing fallback translation markers`
7. `test: cover GPT config and sync auth flows`
