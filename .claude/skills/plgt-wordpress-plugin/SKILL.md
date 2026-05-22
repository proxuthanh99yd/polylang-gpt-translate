---
name: plgt-wordpress-plugin
description: Work on this Polylang GPT Translate WordPress plugin: translation flows, ACF field handling, AJAX handlers, settings, tests, and cross-site sync.
---

Use when modifying this plugin.

## Project facts

- Main entry: `polylang-gpt-translate.php`.
- Runtime loader: `includes/class-loader.php`.
- Admin/settings: `includes/class-admin.php`, `includes/class-settings.php`, `templates/`.
- AJAX facade: `includes/class-ajax.php`; handlers in `includes/ajax/handlers/`.
- Auto translation core: `includes/auto-translate/core/`.
- GPT/OpenAI-compatible calls: `includes/auto-translate/api/class-gpt-api-handler.php`.
- ACF translation: `includes/auto-translate/acf/` split by handlers, fields, helpers, services, managers, integrations.
- Cross-site sync Web B server: `includes/cross-site-sync/server/`.
- Tests: `tests/Unit/`, `tests/Integration/`, `phpunit.xml`.

## Rules

- Validate WordPress boundary input with capabilities, nonces, sanitization, and escaping.
- Do not use WP-CLI or direct SQL for data writes unless user explicitly asks.
- Do not hardcode API keys, bearer tokens, or private keys.
- Prefer existing global `PLGT_*` class style unless editing namespaced cross-site sync code.
- For PHP edits, run `php -l <file>` and relevant PHPUnit test.
- For UI/admin JS/CSS changes, verify in WordPress admin when possible.
