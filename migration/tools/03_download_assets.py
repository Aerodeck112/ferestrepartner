#!/usr/bin/env python3
"""Phase 1 / step 3: download every referenced asset at ORIGINAL resolution.

Sources
  * raw/rest/media.json            -> source_url of each attachment (WP original)
  * inventory/pages.jsonl assets   -> everything the crawl found (img, srcset, lazy, bg, css, raw scan)
Rules
  * WordPress size variants (name-300x200.jpg, name-scaled.jpg) are resolved to the original
    file; the variant itself is NOT downloaded (it is regenerable) but is recorded as an alias.
  * ShortPixel CDN URLs were already rewritten to origin by the crawler.
  * Third-party images (other domains) are downloaded into assets/_external/<host>/ and flagged:
    usage rights must be confirmed before re-publishing.
  * Theme CSS/JS/fonts are kept for brand reference under assets/_theme/ (not for reuse).
Output: assets/<host-path>, inventory/media-inventory.csv, inventory/asset-aliases.csv
"""
import csv, hashlib, json, re, sys, threading, time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import urlparse, unquote
import requests
from PIL import Image

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / "assets"
INV = ROOT / "inventory"
UA = "Mozilla/5.0 (X11; Linux x86_64) migration-audit/1.0 (ferestrepartner 2.0)"
OWN = {"ferestrepartner.ro", "www.ferestrepartner.ro"}
SIZE_RE = re.compile(r"^(.*?)(-\d{2,5}x\d{2,5})(\.[a-z0-9]+)$", re.I)
SCALED_RE = re.compile(r"^(.*?)(-scaled|-rotated|-e\d{10,})(\.[a-z0-9]+)$", re.I)
MEDIA_EXT = re.compile(r"\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?|pdf|docx?|xlsx?|pptx?|zip|mp4|webm|mov|m4v|mp3|dwg|dxf)$", re.I)
THEME_EXT = re.compile(r"\.(css|js|woff2?|ttf|otf|eot)$", re.I)

s = requests.Session(); s.headers["User-Agent"] = UA
lock = threading.Lock()


def clean(u):
    p = urlparse(u)
    host = p.netloc.lower().replace("www.", "") if p.netloc.lower() in OWN else p.netloc.lower()
    return f"https://{host}{p.path}"


def local_path(u):
    p = urlparse(u)
    parts = [unquote(x) for x in p.path.strip("/").split("/") if x]
    if p.netloc in ("ferestrepartner.ro",):
        if THEME_EXT.search(p.path):
            return ASSETS / "_theme" / Path(*parts)
        return ASSETS / Path(*parts)              # keeps wp-content/uploads/YYYY/MM/...
    return ASSETS / "_external" / p.netloc / Path(*parts)


def original_of(u):
    """name-300x200.jpg -> name.jpg ; name-scaled.jpg kept (it IS the stored original in WP>=5.3)"""
    p = urlparse(u)
    m = SIZE_RE.match(p.path)
    if m and "/wp-content/uploads/" in p.path:
        return f"https://{p.netloc}{m.group(1)}{m.group(3)}"
    return None


def collect():
    wanted, aliases = {}, []
    media = json.loads((ROOT / "raw/rest/media.json").read_text())
    for m in media:
        u = clean(m["source_url"])
        wanted[u] = {"source": "rest-media", "wp_id": m["id"], "alt": m.get("alt_text", ""),
                     "title": (m.get("title") or {}).get("rendered", ""), "mime": m.get("mime_type", ""),
                     "caption": re.sub("<[^>]+>", "", (m.get("caption") or {}).get("rendered", "")).strip()}
        for size, d in ((m.get("media_details") or {}).get("sizes") or {}).items():
            if d.get("source_url"):
                aliases.append((clean(d["source_url"]), u, f"wp-size:{size}"))
        orig = (m.get("media_details") or {}).get("original_image")
        if orig:  # pre-scaling original (e.g. huge camera file) — keep it too
            ou = u.rsplit("/", 1)[0] + "/" + orig
            wanted.setdefault(ou, {"source": "rest-media-original_image", "wp_id": m["id"], "alt": m.get("alt_text", ""),
                                   "title": "", "mime": m.get("mime_type", ""), "caption": ""})
    for line in open(INV / "pages.jsonl"):
        rec = json.loads(line)
        for a in rec.get("assets", []):
            u = a["url"]
            if u.startswith(("https://player.vimeo", "https://www.youtube", "https://youtu")):
                continue
            host = urlparse(u).netloc
            if host in ("fonts.googleapis.com", "fonts.gstatic.com"):
                continue
            cu = clean(u)
            path = urlparse(cu).path
            if not (MEDIA_EXT.search(path) or THEME_EXT.search(path)):
                continue
            if host == "ai.vitim.ro":   # chat widget runtime, not content
                continue
            o = original_of(cu)
            if o:
                aliases.append((cu, o, "size-variant"))
                cu = o
            wanted.setdefault(cu, {"source": "crawl:" + a["via"], "wp_id": "", "alt": "", "title": "", "mime": "", "caption": ""})
    return wanted, aliases


def dl(u, meta):
    lp = local_path(u)
    rec = dict(meta, url=u, local=str(lp.relative_to(ROOT)), status="", bytes=0, sha256="", content_type="",
               width="", height="", rights="own" if urlparse(u).netloc == "ferestrepartner.ro" else "THIRD-PARTY: confirm rights")
    if lp.exists() and lp.stat().st_size > 0:
        data = lp.read_bytes(); rec["status"] = "cached"
    else:
        r = None
        for a in range(4):
            try:
                r = s.get(u, timeout=120)
                break
            except requests.RequestException:
                time.sleep(2 ** a)
        if r is None:
            rec["status"] = "network-error"; return rec
        rec["content_type"] = r.headers.get("Content-Type", "")
        if r.status_code != 200 or ("text/html" in rec["content_type"] and not u.endswith(".html")):
            rec["status"] = f"http-{r.status_code}"; return rec
        data = r.content
        lp.parent.mkdir(parents=True, exist_ok=True)
        lp.write_bytes(data); rec["status"] = "ok"
    rec["bytes"] = len(data); rec["sha256"] = hashlib.sha256(data).hexdigest()
    if re.search(r"\.(jpe?g|png|gif|webp|bmp|tiff?)$", u, re.I):
        try:
            with Image.open(lp) as im:
                rec["width"], rec["height"] = im.size
        except Exception as e:
            rec["status"] += "|unreadable-image"
    return rec


def main():
    wanted, aliases = collect()
    print("to fetch:", len(wanted), "aliases:", len(aliases), flush=True)
    out = []
    with ThreadPoolExecutor(6) as ex:
        for i, rec in enumerate(ex.map(lambda kv: dl(*kv), wanted.items())):
            out.append(rec)
            if i % 50 == 0:
                print(i, rec["status"], rec["url"], flush=True)
    cols = ["url", "local", "status", "bytes", "sha256", "content_type", "width", "height", "source", "wp_id",
            "alt", "title", "caption", "mime", "rights"]
    with open(INV / "media-inventory.csv", "w", newline="") as f:
        w = csv.DictWriter(f, fieldnames=cols, extrasaction="ignore"); w.writeheader()
        for r in sorted(out, key=lambda r: r["url"]): w.writerow(r)
    with open(INV / "asset-aliases.csv", "w", newline="") as f:
        w = csv.writer(f); w.writerow(["variant_url", "original_url", "kind"])
        for a in sorted(set(aliases)): w.writerow(a)
    from collections import Counter
    print(Counter(r["status"] for r in out))
    print("bytes:", sum(r["bytes"] for r in out) / 1e6, "MB")


if __name__ == "__main__":
    main()
