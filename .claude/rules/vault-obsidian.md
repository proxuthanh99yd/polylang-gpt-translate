# Vault Obsidian auto-update

After completing any task that changes code, config, dependencies, or important docs, update `docs/vault/`.

Skip vault updates for read-only explanations, brainstorming, cancelled work, or turns with no file changes.

Update these notes:

- `docs/vault/project-snapshot.md` — refresh `## Trạng thái gần nhất` with current date/time, task summary, changed files, and current git branch.
- `docs/vault/changelog.md` — prepend newest entry.
- `docs/vault/features/<feature>.md` — update or create only when change belongs to a specific feature.

## project-snapshot format

```markdown
## [YYYY-MM-DD HH:MM] — <short task name>

**Thay đổi:**
- <created/modified/deleted files>

**Lý do:**
- <1-2 sentence reason>

**Trạng thái:** ✅ Hoàn thành | ⚠️ Còn việc | 🔄 Đang làm
```

## changelog format

```markdown
### YYYY-MM-DD — <task summary>

- **Files:** `path/to/file.ts`
- **Type:** feat | fix | refactor | docs | chore
- **Note:** <short note>
```
