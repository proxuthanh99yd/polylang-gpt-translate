# Audit Phase 7 — Bug sweep toàn project

- **Ngày:** 2026-08-27 14:30
- **Branch:** `main`
- **Commit HEAD:** `21290c4`
- **Phạm vi:** toàn bộ plugin (137 file PHP, trừ `vendor/`) — working tree có 82 thay đổi chưa commit
- **Phương pháp:** 5 agent review song song (validation/test, WordPress security, ACF subsystem, core flow + GPT API, cross-site sync), mọi finding được verify lại thủ công trên code thật trước khi ghi vào báo cáo.

---

## 1. Baseline validation

| Lệnh | Kết quả |
|---|---|
| `php -l` (137 file) | ✅ sạch |
| `composer test` (Unit + Integration) | ✅ 114 pass, 2 skipped |
| `vendor/bin/phpstan analyse` | ✅ sạch |
| `composer cs` (phpcs syntax) | ✅ sạch |
| `composer test:wp` | ⏭️ bỏ qua (cần DB WordPress) |

> Không có lỗi syntax. **Toàn bộ finding dưới đây là bug logic/bảo mật mà test suite hiện tại không bắt được** — trong đó có 1 test đang che bug (mục 4.6).

---

## 2. Tổng quan finding

| # | Severity | Vị trí | Tóm tắt |
|---|---|---|---|
| 1 | 🔴 CRITICAL | `class-gpt-api-handler.php:159-161` @ `a816214` | API key OpenAI hardcode, đã push lên GitHub |
| 2 | 🟠 HIGH | `class-sync-rest-api.php:466-476` | REST auth bypass — chấp nhận public key do client tự gửi |
| 3 | 🟠 HIGH | `class-data-importer.php:34,47-52` | `target_post_id` ghi đè post/term bất kỳ, không check ownership |
| 4 | 🟠 HIGH | `class-post-translation-handler.php:545` | Fatal — tham chiếu class không tồn tại |
| 5 | 🟠 HIGH | `class-post-repeater-updater.php:241` | `return;` thay vì `continue;` → mất data repeater |
| 6 | 🟠 HIGH | `class-sync-rest-api.php:393-402` | `get_safe_headers_for_log()` không redact header RSA |
| 7 | 🟡 MED | `class-gpt-api-handler.php:167` | Default model lệch với settings |
| 8 | 🟡 MED | `class-acf-term-field-updater.php:102-111` | Repeater term bị xoá sạch khi value non-array |
| 9 | 🟡 MED | `class-data-importer.php:1180` | Allow-list SSRF vô hiệu ở nhánh term |
| 10 | 🟡 MED | `helpers.php:146-151` | Allow-list SSRF bỏ qua khi `source_site` rỗng |
| 11 | 🟡 MED | term family | Thiếu `_plgt_acf_entity_sync_policy` (parity gap với post) |
| 12 | 🔵 LOW | `class-settings.php:272` | `$chat_models` allow-list lỗi thời |
| 13 | 🔵 LOW | `class-gpt-api-handler.php:301,313` | `array_merge` đánh số lại key số (latent) |
| 14 | 🔵 LOW | `class-sync-rest-api.php:460` | Log nonce plaintext |
| 15 | 🔵 LOW | `fields/term/class-acf-term-field-processor.php` | File trùng chết, không bao giờ load |
| 16 | ❓ | `class-core-auto-translate.php:131-133` | Đổi sang full mode — cần xác nhận chủ ý |

---

## 3. CRITICAL

### 1. API key OpenAI lộ trong git history đã push

**File:** `includes/auto-translate/api/class-gpt-api-handler.php:159-161` (tại commit `a816214`)

```php
$response = wp_remote_post('http://localhost:20128/v1/chat/completions', [
    'headers' => [
        'Authorization' => 'Bearer ' . 'sk-cfacde07b6cc9bd5-<REDACTED>',
```

- Working tree **đã fix** — chuyển sang `get_option('plgt_openai_api_key', '')` + base URL cấu hình được.
- Nhưng secret vẫn nằm trong history.
- Remote: `https://github.com/proxuthanh99yd/polylang-gpt-translate.git`
- `git status -sb` → `main...origin/main [ahead 1]` ⇒ commit `a816214` **đã có trên GitHub**.

**Tác động:** bất kỳ ai đọc được repo (collaborator, fork, CI log, cache của GitHub) đều lấy được key và địa chỉ proxy nội bộ.

**Hành động:**
1. **Revoke / rotate `sk-cfacde07b6cc9bd5-<REDACTED>` ngay** — coi như đã lộ.
2. Cân nhắc scrub history (`git filter-repo` / BFG) + force-push. ⚠️ Thao tác phá history, phải xác nhận trước và phối hợp với mọi người đang clone repo.

---

## 4. HIGH

### 2. REST auth bypass hoàn toàn — chấp nhận public key do chính client gửi

**File:** `includes/cross-site-sync/server/class-sync-rest-api.php:466-476`, verify ở `:499`

```php
// :466 — header thắng vô điều kiện
if (!empty($client_public_key)) {
    $public_key_decoded = base64_decode($client_public_key);
    ...
}

// :479 — key pinned chỉ là fallback
if (empty($public_key_decoded)) {
    $preconfigured_key = Sync_Settings::get_web_a_public_key();
    ...
}

// :499
if (!RSA_Key_Manager::verify_signature($data_to_verify, $signature, $public_key_decoded)) {
```

Chữ ký được verify bằng **chính public key attacker gửi kèm** trong `X-Public-Key`. Đây là anti-pattern "self-signed": không có bí mật chia sẻ nào được kiểm chứng.

**Kịch bản khai thác (không cần auth):**
1. Sinh RSA keypair của mình.
2. `POST /wp-json/plgt/v1/sync` với:
   - `X-Timestamp` = now (qua check ±300s)
   - `X-Nonce` = random (qua check replay)
   - `X-Signature` = sign(`timestamp . nonce . body`) bằng private key của mình
   - `X-Public-Key` = base64(public key của mình)
3. Qua toàn bộ `verify_authentication()`.

**Nghiêm trọng hơn mô tả ban đầu:** bypass hoạt động **kể cả khi `plgt_sync_web_a_public_key` đã được cấu hình**, vì header luôn được ưu tiên. `class-sync-settings.php:107-109` còn ghi rõ để trống là "recommended".

**Hậu quả:** tạo/sửa post + term, ghi ACF field, kích hoạt GPT API (đốt tiền) — hoàn toàn ẩn danh.

**Fix đề xuất:** không bao giờ tin public key đến trong chính request nó xác thực. Chỉ verify bằng key đã pin:
- Bắt buộc `plgt_sync_web_a_public_key` phải có, fail closed (403) nếu trống, **hoặc**
- Tra key đã lưu theo `source_site` (trust-on-first-use) qua `RSA_Key_Manager::get_client_public_key()`.

---

### 3. `target_post_id` / `target_term_id` ghi đè content bất kỳ

**File:** `includes/cross-site-sync/server/class-data-importer.php:34`, `:47-52` — term: `:1671-1707`

```php
// :34
$target_post_id = isset($data['target_post_id']) && $data['target_post_id'] > 0
    ? intval($data['target_post_id']) : null;

// :47-52
if ($target_post_id) {
    $post = get_post($target_post_id);
    if ($post) {
        $existing_post_id = $target_post_id;   // dùng thẳng, không check ownership
```

Không hề verify post/term đó có phải do lần sync này tạo ra không (`_plgt_sync_source_site` / `_plgt_sync_source_post_id` được ghi ở `:98-101` nhưng không bao giờ được đọc để kiểm tra).

**Kịch bản:** ghép với finding #2 → attacker ẩn danh gửi `target_post_id` bất kỳ và ghi đè `post_title` / `post_content` / `post_status` / `post_type` của post đó, kể cả trang chủ.

Kể cả khi auth đúng, đây vẫn là missing authorization: một Web A bị chiếm quyền hoặc cấu hình sai có thể phá content không liên quan.

**Fix đề xuất:** trước khi dùng `target_post_id` để update, kiểm tra
`get_post_meta($target_post_id, '_plgt_sync_source_site', true) === $source_site` (tương tự `get_term_meta` cho term), sai thì trả `WP_Error`.

---

### 4. Fatal error — tham chiếu class không tồn tại

**File:** `includes/auto-translate/acf/handlers/class-post-translation-handler.php:545`

```php
if ($skip_acf_entity_fields && \PLGT\AutoTranslate\ACF\Managers\Acf_Post_Blocker_Manager::$is_translating) {
```

- Class thật là **global, không namespace**: `PLGT_ACF_Post_Blocker_Manager` (`includes/auto-translate/acf/managers/class-acf-post-blocker-manager.php:11`).
- Composer classmap chỉ đăng ký tên global đó.
- FQN namespaced này xuất hiện **duy nhất 1 lần** trong toàn repo, không có `class_alias`.
- Chính file này ở `:630-631` gọi đúng: `PLGT_ACF_Post_Blocker_Manager::get_current_original_lang()`.

**Kịch bản:** cross-site sync import post có ACF **clone field**, meta `_plgt_acf_entity_sync_policy` vắng/không hợp lệ → default `'skip'` (`class-data-importer.php:101`) → `$skip_acf_entity_fields === true`.
`translate_acf_fields_for_post()` → `update_field()` (`:675`) → `update_clone_field()` (`:501`) → vòng `foreach` ở `:541` chạm `:545` →
`Error: Class "PLGT\AutoTranslate\ACF\Managers\Acf_Post_Blocker_Manager" not found`.

Đây là `\Error`, **không phải** `\Exception` — `catch (Exception $e)` ở `:279` không bắt được → thoát ra ngoài, sập nguyên request cross-site sync (HTTP 500).

**Đã tồn tại trong `HEAD`**, không phải do diff chưa commit gây ra.

**Fix:** đổi thành `\PLGT_ACF_Post_Blocker_Manager::$is_translating`.

---

### 5. `return;` thay vì `continue;` → mất data repeater

**File:** `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php:241`

```php
foreach ($translated_value as $row_index => $row) {        // :185
    if (!is_array($row)) continue;
    foreach ($sub_fields as $row_sub_field) {              // :188
        ...
        if ($row_sub_value === null) {
            PLGT_Logger::acf_post('Repeater row sub field value not found', [...], 'debug');
            return; // :241  ← thoát cả method
        }
        ...
        update_post_meta(...);
    }
}
```

Đây là `foreach` thường (không phải closure). Mọi chỗ "skip" tương đương trong các helper anh em đều nằm trong `Collection::...->each(function(){ return; })` nên `return` chỉ bỏ qua 1 item:
- `class-group-nested-repeater-handler.php:107`
- `class-group-nested-group-clone-handler.php:108`
- `class-post-group-updater.php:309`

Ngay trong chính file này, `:233` dùng `continue;` đúng cho case skip entity sub-field.

**Kịch bản:** repeater 3 row, row 0 có sub-field optional để trống (không resolve được cả theo name lẫn field key) → method `return` ngay. Row 1, 2 và các sub-field còn lại của row 0 **không bao giờ được `update_post_meta()`**, trong khi `:163` đã ghi count = 3.
→ ACF admin hiện 3 row nhưng data từ chỗ "gap" trở đi bị thiếu/stale, không có bản dịch nào được ghi. Im lặng, không lỗi.

**Đã tồn tại trong `HEAD`** (dòng 235 ở bản cũ).

**Fix:** `return;` → `continue;` (hoặc `continue 2;` nếu chủ ý bỏ cả row).

---

### 6. `get_safe_headers_for_log()` không redact được header RSA nào

**File:** `includes/cross-site-sync/server/class-sync-rest-api.php:393-402`

```php
$headers = $request->get_headers();
$sensitive_headers = ['x-signature', 'x-public-key', 'x-nonce', 'authorization', 'cookie'];

foreach ($headers as $name => $value) {
    if (in_array(strtolower($name), $sensitive_headers, true)) {
        $headers[$name] = ['[redacted]'];
    }
}
```

`WP_REST_Request::get_headers()` trả về key **đã qua** `canonicalize_header_name()` (`wp-includes/rest-api/class-wp-rest-request.php:194-199`):

```php
$key = strtolower( $key );
$key = str_replace( '-', '_', $key );
```

⇒ key runtime là `x_signature`, `x_public_key`, `x_nonce` — **không bao giờ khớp** list gạch ngang. Chỉ `authorization` và `cookie` (không có gạch nối) redact đúng.

**Call site bị leak:** `:62` (Sync request received), `:259` (Taxonomy sync request received), `:427` (Missing required headers).

Vi phạm trực tiếp quy tắc trong `CLAUDE.md`: *"never log the sensitive headers"*.

**Test đang che bug:** `tests/Unit/CrossSiteSyncRestApiTest.php:35-66` tự định nghĩa stub `WP_REST_Request::get_headers()` trả nguyên key gạch ngang truyền vào constructor, không canonicalize. `testSafeHeadersRedactsAuthenticationHeaders` (`:73`) pass → tạo cảm giác an toàn giả. `tests/WPIntegration/CrossSiteSyncRestApiWpTest.php` không có test nào cho hàm này.

**Fix:**
```php
$sensitive_headers = ['x_signature', 'x_public_key', 'x_nonce', 'authorization', 'cookie'];
```
hoặc chuẩn hoá trước khi so: `str_replace('-', '_', strtolower($name))`.
Thêm test WPIntegration dựng `WP_REST_Request` thật, set header qua `set_header()`, assert redaction.

---

## 5. MED

### 7. Default model lệch giữa API handler và settings

`includes/auto-translate/api/class-gpt-api-handler.php:167`
```php
$model = get_option('plgt_openai_model', 'gpt-3.5-turbo');
```
Trong khi settings dùng `gpt-5.5`: `class-settings.php:435` (save) và `:540` (`$current_model`), và `gpt-3.5-turbo` đã bị bỏ khỏi `get_default_models()` (`:302-314`).

**Hậu quả:** fresh install chưa lưu settings lần nào — UI hiển thị `gpt-5.5` nhưng `call_gpt_api()` gửi `gpt-3.5-turbo` (model không còn trong danh sách) → dịch fail không rõ nguyên nhân.

**Fix:** thống nhất fallback: `get_option('plgt_openai_model', 'gpt-5.5')`.

---

### 8. Repeater của term bị xoá sạch khi value không phải array

`includes/auto-translate/acf/updaters/class-acf-term-field-updater.php:102-111`

```php
if ($field_type === 'repeater') {
    $translated_value = is_array($translated_value) ? $translated_value : [];
    $this->repeater_updater->update_repeater_field($term_id, $field_name, $field_key, $translated_value, $field_object);
    $success = true;
}
```

**Trước:** điều kiện là `$field_type === 'repeater' && is_array($translated_value)` → value non-array không khớp nhánh nào, `update_field()` no-op, data cũ giữ nguyên.
**Giờ:** ép về `[]` rồi vẫn chạy updater → `update_repeater_field` set count meta = 0 → **xoá sạch row đang có**.

**Kịch bản:** pipeline dịch trả `WP_Error` / `null` / chuỗi rỗng thay vì mảng repeater → term đang có data thật bị wipe.

**Fix:** early return + log khi `$translated_value` không phải array, thay vì coerce `[]`.

---

### 9. Allow-list SSRF vô hiệu hoàn toàn ở nhánh term

`includes/cross-site-sync/server/class-data-importer.php:1180`

```php
$allowed_host = \plgt_get_url_host(get_post_meta($post_id, '_plgt_sync_source_site', true));
$url = \plgt_is_safe_remote_media_url($url, $allowed_host);
```

Nhưng mọi call site ACF của **term** truyền `$post_id = 0`:
`:2399, :2417, :2500, :2583, :2640, :2749, :2764` (và các dòng sau).

`get_post_meta(0, ...)` luôn trả `''` → `$allowed_host` luôn rỗng → `plgt_is_safe_remote_media_url()` bỏ qua nhánh chặn host (`helpers.php:146-151`). Meta nguồn của term lưu bằng `update_term_meta` ở `:1779`, không phải post meta.

**Hậu quả:** post side chặn media ngoài host nguồn, term side không chặn — chỉ còn guard private/reserved IP. Không nhất quán, và vô hiệu hoá đúng mục đích của guard vừa thêm.

**Fix:** thêm tham số `$allowed_host` cho `download_and_import_media()`, các caller phía term lấy từ `get_term_meta($term_id, '_plgt_sync_source_site', true)`.

---

### 10. Allow-list SSRF bỏ qua khi `source_site` rỗng

`includes/helpers.php:146-151`
```php
if (!empty($allowed_host)) {
    ...
    if ($host !== $allowed_host) return false;
}
// $allowed_host === '' → bỏ qua hoàn toàn giới hạn host
```

`_plgt_sync_source_site` lưu từ `$data['source_site']` chưa sanitize (`class-data-importer.php:98`, `:1779`) và **không được validate** trong `validate_sync_data()` (`class-sync-rest-api.php:546-560`). Gửi `source_site` rỗng/sai định dạng (hoặc bỏ hẳn) → `plgt_get_url_host()` trả `''` → mở rộng SSRF ra mọi public host.

**Fix:** fail closed khi không xác định được `$allowed_host`; sanitize `source_site` bằng `esc_url_raw()` khi lưu.

---

### 11. Parity gap — term family thiếu `_plgt_acf_entity_sync_policy`

Post side đọc policy và skip sub-field `relationship` / `taxonomy` / `post_object` / `page_link` khi cross-site sync (trừ khi policy = `'import'`):
- `fields/post/class-post-group-updater.php:48`, `:295`
- `fields/post/class-post-repeater-updater.php:117`
- `handlers/class-post-translation-handler.php:56`, `:522`

Term side **không có gì tương đương** — grep toàn repo: `fields/term/class-term-group-handler.php`, `updaters/class-acf-term-field-updater.php`, `translators/class-acf-term-translator.php` không hề nhắc `is_cross_site_sync` hay `_plgt_acf_entity_sync_policy`.

Trong khi đó route `POST /sync-taxonomy` (`class-sync-rest-api.php:40-42`) vẫn gọi `PLGT_ACF_Integration::translate_acf_fields_for_term()` (`class-translation-service.php:241`).

**Hậu quả:** term sync bị force-dịch/ghi đè entity field, khác hẳn hành vi mặc định của post. Bug có sẵn (không do diff này), nhưng đúng cảnh báo trong `CLAUDE.md` về cặp class song song post/term.

---

## 6. LOW

### 12. `$chat_models` allow-list lỗi thời
`includes/class-settings.php:272`
```php
$chat_models = ['gpt-4o', 'gpt-4o-mini', 'gpt-3.5-turbo', 'gpt-4', 'gpt-4-turbo'];
```
Dùng trong `fetch_available_models()` để lọc response `/models`. Thiếu `gpt-5.5`/`gpt-5.4` (default mới ở `:303-314`) → provider có list cũng bị lọc mất; vẫn cho qua `gpt-3.5-turbo` đã bỏ.

### 13. `array_merge` đánh số lại key số (latent)
`includes/auto-translate/api/class-gpt-api-handler.php:301`, `:313`
```php
$translations = array_merge($translations, $batch_translations);
```
`array_merge()` renumber key integer (khác toán tử `+`). Đã trace `join_path()` (`class-acf-batch-translation-helper.php:129-141`): repeater/flexible_content luôn sinh id dạng `0.subname` (có dấu chấm → key string, an toàn). **Chỉ vỡ** khi group ở root có sub-field tên thuần số.
Chưa gây lỗi thực tế, nhưng fragile. Fix 1 dòng: `$translations = $translations + $batch_translations;`
Chưa có test nào chạy `gpt_translate_batch()` end-to-end với >1 chunk — `tests/Unit/BatchTranslationTest.php` chỉ test `parse_batch_response()` riêng lẻ.

### 14. Log nonce plaintext
`includes/cross-site-sync/server/class-sync-rest-api.php:460` — log `'nonce' => $nonce` raw, không qua helper redact, lệch với pattern `md5($signature)` dùng ở `:501` trong cùng file.

### 15. File trùng chết
`includes/auto-translate/acf/fields/term/class-acf-term-field-processor.php` — định nghĩa cùng class `PLGT_ACF_Term_Field_Processor` nhưng **không có trong classmap** ⇒ không bao giờ được load.
Bản đang chạy: `includes/auto-translate/acf/fields/term/class-term-field-processor.php:15` (`composer.json:61`), và là bản **mới hơn** — có `$this->set_original_id($original_id)` để propagate xuống group/repeater/simple handler, bản chết chỉ gán `$this->original_id`.
Không phải fatal. Nên xoá để tránh sửa nhầm file.

---

## 7. Đã xác minh — KHÔNG phải bug (đóng #16)

`includes/auto-translate/core/class-core-auto-translate.php:131-133`

```php
// Handle ACF fields translation - force full translation for newly created posts
PLGT_ACF_Integration::translate_acf_fields_for_post($post_id, $original_id, $original_lang, $new_lang);
```

Đổi từ `translate_acf_fields_for_post_only_empty(...)` sang full mode trên đường `pll_save_post`.
Nhánh `copy` / `copy_once` trong `class-post-translation-handler.php:262-277` **luôn** gọi `update_field()` bất kể target đã có giá trị hay chưa.

Bình thường `$post_id` là post dịch mới toanh nên rủi ro thấp. Nhưng nếu flow này chạy lại (hoặc code tương lai gọi `auto_translate_post()` cho post đã có ACF content) thì field `copy`/`copy_once` sẽ bị ghi đè — trước đây thì không.

### Kết luận: full mode ĐÚNG, giữ nguyên

Đối chiếu source Polylang thật (`wp-content/plugins/polylang/src/modules/sync/`):

| Thời điểm | Polylang làm gì | Cờ |
|---|---|---|
| **Tạo bản dịch mới** | chép hết meta, ghi đè không điều kiện | `$sync = false` |
| Lưu lại các lần sau | chỉ đồng bộ field được đánh dấu `sync` | `$sync = true` |

`PLL_Sync_Metas::copy()` (`sync-metas.php:349`) gọi `get_metas_to_copy($from, $to, $lang, $sync)`; hàm này (`sync-post-metas.php`) chỉ lọc theo `$this->options['sync']` khi `$sync === true`, còn lúc tạo mới thì lấy toàn bộ public meta.

`auto_translate_post()` thoát sớm nếu thiếu `$_GET['from_post']` / `$_GET['new_lang']`, tức **chỉ chạy lúc tạo bản dịch** — đúng nhánh `$sync = false`. Vậy full mode khớp Polylang; `only_empty` mới là lệch.

Đã ghi lý do thành comment tại `class-core-auto-translate.php:130-136` để lần sau không đổi nhầm.

**Divergence còn lại (không thuộc #16, chưa xử lý):** PLGT xử lý `sync` giống hệt `copy`/`copy_once` — vì hook không bao giờ chạy lại nên field `sync` thực tế chỉ chép một lần, khác Polylang (đồng bộ mọi lần lưu). Đây là thiếu tính năng, không phải bug.

---

## 8. Đính chính giữa các agent

- Agent security kết luận `get_safe_headers_for_log()` redact đúng → **sai**. Finding #6 mới đúng, đã verify trực tiếp với source WP core.
- Agent validation báo "thiếu classmap → fatal" cho `class-acf-term-field-processor.php` → **false positive**. Thực tế là file trùng chết, không load (finding #15).
- Agent core flow xếp `array_merge` là HIGH → **hạ xuống LOW** sau khi trace `join_path()` xác nhận id luôn chứa dấu chấm ở các nhánh repeater/flexible.

---

## 9. Thứ tự xử lý đề xuất

**Đợt 0 — ngay lập tức, ngoài code**
- Revoke API key `sk-cfacde07b6cc9bd5-...` (#1)

**Đợt 1 — fatal + mất data (diff nhỏ, dễ verify)**
- #4 `class-post-translation-handler.php:545` → `\PLGT_ACF_Post_Blocker_Manager::$is_translating`
- #5 `class-post-repeater-updater.php:241` → `continue;`
- #8 `class-acf-term-field-updater.php:102-111` → early return khi non-array
- Verify: `composer test` + `php -l` từng file

**Đợt 2 — bảo mật cross-site sync**
- #2 pin public key, fail closed
- #3 check `_plgt_sync_source_site` trước khi dùng `target_post_id`/`target_term_id`
- #6 sửa list header + thêm test WPIntegration dùng `WP_REST_Request` thật
- #9, #10 truyền `$allowed_host` cho nhánh term, fail closed khi rỗng
- Verify: `composer test`, viết test cho #6 phải fail trước khi fix

**Đợt 3 — cấu hình / dọn dẹp**
- #7 default model `gpt-5.5`
- #12 cập nhật `$chat_models`
- #13 `array_merge` → `+`
- #14 log `md5($nonce)`
- #15 xoá file trùng
- #11 mirror entity-sync-policy sang term family
- #16 xác nhận chủ ý full mode
