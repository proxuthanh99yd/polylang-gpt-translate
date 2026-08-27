#!/usr/bin/env python3
import json
import re
import sys

payload = json.load(sys.stdin)
tool_input = payload.get("tool_input", {})
path = tool_input.get("file_path", "")
text = tool_input.get("content") or tool_input.get("new_string") or ""

patterns = [
    (r"sk-[A-Za-z0-9_-]{20,}", "OpenAI-style API key"),
    (r"Bearer\s+[A-Za-z0-9._-]{20,}", "Bearer token"),
    (r"-----BEGIN (RSA |EC |OPENSSH |)PRIVATE KEY-----", "private key"),
    (r"(?i)(api[_-]?key|secret|password|token)\s*=\s*['\"][^'\"]{8,}['\"]", "hardcoded credential assignment"),
]

for pattern, label in patterns:
    if re.search(pattern, text):
        print(json.dumps({
            "decision": "block",
            "reason": f"Blocked write to {path}: possible {label}. Use WordPress options/env config, not committed secrets."
        }))
        sys.exit(0)

print(json.dumps({"suppressOutput": True}))
