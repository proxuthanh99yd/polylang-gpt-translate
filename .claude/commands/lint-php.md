---
description: Lint changed or specified PHP files
argument-hint: [php-file]
allowed-tools: Bash
---

Lint PHP for `$ARGUMENTS`.

Rules:
- If file path provided, run `php -l <file>`.
- If empty, inspect changed PHP files when git exists; otherwise lint core entry files and modified working files visible in context.
- Use `composer cs` only when user asks style check.
- Report errors with `file:line` when available.
