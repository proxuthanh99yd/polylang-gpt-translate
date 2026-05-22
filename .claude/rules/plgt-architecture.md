# PLGT architecture rules

- `polylang-gpt-translate.php` boots plugin constants, Composer autoload, sync server requires, and `PLGT_Loader`.
- `PLGT_Loader` wires admin/public/AJAX/auto-translate/taxonomy columns.
- Keep AJAX facade thin; add request logic under `includes/ajax/handlers/`.
- Keep auto-translation core orchestration in `includes/auto-translate/core/`; put field-specific logic under `includes/auto-translate/acf/fields/` or helpers/services/managers.
- Global legacy classes use `PLGT_*`; cross-site sync server uses `PLGT\CrossSiteSync\Server` namespace.
- Tests: unit for helpers/loggers, integration for ACF/Polylang/GPT workflows.
