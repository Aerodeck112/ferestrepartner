# TASKS

Legendă: [x] făcut · [ ] de făcut · [!] blocat (motivul în paranteză)

## Faza 1 – Audit și salvare WordPress
- [x] Export REST, crawl recursiv (713 URL-uri), media originale (737 fișiere), meniu/footer/date firmă
- [x] Identificare demo-ul temei vs. conținut real
- [x] ~~Lead-uri existente~~ — anulat: clientul nu le dorește
- [!] Logo vectorial (de la client; se folosește PNG-ul actual)

## Faza 2 – Inventar și URL mapping
- [x] Conținut curat, inventare, url-map, redirect-map (324 × 301, 128 × 410), seo-baseline, broken-links
- [x] Extragere portofoliu din galeriile Elementor (`07_portfolio.py` → 21 lucrări, 144 fotografii)
- [ ] Comparare cu paginile indexate din Search Console (necesită acces GSC)

## Faza 3 – Arhitectură
- [x] Decizii principale (ARCHITECTURE.md)
- [x] Model de date: limbi, setări, media, pagini, categorii (nested set), redirect-uri, portofoliu, roluri/permisiuni
- [ ] Model de date: CRM, configurator, SEO local, marketing, AI, BI

## Faza 4 – Design system
- [x] Tokens, tipografie (Archivo variabil + Golos pentru chirilică), grilă, componente de bază
- [x] Cardul-fereastră pentru portofoliu + lightbox accesibil
- [x] Strat de animații (reveal la scroll, cuvinte în titluri, ferestre care „se întredeschid”, header inteligent,
      bară de progres, marquee, lumină pe suprafețele închise, tranziții între pagini) — reduced-motion respectat
- [ ] Iconografie proprie (SVG) pentru categorii/beneficii

## Faza 5 – Nucleu
- [x] Laravel 12 + Filament 4, multilingv cu prefix, hreflang, canonical, robots (staging = noindex)
- [x] MediaService (dedup sha256, WebP + AVIF când serverul suportă, srcset)
- [x] Redirect Manager (middleware, contor accesări, 410 localizat) + slash final canonic
- [x] Headere de securitate + CSP cu nonce (global)
- [ ] Generare variante media în coadă (acum sincron la salvare)
- [ ] Page cache HTML + invalidare la publicare

## Faza 6 – Import
- [x] `fp:import-legacy` (pagini, meniu, portofoliu, redirect-uri, media)
- [ ] Publicarea paginilor Cortizo când există conținut

## Faza 7 – Admin
- [x] Lucrări efectuate: upload multiplu cu reordonare (prima = copertă), categorie, texte pe limbi, stare, „de verificat”
- [x] Categorii lucrări, Redirecționări; culori de brand; politici pe permisiuni
- [ ] Pagini (editor de blocuri), Meniu, Setări firmă, Bibliotecă media (alt text pe limbi), Utilizatori, 2FA

## Faza 8 – Frontend
- [x] Acasă, pagină generică cu subnavigație, Portofoliu, pagină proiect cu galerie, 404, 410, sitemap.xml, robots.txt
- [ ] Contact + Solicită ofertă (formulare reale) — Faza 9
- [ ] Cookie consent GDPR

## Fazele 9–17
- [ ] vezi brief §35 — se detaliază la începutul fiecărei faze
