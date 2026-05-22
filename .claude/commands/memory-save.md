---
description: Save durable context to Agent Memory
argument-hint: <memory>
allowed-tools: mcp__agentmemory__memory_save
---

Save `$ARGUMENTS` to Agent Memory only if it is durable and useful later.

Classify as:
- `preference` / `workflow` for user collaboration guidance.
- `project` for non-obvious project facts or decisions.
- `reference` for where external information lives.
- `fact` only for stable facts not derivable from repo files.

Do not save secrets, temporary task state, current diffs, file architecture, or anything already documented in CLAUDE.md.
