# Báo cáo audit project Polylang GPT Translate

Ngày audit: 2026-05-22

Phạm vi: rà soát logic, bảo mật, luồng dữ liệu, hiệu năng và test coverage của plugin. Chưa sửa code.

## Tóm tắt

Project có cấu trúc tương đối rõ: boot qua `polylang-gpt-translate.php`, runtime qua `PLGT_Loader`, AJAX tách handler, auto-translate tách core/API/ACF, cross-site sync tách REST/import/translation service.

Rủi ro lớn nhất hiện tại nằm ở 4 nhóm:

1. Secret/API config bị hardcode trong GPT handler.
2. Nhiều AJAX action có nonce nhưng thiếu capability check.
3. Cross-site sync log header nhạy cảm và nonce replay xử lý chưa đúng thứ tự.
4. Luồng import ACF/cross-site sync có nhiều hardcode/debug path, có biến `$data` ngoài scope.

## Critical

### 1. Hardcoded API key và endpoint trong GPT handler

- **File:** `includes/auto-translate/api/class-gpt-api-handler.php:143-165`
- **Vấn đề:** Code đọc option `plgt_openai_api_key` và `plgt_openai_model`, nhưng request lại hardcode model, endpoint `http://localhost:20128/v1/chat/completions`, và bearer token.
- **Impact:** Secret leak, settings trong admin không có tác dụng, production có thể fail nếu không có local proxy.
- **Hướng sửa:** Dùng API key/base URL/model từ settings; xóa bearer hardcoded; validate base URL; cho phép local endpoint chỉ khi cấu hình rõ.

### 2. AJAX write actions thiếu capability check

- **File:** `includes/ajax/handlers/class-translate-handler.php:16`, `50`, `84`, `131`, `168`, `205`
- **File:** `includes/ajax/handlers/class-sync-handler.php:18`, `183`
- **Vấn đề:** Handler có `check_ajax_referer()` nhưng không kiểm tra quyền user trước khi gọi GPT, update post/term/ACF hoặc tạo term.
- **Impact:** User có nonce nhưng quyền thấp có thể trigger GPT cost, tạo term, update nội dung hoặc ACF.
- **Hướng sửa:** Thêm `current_user_can()` theo object/action: `edit_post`, `edit_term`, hoặc `manage_options`.

### 3. REST sync log headers nhạy cảm

- **File:** `includes/cross-site-sync/server/class-sync-rest-api.php:60-63`, `224-227`, `349-354`
- **Vấn đề:** Log toàn bộ request headers trước/sau auth. Headers có thể chứa `X-Signature`, `X-Public-Key`, `X-Nonce`.
- **Impact:** Log lưu material nhạy cảm, tăng rủi ro replay/debug leakage.
- **Hướng sửa:** Redact headers, chỉ log hash hoặc metadata không nhạy cảm.

## High

### 4. Nonce replay được mark used trước khi verify chữ ký

- **File:** `includes/cross-site-sync/server/class-sync-rest-api.php:381-427`
- **Vấn đề:** `set_transient()` cho nonce chạy trước RSA signature verification.
- **Impact:** Request invalid nhưng biết nonce có thể đốt nonce hợp lệ trong window 5 phút.
- **Hướng sửa:** Chỉ lưu nonce sau khi timestamp, signature và IP whitelist đều pass.

### 5. Undefined `$data` trong `Data_Importer::import_acf_fields()`

- **File:** `includes/cross-site-sync/server/class-data-importer.php:305-316`, `330-336`
- **Vấn đề:** Method chỉ nhận `$post_id, $acf_fields`, nhưng log dùng `$data['skip_acf_entity_fields']`.
- **Impact:** PHP notice/warning, dễ fail trong môi trường convert warnings to exceptions.
- **Hướng sửa:** Truyền flag vào method hoặc xóa `$data` references.

### 6. Taxonomy import bị hard-disable trong cross-site sync

- **File:** `includes/cross-site-sync/server/class-sync-rest-api.php:88-90`
- **File:** `includes/cross-site-sync/server/class-data-importer.php:117-124`
- **Vấn đề:** REST luôn set `skip_taxonomies = true`, importer luôn skip taxonomy.
- **Impact:** Sync post không giữ taxonomy mapping; dữ liệu target lệch source.
- **Hướng sửa:** Đưa thành setting/payload flag rõ ràng; hoặc implement mapping taxonomy đúng.

### 7. ACF entity fields bị hard-disable

- **File:** `includes/cross-site-sync/server/class-data-importer.php:307-324`, `458-503`, `621-624`, `753-762`
- **Vấn đề:** `relationship`, `post_object`, `page_link` bị skip; taxonomy field xử lý riêng nhưng thiếu mapping rõ.
- **Impact:** Relationship field có thể stale hoặc mất sync.
- **Hướng sửa:** Map source IDs sang target translated IDs; nếu muốn preserve thì đặt mode cấu hình rõ.

### 8. Tắt SSL verify khi download ảnh WYSIWYG

- **File:** `includes/auto-translate/api/class-gpt-api-handler.php:421-429`
- **Vấn đề:** `sslverify => false` khi download ảnh.
- **Impact:** MITM risk khi import image qua HTTPS.
- **Hướng sửa:** Bật SSL verify mặc định; nếu cần dev bypass thì phải qua config riêng.

## Medium

### 9. Fallback translation ghi marker text vào nội dung

- **File:** `includes/auto-translate/api/class-gpt-api-handler.php:288-289`, `315-317`, `599-600`, `626-628`
- **Vấn đề:** Khi API fail, code trả về chuỗi `[TRANSLATED FROM ...]` kèm original text.
- **Impact:** Nội dung user-facing bị bẩn nhưng flow vẫn có thể coi là thành công.
- **Hướng sửa:** Return `false` hoặc `WP_Error`, giữ original content, báo lỗi rõ cho caller.

### 10. Term translation chưa validate output GPT trước khi insert

- **File:** `includes/ajax/handlers/class-translate-handler.php:256-263`
- **Vấn đề:** `$translated_name` có thể false/rỗng nhưng vẫn đưa vào `wp_insert_term()`.
- **Impact:** Tạo term lỗi, slug xấu hoặc thông báo lỗi khó hiểu.
- **Hướng sửa:** Check output non-empty, không phải false, không phải fallback marker trước khi insert.

### 11. Cache flush toàn site quá rộng

- **File:** `includes/ajax/handlers/class-translate-handler.php:284-287`
- **File:** `includes/ajax/handlers/class-sync-handler.php:168-171`, `278-281`
- **Vấn đề:** Gọi `wp_cache_flush()` sau mỗi action.
- **Impact:** Tốn tài nguyên, ảnh hưởng toàn site.
- **Hướng sửa:** Dùng clean cache cụ thể cho post/term hoặc để WordPress tự invalidate theo write API.

### 12. Test coverage chưa bắt các lỗi rủi ro cao

- **File:** `phpunit.xml:29-34`
- **File:** `tests/Integration/GptApiTest.php:16-64`
- **Vấn đề:** Test exclude AJAX/core; GPT test chỉ kiểm tra class/method tồn tại, bỏ qua request construction.
- **Impact:** Hardcoded key/endpoint và missing capability check không bị phát hiện.
- **Hướng sửa:** Thêm test cho GPT request config, REST auth, AJAX permissions, importer ACF flags.

## Low / Cleanup

### 13. Debug/hardcoded log còn sót

- **File:** `includes/cross-site-sync/server/class-sync-rest-api.php:92-96`
- **File:** `includes/cross-site-sync/server/class-data-importer.php:117-124`, `310-316`, `414-422`
- **Vấn đề:** Log kiểu `DEBUG`, `HARDCODED`, `VERSION 4` còn trong runtime.
- **Impact:** Log nhiễu, khó đọc production issue.
- **Hướng sửa:** Xóa hoặc đổi thành log ngắn, có điều kiện debug mode.

### 14. Translation sync có nguy cơ timeout

- **File:** `includes/auto-translate/api/class-gpt-api-handler.php`
- **Vấn đề:** Nhiều caller phụ thuộc `PLGT_GPT_API_Handler`; nested ACF + chunking + `usleep(500000)` có thể vượt 300 giây.
- **Impact:** Request timeout, partial writes, user không biết field nào fail.
- **Hướng sửa:** Queue/background job hoặc batch/progress state; tối thiểu ghi trạng thái lỗi theo từng field.

## Kết luận

Nên xử lý security/config trước khi tối ưu sâu. Hai lỗi cần sửa ngay là hardcoded API credential và thiếu capability check trong AJAX. Sau đó chỉnh REST auth logging/replay, rồi dọn data-flow hardcode của cross-site sync.
