# Agent Memory rules

Use Agent Memory only for durable context not derivable from code, git history, or CLAUDE.md.

## Recall when

- User references previous conversations or asks what was remembered.
- A task depends on long-lived project context outside current files.
- User preferences may affect how to collaborate.

## Save when

- User explicitly asks to remember something.
- User gives stable workflow feedback or preference.
- A durable project/reference fact is non-obvious and useful later.

## Do not save

- Code patterns, architecture, file paths, commands, or conventions already in the repo.
- Temporary task state, current bugs, recent diffs, or todo items.
- Secrets, API keys, tokens, credentials, private keys, or sensitive personal data.

## Verify before use

Memory can be stale. If memory names a file, symbol, command, or setting, verify current state with CodeGraph or file reads before recommending action.
