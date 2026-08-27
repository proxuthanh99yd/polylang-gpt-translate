#!/usr/bin/env python3
import json
import os
import sys

payload = json.load(sys.stdin)
path = payload.get("tool_input", {}).get("file_path") or payload.get("tool_response", {}).get("filePath") or ""

if path.endswith(".php"):
    rel = os.path.relpath(path, os.getcwd()) if os.path.isabs(path) else path
    print(json.dumps({
        "hookSpecificOutput": {
            "hookEventName": "PostToolUse",
            "additionalContext": f"PHP changed: run `php -l {rel}` and relevant PHPUnit test, usually `vendor/bin/phpunit` or one test file. If this task completes with file changes, update `docs/vault/`."
        }
    }))
elif path.endswith((".js", ".css")):
    print(json.dumps({
        "hookSpecificOutput": {
            "hookEventName": "PostToolUse",
            "additionalContext": "Asset changed: verify WordPress admin UI in browser if behavior or styling changed. If this task completes with file changes, update `docs/vault/`."
        }
    }))
elif path and not path.startswith("docs/vault/"):
    print(json.dumps({
        "hookSpecificOutput": {
            "hookEventName": "PostToolUse",
            "additionalContext": "File changed. If this task changes code, config, dependencies, or important docs, update `docs/vault/` before final response."
        }
    }))
else:
    print(json.dumps({"suppressOutput": True}))
