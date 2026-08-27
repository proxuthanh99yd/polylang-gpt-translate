# Hành động đề xuất cho audit Phase 4

Ngày: 2026-05-22
Trạng thái: Danh sách hành động đề xuất / chưa sửa code

## Thứ tự thực hiện đề xuất

1. Audit security boundary trước.
2. Audit cross-site sync auth/import flow.
3. Audit ACF nested/repeater/media correctness.
4. Audit GPT API và core translation error handling.
5. Audit term/options/SEO edge cases.
6. Audit performance, logging, và test gaps.

## Action 1 — Rà soát boundary AJAX và admin

Priority: P0/P1

Việc cần làm:

- Kiểm tra mọi AJAX handler có nonce verification.
- Kiểm tra mọi write path có capability validation.
- Kiểm tra mọi request field có sanitization và type validation.
- Kiểm tra admin templates có escaping.
- Kiểm tra JS gửi đúng nonce/action và hiển thị lỗi rõ.

Output mong muốn:

- Findings có `file:line`.
- Fix proposal gom theo handler/template.
- Ghi rõ test coverage còn thiếu.

Verify:

```bash
php -l includes/class-ajax.php
php -l includes/ajax/class-ajax-base.php
for file in includes/ajax/handlers/*.php; do php -l "$file"; done
```

## Action 2 — Rà soát cross-site sync server

Priority: P0/P1

Việc cần làm:

- Trace REST route registration và permission callbacks.
- Xác nhận auth verification chạy trước mọi data write.
- Rà soát canonicalization cho RSA signature input.
- Rà soát timestamp skew, nonce replay handling, và IP whitelist.
- Rà soát importer sanitization và duplicate detection.
- Rà soát translation service sau import, gồm partial failure state.

Output mong muốn:

- Security findings đứng trước.
- Data integrity findings đứng sau.
- Đề xuất tests cho replay/signature/import edge cases.

Verify:

```bash
for file in includes/cross-site-sync/server/*.php; do php -l "$file"; done
```

## Action 3 — Rà soát ACF nested/repeater/media

Priority: P1/P2

Việc cần làm:

- Kiểm tra build key cho nested group/clone/repeater.
- Xác minh repeater count chỉ nhận array hoặc được normalize an toàn.
- Xác minh media fields lưu value đúng format DB.
- Xác minh relationship/post object/taxonomy fields map sang translated entity khi cần.
- Xác minh `copy_once` không overwrite target value đã có.
- Xác minh same-post sync policy vẫn nhất quán.

Output mong muốn:

- Matrix field type: expected behavior vs actual behavior.
- Ghi rõ mismatch giữa `update_post_meta()` và `acf_update_value()` nếu có.
- Tests cần thêm cho edge case còn thiếu.

Verify:

```bash
vendor/bin/phpunit tests/Integration/ComplexFieldTest.php
vendor/bin/phpunit tests/Integration/MediaFieldTest.php
vendor/bin/phpunit tests/Integration/RelationshipFieldTest.php
vendor/bin/phpunit tests/Integration/TaxonomyFieldTest.php
vendor/bin/phpunit tests/Integration/PostTranslationTest.php
```

## Action 4 — Rà soát GPT API và core translation

Priority: P1/P2

Việc cần làm:

- Rà soát provider base URL và model selection flow.
- Rà soát request body construction và timeout behavior.
- Rà soát provider error extraction và invalid response handling.
- Rà soát empty source text và skipped entity behavior.
- Rà soát logging để tránh lộ secret hoặc content quá mức.

Output mong muốn:

- Provider compatibility issues.
- Error handling fixes.
- Logging redaction fixes nếu cần.

Verify:

```bash
vendor/bin/phpunit tests/Integration/GptApiTest.php
vendor/bin/phpunit --testsuite Unit
```

## Action 5 — Rà soát term, option page, và SEO

Priority: P1/P3

Việc cần làm:

- Rà soát ACF term meta updates và field reference meta.
- Rà soát hành vi option page theo từng ngôn ngữ.
- Rà soát rule dịch RankMath và Yoast meta.
- Xác nhận canonical/URL-like fields không bị dịch sai.
- Xác định tests còn thiếu cho SEO và option page edge cases.

Output mong muốn:

- Findings về correctness cho term/options/SEO.
- Danh sách test gap.
- Fix proposal nhỏ, không refactor lan rộng.

Verify:

```bash
vendor/bin/phpunit tests/Integration/TermTranslationTest.php
vendor/bin/phpunit tests/Integration/OptionPageIntegrationTest.php
```

## Action 6 — Rà soát performance và cleanup

Priority: P2/P3

Việc cần làm:

- Tìm entity lookups lặp trong loop.
- Tìm broad cache flush hoặc cache invalidation không cần thiết.
- Tìm logging quá nhiều trong hot path.
- Tìm GPT/API call lặp có thể skip hoặc gom lại.
- Tìm dead code/compat path cũ chỉ khi ảnh hưởng correctness hoặc maintenance.

Output mong muốn:

- Danh sách tối ưu sắp theo user-visible impact.
- Không đề xuất refactor suy đoán.
- Fix phải surgical.

Verify:

```bash
composer analyse
composer cs
composer test
```

## Cách chia batch fix đề xuất

Batch 1: Chỉ fix P0 security.

Batch 2: Fix P1 cross-site sync và translation correctness.

Batch 3: Fix P2 ACF edge cases kèm tests.

Batch 4: Fix P3 logging/performance/test coverage cleanup.

Không gộp fix không liên quan vào cùng một commit.

## Tiêu chí hoàn thành

- Mọi finding có `file:line`, impact, fix proposal, và lệnh verify.
- P0/P1 được fix hoặc defer có lý do rõ.
- PHPUnit suites liên quan pass cho vùng đã đụng.
- `docs/vault/project-snapshot.md` và `docs/vault/changelog.md` được cập nhật sau thay đổi docs/code.


## Trạng thái thực hiện

Đã hoàn thành batch đầu:

- Sanitize checkbox settings cho cross-site sync.
- Thêm capability check khi delete stored client key.
- Gỡ ACF post blocker đầy đủ khi kết thúc translation run.
- Normalize nested repeater value trước khi `count()` và iterate để tránh fatal edge case.
- Validate GPT provider request/response: JSON encode, HTTP status, empty body, invalid JSON, stream chunks.
- Normalize ACF term repeater value và khởi tạo success state để tránh biến chưa khởi tạo.
- Copy RankMath term social image meta trong full translation path để nhất quán với sync only-empty.
- Gỡ raw translated content khỏi ACF group debug logs, chỉ giữ metadata type/count/length/keys.
- Verify pass bằng PHP lint, unit suite, `PostTranslationTest.php`, `ComplexFieldTest.php`, `MediaFieldTest.php`, `GptApiTest.php`, `TermTranslationTest.php`, `OptionPageIntegrationTest.php`, và Aikido scan cho file SEO/logging đã sửa.

Các action còn lại vẫn cần làm ở lượt tiếp theo:

- Audit sâu thêm các biến thể ACF nested/repeater/media chưa có coverage.
- Audit thêm GPT logging, retry/rate-limit, và provider-specific response edge cases nếu cần.
- Bổ sung test coverage riêng cho RankMath/Yoast SEO edge cases nếu cần.
- Audit performance/logging/test gaps.
