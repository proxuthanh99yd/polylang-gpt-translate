---
description: Run PHPUnit for this plugin
argument-hint: [suite|file]
allowed-tools: Bash
---

Run plugin tests for argument: `$ARGUMENTS`.

Rules:
- If empty, run `vendor/bin/phpunit`.
- If `Unit`, run `vendor/bin/phpunit --testsuite Unit`.
- If `Integration`, run `vendor/bin/phpunit --testsuite Integration`.
- If argument ends with `.php`, run `vendor/bin/phpunit <argument>`.
- Report exact command and pass/fail summary only.
