"""Old WordPress site (migration archive) vs new platform (local server on fp_dev).

1. every old URL answers as planned (200 / 301 to the mapped target / 410)
2. every real page: the old text segments are present in the new page's <main>
3. every image of a real page is in the new page (same file content: sha256 of the old file vs the media used in the blocks)

Usage: python3 -I tools/08_parity_audit.py result.json   (env FP_BASE=http://127.0.0.1:8000, FP_DB=fp_dev)
"""
import csv, json, os, re, sys, subprocess, unicodedata, urllib.request, urllib.error
from html.parser import HTMLParser
from urllib.parse import urlparse

MIG = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
BASE = os.environ.get('FP_BASE', 'http://127.0.0.1:8000')
DB = os.environ.get('FP_DB', 'fp_dev')
OUT = sys.argv[1]


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None


opener = urllib.request.build_opener(NoRedirect)


def get(path):
    try:
        r = opener.open(BASE + path, timeout=60)
        return r.status, None, r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get('Location'), e.read().decode('utf-8', 'replace') if e.code >= 400 else ''


def follow(path, n=6):
    chain = []
    for _ in range(n):
        code, loc, body = get(path)
        chain.append((code, path))
        if code in (301, 302, 307, 308) and loc:
            path = urlparse(loc).path + (('?' + urlparse(loc).query) if urlparse(loc).query else '')
            continue
        return code, path, body, chain
    return code, path, body, chain


class Main(HTMLParser):
    def __init__(self):
        super().__init__()
        self.depth = 0
        self.skip = 0
        self.text = []
        self.imgs = []

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'main':
            self.depth += 1
        if tag in ('script', 'style', 'noscript', 'template'):
            self.skip += 1
        if self.depth and tag == 'img':
            self.imgs.append(a.get('src', ''))
        if self.depth and tag in ('p', 'li', 'h1', 'h2', 'h3', 'h4', 'td', 'th', 'br', 'div', 'a', 'dt', 'dd', 'figcaption', 'summary'):
            self.text.append(' ')

    def handle_endtag(self, tag):
        if tag == 'main':
            self.depth -= 1
        if tag in ('script', 'style', 'noscript', 'template'):
            self.skip -= 1

    def handle_data(self, d):
        if self.depth and not self.skip:
            self.text.append(d)


def norm(s):
    s = unicodedata.normalize('NFKD', s.replace('ş', 's').replace('ţ', 't').replace('Ş', 'S').replace('Ţ', 'T'))
    s = ''.join(c for c in s if not unicodedata.combining(c)).lower()
    s = re.sub(r'[^a-z0-9а-я]+', ' ', s)
    return ' '.join(s.split())


def segments(blocks):
    out = []
    for b in blocks:
        t = b.get('type')
        if t in ('paragraph', 'heading'):
            out.append((t, b.get('text', '')))
        elif t == 'list':
            for i in b.get('items', []):
                out.append(('list', i if isinstance(i, str) else json.dumps(i, ensure_ascii=False)))
        elif t == 'table':
            for row in b.get('rows', []):
                out.append(('table', ' '.join(map(str, row))))
        elif t == 'button':
            out.append(('button', b.get('text', '')))
    return out


aliases = {}
for r in csv.DictReader(open(MIG + '/inventory/asset-aliases.csv')):
    aliases[r['variant_url']] = r['original_url']


shas = {r['url']: r['sha256'] for r in csv.DictReader(open(MIG + '/inventory/media-inventory.csv')) if r['sha256']}


def original(u):
    u = u.split('?')[0]
    u = aliases.get(u, u)
    return shas.get(u) or shas.get(u.replace('://www.', '://')) or u


# media used by each new page translation (DB)
q = "select p.locale, p.path, p.blocks from page_translations p join pages g on g.id=p.page_id where g.deleted_at is null"
rows = subprocess.run(['mysql', '-N', '-B', '--raw', '-e', q, DB], capture_output=True, text=True).stdout.splitlines()
media = dict(l.split('\t', 1) for l in subprocess.run(['mysql', '-N', '-B', '-e', 'select id, coalesce(sha256, legacy_url, "") from media', DB], capture_output=True, text=True).stdout.splitlines())
new_media = {}
for line in rows:
    loc, path, blocks = line.split('\t', 2)
    ids = re.findall(r'"media_id":\s*"?(\d+)', blocks or '')
    new_media[(loc, path)] = {media.get(i, '') for i in ids}

umap = list(csv.DictReader(open(MIG + '/inventory/url-map.csv')))
inv = {r['url']: r for r in csv.DictReader(open(MIG + '/inventory/content-inventory.csv'))}

status_issues, text_issues, img_issues, summary = [], [], [], []
for r in umap:
    old = urlparse(r['old_url']).path or '/'
    act = r['action']
    code, final, body, chain = follow(old)
    first = chain[0][0]
    if act == 'keep-200':
        if code != 200:
            status_issues.append((old, act, f'{chain}'))
            continue
    elif act == '301':
        target = urlparse(r['new_url']).path or '/'
        tcode, tfinal, _, _ = follow(target)
        if first not in (301, 308) or final != tfinal or code != 200:
            status_issues.append((old, act, f'expected → {target} ({tfinal}); got {chain}'))
        continue
    elif act in ('410', '404'):
        if first != int(act) and not (act == '404' and first == 410):
            status_issues.append((old, act, f'got {chain}'))
        continue

    # real page: text + images
    if r['class'] not in ('real', 'legal', 'system'):
        continue
    ir = inv.get(r['old_url'])
    if not ir or not ir['content_file']:
        continue
    page = json.load(open(MIG + '/' + ir['content_file']))
    m = Main()
    m.feed(body)
    new_text = norm(' '.join(m.text))
    segs = [(t, s) for t, s in segments(page['blocks']) if len(norm(s).split()) >= 3]
    missing = [(t, s) for t, s in segs if norm(s) not in new_text]
    # tolerate segments split across blocks: check by 8-word windows
    really = []
    for t, s in missing:
        w = norm(s).split()
        wins = [' '.join(w[i:i + 6]) for i in range(0, max(1, len(w) - 5), 3)]
        hit = sum(1 for x in wins if x in new_text)
        if hit / len(wins) < 0.8:
            really.append((t, s, round(hit / len(wins), 2)))
    old_words = sum(len(norm(s).split()) for _, s in segs)
    miss_words = sum(len(norm(s).split()) for _, s, _ in really)
    lang = r['lang']
    # images
    old_imgs = {original(i['src'] if isinstance(i, dict) else i) for i in page.get('images', [])}
    old_imgs |= {original(b.get('src', '')) for b in page['blocks'] if b.get('type') == 'image'}
    old_imgs.discard('')
    new_path = final.strip('/')
    if lang != 'ro' and new_path.startswith(lang + '/'):
        new_path = new_path[len(lang) + 1:]
    elif lang != 'ro' and new_path == lang:
        new_path = ''
    nm = new_media.get((lang, new_path), None)
    lost = sorted(old_imgs - (nm or set())) if nm is not None else ['(pagina negăsită în DB: %s)' % new_path]
    summary.append((lang, old, final, old_words, miss_words, len(old_imgs), len(lost)))
    if really:
        text_issues.append((lang, old, final, old_words, miss_words, really))
    if lost:
        img_issues.append((lang, old, final, lost))

json.dump({'status': status_issues, 'text': text_issues, 'img': img_issues, 'summary': summary}, open(OUT, 'w'), ensure_ascii=False, indent=1)
print('urls', len(umap), 'status issues', len(status_issues), 'pages', len(summary), 'text issues', len(text_issues), 'img issues', len(img_issues))
print('missing words total', sum(x[4] for x in summary), 'of', sum(x[3] for x in summary))
print('lost images total', sum(x[6] for x in summary), 'of', sum(x[5] for x in summary))
