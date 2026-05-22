#!/usr/bin/env python3
import json
import re
import sys

payload = json.load(sys.stdin)
command = payload.get("tool_input", {}).get("command", "")

blocked = [
    r"\brm\s+-rf\b",
    r"\bwp\s+db\s+(drop|reset|import)\b",
    r"\bwp\s+option\s+update\b",
    r"\bwp\s+post\s+delete\b",
    r"\bwp\s+term\s+delete\b",
    r"\bmysql\b.*\b(DROP|TRUNCATE|DELETE)\b",
]

for pattern in blocked:
    if re.search(pattern, command, re.IGNORECASE):
        print(json.dumps({
            "decision": "block",
            "reason": "Blocked dangerous WordPress/database command. Ask user for explicit confirmation and safer plan first."
        }))
        sys.exit(0)

print(json.dumps({"suppressOutput": True}))
