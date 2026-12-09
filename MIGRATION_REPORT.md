# MIGRATION_REPORT — ferestrepartner.ro (WordPress) → Ferestre Partner 2.0

Audit date: **2026-12-08** · Source: `https://ferestrepartner.ro` (WordPress 7.1.5, theme Gable/ThemeREX + Elementor 4.4.2,
Slider Revolution 6.8.1, plugin `vitim-ferestre-multilingv` 2.3.0, ShortPixel Adaptive Images CDN, LiteSpeed Cache).
Method: read-only access to **public** sources (WP REST API, XML sitemaps, recursive HTML crawl). No cPanel / wp-admin /
database access was used (not available). Production was **not** modified.

Status: **FAZA 1 + FAZA 2 complete for everything publicly reachable.** Items that require cPanel/DB access are listed
under “Resurse indisponibile” and the import mechanism is prepared for them.

---

## 1. Cifre cheie

| Indicator | Valoare |
|---|---|
| URL-uri descoperite (sitemap + REST + crawl recursiv, toate limbile) | **713** |
| Pagini HTML 200 OK arhivate | **650** |
| Pagini **reale** (conținut Ferestre Partner) per limbă | **65** (60 conținut + 3 sistem + 2 juridice) |
| Limbi existente | **RO, EN, FR, HU** (65 pagini reale în fiecare) · **DE: inexistent (404)** |
| Traduceri reale (pagini × limbi non-RO) | **195** (65 × EN/FR/HU) |
| Categorii/subcategorii de produse (ierarhie pagini WP) | **8 categorii de nivel 1, max. 4 niveluri** (vezi §4) |
| Pagini-produs / sistem (frunze în meniu) | **41** (+3 pagini Cortizo goale, în afara meniului) |
| Proiecte portofoliu **reale** | **1** (Adial – Industrial, 4 fotografii) + ~425 fotografii reale în galerii |
| Itemi demo ai temei (lorem ipsum) | 34 portfolio · 22 services · 10 testimonials · 3 team · 3 popups · 7 layouts |
| Fișiere media descărcate (originale) | **737** OK din 752 referite · **398,7 MB** |
| — folosite pe pagini reale | **510** (verificat: 452/452 imagini din conținutul real există local) |
| — folosite doar de demo | 52 · nefolosite: 190 |
| Documente PDF / cataloage / fișe tehnice | **0 pe site** (nu există niciun PDF public) |
| Videoclipuri | 0 reale (2 Vimeo demo ThemeREX + 1 mp4 Pexels demo) |
| Linkuri interne rupte pe site-ul vechi | 63 URL-uri 404 (inclusiv `/shop/` legat din 155 de pagini) |
| Redirect map | **324 × 301** individuale · **128 × 410** (demo) · 0 redirecționări către homepage |

## 2. Ce a fost salvat (și unde)

Arhiva de migrare este separată de platforma publică: `migration/` (nu se deployează).

| Resursă | Fișier / director |
|---|---|
| Export REST complet (pages, media, cpt_*, taxonomii, users publici, types) | `migration/raw/rest/*.json` |
| Sitemap-uri originale | `migration/raw/sitemaps/` |
| HTML original pentru fiecare URL (toate limbile) | `migration/raw/html/<cale>/index.html` |
| Conținut curat, ordonat, pe blocuri (heading/paragraf/listă/tabel/imagine/buton/video/formular) | `migration/content/<lang>/<cale>/page.json` + `page.md` |
| Meniul principal (arbore complet), per limbă | `migration/content/_site/menu.<lang>.json` |
| Footer + bara de contact, per limbă | `migration/content/_site/footer.<lang>.txt` |
| Imagini/media în rezoluția originală (structura `wp-content/uploads/AAAA/LL/` păstrată) | `migration/assets/wp-content/uploads/` |
| Imagini terțe folosite pe pagini (drepturi de confirmat) | `migration/assets/_external/` (8 fișiere: fereastra-adf.ro, west-concept.ro) |
| CSS/JS/fonturi temă (doar referință de brand, nu se refolosesc) | `migration/assets/_theme/` |
| Inventar conținut (713 rânduri, clasificat) | `migration/inventory/content-inventory.csv` |
| Inventar media (sha256, dimensiuni, alt, utilizare, drepturi) | `migration/inventory/media-inventory.csv` |
| Variantă → original (11.163 alias-uri de dimensiuni WP) | `migration/inventory/asset-aliases.csv` |
| Hartă URL vechi → nou (toate cele 713) | `migration/inventory/url-map.csv` |
| Redirect map pentru Redirect Manager (301/410) | `migration/inventory/redirect-map.csv` |
| Baseline SEO (title, description, canonical, robots, hreflang, H1, OG, JSON-LD) | `migration/inventory/seo-baseline.csv` |
| Linkuri rupte + pagini sursă | `migration/inventory/broken-links.csv` |
| Date firmă verificate (de pe site) | `migration/inventory/site-facts.json` |
| Date brute crawl (linkuri interne/externe, asset-uri per pagină) | `migration/inventory/pages.jsonl` |
| Scripturile de migrare (reproductibile, ordine 01→06) | `migration/tools/` |

Integritate: fiecare fișier descărcat are `sha256` + dimensiune în `media-inventory.csv`; toate imaginile raster au fost
deschise cu Pillow (0 fișiere corupte). Fiecare imagine din conținutul real a fost verificată că există local (452/452).
Nu există hotlink-uri: URL-urile ShortPixel CDN (`cdn.shortpixel.ai/spai/...`) au fost rescrise la origine și descărcate.

## 3. Date de firmă confirmate pe site

PARTNER ALU PLAST SRL · CUI RO15150197 · J2003000045266 · fondată 2003 · Str. Livezeni nr. 4/A2, Târgu Mureș ·
+40 744 201 848 · office@ferestrepartner.ro · Luni–Vineri 08:00–16:00 · Facebook `/FerestrePartner` ·
Instagram `/ferestrepartner/` · Google review link `g.page/r/CelrSF0UbisZEBE/review`.
Logo: doar PNG 320×160 (`logo-320px-1.png`, gri închis + roșu, tagline „Eleganță și durabilitate”). **Nu există logo vectorial.**

## 4. Structura reală a site-ului (din meniul principal — sursa de adevăr)

```
Acasă
Produse și Servicii                         /produse-si-servicii/
├─ Tâmplărie din PVC                        /tamplarie-din-pvc/
│  ├─ Ferestre                              /tamplarie-din-pvc/ferestre/
│  │  ├─ Salamander greenEvolution76 · bluEvolution 82 · bluEvolution 82 ALU · bluEvolution 92 · Greta
│  │  └─ Culori · Feronerie ferestre · Sticlă (3.253 cuvinte!) · Forme neregulate
│  ├─ Uși rezidențiale                      /tamplarie-din-pvc/usi-rezidentiale/
│  └─ Uși culisante → Osciloculisante · Culisante în plan · Culisante cu ridicare (HST)
├─ Tâmplărie Aluminiu                       /tamplarie-aluminiu/
│  ├─ Uși pivotante din aluminiu            /usi-pivotante-din-aluminiu/            (URL în afara ierarhiei)
│  ├─ Ferestre din aluminiu
│  │  ├─ Ferestre tip ghilotină             /ferestre-tip-ghilotina/                (URL în afara ierarhiei)
│  │  ├─ Sistem Aluprof → MB79 SI · MB86N SI
│  │  ├─ Sistem Reynaers → CS77 · SlimLine 38 · MasterLine 8
│  │  └─ Sistem Cortizo → 70 Industrial · COR60          ⚠ NU apare în meniu, pagini goale (0 cuvinte)
│  ├─ Uși coplanare din aluminiu
│  ├─ Uși culisante din aluminiu → Aluprof MB77HS · Reynaers MasterPatio  (URL-uri sub /usi-culisante-de-aluminiu/)
│  │                                         · Cortizo 4200 cu barieră termică   ⚠ pagină goală, nu e în meniu
│  └─ Uși armonice
├─ Sisteme umbrire → Pergole bioclimatice · Rulouri · Obloane aluminiu · Raffstore · Jaluzele interioare (/jaluzele-interioare/)
├─ Accesorii → Glafuri interioare · Grile ventilație · Pervaze exterior · Plase împotriva insectelor
├─ Automatizări și soluții antifoc → Uși metalice antifoc · Automatizări aerisire și desfumare · Trape electrice
├─ Compartimentări cu sticlă securizată → Balustrade · Cabine de duș · Pereți despărțitori
├─ Consultanță și proiectare
└─ Montaj
Portofoliu  /portfolio-grid/      Despre noi  /about-us/      Contact  /contact/
Solicită ofertă /solicita-oferta/ (formular 3 pași)   Politică confidențialitate · Politică cookie
```

Față de brief: structura corespunde, plus **Cortizo** (3 pagini goale, nepublicate în meniu — se păstrează ca draft,
neindexabile, până la decizia clientului).

## 5. Constatări importante (afectează migrarea)

1. **Portofoliul, „serviciile”, testimonialele și echipa din WordPress sunt demo-ul temei** (lorem ipsum, nume fictive
   „Nathan Ross”, „John Stevens”, proiecte „Plumbing services”, „Italian villa”). **Nu se migrează ca reale**; sunt arhivate,
   iar URL-urile primesc 410 sau 301 către secțiunea reală echivalentă. Portofoliul real = 1 proiect (Adial) + fotografiile
   reale din `uploads/2025/06` (WhatsApp/lucrări). **Recenzii reale: 0 pe site** → se vor prelua din Google Business Profile
   prin API sau introduse manual și aprobate.
2. **Traducerile EN/FR/HU există pentru corpul paginilor**, dar `<title>` și meta description au rămas în română pe
   majoritatea paginilor, URL-urile sunt slug-uri românești și **nu există niciun tag hreflang**. Germana nu există.
3. **SEO tehnic actual**: 0 pagini cu hreflang; JSON-LD doar pe homepage (Organization); 5/65 pagini reale fără meta
   description; 19/65 pagini reale fără exact un H1; 7 perechi de pagini duplicat; linkuri interne către `/shop/`
   (WooCommerce inexistent) pe 155 de pagini; meniul trimite la un `[gtranslate]` shortcode nerandat.
4. **Duplicate** (301 către varianta din meniu): `/ferestre/`, `/usi-culisante/`, `/usi-rezidentiale/`,
   `/request-a-quote/`, `/politica-de-confidentialitate-ferestre-partner/`, `/tamplarie-aluminiu/usi-culisante-din-aluminiu-2/`,
   `/usi-culisante-de-aluminiu/`.
5. **Nu există cataloage PDF, fișe tehnice sau videoclipuri reale** pe site. Valorile tehnice există doar în textul
   paginilor (ex. Uw = 0,75 W/m²K la Greta). Pentru comparator/catalog trebuie documentația oficială a producătorilor.
6. **Imagini terțe**: 8 imagini sunt preluate de pe `fereastra-adf.ro` și `west-concept.ro` → drepturile de utilizare
   trebuie confirmate înainte de republicare.
7. **Observații de securitate pe site-ul vechi** (informativ, nu am testat nimic activ): enumerare publică a utilizatorului
   `admin` prin `/wp-json/wp/v2/users`; endpoint `POST /wp-json/vitim/v1/command` și namespace-uri `mcp`,
   `elementor-mcp-composer` expuse public. Recomand verificarea lor de către administrator până la dezafectare.

## 6. Resurse indisponibile (necesită acces cPanel / wp-admin)

| Resursă | De ce lipsește | Mecanism pregătit |
|---|---|---|
| Export SQL WordPress | fără acces DB | importatorul (Faza 6) citește fie REST JSON (deja salvat), fie un dump SQL |
| Lead-uri / mesaje formulare existente | nu sunt publice | import CSV în CRM (Faza 9) |
| Meniuri în format WP (`/wp/v2/menus` → 401) | necesită autentificare | reconstruite din HTML (complet, toate limbile) |
| Datele Elementor (`_elementor_data`) | doar în DB | nu sunt necesare: conținutul e extras din HTML randat |
| Metadate SEO din plugin / Site Kit | doar în DB | baseline extras din HTML-ul public (`seo-baseline.csv`) |
| Date plugin traduceri `vitim-ferestre-multilingv` (dicționare) | doar în DB | traducerile randate sunt extrase per limbă |
| Fișiere `wp-content/uploads` nefolosite și nelistate în media library | nu sunt publice | listarea directorului prin cPanel → `03_download_assets.py` le preia |
| Backlink-uri, pagini indexate (Search Console) | fără acces GSC | de importat în Faza 11 |
| 15 imagini demo (`*-copyright.jpg`, `logo-2.png`) | 404 chiar pe serverul vechi | — (demo, nu sunt necesare) |
| Logo vectorial (SVG/AI/PDF) | nu există pe site | de solicitat clientului |

## 7. Plan URL (rezumat)

- 260 URL-uri reale păstrate **1:1** (RO identic; EN/FR/HU păstrate acum, slug-uri localizate în Faza 10 cu 301 individual).
- 324 redirecționări **301 individuale** (duplicate, URL-uri vechi `/ferestre/*`, `/services/accesorii/*` etc., demo cu
  echivalent real). 128 răspunsuri **410 Gone** pentru demo-ul temei fără echivalent. 0 redirecționări generice către homepage.

## 8. Rămas deschis pentru închiderea Fazei 1

- [ ] Acces cPanel / backup integral + export SQL (pentru lead-uri și fișierele nelistate).
- [ ] Logo vectorial + manual de brand (dacă există).
- [ ] Confirmare: sistemele Cortizo se mai comercializează?
- [ ] Confirmare drepturi pentru cele 8 imagini terțe.
- [ ] Documentație tehnică oficială (fișe Salamander/Aluprof/Reynaers/Cortizo) pentru catalog și comparator.

## 9. Audit de paritate înainte de lansare (2026-12-09)

Site-ul vechi (arhiva de migrare) comparat cu platforma nouă rulată local pe datele importate
(`migration/tools/08_parity_audit.py`, plus verificări separate pentru meniu, footer, SEO, portofoliu și video).

| Verificare | Rezultat |
|---|---|
| 713 adrese vechi: 252 păstrate 200, 324 cu 301 către ținta din plan, 128 cu 410, 5 cu 404/410 | ✅ 0 abateri (înainte de corecturi: 12 — paginile Cortizo dădeau 404) |
| Text: 260 pagini reale, 44.847 cuvinte | ✅ 357 cuvinte rămase diferit formulate, toate explicate mai jos (înainte: 1.385) |
| Imagini: 2.080 pe paginile reale, comparate după conținutul fișierului (sha256) | ✅ 0 pierdute |
| Meniul principal: 60 de intrări × 4 limbi | ✅ toate există în meniul nou (după corectura „Produse și servicii”) |
| Footer: telefon, e-mail, adresă, program, CUI, Reg. Com., Facebook, Instagram, recenzie Google, ANPC, slogan | ✅ toate, în toate limbile |
| SEO: titlu și descriere pe toate cele 260 de pagini | ✅ titlurile păstrate (separator „–” → „\|”); descrierile rescrise intenționat în optimizarea SEO |
| Portofoliu: 21 de lucrări cu fotografiile lor | ✅ 21/21, același număr de fotografii la fiecare, în toate limbile |
| Video (Vimeo/YouTube) pe paginile reale | ✅ 4/4 (restul de 180 de apariții Vimeo sunt în paginile demo ale temei → 301/410) |
| Documente (PDF etc.) legate din pagini | — nu există niciunul pe site-ul vechi |

Lipsuri găsite și corectate:
- Paginile Cortizo (sistem-cortizo, cortizo-70-industrial, cortizo-cor60 × 4 limbi) răspundeau 404, fiindcă fuseseră
  importate ca ciorne. Acum răspund cu 302 către „Ferestre din aluminiu” până la scrierea textului
  (`fp:hide-empty-pages` tratează și ciornele venite din WordPress).
- Pagina principală pierduse prezentările de produs ale clientului (uși rezidențiale, ferestre, uși culisante,
  soluții de umbrire: text, imagine, „Descoperă modelele”) și fraza de deschidere. Sunt din nou afișate, din
  conținutul importat, cu linkurile vechi trecute prin harta de redirecționări.
- Introducerea clientului la gama de produse („Descoperă gama completă…”) înlocuiește textul generic, în toate limbile.
- „Produse și servicii” din meniu ducea doar la submeniu; pagina-hub nu mai avea link. Submeniul are acum
  „Toate produsele și serviciile”.
- Pe telefon, meniul deschis se vedea doar într-o fâșie de 80 px (efectul de blur al antetului). Corectat.

Diferențe intenționate (nu sunt pierderi):
- Contact: aceleași date (telefon, e-mail, adresă, program, ani de experiență, formular, hartă), formulate în
  textele interfeței noi; „22+” ani din pagina veche devine „23+”, calculat din anul înființării (2003).
- Solicită ofertă EN/FR/HU: pe site-ul vechi textul era netradus (în română); formularul nou e tradus.
- Etichete de buton („En savoir plus”, „Voir le projet”) înlocuite de legăturile din cardurile noi.
- Configuratorul (pagină nouă, nu exista pe site-ul vechi) e public doar în română până la aprobarea
  traducerilor titlului în Translation Manager.

