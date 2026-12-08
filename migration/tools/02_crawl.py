#!/usr/bin/env python3
"""Phase 1 / step 2: recursive crawl of every public HTML page of the live site.

Read-only, polite (small worker pool, retries with backoff). For every page it stores:
  raw/html/<slug-path>/index.html      the original HTML
  inventory/pages.jsonl                SEO + structure data per URL
It discovers URLs from: wp-sitemap*.xml, REST `link` fields, language roots, and
every internal <a href> found while crawling (recursive, any depth).
Asset references (img/srcset/data-*/background-image/css url()/pdf/video) are
collected into inventory/asset-refs.jsonl for step 03 (download).
"""
import json, re, sys, time, hashlib, threading, queue
from pathlib import Path
from urllib.parse import urljoin, urlparse, urlunparse, unquote
import requests
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
RAW_HTML = ROOT / "raw" / "html"
RAW_SM = ROOT / "raw" / "sitemaps"
INV = ROOT / "inventory"
HOSTS = {"ferestrepartner.ro", "www.ferestrepartner.ro"}
BASE = "https://ferestrepartner.ro"
UA = "Mozilla/5.0 (X11; Linux x86_64) migration-audit/1.0 (ferestrepartner 2.0)"
SKIP_PREFIX = ("/wp-admin", "/wp-json", "/wp-login", "/xmlrpc", "/feed", "/comments/feed",
               "/wp-includes", "/wp-content", "/cdn-cgi")
ASSET_EXT = re.compile(r"\.(jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?|pdf|docx?|xlsx?|pptx?|zip|rar|"
                       r"mp4|webm|mov|m4v|mp3|wav|ogg|woff2?|ttf|otf|eot|css|js|json|xml|txt|dwg|dxf)$", re.I)
CSS_URL = re.compile(r"url\(\s*['\"]?([^'\")]+)['\"]?\s*\)", re.I)
SPAI = re.compile(r"^https?://cdn\.shortpixel\.ai/spai/[^/]+/(.+)$")

session = requests.Session()
session.headers["User-Agent"] = UA
lock = threading.Lock()


def un_cdn(u: str) -> str:
    """ShortPixel adaptive images CDN -> origin URL (we never keep hotlinks)."""
    m = SPAI.match(u)
    if m:
        rest = m.group(1)
        return "https://" + rest if not rest.startswith("http") else rest
    return u


def norm(u: str, base: str):
    if not u:
        return None
    u = u.strip()
    if u.startswith(("mailto:", "tel:", "javascript:", "data:", "#", "whatsapp:", "sms:")):
        return None
    u = un_cdn(urljoin(base, u))
    p = urlparse(u)
    if p.scheme not in ("http", "https"):
        return None
    return urlunparse((p.scheme, p.netloc.lower(), p.path or "/", "", p.query, ""))


def is_internal(u):
    return urlparse(u).netloc in HOSTS


def page_key(u):
    """canonical crawl key: https, apex host, path, keep query only for ?p=/page_id."""
    p = urlparse(u)
    path = p.path or "/"
    if not path.endswith("/") and not ASSET_EXT.search(path):
        path += "/"
    q = p.query if re.match(r"^(p|page_id|lang)=", p.query or "") else ""
    return urlunparse(("https", "ferestrepartner.ro", path, "", q, ""))


def fetch(url, **kw):
    for a in range(4):
        try:
            r = session.get(url, timeout=60, allow_redirects=True, **kw)
            return r
        except requests.RequestException:
            time.sleep(2 ** a)
    return None


def sitemap_urls():
    out = set()
    RAW_SM.mkdir(parents=True, exist_ok=True)
    todo = [BASE + "/wp-sitemap.xml"]
    seen = set()
    while todo:
        sm = todo.pop()
        if sm in seen:
            continue
        seen.add(sm)
        r = fetch(sm)
        if not r or r.status_code != 200:
            continue
        (RAW_SM / Path(urlparse(sm).path).name).write_bytes(r.content)
        for loc in re.findall(r"<loc>(.*?)</loc>", r.text):
            loc = loc.strip()
            (todo.append(loc) if loc.endswith(".xml") else out.add(loc))
    return out


def rest_urls():
    out = set()
    for f in (ROOT / "raw" / "rest").glob("*.json"):
        if f.name.startswith("_") or f.name in ("types.json", "taxonomies.json", "media.json"):
            continue
        try:
            data = json.loads(f.read_text())
        except Exception:
            continue
        if isinstance(data, list):
            for it in data:
                if isinstance(it, dict) and it.get("link"):
                    out.add(it["link"])
    return out


def path_to_file(u):
    p = urlparse(u)
    parts = [unquote(x) for x in p.path.strip("/").split("/") if x]
    d = RAW_HTML.joinpath(*parts) if parts else RAW_HTML
    name = "index.html" if not p.query else "index__" + re.sub(r"[^a-zA-Z0-9]+", "_", p.query) + ".html"
    return d / name


def extract(u, final_url, status, html):
    soup = BeautifulSoup(html, "lxml")
    head = soup.head or soup

    def meta(attr, val):
        t = head.find("meta", attrs={attr: val})
        return t.get("content", "").strip() if t else ""

    canon = head.find("link", rel="canonical")
    hreflang = [{"lang": l.get("hreflang"), "href": l.get("href")} for l in head.find_all("link", hreflang=True)]
    jsonld = []
    for s in soup.find_all("script", type="application/ld+json"):
        try:
            jsonld.append(json.loads(s.string or ""))
        except Exception:
            jsonld.append({"_unparsed": (s.string or "")[:2000]})
    headings = [{"h": t.name, "text": t.get_text(" ", strip=True)[:200]} for t in soup.find_all(re.compile("^h[1-6]$"))]

    links_int, links_ext = [], []
    for a in soup.find_all("a", href=True):
        nu = norm(a["href"], final_url)
        if not nu:
            continue
        rec = {"href": nu, "text": a.get_text(" ", strip=True)[:120], "rel": " ".join(a.get("rel") or [])}
        (links_int if is_internal(nu) else links_ext).append(rec)

    assets = set()
    def add(x, kind):
        nu = norm(x, final_url)
        if nu:
            assets.add((nu, kind))
    for t in soup.find_all(True):
        for attr in ("src", "data-src", "data-lazy-src", "data-bg", "data-background", "data-image",
                     "data-thumb", "data-lazyload", "poster", "data-full", "data-large_image", "data-orig-file",
                     "data-src-img", "data-href"):
            v = t.get(attr)
            if v and isinstance(v, str) and (ASSET_EXT.search(urlparse(v).path) or "/uploads/" in v):
                add(v, t.name + "@" + attr)
        for attr in ("srcset", "data-srcset", "data-lazy-srcset"):
            v = t.get(attr)
            if v:
                for part in v.split(","):
                    bits = part.strip().split()
                    if bits:
                        add(bits[0], t.name + "@" + attr)
        st = t.get("style")
        if st and "url(" in st:
            for x in CSS_URL.findall(st):
                add(x, "style-bg")
        if t.name == "a" and t.get("href") and ASSET_EXT.search(urlparse(t["href"]).path):
            add(t["href"], "a-file")
        if t.name == "link" and t.get("href") and (t.get("rel") and set(t["rel"]) & {"icon", "apple-touch-icon", "stylesheet", "preload"}):
            add(t["href"], "link@" + "/".join(t["rel"]))
    for st in soup.find_all("style"):
        for x in CSS_URL.findall(st.string or ""):
            add(x, "inline-css")
    # catch-all: any uploads URL anywhere in raw html (JS sliders, JSON configs)
    for x in re.findall(r"https?:\\?/\\?/(?:www\.)?ferestrepartner\.ro\\?/wp-content\\?/uploads\\?/[^\"'\s<>)\\]+", html):
        add(x.replace("\\/", "/"), "raw-scan")
    for x in re.findall(r"https?://cdn\.shortpixel\.ai/spai/[^\"'\s<>)]+", html):
        add(x, "raw-scan-cdn")
    for x in re.findall(r"https?://(?:www\.)?(?:youtube\.com/embed/|youtu\.be/|player\.vimeo\.com/video/)[^\"'\s<>]+", html):
        assets.add((x, "video-embed"))

    main = soup.find("main") or soup.find(class_=re.compile("page_content_wrap|content_wrap|elementor")) or soup.body
    text = main.get_text("\n", strip=True) if main else ""

    return {
        "url": u, "final_url": final_url, "status": status,
        "lang": (soup.html.get("lang") if soup.html else ""),
        "title": (head.title.get_text(strip=True) if head.title else ""),
        "meta_description": meta("name", "description"),
        "meta_robots": meta("name", "robots"),
        "canonical": canon.get("href") if canon else "",
        "og": {m.get("property"): m.get("content") for m in head.find_all("meta", property=re.compile("^og:"))},
        "twitter": {m.get("name"): m.get("content") for m in head.find_all("meta", attrs={"name": re.compile("^twitter:")})},
        "hreflang": hreflang, "jsonld": jsonld, "headings": headings,
        "word_count": len(text.split()), "text_sha1": hashlib.sha1(text.encode()).hexdigest(),
        "links_internal": links_int, "links_external": links_ext,
        "assets": sorted([{"url": a, "via": k} for a, k in assets], key=lambda x: x["url"]),
    }


def main():
    INV.mkdir(parents=True, exist_ok=True)
    seeds = {BASE + "/", BASE + "/en/", BASE + "/fr/", BASE + "/hu/", BASE + "/de/"}
    seeds |= sitemap_urls() | rest_urls()
    seen, q = set(), queue.Queue()
    for s in seeds:
        k = page_key(s)
        if k not in seen:
            seen.add(k); q.put(k)
    pages_f = open(INV / "pages.jsonl", "w")
    errors = []

    def worker():
        while True:
            try:
                u = q.get(timeout=20)
            except queue.Empty:
                return
            r = fetch(u)
            if r is None:
                with lock: errors.append({"url": u, "error": "network"})
                q.task_done(); continue
            ctype = r.headers.get("Content-Type", "")
            hist = [{"url": h.url, "status": h.status_code} for h in r.history]
            if "text/html" not in ctype:
                with lock:
                    pages_f.write(json.dumps({"url": u, "final_url": r.url, "status": r.status_code,
                                              "content_type": ctype, "redirects": hist}, ensure_ascii=False) + "\n")
                q.task_done(); continue
            html = r.text
            fp = path_to_file(u)
            fp.parent.mkdir(parents=True, exist_ok=True)
            fp.write_text(html, encoding="utf-8")
            rec = extract(u, r.url, r.status_code, html)
            rec["redirects"] = hist
            rec["html_file"] = str(fp.relative_to(ROOT))
            with lock:
                pages_f.write(json.dumps(rec, ensure_ascii=False) + "\n"); pages_f.flush()
                print(f"[{len(seen):4}] {r.status_code} {u}", flush=True)
                if r.status_code == 200 and is_internal(r.url):
                    for l in rec["links_internal"]:
                        h = l["href"]
                        path = urlparse(h).path
                        if path.startswith(SKIP_PREFIX) or ASSET_EXT.search(path):
                            continue
                        if re.search(r"[?&](replytocom|share|add-to-cart|s)=", h):
                            continue
                        k = page_key(h)
                        if k not in seen:
                            seen.add(k); q.put(k)
            q.task_done()
            time.sleep(0.15)

    ts = [threading.Thread(target=worker, daemon=True) for _ in range(4)]
    [t.start() for t in ts]
    q.join()
    pages_f.close()
    (INV / "crawl-errors.json").write_text(json.dumps(errors, indent=1))
    print("DONE", len(seen), "urls;", len(errors), "errors")


if __name__ == "__main__":
    main()
