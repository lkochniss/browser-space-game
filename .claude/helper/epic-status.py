#!/usr/bin/env python3
"""Aggregates ticket status per Epic. Reads docs/specs/*/index.md."""
from __future__ import annotations
from collections import Counter, defaultdict
from pathlib import Path

SPECS = Path(__file__).resolve().parents[2] / "docs" / "specs"

counts: dict[str, Counter] = defaultdict(Counter)
for index in sorted(SPECS.glob("*/index.md")):
    for line in index.read_text(encoding="utf-8").splitlines():
        cells = [c.strip() for c in line.strip("|").split("|")]
        if not line.startswith("| [") or len(cells) < 6:
            continue
        counts[cells[2]][cells[4]] += 1

statuses = sorted({status for row in counts.values() for status in row})
header = f"{'Epic':<32} " + " ".join(f"{s:<9}" for s in statuses) + " total"
print(header)
print("-" * len(header))
for epic in sorted(counts):
    row = counts[epic]
    cells = " ".join(f"{row[s]:<9}" for s in statuses)
    print(f"{epic:<32} {cells} {sum(row.values())}")
