# Audit Phase 2 — Suggested Actions

Ngày: 2026-05-22
Mục tiêu: chia findings phase 2 thành batch fix nhỏ, giảm rủi ro, dễ test.

## Batch 1 — Secure media download boundary

**Priority:** Critical

**Files chính:**
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/cross-site-sync/server/class-translation-service.php`
- `includes/auto-translate/api/class-gpt-api-handler.php`
- `includes/auto-translate/acf/fields/post/class-post-repeater-updater.php`

**Việc làm:**
1. Bật `sslverify` mặc định.
2. Chỉ cho download từ host thuộc `source_site` hoặc allowlist option.
3. Resolve DNS và block private/reserved IP: localhost, 127.0.0.0/8, 10/8, 172.16/12, 192.168/16, link-local, metadata IP.
4. Validate redirect cuối vẫn nằm trong allowlist.
5. Giới hạn size download và validate MIME thực tế sau download.
6. Tạo helper dùng chung, thay các call rải rác.

**Verify:**
- Unit test URL guard.
- Test block private IP/localhost khi không allowlisted.
- PHP lint modified files.
- Aikido scan modified files.

## Batch 2 — Fix translation failure semantics

**Priority:** Critical / High

**Files chính:**
- `includes/auto-translate/api/class-gpt-api-handler.php`
- `includes/cross-site-sync/server/class-translation-service.php`
- `includes/ajax/handlers/class-sync-handler.php`
- `includes/auto-translate/core/class-core-auto-translate.php`

**Việc làm:**
1. GPT handler return `false` hoặc `WP_Error` khi API fail; không return `[TRANSLATED FROM ...]`.
2. Callers chỉ update field khi translation success.
3. REST response tách `imported`, `translated`, `warnings`, `failed_fields`.
4. Nếu title/content critical fail, cân nhắc trả non-200 hoặc keep draft.

**Verify:**
- Test API fail không ghi marker vào content.
- Test REST `/sync` trả partial failure thay vì success giả.

## Batch 3 — Make cross-site sync transactional/consistent

**Priority:** High

**Files chính:**
- `includes/cross-site-sync/server/class-sync-rest-api.php`
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/cross-site-sync/server/class-translation-service.php`

**Việc làm:**
1. Validate `target_main_lang` trước import.
2. Nếu language invalid, stop với 400.
3. Không dịch từ same post đã bị mutate nếu có thể tránh.
4. Lưu raw source payload/meta snapshot riêng rồi translate từ snapshot sang target fields.
5. Khi translation fail, post để draft hoặc mark `_plgt_sync_translation_status=failed`.
6. Response phản ánh state thật.

**Verify:**
- Test invalid lang không tạo/update post.
- Test translation fail giữ post draft/failed status.
- Test retry cùng `source_site + source_post_id` idempotent.

## Batch 4 — Define taxonomy sync policy and remove hardcoded skip

**Priority:** High

**Files chính:**
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/cross-site-sync/server/class-sync-rest-api.php`
- `includes/auto-translate/core/class-auto-translate-helper.php`

**Việc làm:**
1. Quyết định policy:
   - require taxonomy term sync trước post sync; hoặc
   - auto-create/match terms during post sync; hoặc
   - preserve target taxonomies but return warning.
2. Nếu import: map by `_plgt_sync_source_site`, `_plgt_sync_source_term_id`, taxonomy, target language.
3. Map parent terms trước child terms.
4. Remove log `HARDCODED: SKIPPING...`.
5. Return warnings nếu term mapping thiếu.

**Verify:**
- Test post sync attaches existing translated term.
- Test missing term returns warning.
- Test parent term mapping.

## Batch 5 — Define ACF entity/reference mapping policy

**Priority:** High

**Files chính:**
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/auto-translate/acf/helpers/class-relationship-helpers.php`
- `includes/auto-translate/acf/helpers/class-taxonomy-helpers.php`

**Việc làm:**
1. Remove hardcoded `$skip_acf_entity_fields = true` trong group import.
2. Centralize policy theo field type:
   - `post_object` / `relationship`: map source post IDs sang target posts bằng sync meta hoặc Polylang translation.
   - `page_link`: map URL/post ID sang target permalink/ID format đúng ACF return type.
   - `taxonomy`: map term IDs bằng sync meta/Polylang target language.
   - fallback preserve target và warning.
3. Apply cùng policy cho nested group/repeater/flexible/clone.
4. Không update field nếu mapping incomplete trừ khi policy explicit allow partial.

**Verify:**
- Test top-level and nested relationship mapping.
- Test taxonomy field mapping.
- Test missing mapping preserves existing value.

## Batch 6 — GPT/provider config consistency

**Priority:** Medium

**Files chính:**
- `includes/functions.php`
- `includes/class-settings.php`
- `templates/settings.php`

**Việc làm:**
1. Remove or modernize legacy `plgt_gpt_translate()` fallback.
2. Model refresh use provider-aware endpoint or disable for custom base URL.
3. Do not default API key to placeholder.
4. Add tests assert `call_gpt_api()` uses configured base URL/model/key.

**Verify:**
- Unit/mock HTTP test for base URL and model.
- Manual settings save smoke if WordPress admin available.

## Batch 7 — Cache/log cleanup

**Priority:** Medium

**Files chính:**
- `includes/ajax/handlers/class-sync-handler.php`
- `includes/auto-translate/core/class-core-auto-translate.php`
- `includes/cross-site-sync/server/class-data-importer.php`
- `includes/auto-translate/acf/helpers/class-relationship-helpers.php`

**Việc làm:**
1. Replace `wp_cache_flush()` with scoped cache clean.
2. Remove raw `$_POST` logging.
3. Remove `DEBUG`, `VERSION`, `HARDCODED` runtime logs.
4. Redact value previews and URLs where not needed.
5. Replace direct `error_log()` with `PLGT_Logger` gated by log level.

**Verify:**
- Grep no raw `$_POST` log, no direct relationship `error_log`, fewer `DEBUG:` runtime logs.

## Batch 8 — Test coverage build-out

**Priority:** Medium / ongoing

**Test targets:**
1. REST auth replay and invalid signature.
2. REST invalid target language no write.
3. Translation API fail no marker write.
4. Media URL guard block SSRF vectors.
5. Importer idempotency by source metadata.
6. Taxonomy parent mapping.
7. ACF relationship/taxonomy mapping top-level and nested.
8. AJAX capability denied paths.

**Verify:**
- `php vendor/bin/phpunit` or targeted suite.
- `composer test` if executable permissions fixed.

## Suggested order

1. Batch 1 — Media security.
2. Batch 2 — Translation failure semantics.
3. Batch 3 — Sync consistency/response truth.
4. Batch 4 — Taxonomy sync policy.
5. Batch 5 — ACF entity mapping policy.
6. Batch 6 — GPT/provider consistency.
7. Batch 7 — Cache/log cleanup.
8. Batch 8 — Tests alongside each batch, not only at end.

## Không nên làm chung một PR/batch

- Không mix media SSRF fix với ACF mapping refactor.
- Không đổi taxonomy policy cùng lúc với translation failure semantics.
- Không refactor all ACF handlers trước khi có tests cho current behavior.
