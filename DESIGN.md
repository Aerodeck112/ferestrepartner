# DESIGN — Ferestre Partner 2.0 · Design System v0.1 (Faza 4)

## Subiect, public, rol
- **Subiect:** tâmplărie PVC și aluminiu premium, sticlă, umbrire — produse care încadrează lumina în arhitectură.
- **Public:** proprietari de case premium din Mureș/Transilvania, arhitecți, constructori, dezvoltatori, parteneri externi.
- **Rolul site-ului:** să demonstreze precizia și calitatea execuției (proiecte reale, detalii tehnice) și să transforme
  interesul într-o cerere de ofertă calificată.

## Ideea centrală: „profilul”
Totul pornește din **secțiunea unui profil de fereastră**: un toc (cadru exterior), o cercevea (cadru interior), o garnitură
și sticla dintre ele. Ramele duble, grosimile diferite de linie și „fereastra care se deschide” sunt vocabularul vizual
— nu ornamente generice. **Momentul memorabil:** sliderul principal, păstrat ca pe site-ul vechi, și fereastra care se deschide pe cardurile de portofoliu.
Restul paginii e liniștit, disciplinat, cu mult aer.

## Culoare (5 valori de bază)

| Token | Hex | Rol | De unde vine |
|---|---|---|---|
| `--c-anthracite` | `#383E42` | text principal, rame, fundal secțiuni închise | RAL 7016 — culoarea-standard a tâmplăriei moderne |
| `--c-float` | `#EEF2F1` | fundal principal al paginii | tenta rece a sticlei float privită pe muchie |
| `--c-pvc` | `#FBFBFA` | suprafețe (formulare, panouri) | profil PVC alb |
| `--c-alu` | `#868E93` | text secundar, linii fine, stări inactive | aluminiu natural anodizat |
| `--c-partner` | `#C4161C` | **doar** acțiunea principală și linia de „garnitură” activă | roșul din logo |
| `--c-glass-edge` | `#A9C2BC` | accent rar (focus, selecție) | verdele muchiei de sticlă |

Reguli: roșul apare cel mult o dată pe ecran ca suprafață (butonul principal). Fără gradiente decorative.
Contrast verificat: anthracite pe float 10,1:1 · alu pe float 3,1:1 (doar text ≥ 18px sau decorativ) · alb pe partner 5,6:1.

## Tipografie
- **Familie unică: „FP Sans” = Mona Sans (OFL), variabilă `wght` + `wdth` 75–125, drept și italic** — aleasă la cererea
  clientului (2026-12-08) să semene cu logo-ul: „PARTNER” e un grotesk gros înclinat, „FERESTRE” e lat, sloganul e
  condensat înclinat. Self-hosted woff2, subset Latin + diacritice RO/HU/FR/PL, redenumită (cerința OFL pentru versiuni
  modificate cu „Reserved Font Name”); ~90 KB + ~11 KB pe stil. Chirilica (BG) cade pe Golos Text.
- Roluri: **titluri h1/h2 = vocea „PARTNER”** (italic, wght 800–860, wdth 100); **h3/h4 și textul curent drepte**
  (wght 650–680 / 400); **date scurte (telefon, cifre, coloane footer) = vocea „FERESTRE”** (drept, wdth 112–125).
- Scară (raport 1,25, bază 17px): 13 · 15 · 17 · 21 · 27 · 33 · 42 · 52 · 66 · 82px (`clamp()` între mobil și desktop).
- Line-height: text 1,6 · titluri 1,05–1,15. Lungime rând ≤ 70 de caractere.
- Interzis: cuvinte izolate colorate/italic în titluri, etichete ALL CAPS, „eyebrow” deasupra fiecărui titlu.
- Cifre tabelare (`font-variant-numeric: tabular-nums`) pentru valori tehnice (Uw, dB, mm).

## Spațiu și grilă
- Unitate de bază **8px**; spații: 4 · 8 · 12 · 16 · 24 · 32 · 48 · 64 · 96 · 128 · 160.
- Grilă 12 coloane, container max 1360px, gutter 24px (desktop) / 16px (mobil). Conținut **aliniat la stânga**,
  compoziții asimetrice (text pe 5 coloane, imagine pe 7).
- Breakpoint-uri: 480 · 768 · 1024 · 1280 · 1600.

## Forme
- **Rază 2px** la controale (ca muchia unui profil), 0 la imagini și secțiuni. Fără carduri rotunjite.
- **Rama dublă** (componenta `frame`): linie exterioară 1px `alu` + linie interioară 1px la 6px distanță —
  folosită doar pentru elemente „deschizibile” (carduri proiect, configurator, elemente cerute în ofertă).
- Umbre: una singură, `0 1px 0 rgba(56,62,66,.12), 0 18px 40px -24px rgba(56,62,66,.35)` — umbra unei ferestre pe glaf.

## Mișcare
- Un singur moment orchestrat per pagină: **deschiderea ferestrei** (`transform: perspective() rotateY()` pe două
  cercevele, 700ms, `cubic-bezier(.2,.7,.1,1)`).
- Interacțiuni ca răspuns la acțiuni: deschidere galerie, pași formular, adăugare element în configurator.
- `prefers-reduced-motion: reduce` → fără rotații; cercevelele se estompează (opacity) în 0ms.
- Doar `transform` și `opacity` (fără animații de layout) → CLS 0.

## Componente (v0.1)
`button` (primar roșu / secundar contur anthracite / text) · `link` · `frame` · `window-card` (portofoliu) · `gallery`
(lightbox accesibil, swipe, tastatură) · `filter-bar` · `breadcrumbs` · `spec-table` · `field` / `select` / `upload` ·
`stepper` · `mega-menu` · `notice` · `footer`.

## Portofoliu — „fereastra” (specificație)
- Cardul = o fereastră cu **două cercevele închise**: stânga **denumirea lucrării**, dreapta **categoria** + nr. fotografii.
  În spatele lor: fotografia principală.
- Hover/focus (desktop): cercevelele se rotesc spre exterior (stânga −62°, dreapta +62°) și dezvăluie fotografia.
  Pe touch: prima atingere nu e necesară — cardul arată direct o fâșie de fotografie între cercevele întredeschise (12°).
- Click/Enter: se deschide galeria cu **toate** fotografiile (navigare săgeți/tastatură/swipe, contor, miniaturi,
  închidere Esc, focus capturat, `aria-modal`).
- Filtre pe categorii (Rezidențial / Comercial / Industrial + categoriile adăugate de admin).
- Fiecare proiect are și pagină proprie indexabilă `/portofoliu/<slug>/` (SEO), cardul rămâne vizualizarea rapidă.

## Ce am respins (și de ce)
- Fundal crem + serif + accent teracotă: generic și fără legătură cu materialele produsului.
- Negru total cu un singur accent strident: prea agresiv pentru „eleganță și durabilitate”.
- Carduri rotunjite cu umbră difuză pe toate secțiunile: aspect de șablon SaaS.
- Două fonturi (serif editorial + sans): lățimea variabilă a unui singur font dă suficient contrast și e mai coerentă.
- Archivo expanded, subțire (v0.1): clientul a respins-o — nu semăna cu logo-ul. Roboto Flex: prea grea (250 KB+) și prea „display”.

## Mișcare (v0.2 — clientul a cerut „multe animații”)
Regula: doar `transform` și `opacity` (fără CLS), nimic ascuns dacă JS lipsește, totul oprit la `prefers-reduced-motion`.
Conținutul vizibil la încărcare nu este ascuns/re-afișat (LCP neafectat); doar ce începe sub fold primește reveal.

| Unde | Ce se întâmplă |
|---|---|
| Hero | sliderul site-ului vechi, refăcut (vezi rândul următor); `h1` = deviza firmei, ascuns vizual |
| Slider hero | **identic cu sliderul de pe WordPress** (Slider Revolution „slider-1”), fără pluginul comercial. Fotografia apare treptat (1000 ms) și face zoom 100→110 % în 10 s. Titlul este Bebas Neue 140/120 px (grila 1920); literele urcă de la +20 % cu rotație de 5°, câte 1200 ms, la 30 ms una după alta, începând de la 390 ms. Butonul alb (Bebas 18 px, înalt de 54 px, umbră 0 8 26) urcă 30 px de la 970 ms. Bara verticală de 2 px, la 76 px de margine (albă, cu umplere #ffce53), este și ceasul. Numerele 01/02 sunt rotite pe bară. Facebook și Instagram stânga-jos, „Glisează în jos” cu săgeată care oscilează dreapta-jos. Grilele 1920×980, 1440×750, 778×680 și 480×600 se scalează cu ecranul (`--u` = un pixel al grilei). Pauza: la focus din tastatură, la butonul de pauză (vizibil la focus), la tab ascuns, la slider ieșit din ecran și la `prefers-reduced-motion`. Swipe cu degetul sau cu mouse-ul, săgeți la tastatură. Slide-urile 2..n sunt `<template>` (LCP neafectat). |
| Header | devine compact și primește umbră la scroll; se ascunde la scroll în jos, revine la scroll în sus; bară roșie de progres a lecturii |
| Meniu | subliniere roșie care crește din centru; mega-meniul coboară scurt |
| Marquee | familiile de produse defilează lent sub hero (pauză la hover) |
| Secțiuni | titlurile H2 urcă cuvânt cu cuvânt din mască; blocurile apar cu decalaj; imaginile categoriilor se descoperă de sus în jos |
| Portofoliu | la intrarea în ecran fiecare fereastră se întredeschide și se închide (invitație la click), în cascadă; la hover se deschide complet și se ridică |
| Proces | linia fiecărui pas se trasează în ordine |
| Butoane / linkuri | fundal roșu închis care mătură de la stânga; sublinierea linkurilor se retrage, săgeata înaintează |
| Suprafețe închise | o lumină discretă urmărește cursorul („lumina prin sticlă”) — doar desktop |
| Galerie | fundal care se estompează, fotografia intră cu zoom scurt |
| Navigare între pagini | cross-fade nativ (View Transitions), header-ul rămâne fix |

## Configurator — schița elementului

- Schiță tehnică, nu randare: ramă în gri închis, geam albastru deschis, cote în mm sub și lângă desen.
- Simboluri DIN 1356: vârful triunghiului arată partea balamalelor (mânerul e pe latura opusă); rabatul = triunghi cu
  vârful jos (balamale jos); oscilobatant = ambele (rabatul punctat); culisant = săgeată; fix = „F”; pliant = zigzag; pivotant = ax punctat.
- Click pe un canat din schiță schimbă deschiderea (aceeași acțiune ca lista de sub schiță — lista rămâne pentru tastatură).
- Elementele terminate se strâng într-un rând cu mini-schiță + descriere; un singur element deschis la un moment dat.
- Culorile sunt mostre (nu fotografii), cu numele scris lângă titlu; „Altă culoare RAL” și „Nu știu” sunt opțiuni egale.

## Antet, gama de produse, conținut (v0.3)
- **Antet**: o bandă antracit (2,375rem) cu locul, programul, telefonul, e-mailul, rețelele și limba. Dedesubt, bara
  albă cu logo SVG (172px, 136px după derulare), meniul și „Solicită ofertă”. Antetul e `sticky` cu
  `top: -var(--topbar-h)`: banda iese din ecran la derulare, bara rămâne. Sub 1100px meniul devine panou. Sub 560px
  banda arată doar telefonul și limba.
- **Gama de produse** (prima pagină): 8 plăci pe 4 coloane (2 pe tabletă și telefon), separate de linii de 1px.
  Fiecare placă are o iconiță SVG desenată cu linie de 1,7, în roșu Partner, apoi titlul și „Vezi produsele”. La
  trecerea mouse-ului apare o bară roșie de 3px jos.
- **Conținut** (`App\Support\BlockLayout`): blocurile importate se grupează în:
  - *carduri*: titlu + buton, cu poză;
  - *rânduri*: text + o poză, pe două coloane, cu poza fixă la derulare;
  - *avantaje*: pictogramă + text scurt;
  - *galerii*: ≥2 poze, cu legendă. Seturile de ≥5 poze verticale folosesc coloane înguste pe fundal alb; 2–4 poze
    verticale primesc coloane late, în format 3:4.
  - *text*: restul.

  Liniile de text sunt de cel mult 68–72 de caractere. Pozele nu se măresc peste dimensiunea lor.
- **Mișcare la derulare**: 520–620ms (până acum circa 1s), decalaj de 60ms, pornire cu 6% înainte ca elementul să intre
  în ecran.

