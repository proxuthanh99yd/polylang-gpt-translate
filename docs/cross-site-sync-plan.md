# Cross-Site Sync Module - Implementation Plan

## Tổng quan

Module này cho phép sync content từ Web A (không đa ngôn ngữ, ngôn ngữ Nhật) sang Web B (đa ngôn ngữ: Việt main, Trung, Anh).

**Flow:**
1. User click "Sync to Web B" button trên Web A
2. Web A export tất cả post data + ACF fields
3. Web A gửi data đến Web B qua REST API
4. Web B nhận data, tạo/update post
5. Web B dịch content sang ngôn ngữ chính (Việt)
6. Web B trả về response với post ID mới

---

## Kiến trúc

### Web A (Source - Nhật)
- **Client Module**: Gửi data đến Web B
- **Data Exporter**: Export post + ACF fields
- **UI Button**: Thêm button "Sync to Web B" trong post editor

### Web B (Target - Đa ngôn ngữ)
- **REST API Endpoint**: Nhận data từ Web A
- **Data Importer**: Import post + ACF fields
- **Translation Service**: Dịch content sang ngôn ngữ chính
- **Post Creator**: Tạo/update post với ngôn ngữ chính

---

## Cấu trúc thư mục

```
wp-content/plugins/polylang-gpt-translate/
├── includes/
│   ├── cross-site-sync/
│   │   ├── client/                          # Web A (Source)
│   │   │   ├── class-sync-client.php        # Main client class
│   │   │   ├── class-data-exporter.php      # Export post + ACF data
│   │   │   ├── class-media-handler.php      # Handle media files
│   │   │   └── class-ui-button.php          # Add sync button to editor
│   │   │
│   │   ├── server/                          # Web B (Target)
│   │   │   ├── class-sync-api.php          # REST API endpoint
│   │   │   ├── class-data-importer.php     # Import post + ACF data
│   │   │   ├── class-translation-service.php # Translate to main lang
│   │   │   └── class-post-creator.php       # Create/update post
│   │   │
│   │   ├── shared/                          # Shared utilities
│   │   │   ├── class-data-serializer.php    # Serialize/deserialize data
│   │   │   ├── class-field-mapper.php       # Map ACF fields
│   │   │   └── class-security.php           # Authentication & security
│   │   │
│   │   └── config/
│   │       └── class-sync-config.php        # Configuration
│   │
│   └── admin/
│       └── settings/
│           └── class-sync-settings.php       # Admin settings page
```

---

## Data Structure

### Request Payload (Web A → Web B)

```json
{
  "source_site": "web-a-domain.com",
  "source_post_id": 123,
  "post_data": {
    "post_title": "タイトル",
    "post_content": "コンテンツ...",
    "post_excerpt": "抜粋...",
    "post_status": "publish",
    "post_type": "post",
    "post_date": "2026-01-11 10:00:00"
  },
  "acf_fields": {
    "field_key_1": "value_1",
    "field_key_2": {
      "sub_field_1": "value",
      "sub_field_2": "value"
    },
    "repeater_field": [
      {
        "row_field_1": "value",
        "row_field_2": "value"
      }
    ]
  },
  "featured_image": {
    "url": "https://web-a.com/wp-content/uploads/image.jpg",
    "alt": "Image alt text"
  },
  "taxonomies": {
    "category": [1, 2, 3],
    "post_tag": [5, 6]
  },
  "source_lang": "ja",
  "target_main_lang": "vi",
  "timestamp": "2026-01-11T10:00:00Z",
  "nonce": "security_nonce_here"
}
```

### Response (Web B → Web A)

```json
{
  "success": true,
  "post_id": 456,
  "post_url": "https://web-b.com/post-slug",
  "translated": true,
  "message": "Post synced and translated successfully"
}
```

---

## Implementation Steps

### Phase 1: Configuration & Settings

1. **Admin Settings Page**
   - Web B URL
   - API Key/Secret
   - Default target language
   - Enable/disable sync

2. **Configuration Class**
   - Store settings in options
   - Validate settings
   - Get/set config values

### Phase 2: Web B - Server Side (Target)

1. **REST API Endpoint**
   - Register endpoint: `/wp-json/plgt/v1/sync`
   - Authentication (API key)
   - Validate request
   - Handle errors

2. **Data Importer**
   - Import post data
   - Import ACF fields (recursive)
   - Handle media files
   - Handle taxonomies

3. **Translation Service**
   - Detect source language
   - Translate to main language (Việt)
   - Use existing GPT translation service

4. **Post Creator**
   - Create new post or update existing
   - Set language to main language
   - Set post status
   - Handle featured image

### Phase 3: Web A - Client Side (Source)

1. **Data Exporter**
   - Export post data
   - Export all ACF fields (recursive)
   - Export featured image
   - Export taxonomies

2. **Sync Client**
   - Send data to Web B
   - Handle response
   - Error handling
   - Retry logic

3. **UI Button**
   - Add button to post editor
   - Show sync status
   - Handle click event
   - Show progress/result

### Phase 4: Media Handling

1. **Media Sync**
   - Download images from Web A
   - Upload to Web B
   - Update ACF field references
   - Handle duplicates

### Phase 5: Testing & Error Handling

1. **Error Handling**
   - Network errors
   - API errors
   - Translation errors
   - Validation errors

2. **Logging**
   - Log all sync operations
   - Log errors
   - Log success

3. **Testing**
   - Unit tests
   - Integration tests
   - Manual testing

---

## Security

1. **Authentication**
   - API Key/Secret
   - Nonce verification
   - IP whitelist (optional)

2. **Data Validation**
   - Sanitize all inputs
   - Validate post types
   - Validate ACF fields
   - Validate languages

3. **Rate Limiting**
   - Limit requests per minute
   - Prevent abuse

---

## Error Handling

### Common Errors

1. **Network Error**
   - Retry 3 times
   - Show error message
   - Log error

2. **API Error**
   - Show error message
   - Log error details
   - Return error response

3. **Translation Error**
   - Fallback to original content
   - Log error
   - Continue with other fields

4. **Media Error**
   - Skip media if fails
   - Log error
   - Continue with post

---

## Configuration Options

### Web A Settings
```php
[
  'target_site_url' => 'https://web-b.com',
  'api_key' => 'secret_key_here',
  'default_target_lang' => 'vi',
  'auto_sync' => false,
  'sync_media' => true,
  'sync_taxonomies' => true
]
```

### Web B Settings
```php
[
  'api_key' => 'secret_key_here',
  'main_language' => 'vi',
  'allowed_source_sites' => ['web-a.com'],
  'auto_translate' => true,
  'create_draft' => false,
  'sync_media' => true
]
```

---

## API Endpoints

### Web B: POST `/wp-json/plgt/v1/sync`

**Headers:**
```
Authorization: Bearer {api_key}
Content-Type: application/json
```

**Request Body:** (see Data Structure above)

**Response:**
```json
{
  "success": true,
  "data": {
    "post_id": 456,
    "post_url": "https://web-b.com/post-slug",
    "translated": true
  }
}
```

---

## Translation Flow

1. **Receive Data** (Japanese)
2. **Detect Language** (ja)
3. **Translate to Main Language** (vi)
   - Post title
   - Post content
   - Post excerpt
   - ACF text fields (based on pll_state)
4. **Create Post** with translated content
5. **Set Language** to main language (vi)
6. **Import ACF Fields** (translated if needed)
7. **Return Response** with post ID

---

## Dependencies

- Existing GPT API Handler
- Existing ACF Integration
- Existing Translation Services
- Polylang Pro (for language handling)

---

## Next Steps

1. Create directory structure
2. Implement configuration class
3. Implement Web B REST API endpoint
4. Implement data importer
5. Implement translation service
6. Implement Web A client
7. Implement UI button
8. Add error handling
9. Add logging
10. Testing

---

## Notes

- ACF fields phải giống nhau giữa 2 web
- Media files sẽ được download và upload lại
- Taxonomies sẽ được map hoặc tạo mới
- Translation chỉ áp dụng cho main language
- Có thể mở rộng để sync sang các ngôn ngữ khác sau
