#!/usr/bin/env python3
"""Phase 1 / step 1: export every public WordPress REST collection to JSON.

Read-only. Uses only public, unauthenticated endpoints of the live site.
Output: migration/raw/rest/<type>.json (full records, context=view, _embed off)
"""
import json, sys, time, urllib.request, urllib.error
from pathlib import Path

BASE = "https://ferestrepartner.ro/wp-json/wp/v2"
OUT = Path(__file__).resolve().parents[1] / "raw" / "rest"
TYPES = ["pages", "posts", "media", "cpt_layouts", "adp-popup", "fp_project",
         "cpt_portfolio", "cpt_services", "cpt_team", "cpt_testimonials",
         "categories", "tags", "cpt_layouts_group", "fp_project_type",
         "cpt_portfolio_group", "cpt_services_group", "cpt_team_group",
         "cpt_testimonials_group", "users", "comments", "types", "taxonomies"]
UA = {"User-Agent": "Mozilla/5.0 (migration-audit; ferestrepartner 2.0)"}

def get(url):
    for attempt in range(4):
        try:
            req = urllib.request.Request(url, headers=UA)
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.load(r), dict(r.headers)
        except urllib.error.HTTPError as e:
            if e.code in (400, 401, 403, 404):
                return None, {"status": e.code}
            time.sleep(2 ** attempt)
        except Exception:
            time.sleep(2 ** attempt)
    raise RuntimeError("failed: " + url)

def main():
    OUT.mkdir(parents=True, exist_ok=True)
    summary = {}
    for t in TYPES:
        if t in ("types", "taxonomies"):
            data, _ = get(f"{BASE}/{t}")
            (OUT / f"{t}.json").write_text(json.dumps(data, ensure_ascii=False, indent=1))
            summary[t] = len(data or {})
            continue
        items, page = [], 1
        while True:
            sep = "&"
            data, h = get(f"{BASE}/{t}?per_page=100&page={page}{sep}status=publish" if t not in (
                "categories", "tags", "users", "comments", "media") and not t.endswith("_group") and t != "fp_project_type"
                else f"{BASE}/{t}?per_page=100&page={page}")
            if not data:
                break
            items.extend(data)
            total_pages = int(h.get("X-WP-TotalPages", h.get("x-wp-totalpages", 1)) or 1)
            if page >= total_pages:
                break
            page += 1
        (OUT / f"{t}.json").write_text(json.dumps(items, ensure_ascii=False, indent=1))
        summary[t] = len(items)
        print(f"{t:26} {len(items)}", flush=True)
    (OUT / "_summary.json").write_text(json.dumps(summary, indent=1))

if __name__ == "__main__":
    main()
