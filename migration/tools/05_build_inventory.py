#!/usr/bin/env python3
"""Phase 2 / step 5: content inventory, URL map, redirect map, SEO baseline, broken links.

Outputs (migration/inventory/):
  content-inventory.csv   every URL crawled, classified (real | demo | duplicate | system | legal | missing)
  url-map.csv             old URL -> new URL -> action (keep-200 | 301 | 410) + reason
  redirect-map.csv        only the 301/410 rows, ready to import in the Redirect Manager
  seo-baseline.csv        title / description / canonical / robots / hreflang / h1 / jsonld types per URL
  broken-links.csv        internal links that return 404 on the old site, with the pages linking them
  site-facts.json         verified company facts found on the site (contact, legal entity, socials)
Classification rules are explicit below so that a reviewer can challenge each decision.
"""
import csv, json, re
from collections import defaultdict
from pathlib import Path
from urllib.parse import urlparse

ROOT = Path(__file__).resolve().parents[1]
INV = ROOT / "inventory"
B = "https://ferestrepartner.ro"
LANGS = ("en", "fr", "hu", "de")

# --- demo content shipped with the "Gable" ThemeREX theme (lorem ipsum, verified in raw/rest) ---
DEMO_PREFIX = ("/portfolio/", "/services/", "/testimonials/", "/team/", "/layouts/", "/adp-popup/",
               "/portfolio_group/", "/services_group/", "/testimonials_group/", "/team_group/",
               "/layouts_group/", "/author/", "/category/uncategorized/", "/shop/", "/404/")
# --- duplicates: same subject published twice; target = the URL used in the main menu ---
DUPLICATES = {
    "/ferestre/": "/tamplarie-din-pvc/ferestre/",
    "/usi-culisante/": "/tamplarie-din-pvc/usi-culisante/",
    "/usi-rezidentiale/": "/tamplarie-din-pvc/usi-rezidentiale/",
    "/request-a-quote/": "/solicita-oferta/",
    "/politica-de-confidentialitate-ferestre-partner/": "/politica-de-confidentialitate/",
    "/tamplarie-aluminiu/usi-culisante-din-aluminiu-2/": "/tamplarie-aluminiu/usi-culisante-din-aluminiu/",
    "/usi-culisante-de-aluminiu/": "/tamplarie-aluminiu/usi-culisante-din-aluminiu/",
}
# demo URLs that DO have a sensible real equivalent (avoid needless 410s)
DEMO_TARGETS = {
    "/portfolio/": "/portfolio-grid/",
    "/services/": "/produse-si-servicii/",
    "/shop/": "/produse-si-servicii/",
}
LEGAL = ("/politica-de-confidentialitate/", "/politica-de-cookie/")
SYSTEM = ("/solicita-oferta/", "/contact/", "/portfolio-grid/")
# known-broken internal links on the old site -> best real target (manual mapping, reviewed)
BROKEN_TARGETS = {
    "/servicii-si-produse-ferestrepartner/usi-exterioare/evolutiondrive-sf-76/": "/tamplarie-din-pvc/usi-culisante/culisante-cu-ridicare-hst/",
    "/servicii-si-produse-ferestrepartner/usi-exterioare/": "/tamplarie-din-pvc/usi-rezidentiale/",
    "/servicii-si-produse-ferestrepartner/": "/produse-si-servicii/",
    "/ferestre/feronerie-ferestre-si-usi/": "/tamplarie-din-pvc/ferestre/feronerie-ferestre/",
    "/services/sticla/": "/tamplarie-din-pvc/ferestre/sticla/",
    "/shop/": "/produse-si-servicii/",
}
# legacy path prefixes still linked internally (WP old-slug redirects / never-translated paths)
LEGACY_PREFIX = [
    ("/ferestre/", "/tamplarie-din-pvc/ferestre/"),
    ("/services/accesorii/", "/produse-si-servicii/accesorii/"),
    ("/services/automatizari-si-solutii-antifoc/", "/produse-si-servicii/automatizari-si-solutii-antifoc/"),
    ("/services/compartimentari-cu-sticla-securizata/", "/produse-si-servicii/compartimentari-cu-sticla-securizata/"),
]


def legacy_target(ro_path):
    if ro_path in BROKEN_TARGETS:
        return BROKEN_TARGETS[ro_path]
    for old, new in LEGACY_PREFIX:
        if ro_path.startswith(old) and ro_path != old:
            return new + ro_path[len(old):]
    return None


def split_lang(path):
    seg = path.strip("/").split("/")
    if seg and seg[0] in LANGS:
        return seg[0], "/" + "/".join(seg[1:]) + ("/" if len(seg) > 1 else "")
    return "ro", path


def classify(ro_path, status, word_count, redirected_to=None):
    if legacy_target(ro_path) and ro_path not in DUPLICATES:
        return "legacy-url"
    if status != 200:
        return "missing"
    if ro_path.startswith(DEMO_PREFIX):
        return "demo"
    if ro_path in DUPLICATES:
        return "duplicate"
    if ro_path in LEGAL:
        return "legal"
    if ro_path in SYSTEM:
        return "system"
    if "post_type=" in ro_path or "taxonomy=" in ro_path:
        return "system"
    return "real"


def main():
    pages = [json.loads(l) for l in open(INV / "pages.jsonl")]
    content_dir = ROOT / "content"
    rows, urlmap, seo = [], [], []
    inbound = defaultdict(set)
    status_of = {}
    for p in pages:
        status_of[p["url"]] = p["status"]
        for l in p.get("links_internal", []):
            h = l["href"]
            hp = urlparse(h)
            key = f"{B}{hp.path if hp.path.endswith('/') or '.' in hp.path.split('/')[-1] else hp.path + '/'}"
            if hp.query:
                key += "?" + hp.query
            inbound[key].add(p["url"])

    for p in sorted(pages, key=lambda x: x["url"]):
        u = p["url"]
        path = urlparse(u).path + (("?" + urlparse(u).query) if urlparse(u).query else "")
        lang, ro_path = split_lang(path)
        rel = (content_dir / lang / ro_path.strip("/") / "page.json")
        ext = json.loads(rel.read_text()) if rel.exists() else {}
        cls = classify(ro_path, p["status"], ext.get("word_count", 0))
        demo_hint = any(k in json.dumps(ext.get("blocks", []))[:4000].lower() for k in ("lorem ipsum", "dicta sunt explicabo", "mauris eu nisi"))
        if cls == "real" and demo_hint:
            cls = "real+demo-fragments"
        n_img = len(ext.get("images", []))
        rows.append({
            "url": u, "lang": lang, "ro_path": ro_path, "status": p["status"], "class": cls,
            "wp_type": ext.get("wp_type") or "", "wp_id": ext.get("wp_id") or "", "wp_parent": ext.get("wp_parent") or "",
            "title": p.get("title", ""), "h1": ext.get("h1", ""), "word_count": ext.get("word_count", ""),
            "images": n_img, "videos": len(ext.get("videos", [])),
            "inbound_internal_links": len(inbound.get(u, ())),
            "content_file": str(rel.relative_to(ROOT)) if rel.exists() else "",
            "html_file": p.get("html_file", ""),
        })
        # ---- URL map ----
        new, action, reason = u, "keep-200", "URL preserved 1:1"
        if cls == "legacy-url":
            new = B + ("/" + lang if lang != "ro" else "") + legacy_target(ro_path)
            action, reason = "301", f"legacy/old-slug URL (status {p['status']} on old site, still linked) -> real page"
        elif cls == "duplicate":
            tgt = DUPLICATES[ro_path]
            new = B + ("/" + lang if lang != "ro" else "") + tgt
            action, reason = "301", "duplicate of menu page"
        elif cls == "demo":
            tgt = next((v for k, v in DEMO_TARGETS.items() if ro_path.startswith(k)), None)
            if tgt and ro_path.startswith(("/portfolio/", "/services/", "/shop/")):
                new = B + ("/" + lang if lang != "ro" else "") + tgt
                action, reason = "301", "theme demo item (lorem ipsum) -> closest real section"
            else:
                new, action, reason = "", "410", "theme demo item (lorem ipsum), no real equivalent"
        elif cls == "missing":
            tgt = None
            if tgt:
                new = B + ("/" + lang if lang != "ro" else "") + tgt
                action, reason = "301", f"was {p['status']} on old site, linked internally -> real page"
            elif ro_path.startswith(DEMO_PREFIX):
                new, action, reason = "", "410", f"was {p['status']} on old site (demo/system)"
            else:
                new, action, reason = "", "404", f"was {p['status']} on old site; translation never existed"
        elif "post_type=" in path:
            new, action, reason = B + "/portfolio-grid/", "301", "portfolio project without public permalink"
        if lang != "ro" and action == "keep-200":
            reason = "URL preserved; localized slug planned in Phase 10 (then 301 from this URL)"
        urlmap.append({"old_url": u, "lang": lang, "class": cls, "action": action, "new_url": new, "reason": reason})
        if p["status"] == 200:
            seo.append({
                "url": u, "lang": lang, "html_lang": p.get("lang", ""), "title": p.get("title", ""),
                "title_len": len(p.get("title", "")), "meta_description": p.get("meta_description", ""),
                "desc_len": len(p.get("meta_description", "")), "canonical": p.get("canonical", ""),
                "canonical_ok": p.get("canonical", "").rstrip("/") == u.rstrip("/"),
                "meta_robots": p.get("meta_robots", ""), "hreflang_count": len(p.get("hreflang", [])),
                "h1_count": sum(1 for h in p.get("headings", []) if h["h"] == "h1"), "h1": ext.get("h1", ""),
                "og_title": (p.get("og") or {}).get("og:title", ""), "og_image": (p.get("og") or {}).get("og:image", ""),
                "jsonld_types": "|".join(sorted({str(x.get("@type")) for j in p.get("jsonld", []) for x in (j.get("@graph", [j]) if isinstance(j, dict) else j) if isinstance(x, dict)})),
                "word_count": ext.get("word_count", ""),
            })

    def write(name, data):
        if not data:
            return
        with open(INV / name, "w", newline="") as f:
            w = csv.DictWriter(f, fieldnames=list(data[0].keys())); w.writeheader(); w.writerows(data)

    write("content-inventory.csv", rows)
    write("url-map.csv", urlmap)
    write("redirect-map.csv", [{"source": urlparse(r["old_url"]).path + (("?" + urlparse(r["old_url"]).query) if urlparse(r["old_url"]).query else ""),
                                "target": urlparse(r["new_url"]).path if r["new_url"] else "", "code": r["action"], "reason": r["reason"]}
                               for r in urlmap if r["action"] in ("301", "410")])
    write("seo-baseline.csv", seo)
    broken = [{"broken_url": u, "status": status_of[u], "linked_from_count": len(inbound.get(u, ())),
               "linked_from_sample": " | ".join(sorted(inbound.get(u, ()))[:5])}
              for u in sorted(status_of) if status_of[u] != 200]
    write("broken-links.csv", broken)

    facts = {
        "legal_name": "PARTNER ALU PLAST SRL", "brand": "Ferestre Partner",
        "vat_id": "RO15150197", "trade_register": "J2003000045266", "founded": "2003",
        "address": "Str. Livezeni nr. 4/A2, Târgu Mureș, jud. Mureș, România",
        "phone": "+40 744 201 848", "email": "office@ferestrepartner.ro",
        "opening_hours": "Luni–Vineri 08:00–16:00",
        "socials": {"facebook": "https://www.facebook.com/FerestrePartner",
                    "instagram": "https://www.instagram.com/ferestrepartner/",
                    "google_review": "https://g.page/r/CelrSF0UbisZEBE/review"},
        "legal_links": {"anpc_sal": "https://reclamatiisal.anpc.ro/"},
        "logo_file": "migration/assets/wp-content/uploads/2023/03/logo-320px-1.png (320x160 PNG only — vector logo NOT available)",
        "logo_tagline": "Eleganță și durabilitate",
        "footer_claim": "Ferestre Partner – deschidem spațiul către lumină, confort și design inteligent",
        "experience_claim_on_site": "22+ ani de experiență (contact page)",
        "languages_live": ["ro", "en", "fr", "hu"], "language_de": "404 – no German content exists",
        "source": "extracted from footer layout 31017, panel bar 4509 and /contact/ (crawl " + "2026-12-08)",
    }
    (INV / "site-facts.json").write_text(json.dumps(facts, ensure_ascii=False, indent=1))
    from collections import Counter
    print("classes:", Counter(r["class"] for r in rows))
    print("actions:", Counter(r["action"] for r in urlmap))


if __name__ == "__main__":
    main()
