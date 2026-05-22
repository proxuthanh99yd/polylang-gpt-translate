# WordPress security rules

- Admin actions need `current_user_can()` and nonces.
- AJAX actions need capability checks and `check_ajax_referer()`.
- REST endpoints with public permission callbacks must verify auth inside callback before data writes.
- Sanitize external input at boundaries: `sanitize_text_field`, `absint`, `esc_url_raw`, array validation.
- Escape output in templates/admin HTML: `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post` when HTML allowed.
- Do not hardcode API keys, bearer tokens, private keys, or site credentials.
- Do not use direct SQL for WordPress data writes unless user explicitly approves.
- Avoid WP-CLI writes in this project unless user explicitly asks.
