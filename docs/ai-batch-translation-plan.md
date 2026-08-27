# AI Batch Translation Plan

## Mục tiêu

Giảm số lần gọi AI API khi một post/term có nhiều field nhỏ cần dịch, bằng cách gom nhiều field `text`/`textarea` vào một request có cấu trúc. Mỗi request không vượt quá giới hạn batch token trong settings, default 8000 token.

## Hiện trạng

- `PLGT_GPT_API_Handler::gpt_translate()` dịch một chuỗi mỗi request.
- ACF helper gọi `gpt_translate()` lặp từng field trong `translate_field_by_type()` và `translate_acf_complex_field()`.
- `editor`/`wysiwyg` dùng `translate_editor()` riêng, cần giữ nguyên ở phase đầu vì có xử lý HTML/editor riêng.
- Complex fields như `group`, `repeater`, `flexible_content` có thể tạo rất nhiều request nhỏ.

## Phạm vi phase 1

Batch chỉ áp dụng cho field:

- ACF `text`
- ACF `textarea`
- `translations = translate` hoặc `translate_once`
- giá trị không rỗng

Không batch ở phase 1:

- `editor`, `wysiwyg`
- media: `image`, `file`, `gallery`
- `link`
- `relationship`, `post_object`, `page_link`, `taxonomy`
- field copy/sync/ignore

## Thiết kế đề xuất

### 1. Thêm API batch trong GPT handler

File: `includes/auto-translate/api/class-gpt-api-handler.php`

Method mới:

```php
public static function gpt_translate_batch(array $items, string $from_lang, string $to_lang, int $max_tokens = 8000): array
```

Input item:

```php
[
    'id' => 'repeater.0.title',
    'text' => 'Source text',
]
```

Return:

```php
[
    'repeater.0.title' => 'Translated text',
]
```

Behavior:

- Bỏ item rỗng trước khi gọi API.
- Tính token bằng `estimate_tokens()` hiện có.
- Lấy batch token limit từ settings, default `8000`.
- Tạo batch sao cho tổng token gồm system prompt + JSON payload + margin không vượt batch token limit.
- Margin an toàn: 10-15%.
- Nếu một item riêng vượt limit, fallback sang `gpt_translate()` để dùng split/chunk logic hiện tại.
- Nếu API lỗi, JSON lỗi, thiếu `id`, hoặc thiếu `text`, fallback từng item trong batch bằng `gpt_translate()`.

### 2. Prompt batch có output JSON nghiêm ngặt

System message cần yêu cầu:

- Dịch từ source language sang target language.
- Giữ nguyên số lượng item.
- Giữ nguyên `id`.
- Chỉ dịch `text`.
- Trả JSON hợp lệ, không markdown, không giải thích.

User payload:

```json
{
  "items": [
    {"id": "field_1", "text": "..."},
    {"id": "field_2", "text": "..."}
  ]
}
```

Expected response:

```json
{
  "translations": [
    {"id": "field_1", "text": "..."},
    {"id": "field_2", "text": "..."}
  ]
}
```

### 3. Thêm collector cho ACF text fields

File đề xuất: `includes/auto-translate/acf/helpers/class-acf-batch-translation-helper.php`

Trách nhiệm:

- Duyệt nested ACF value + field schema.
- Thu thập field dịch được thành danh sách item.
- Sinh `id` theo path ổn định:
  - top-level: `title`
  - group: `hero.title`
  - repeater: `slides.0.heading`
  - flexible: `blocks.2.heading`
- Apply kết quả dịch ngược lại đúng path.

Public methods đề xuất:

```php
public static function translate_batchable_fields($value, $field, $from_lang, $to_lang)
```

Internal methods:

```php
private static function collect_batchable_items($value, $field, string $path = ''): array
private static function apply_translations($value, array $translations): mixed
```

### 4. Tích hợp vào complex field flow

File: `includes/auto-translate/acf/helpers/class-complex-field-helpers.php`

Cách tích hợp phase 1:

1. Khi xử lý `group`, `repeater`, `flexible_content`, trước khi đi recursive từng field, thử collector batch.
2. Collector chỉ thay thế các `text`/`textarea` đủ điều kiện.
3. Các field không batch vẫn đi flow hiện tại.

Mục tiêu: giảm số request nhưng không đổi behavior của field không thuộc phase 1.

### 5. Thêm cấu hình settings cho token limit

Files dự kiến:

- `includes/class-settings.php`
- `templates/settings-page.php` hoặc template settings hiện tại
- `includes/ajax/handlers/class-settings-handler.php` nếu settings đang save qua AJAX

Settings mới:

- `plgt_ai_batch_token_limit`
  - default: `8000`
  - min: `1000`
  - max: tùy provider/model, khuyến nghị validate không vượt `32000` ở UI/admin
  - dùng để chia batch input trước khi gọi AI
- `plgt_ai_max_tokens`
  - default: `8192`
  - min: `256`
  - max: tùy provider/model, khuyến nghị validate không vượt `32000`
  - dùng cho `max_tokens` trong payload gửi provider

Payload gọi API cần lấy `max_tokens` từ setting thay vì hardcode:

```php
$data = [
    'model' => $model,
    'messages' => $messages,
    'stream' => false,
    'max_tokens' => $max_tokens,
    'temperature' => 0.2,
];
```

Phân biệt rõ:

- Batch token limit: giới hạn token input mỗi request khi gom nhiều field.
- `max_tokens`: giới hạn output token provider được phép sinh ra.

### 6. Tích hợp top-level ACF field sau

Phase 2 mới làm:

- Batch nhiều top-level ACF fields cùng post.
- Cần chỉnh handler cấp post để gom field trước khi save.
- Rủi ro cao hơn vì ảnh hưởng nhiều nhánh save/update meta.

Phase 1 không làm để giữ diff nhỏ.

## Token batching rule

Pseudo:

```php
$limit = (int) get_option('plgt_ai_batch_token_limit', 8000);
$budget = (int) floor($limit * 0.85) - $system_tokens;
$current = [];
$current_tokens = 0;

foreach ($items as $item) {
    $item_tokens = estimate_tokens(json_encode($item));

    if ($item_tokens > $budget) {
        $translations[$item['id']] = gpt_translate($item['text'], $from_lang, $to_lang);
        continue;
    }

    if ($current_tokens + $item_tokens > $budget) {
        flush_current_batch();
        $current = [];
        $current_tokens = 0;
    }

    $current[] = $item;
    $current_tokens += $item_tokens;
}

flush_current_batch();
```

## Fallback strategy

Fallback từng item khi:

- `call_gpt_api()` trả false.
- Response không phải JSON.
- JSON thiếu `translations`.
- Response thiếu bất kỳ `id` nào trong request.
- Response có `id` lạ.
- Text trả về không phải string.

Fallback dùng `gpt_translate()` hiện có để giữ behavior cũ.

## Logging

Thêm log trong `PLGT_Logger::gpt_api()`:

- batch size
- token estimate
- số request batch thực tế
- số item fallback
- success/failure

Không log raw text để tránh lộ nội dung.

## Tests đề xuất

### Unit

- `gpt_translate_batch()` gom nhiều item nhỏ thành một batch.
- Vượt 8000 token thì tách nhiều batch.
- Một item quá lớn thì gọi fallback single translation.
- Invalid JSON response fallback từng item.
- Missing id fallback từng item.
- Extra id bị bỏ qua hoặc fallback batch.

### Integration/manual

- ACF group có nhiều text/textarea.
- ACF repeater nhiều rows, mỗi row nhiều text/textarea.
- Flexible content có nhiều layout text fields.
- WYSIWYG/editor vẫn dịch qua flow cũ.
- Field copy/sync/ignore không bị dịch.

## Thứ tự thực hiện sau khi duyệt

1. Thêm `gpt_translate_batch()` vào `PLGT_GPT_API_Handler`.
2. Thêm helper collector/apply cho ACF batchable text fields.
3. Tích hợp phase 1 vào complex field helper.
4. Thêm unit tests cho batching/fallback.
5. Thêm settings cho `plgt_ai_batch_token_limit` và `plgt_ai_max_tokens`.
6. Đổi payload API để `max_tokens` lấy từ setting, default `8192`.
7. Chạy `composer test` hoặc PHPUnit target liên quan.
8. Chạy lint PHP trên file thay đổi.
9. Cập nhật vault docs sau khi code hoàn tất.

## Rủi ro và giảm thiểu

- AI trả JSON lỗi: fallback từng item.
- Dịch nhầm thứ tự: dùng `id` path, không dựa index response.
- Token estimate không chính xác: dùng margin 15%.
- Nested field path sai: cần test group/repeater/flexible.
- WYSIWYG mất HTML: phase 1 không batch editor/wysiwyg.

## Quyết định cần duyệt

1. Phase 1 chỉ batch complex ACF `text`/`textarea`, không batch top-level post fields. Khuyến nghị: duyệt.
2. Thêm setting `plgt_ai_batch_token_limit`, default 8000, để chỉnh giới hạn input token mỗi batch. Khuyến nghị: duyệt.
3. Thêm setting `plgt_ai_max_tokens`, default 8192, để thay hardcode `max_tokens` trong payload provider. Khuyến nghị: duyệt.
4. Fallback silent về flow cũ khi batch lỗi. Khuyến nghị: duyệt để không làm hỏng translation job.
