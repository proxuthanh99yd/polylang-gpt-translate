# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Working principles

- Think first: state assumptions, ask when ambiguous, present options instead of choosing silently.
- Simplicity first: minimum code, no unrequested abstractions/features/config, direct WordPress/PHP patterns.
- Surgical changes: touch only needed files/lines, avoid unrelated refactors/reformatting, match existing style.
- Goal-driven execution: every change needs verification. Bugs need reproduction/check first; refactors need before/after verification.
- Push back on complexity. Prefer small diffs and clarification before mistakes.

Plan multi-step work as: `1. Change X → verify: Y`.

## Project overview

Polylang GPT Translate is a WordPress plugin for auto-translating Polylang posts, terms, ACF fields, and SEO metadata using GPT/OpenAI-compatible chat completions. It also includes a Web B cross-site sync server receiving signed REST requests, importing content, assigning Polylang language, and translating imported posts/terms.

Main entry: `polylang-gpt-translate.php` defines constants, loads Composer autoload, requires sync server files, registers activation/deactivation hooks, then starts `PLGT_Loader` on `plugins_loaded`.

## CodeGraph usage

Project has `.codegraph/`. Use CodeGraph first for structural questions; use grep/read only for literal text or after CodeGraph narrows target.

| Need | Prefer |
|---|---|
| Find symbol | `codegraph_search` |
| Find callers/callees | `codegraph_callers` / `codegraph_callees` |
| Check affected code | `codegraph_impact` |
| Inspect symbol | `codegraph_node` |
| File tree / health | `codegraph_files` / `codegraph_status` |

Useful CLI: `codegraph status`, `codegraph sync`, `codegraph query <search>`, `codegraph files`, `codegraph context <task>`, `codegraph affected <files...>`. If `.codegraph/` is missing, ask before `codegraph init -i`.

## Agent Memory usage

Use Agent Memory for durable context not derivable from code, git history, or this file.

- Recall when user references prior conversations, remembered decisions, or stable preferences.
- Save only explicit remember requests or non-obvious durable user/project/reference/workflow facts.
- Do not save code architecture, file paths, conventions, temporary task state, recent diffs, secrets, credentials, or anything already documented.
- Verify memory that names files/symbols/commands/settings against current code before acting.

## Vault Obsidian auto-update

After completing any task that changes code, config, dependencies, or important docs, update `docs/vault/`.

Skip for read-only explanations, brainstorming, cancelled work, or no file changes.

Update:
- `docs/vault/project-snapshot.md` — refresh `## Trạng thái gần nhất` with date/time, task summary, changed files, current git branch.
- `docs/vault/changelog.md` — prepend newest entry.
- `docs/vault/features/<feature>.md` — update/create only for a specific feature.

Snapshot format:
```markdown
## [YYYY-MM-DD HH:MM] — <short task name>
**Thay đổi:**
- <created/modified/deleted files>
**Lý do:**
- <1-2 sentence reason>
**Trạng thái:** ✅ Hoàn thành | ⚠️ Còn việc | 🔄 Đang làm
```

Changelog format:
```markdown
### YYYY-MM-DD — <task summary>
- **Files:** `path/to/file.ts`
- **Type:** feat | fix | refactor | docs | chore
- **Note:** <short note>
```

## Commands

```bash
composer install
composer dump-autoload
composer test
vendor/bin/phpunit
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit tests/Unit/LoggerTest.php
vendor/bin/phpunit --coverage-html coverage/
composer analyse
composer cs
```

## Architecture

- `includes/class-loader.php` orchestrates runtime: admin/public/AJAX/auto-translate/taxonomy columns.
- Admin/settings: `includes/class-admin.php`, `includes/class-settings.php`, `templates/`, assets in `assets/`.
- AJAX: `includes/class-ajax.php` facade delegates to `includes/ajax/handlers/`; shared base in `includes/ajax/class-ajax-base.php`.
- Auto-translate: `includes/auto-translate/core/`; GPT calls in `includes/auto-translate/api/class-gpt-api-handler.php`.
- ACF translation: `includes/auto-translate/acf/` split into handlers, fields, helpers, services, managers, integrations.
- Cross-site sync: `includes/cross-site-sync/server/`; REST routes `plgt/v1` for `/sync`, `/sync-taxonomy`, `/sync/public-key`; auth uses RSA signature, timestamp, nonce, optional IP whitelist.
- Tests: `phpunit.xml`, `tests/Unit/`, `tests/Integration/`; unit tests avoid WordPress where possible, integration tests cover ACF/Polylang/GPT workflows.
## Dependencies

Runtime expects WordPress + Polylang. ACF, RankMath, Yoast are conditional integrations. PHP `>=8.1`. Composer deps include Monolog, Illuminate Support, PHPUnit 9.5, Symfony var-dumper.
