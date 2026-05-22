---
description: Run Aikido scan on modified files
argument-hint: [files]
allowed-tools: Read,mcp__plugin_aikido_aikido-mcp__aikido_full_scan
---

Run Aikido scan for `$ARGUMENTS`.

Rules:
- Read full content of each specified file.
- If no files specified, scan files modified in current session.
- Batch max 50 files.
- If findings exist, explain severity, file, line, remediation, then fix and rescan.
