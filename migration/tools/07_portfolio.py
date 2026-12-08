#!/usr/bin/env python3
"""Extract the REAL portfolio (not the theme demo) into content/_site/portfolio.json.

Sources on /portfolio-grid/:
  * fp_project CPT (custom plugin)            -> "Adial" (Industrial), 4 AVIF images
  * Elementor heading + image-gallery widgets -> named projects (heading directly above a gallery)
    and category galleries ("Industrial", "Rezidențial") where each gallery widget = one job.
Unnamed jobs get a neutral working title ("Lucrare rezidențială 3") and needs_review=true so the client
can rename them in the admin. Nothing else (location, year, systems) is invented: left empty.
"""
import csv, json, re
from pathlib import Path
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
pages = {p["link"]: p for p in json.loads((ROOT / "raw/rest/pages.json").read_text())}
media = {r["url"]: r for r in csv.DictReader(open(ROOT / "inventory/media-inventory.csv"))}
html = pages["https://ferestrepartner.ro/portfolio-grid/"]["content"]["rendered"]
soup = BeautifulSoup(html, "lxml")
CATS = {"Comercial": "comercial", "Industrial": "industrial", "Rezidențial": "rezidential"}

def local(u):
    u = u.replace("://www.", "://")
    m = media.get(u)
    return m["local"] if m and m["status"] in ("ok", "cached") else None

projects = []
# 1) custom post type project(s)
for card in soup.select(".fpp-card"):
    data = json.loads(card.select_one(".fpp-project-json").string)
    projects.append({"title": data["title"], "category": CATS.get(data["category"], data["category"].lower()),
                     "source": "fp_project#%s" % data["id"], "needs_review": False,
                     "images": [{"url": i["full"], "local": local(i["full"]), "alt": i.get("alt", "")} for i in data["images"]]})
for x in soup.select(".fpp-portfolio"):
    x.decompose()
# 2) elementor headings + galleries, in document order
cat, name, counters = None, None, {}
for w in soup.select("[data-widget_type]"):
    t = w["data-widget_type"]
    if t == "heading.default":
        txt = w.get_text(" ", strip=True)
        if txt in CATS:
            cat, name = CATS[txt], None
        elif txt:
            name = txt
    elif t == "image-gallery.default":
        imgs = [a["href"] for a in w.select("a[href]") if "/uploads/" in a["href"]]
        if not imgs:
            continue
        if name:
            title, review = name, False
        else:
            counters[cat] = counters.get(cat, 0) + 1
            label = {"industrial": "Lucrare industrială", "rezidential": "Lucrare rezidențială", "comercial": "Lucrare comercială"}[cat]
            title, review = f"{label} {counters[cat]}", True
        projects.append({"title": title, "category": cat, "source": "elementor-gallery", "needs_review": review,
                         "images": [{"url": u, "local": local(u), "alt": ""} for u in imgs]})
        name = None
out = ROOT / "content/_site/portfolio.json"
out.write_text(json.dumps(projects, ensure_ascii=False, indent=1))
missing = [i["url"] for p in projects for i in p["images"] if not i["local"]]
print(len(projects), "projects;", sum(len(p["images"]) for p in projects), "images; missing local:", len(missing))
for p in projects:
    print(f"  {p['category']:12} {p['title']:28} {len(p['images']):3} img  review={p['needs_review']}")
