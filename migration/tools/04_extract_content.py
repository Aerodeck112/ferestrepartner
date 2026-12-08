#!/usr/bin/env python3
"""Phase 2 / step 4: turn every archived HTML page into clean, ordered content blocks.

For each 200-OK page (all languages) it writes
  content/<lang>/<path>.json   {url, lang, wp_id, title, meta, h1, blocks:[...], images:[...], videos:[...]}
  content/<lang>/<path>.md     human-readable copy (for review / translators)
Also extracts once: header menu tree (content/_site/menu.<lang>.json), footer + contact data.

Blocks keep the original order: heading(level,text) | paragraph(html-free text) | list(items) |
image(src original, alt) | video(url) | button(text, href) | table(rows) | icon-box(title,text).
Image URLs are resolved to the downloaded ORIGINAL file (asset-aliases.csv).
"""
import csv, json, re
from pathlib import Path
from urllib.parse import urlparse, urljoin
from bs4 import BeautifulSoup, NavigableString, Tag

ROOT = Path(__file__).resolve().parents[1]
INV, OUT = ROOT / "inventory", ROOT / "content"
SPAI = re.compile(r"^https?://cdn\.shortpixel\.ai/spai/[^/]+/(.+)$")
SIZE_RE = re.compile(r"^(.*?)(-\d{2,5}x\d{2,5})(\.[a-z0-9]+)$", re.I)
LANGS = ("en", "fr", "hu", "de")

aliases = {}
for r in csv.DictReader(open(INV / "asset-aliases.csv")):
    aliases[r["variant_url"]] = r["original_url"]
downloaded = {r["url"]: r for r in csv.DictReader(open(INV / "media-inventory.csv"))}


def orig(u, base):
    if not u:
        return None
    u = urljoin(base, u.strip())
    m = SPAI.match(u)
    if m:
        u = "https://" + m.group(1)
    p = urlparse(u)
    host = p.netloc.replace("www.", "") if "ferestrepartner" in p.netloc else p.netloc
    u = f"https://{host}{p.path}"
    if u in aliases:
        return aliases[u]
    mm = SIZE_RE.match(p.path)
    if mm and "/uploads/" in p.path:
        cand = f"https://{host}{mm.group(1)}{mm.group(3)}"
        if cand in downloaded:
            return cand
    return u


def best_src(img, base):
    for a in ("data-src", "data-lazy-src", "src"):
        v = img.get(a)
        if v and not v.startswith("data:"):
            return orig(v, base)
    ss = img.get("srcset") or img.get("data-srcset")
    if ss:
        return orig(ss.split(",")[-1].strip().split()[0], base)
    return None


def text(t):
    return re.sub(r"\s+", " ", t.get_text(" ", strip=True)).strip()


def walk(node, base, blocks, seen_imgs):
    for ch in node.children:
        if isinstance(ch, NavigableString) or not isinstance(ch, Tag):
            continue
        n = ch.name
        cls = " ".join(ch.get("class") or [])
        if n in ("script", "style", "noscript", "svg", "form", "iframe") and n != "iframe":
            if n == "form":
                blocks.append({"type": "form", "note": "original form (replaced by new quote system)",
                               "fields": [i.get("name") for i in ch.find_all(["input", "select", "textarea"]) if i.get("name")],
                               "labels": [l for l in (re.sub(r"\s+", " ", x).strip() for x in ch.get_text("\n").split("\n")) if l]})
            continue
        if n == "iframe":
            src = ch.get("src") or ch.get("data-src") or ""
            blocks.append({"type": "embed", "src": src})
            continue
        if re.match(r"^h[1-6]$", n):
            t = text(ch)
            if t:
                blocks.append({"type": "heading", "level": int(n[1]), "text": t})
            continue
        if n in ("ul", "ol"):
            items = [text(li) for li in ch.find_all("li", recursive=False) if text(li)]
            if items:
                blocks.append({"type": "list", "ordered": n == "ol", "items": items})
            continue
        if n == "table":
            rows = [[text(c) for c in tr.find_all(["td", "th"])] for tr in ch.find_all("tr")]
            blocks.append({"type": "table", "rows": rows})
            continue
        if n == "img":
            src = best_src(ch, base)
            if src and src not in seen_imgs:
                seen_imgs.add(src)
                blocks.append({"type": "image", "src": src, "alt": ch.get("alt", ""),
                               "width": ch.get("width"), "height": ch.get("height")})
            continue
        if n == "video":
            src = ch.get("src") or (ch.find("source") or {}).get("src") if ch.find("source") else ch.get("src")
            blocks.append({"type": "video", "src": orig(src, base) if src else None})
            continue
        if "elementor-widget-video" in cls:
            settings = ch.get("data-settings", "")
            m = re.search(r'(https?:[^"]*?(?:youtube|youtu\.be|vimeo)[^"]*)', settings.replace("\\/", "/"))
            blocks.append({"type": "video", "src": m.group(1) if m else None})
            continue
        if n == "a" and ("elementor-button" in cls or "sc_button" in cls):
            t = text(ch)
            if t:
                blocks.append({"type": "button", "text": t, "href": ch.get("href")})
            continue
        if n == "p" or (n in ("div", "span") and "elementor-text-editor" in cls and not ch.find(["p", "ul", "ol", "table", "h1", "h2", "h3", "h4", "img", "div"])):
            imgs = ch.find_all("img")
            t = text(ch)
            if t:
                blocks.append({"type": "paragraph", "text": t})
            for img in imgs:
                src = best_src(img, base)
                if src and src not in seen_imgs:
                    seen_imgs.add(src)
                    blocks.append({"type": "image", "src": src, "alt": img.get("alt", "")})
            continue
        # leaf containers holding text directly (Elementor heading widgets rendered as <div>, trx titles...)
        direct = "".join(str(x) for x in ch.children if isinstance(x, NavigableString)).strip()
        if n in ("div", "span", "strong", "em", "b", "label") and direct:
            raw_lines = [re.sub(r"\s+", " ", l).strip() for l in ch.get_text("\n").split("\n")]
            lines = [l for l in raw_lines if l]
            if "elementor-heading-title" in cls and len(lines) == 1:
                blocks.append({"type": "heading", "level": 3, "text": lines[0]})
            elif len(lines) > 1:
                blocks.append({"type": "list", "ordered": False, "items": lines, "note": "line-broken text"})
            elif lines:
                blocks.append({"type": "paragraph", "text": lines[0]})
            for img in ch.find_all("img"):
                src = best_src(img, base)
                if src and src not in seen_imgs:
                    seen_imgs.add(src)
                    blocks.append({"type": "image", "src": src, "alt": img.get("alt", "")})
            continue
        st = ch.get("style", "")
        m = re.search(r"background-image\s*:\s*url\(['\"]?([^'\")]+)", st)
        if m:
            src = orig(m.group(1), base)
            if src not in seen_imgs:
                seen_imgs.add(src)
                blocks.append({"type": "image", "src": src, "alt": "", "role": "background"})
        walk(ch, base, blocks, seen_imgs)
        # bare text directly inside a widget container (no <p>)
        if n in ("div", "span") and ("elementor-widget-container" in cls) and not ch.find(True):
            t = text(ch)
            if t:
                blocks.append({"type": "paragraph", "text": t})


def menu_tree(soup):
    nav = soup.select_one("nav.sc_layouts_menu_nav, ul.sc_layouts_menu_nav, nav .menu, ul#menu_main") or soup.find("nav")
    ul = nav if nav and nav.name == "ul" else (nav.find("ul") if nav else None)

    def items(u):
        out = []
        for li in u.find_all("li", recursive=False):
            a = li.find("a", recursive=False) or li.find("a")
            if not a:
                continue
            sub = li.find("ul", recursive=False)
            label = text(a.find("span") or a) if a else ""
            out.append({"label": label, "href": a.get("href"), "children": items(sub) if sub else []})
        return out
    return items(ul) if ul else []


def to_md(rec):
    lines = [f"# {rec['h1'] or rec['title']}", "", f"> URL: {rec['url']}  ", f"> Title: {rec['title']}  ",
             f"> Meta description: {rec['meta_description']}", ""]
    for b in rec["blocks"]:
        t = b["type"]
        if t == "heading":
            lines += ["#" * min(b["level"] + 1, 6) + " " + b["text"], ""]
        elif t == "paragraph":
            lines += [b["text"], ""]
        elif t == "list":
            lines += [("1. " if b["ordered"] else "- ") + i for i in b["items"]] + [""]
        elif t == "image":
            lines += [f"![{b.get('alt','')}]({b['src']})", ""]
        elif t == "button":
            lines += [f"[{b['text']}]({b['href']})", ""]
        elif t == "table":
            for r in b["rows"]:
                lines.append("| " + " | ".join(r) + " |")
            lines.append("")
        elif t in ("video", "embed"):
            lines += [f"[{t}: {b.get('src')}]", ""]
        elif t == "form":
            lines += [f"[form fields: {', '.join(b['fields'])}]", ""]
    return "\n".join(lines)


def main():
    OUT.mkdir(parents=True, exist_ok=True)
    (OUT / "_site").mkdir(exist_ok=True)
    pages = [json.loads(l) for l in open(INV / "pages.jsonl")]
    rest_by_link = {}
    for t in ("pages", "cpt_portfolio", "cpt_services", "cpt_testimonials", "cpt_team", "cpt_layouts", "adp-popup"):
        for it in json.loads((ROOT / f"raw/rest/{t}.json").read_text()):
            rest_by_link[it["link"]] = (t, it)
    n = 0
    menus_done = set()
    for p in pages:
        if p.get("status") != 200 or not p.get("html_file"):
            continue
        u = p["url"]
        path = urlparse(u).path
        seg = path.strip("/").split("/")
        lang = seg[0] if seg and seg[0] in LANGS else "ro"
        ro_path = "/" + "/".join(seg[1:]) + "/" if lang != "ro" else path
        ro_path = ro_path.replace("//", "/")
        soup = BeautifulSoup((ROOT / p["html_file"]).read_text(encoding="utf-8"), "lxml")
        if lang not in menus_done:
            (OUT / "_site" / f"menu.{lang}.json").write_text(json.dumps(menu_tree(soup), ensure_ascii=False, indent=1))
            foot = soup.select_one('[data-elementor-id="31017"]')
            bar = soup.select_one('[data-elementor-id="4509"]')
            (OUT / "_site" / f"footer.{lang}.txt").write_text((foot.get_text("\n", strip=True) if foot else "") + "\n\n---panel-bar---\n" + (bar.get_text("\n", strip=True) if bar else ""))
            menus_done.add(lang)
        main_el = soup.find(attrs={"data-elementor-type": re.compile("wp-page|wp-post|single")}) \
            or soup.select_one(".page_content_wrap .content") or soup.select_one(".page_content_wrap")
        blocks, seen = [], set()
        if main_el:
            walk(main_el, u, blocks, seen)
        # dedupe consecutive duplicate paragraphs (Elementor responsive duplicates)
        clean = []
        for b in blocks:
            if clean and b == clean[-1]:
                continue
            clean.append(b)
        h1 = next((h["text"] for h in p.get("headings", []) if h["h"] == "h1"), "")
        rtype, rit = rest_by_link.get("https://ferestrepartner.ro" + ro_path, (None, None))
        rec = {"url": u, "lang": lang, "ro_equivalent": "https://ferestrepartner.ro" + ro_path,
               "wp_type": rtype, "wp_id": rit["id"] if rit else None, "wp_parent": rit.get("parent") if rit else None,
               "title": p.get("title", ""), "meta_description": p.get("meta_description", ""),
               "canonical": p.get("canonical", ""), "og": p.get("og", {}), "h1": h1,
               "word_count": sum(len((b.get("text") or " ".join(b.get("items", []))).split()) for b in clean),
               "blocks": clean,
               "images": sorted({b["src"] for b in clean if b["type"] == "image"}),
               "videos": [b.get("src") for b in clean if b["type"] in ("video", "embed") and b.get("src")]}
        rel = Path(lang) / (path.strip("/").split("/", 1)[1] if lang != "ro" and "/" in path.strip("/") else ("" if lang != "ro" else path.strip("/")))
        target = OUT / rel
        target.mkdir(parents=True, exist_ok=True)
        (target / "page.json").write_text(json.dumps(rec, ensure_ascii=False, indent=1))
        (target / "page.md").write_text(to_md(rec))
        n += 1
    print("pages extracted:", n)


if __name__ == "__main__":
    main()
