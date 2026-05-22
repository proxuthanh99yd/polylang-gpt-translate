---
description: Search Agent Memory for relevant past context
argument-hint: <query>
allowed-tools: mcp__agentmemory__memory_smart_search,mcp__agentmemory__memory_recall
---

Search Agent Memory for `$ARGUMENTS`.

Rules:
- Use `memory_smart_search` first for broad queries.
- Use `memory_recall` for exact names, files, or prior-decision lookups.
- Summarize relevant memories only.
- If memory names current files/symbols/settings, verify current state before giving action guidance.
