#!/usr/bin/env python3
"""Phase 2 / step 6: annotate media-inventory.csv with where each file is used.

usage = real-pages | demo-only | unused ; used_on = sample of RO pages ; folder year for triage.
Real = pages classified real/system/legal in content-inventory.csv (any language).
"""
import csv, json
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
INV = ROOT / "inventory"
aliases = {r["variant_url"]: r["original_url"] for r in csv.DictReader(open(INV / "asset-aliases.csv"))}
ci = list(csv.DictReader(open(INV / "content-inventory.csv")))
cls_by_url = {r["url"]: r["class"] for r in ci}
used_real, used_demo = defaultdict(set), defaultdict(set)
for line in open(INV / "pages.jsonl"):
    p = json.loads(line)
    c = cls_by_url.get(p["url"], "")
    for a in p.get("assets", []):
        u = a["url"].replace("://www.", "://")
        u = aliases.get(u, u)
        (used_real if c in ("real", "system", "legal") else used_demo)[u].add(p["url"])
rows = list(csv.DictReader(open(INV / "media-inventory.csv")))
for r in rows:
    u = r["url"]
    r["usage"] = "real-pages" if u in used_real else ("demo-only" if u in used_demo else "unused")
    r["used_on_count"] = len(used_real.get(u, ()))
    r["used_on_sample"] = " | ".join(sorted(x for x in used_real.get(u, ()) if "/en/" not in x and "/fr/" not in x and "/hu/" not in x)[:3])
    parts = u.split("/uploads/")
    r["upload_folder"] = parts[1][:7] if len(parts) > 1 else ""
with open(INV / "media-inventory.csv", "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=list(rows[0].keys())); w.writeheader(); w.writerows(rows)
from collections import Counter
print(Counter(r["usage"] for r in rows))
print(Counter((r["usage"], r["upload_folder"][:4]) for r in rows).most_common(20))
