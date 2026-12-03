#!/usr/bin/env bash
set -euo pipefail
mkdir -p build/quality
# The reviewed 2.4.8 report (job 143565408036) measured 35,486 duplicate
# lines (26.21%, 1,255 blocks). Keep the 15% long-term target separate from
# the blocking no-growth budget; count lines so padding cannot dilute it.
npx --yes jscpd@5.4.1 --config .jscpd.json --threshold 100 \
  upload/admin/controller upload/admin/model \
  upload/catalog/controller upload/catalog/model \
  upload/system/library/codecart/src \
  > build/quality/duplication.txt 2>&1 || { tail -n 45 build/quality/duplication.txt; exit 1; }
tail -n 30 build/quality/duplication.txt
python3 - <<'PY'
import re
from pathlib import Path
report = re.sub(r'\x1b\[[0-9;]*m', '', Path('build/quality/duplication.txt').read_text())
rows = [line for line in report.splitlines() if 'Total:' in line and '│' in line]
if len(rows) != 1:
    raise SystemExit('Missing or ambiguous jscpd totals')
columns = [c.strip() for c in rows[0].split('│')[1:-1]]
match = re.fullmatch(r'(\d+) \(([\d.]+)%\)', columns[5])
if not match:
    raise SystemExit('Invalid duplication totals')
count, percent = int(match[1]), float(match[2])
print(f'Duplicated lines: {count}; baseline: 35486; ratio: {percent:.2f}%; target: 15%')
if count > 35486:
    raise SystemExit('Duplicate line budget exceeded; refactor or explicitly review baseline changes')
PY
