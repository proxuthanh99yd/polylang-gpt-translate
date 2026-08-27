# Audit Phase 2 Report — Polylang GPT Translate

Ngày: 2026-05-22
Phạm vi: đọc code, trace luồng cross-site sync, ACF/taxonomy, GPT/config, security boundary còn sót, performance/reliability/test gap. Không sửa code.

## Tóm tắt

Phase 1 đã xử lý credential hardcoded chính, AJAX capability, REST header redaction, nonce order, undefined `$data`. Phase 2 phát hiện thêm vấn đề logic/data-flow lớn hơn: cross-site sync đang mutate post/term theo kiểu import source rồi dịch đè cùng object; taxonomy và ACF entity fields bị skip/hardcode; translation failure vẫn có thể ghi fallback string như content thật; media download còn `sslverify => false` và thiếu allowlist host; test hiện chủ yếu smoke, chưa cover critical flows.

## Critical

### 1. Media download có SSRF/TLS risk do URL external không bị allowlist và `sslverify => false`

- **Files:**
  - `includes/cross-site-sync/server/class-data-importer.php:1150-1218`
  - `includes/cross-site-sync/server/class-translation-service.php:903-912`
  - `includes/auto-translate/api/class-gpt-api-handler.php:425-432`
  - `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php:842-852`
- **Vấn đề:** Code download media từ URL payload/source content bằng `wp_remote_get()` với `sslverify => false`. URL chỉ validate format, chưa chặn private IP, localhost, metadata IP, non-http scheme sau redirect, hoặc host ngoài source site.
- **Impact:** Request có thể bị ép gọi internal service nếu attacker kiểm soát content/media URL trong sync payload hoặc source content. Tắt TLS verify làm tăng nguy cơ MITM và import file giả.
- **Evidence:** `download_and_import_media()` validate bằng `FILTER_VALIDATE_URL`, sau đó gọi `wp_remote_get($url, ['sslverify' => false])` tại `class-data-importer.php:1156-1218`.
- **Fix đề xuất:** Bật `sslverify`, thêm host allowlist theo `source_site`, chặn private/reserved IP sau DNS resolve và sau redirect, giới hạn content-length, validate MIME bằng WordPress filetype/MIME thực tế, không chỉ extension.

### 2. Translation failure vẫn có thể ghi marker `[TRANSLATED FROM ...]` vào post/term/ACF như dữ liệu thật

- **File:** `includes/auto-translate/api/class-gpt-api-handler.php:292-320`, `includes/auto-translate/api/class-gpt-api-handler.php:603-631`
- **Vấn đề:** Khi API fail, `gpt_translate()` và `translate_editor()` trả string marker chứa original text thay vì `WP_Error`/`false`. Callers xem đây là success vì là string.
- **Impact:** Content sản xuất có thể bị ghi marker lỗi vào title, body, excerpt, ACF, taxonomy terms, SEO meta. Sync endpoint vẫn trả success.
- **Evidence:** `Translation_Service::translate_post()` chỉ check `is_wp_error()` ở `class-translation-service.php:76-95`, nhưng GPT handler không trả `WP_Error` trong case fail mà trả marker string.
- **Fix đề xuất:** Đổi GPT handler fail thành `false`/`WP_Error`, callers không update field fail, trả partial failure list trong REST response.

## High

### 3. Cross-site sync trả success dù translation fail hoặc language invalid

- **File:** `includes/cross-site-sync/server/class-sync-rest-api.php:121-187`, `includes/cross-site-sync/server/class-sync-rest-api.php:201-208`
- **Vấn đề:** Nếu target language invalid, code log error rồi vẫn chạy translation. Nếu translation service trả `WP_Error`, endpoint log error rồi vẫn trả `success: true` với message “Post synced and translated successfully”.
- **Impact:** Caller/Web A tin sync hoàn tất trong khi Web B có post chưa dịch hoặc sai language. Retry/idempotency khó vì state đã partial.
- **Evidence:** `class-sync-rest-api.php:160-168` tiếp tục sau invalid language; `class-sync-rest-api.php:179-187` tiếp tục sau translation error; response success tại `201-208`.
- **Fix đề xuất:** Tách trạng thái import và translation trong response: `imported`, `translated`, `warnings`. Với invalid target language, trả 400 trước import hoặc trước translation.

### 4. Post import ghi source content vào target post rồi translation service dịch đè cùng post

- **Files:**
  - `includes/cross-site-sync/server/class-data-importer.php:67-91`
  - `includes/cross-site-sync/server/class-translation-service.php:75-116`
  - `includes/cross-site-sync/server/class-translation-service.php:473-478`
- **Vấn đề:** Importer tạo/update target post bằng title/content/excerpt source language. Sau đó `Translation_Service` lấy chính post đó làm source và ghi kết quả vào chính post đó. ACF cũng gọi `translate_acf_fields_for_post($post_id, $post_id, ...)`.
- **Impact:** Nếu translation fail/timeout giữa chừng, target post chứa source language. Với ACF, same-post source/target làm mất ranh giới source snapshot; dịch nhiều lần có thể dịch lại content đã dịch.
- **Evidence:** `wp_update_post()` ở `class-data-importer.php:79-87`; sau đó `translate_post()` đọc `$post = get_post($post_id)` và update same `ID` tại `class-translation-service.php:30-116`.
- **Fix đề xuất:** Lưu source payload/raw fields vào transient/meta riêng, translate từ snapshot sang target fields atomically; hoặc import draft/private source shadow object rồi publish target sau khi translation pass.

### 5. Taxonomy import bị hardcode skip trong post sync

- **File:** `includes/cross-site-sync/server/class-data-importer.php:117-124`
- **Vấn đề:** `$taxonomies` được parse nhưng luôn skip với log “HARDCODED: SKIPPING taxonomy import”. `import_taxonomies()` tồn tại nhưng không được gọi.
- **Impact:** Post sync mất category/tag/custom taxonomy mapping. Content có thể published nhưng không phân loại đúng, ảnh hưởng navigation/SEO/filter.
- **Evidence:** `class-data-importer.php:117-124` log skip và không gọi `import_taxonomies()`; hàm import nằm ở `class-data-importer.php:1588-1628`.
- **Fix đề xuất:** Thêm policy rõ: map term by sync meta/source term ID + target language; nếu thiếu translation thì queue term sync trước hoặc skip có warning trong response.

### 6. ACF entity/reference fields bị hardcode skip/preserve nhiều tầng, gây mất cập nhật hợp lệ

- **Files:**
  - `includes/cross-site-sync/server/class-data-importer.php:305-323`
  - `includes/cross-site-sync/server/class-data-importer.php:456-492`
  - `includes/cross-site-sync/server/class-data-importer.php:620-623`
  - `includes/cross-site-sync/server/class-data-importer.php:751-760`
- **Vấn đề:** Sync ép `$skip_acf_entity_fields = true`, sau đó group field lại hardcode true. Relationship/post_object/page_link luôn preserve/skip. Taxonomy field lại update trong một branch nhưng bị filter blocker cho taxonomy, behavior không rõ.
- **Impact:** Relationship/link/taxonomy ACF trên Web B không phản ánh Web A; nested entity fields trong group/repeater có thể stale mãi. Đặc biệt hardcode trong `import_group_field()` ignore option truyền vào.
- **Evidence:** `import_group_field()` set `$skip_acf_entity_fields = true` tại `class-data-importer.php:620-623`.
- **Fix đề xuất:** Định nghĩa entity mapping policy theo field type: map by `_plgt_sync_source_`*, by slug, by translated Polylang object, hoặc preserve target. Không hardcode trong từng helper.

### 7. Term translation dùng same term làm original cho ACF/Yoast translation

- **File:** `includes/cross-site-sync/server/class-translation-service.php:238-270`
- **Vấn đề:** Sau khi import term meta source vào term target, code gọi `translate_acf_fields_for_term($term_id, $term_id, ...)` và Yoast tương tự.
- **Impact:** ACF/Yoast term translation có thể đọc/ghi cùng record, khó phân biệt raw source với translated target. Nếu helper logic dựa Polylang original/translated terms, same ID phá assumption.
- **Evidence:** `class-translation-service.php:241-245` và `265-269` truyền `$term_id` cho cả target và original.
- **Fix đề xuất:** Dịch từ snapshot term meta đã import hoặc pass source payload trực tiếp; nếu cần original entity, giữ source term mapping riêng, không dùng same ID.

## Medium

### 8. Legacy fallback `plgt_gpt_translate()` vẫn hardcode OpenAI endpoint và default API key placeholder

- **File:** `includes/functions.php:15-54`
- **Vấn đề:** Nếu `PLGT_GPT_API_Handler` chưa loaded, fallback gọi `https://api.openai.com/v1/chat/completions` trực tiếp, không dùng `plgt_openai_base_url`, default key là `YOUR_OPENAI_API_KEY`.
- **Impact:** OpenAI-compatible endpoint setting không nhất quán. Trong load-order edge case, translation route có thể bỏ qua base URL.
- **Fix đề xuất:** Fallback nên dùng cùng options/base URL hoặc bỏ fallback nếu class handler luôn required.

### 9. Settings model refresh vẫn hardcode OpenAI `/v1/models`, chưa dùng base URL/provider config

- **File:** `includes/class-settings.php:97-105`
- **Vấn đề:** Base URL mới chỉ dùng chat completions. Refresh models vẫn gọi OpenAI models endpoint cứng.
- **Impact:** Người dùng dùng OpenAI-compatible provider/local gateway không refresh được models.
- **Fix đề xuất:** Thêm option models endpoint hoặc derive từ base URL provider; nếu provider không support `/models`, disable refresh gracefully.

### 10. Broad `wp_cache_flush()` sau translate/sync

- **Files:**
  - `includes/ajax/handlers/class-sync-handler.php:172-175`, `286-289`
  - `includes/auto-translate/core/class-core-auto-translate.php:194-197`, `335-338`
- **Vấn đề:** Flush toàn bộ object cache sau mỗi action.
- **Impact:** Site lớn có cache churn, performance drop, cache stampede.
- **Fix đề xuất:** Dùng `clean_post_cache($post_id)`, `clean_term_cache($term_id, $taxonomy)`, ACF cache flush scoped nếu cần.

### 11. Runtime debug/hardcoded logs còn nhiều và có thể leak content/URL/meta structure

- **Files:**
  - `includes/ajax/handlers/class-sync-handler.php:20-23`
  - `includes/cross-site-sync/server/class-data-importer.php:309-314`, `409-420`, `625-642`, `678-690`
  - `includes/auto-translate/acf/helpers/class-relationship-helpers.php:57-59`
- **Vấn đề:** Logs còn `DEBUG`, `HARDCODED`, `VERSION 4`, raw `$_POST`, raw URL parsed, field keys, value previews.
- **Impact:** Log noise cao, có thể lộ nội dung draft, taxonomy/ACF schema, source URLs, hoặc POST payload admin.
- **Fix đề xuất:** Gated logging bằng setting/log level; redact content/value previews; remove `error_log()` direct debug.

### 12. Term parent mapping không xử lý translation/source mapping

- **File:** `includes/cross-site-sync/server/class-data-importer.php:1689-1730`
- **Vấn đề:** New term dùng `$term_parent` từ Web A trực tiếp khi insert.
- **Impact:** Parent ID ở Web A không có nghĩa trên Web B; term hierarchy có thể sai hoặc parent trỏ nhầm term ID local.
- **Fix đề xuất:** Map parent bằng `_plgt_sync_source_term_id` + taxonomy + target language; nếu parent chưa sync thì sync parent trước hoặc insert child parent=0 rồi repair sau.

## Low / Test gaps

### 13. Tests chủ yếu smoke, chưa cover critical security/data-flow

- **Files:** `tests/Integration/GptApiTest.php`, `tests/Unit/LoggerTest.php`, `tests/Integration/MediaFieldTest.php`
- **Vấn đề:** Tests chủ yếu assert class/method exists. GPT live call skipped. Chưa có tests cho REST auth replay, AJAX caps, importer idempotency, ACF skip policy, taxonomy parent mapping, media URL guard.
- **Impact:** Regression dễ lọt qua sau các fix bảo mật/data-flow.
- **Fix đề xuất:** Thêm unit tests mock WP funcs cho pure helpers; integration tests với Brain Monkey/WP test bootstrap cho REST/AJAX/importer.

## Ghi chú không coi là bug ngay

- `permission_callback => '__return_true'` trong REST sync chấp nhận được nếu mọi write callback luôn gọi `verify_authentication()` trước write. Phase 1 đã harden header redaction/nonce order.
- `target_post_id`/`target_term_id` priority hợp lý cho manual mapping, nhưng cần check language/taxonomy ownership trước update để tránh ghi nhầm object.

