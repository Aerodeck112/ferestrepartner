# CHANGELOG

## [Unreleased]

### 2026-12-27 — Audit de securitate (scanare, verificare, reparații)
- Security: bibliotecile PHP actualizate (Laravel 12.78, Symfony, Guzzle, Filament, Livewire, Carbon, CommonMark,
  OpenSpout și altele, 44 de pachete). `composer audit`: 0 vulnerabilități cunoscute (înainte: mai multe, între care
  injecție SQL în eloquent-power-joins, încărcări de fișiere în symfony/http-foundation, Guzzle). `npm audit`: 0.
- Security: fișierele încărcate în biblioteca media (imagini, proiecte, pagini, tabletă) primesc extensia după
  conținutul real, nu după numele trimis de browser; `public/media/.htaccess` servește doar imagini, PDF și MP4
  (un fișier .html/.js pus acolo primește 403), iar un SVG deschis direct nu poate rula scripturi.
- Security: fișierele din panou (`/admin-files/...`: atașamentele clienților, CV-urile, încărcarea actualizărilor)
  refuză un cont dezactivat, chiar cu sesiunea încă deschisă; schimbarea parolei sau dezactivarea unui cont închide
  celelalte sesiuni ale lui și „ține-mă minte”.
- Security: câmpurile de urmărire din formulare (pagina formularului, utm) se păstrează doar ca text și doar ca
  pagini ale site-ului: un link `javascript:` sau spre alt site nu mai ajunge ca link în fișa clientului din CRM.
- Security: e-mailul de confirmare către vizitator nu mai copiază mesajul scris în formular și pleacă o singură
  dată pe zi către aceeași adresă (formularul nu poate fi folosit pentru a trimite mesaje în numele firmei); echipa
  primește în continuare cererea completă.
- Security: exporturile Excel/CSV (solicitări, firme, rapoarte) scriu ca text valorile care încep cu `=`, `+`, `-`, `@`
  (un nume de forma `=HYPERLINK(...)` nu mai devine formulă la deschiderea fișierului).
- Security: linkul de aprobare din e-mailul cu sugestii de prospectare trimite doar la adresa firmei sau pe domeniul
  ei; altă adresă se pune din panou. Două clicuri simultane nu mai trimit mesajul de două ori.
- Security: verificarea site-urilor firmelor (prospectare, căutarea adreselor de e-mail) refuză și adresele interne
  scrise sub formă IPv6 sau din rețele rezervate, și citește cel mult 2 MB dintr-o pagină.
- Security: installerul acceptă pentru baza de date doar nume ca în cPanel (litere, cifre, _) și refuză rândurile noi
  în câmpuri; cookie-ul de sesiune circulă doar prin https când site-ul este pe https.
- Security: codul de asociere al tabletei nu mai poate fi anulat de oricine: încercările greșite blochează adresa
  care le face, nu codul.
- Security: linkurile puse în paginile editate acceptă doar http(s), e-mail și telefon; redirecționările folosesc
  adresa site-ului, nu antetul Host trimis de vizitator; linkurile asistentului nu mai pot duce în afara site-ului
  prin `/\`.
- Changed: în timpul instalării unei actualizări, site-ul public afișează „revenim imediat” (cel mult câteva secunde),
  iar panoul rămâne accesibil; dacă o instalare se oprește la jumătate, Setări › Actualizări arată butoanele
  „Repornește site-ul public” și „Actualizează baza de date”.
- Changed: arhivele de actualizare includ bibliotecile PHP modificate când se schimbă `composer.lock`.
- Tested: arhiva 2026.12.28 instalată din panou pe o copie a site-ului (Apache, versiunea 2026.12.27 cu bibliotecile
  vechi): 4.810 fișiere înlocuite, Laravel 12.76 → 12.78, site-ul și panoul funcționale, apoi „Anulează” a pus la loc
  versiunea veche; instalată și prin extragere (ca din File Manager).
- Tested: 213 teste automate (1963 verificări), dintre care 6 noi pentru reparațiile de mai sus; local: antete de
  securitate, XSS și SQL injectat în adrese și formulare, accesul fără autentificare la panou și fișiere, conectorul
  VITIM fără cheie, API-ul tabletei, limitele de încercări, modul de mentenanță; pe Apache: fișierele sensibile
  (`.env`, `vendor/`, `storage/`, `composer.lock`, arhivele de actualizare) răspund 404, `/media` servește doar
  tipurile permise (regula e și în `public/.htaccess`, deci se aplică și unde `public/media/.htaccess` e vechi).
  Site-ul public live nu a fost atacat/scanat.

### 2026-12-26 — Actualizări instalate din panou
- Added: Setări › **Actualizări** (doar super-admin): se încarcă arhiva actualizării, panoul arată ce se schimbă
  (fișiere înlocuite, noi, șterse, modificări ale bazei de date, notele versiunii), apoi o instalează și aplică singur
  modificările bazei de date. Versiunea instalată și istoricul (cine, când, ce) apar pe pagină.
- Added: anularea ultimei actualizări: fișierele înlocuite se păstrează deoparte (ultimele 3 versiuni) și se pun la loc
  cu un buton. Tabelele noi din baza de date rămân (nu deranjează versiunea veche).
- Added: arhiva se trimite în bucăți de 1 MB, așa că limita de încărcare a serverului (2 MB) nu contează. Alternativ,
  arhiva urcată prin File Manager în `storage/app/actualizari/` apare pe pagină.
- Securitate: se instalează doar arhivele cu lista lor de fișiere și amprentele SHA-256 (`actualizare.json`); o arhivă
  deteriorată, incompletă sau cu fișiere în plus e refuzată înainte să se scrie ceva. Nu se scriu niciodată `.env`,
  `storage/`, `public/media/`, `bootstrap/cache/` sau installerul; căile din afara aplicației și legăturile simbolice
  sunt refuzate.
- Added: `php artisan fp:update-package --from=<commit>` pregătește o astfel de arhivă (pentru echipa de dezvoltare).
- Tested: 4 teste automate noi; în browser, pe o copie a site-ului: încărcare în bucăți, verificare, instalare
  (2 fișiere înlocuite, 18 noi), site-ul funcțional cu versiunea nouă, anulare cu revenire la fișierele vechi.

### 2026-12-26 — Conectarea cu panoul VITIM AI
- Added: conectorul panoului VITIM AI (ai.vitim.ro) este legat de site, cu aprobarea administratorului: un semnal orar
  cu date tehnice (versiuni, spațiu liber) și remedieri SEO pornite din panou, care completează doar ce lipsește pe o
  pagină publică (nu înlocuiesc nimic din ce scrie site-ul; nu ating panoul, tableta, linkurile personale sau paginile
  văzute de un utilizator autentificat). Comenzile sunt semnate, valabile 5 minute, acceptate o singură dată.
- Se activează doar cu `VITIM_CONNECTION_CODE` în `.env` (îl pune echipa VITIM); fără el nu face nimic.
  `VITIM_REMOTE_FIXES=false` oprește comenzile. Starea apare în Tablou de bord › Starea integrărilor.
- Nu sunt legate: trimiterea cererilor clienților către panou și asistentul de chat al panoului.
- Tested: 4 teste automate noi (semnătură, repetare, comandă necunoscută, pagini neatinse, semnalul orar).

### 2026-12-26 — Tableta de prezentare: aplicație Android blocată, gestionată din panou
- Added: aplicația Android **Ferestre Partner** pentru tableta din showroom (`android/`). Tableta rulează doar
  catalogul: fără bara de sus, fără butoanele Acasă și Recente, fără notificări, fără alte aplicații; pornește singură
  după o repornire; ecranul rămâne aprins cât timp tableta e la încărcat; actualizările Android se instalează noaptea.
  Aplicațiile instalate de cineva pe tabletă sunt oprite. Dacă pică internetul, prezentarea merge mai departe din
  memoria tabletei.
- Added: configurarea „din activare”: tableta resetată citește un cod QR din panou la primul ecran și se configurează
  singură (Wi-Fi, aplicația descărcată de pe site cu verificarea semnăturii, asocierea cu site-ul). Alternativ, cu `adb`.
- Added: în panou, tabul **Tabletă de prezentare** (sus în meniu, în locul „Conținut › Tabletă showroom”): tabletele
  și starea lor (ultimul raport, baterie, ce arată acum, versiunea aplicației, ultima eroare), comenzi (reîncarcă,
  golește memoria, repornește aplicația), redenumire, scoatere din listă, codul QR pentru o tabletă nouă, PIN-ul de
  administrare.
- Added: pe tabletă, 7 atingeri în colțul din stânga sus + PIN deschid ecranul de administrare: asociere cu site-ul,
  Wi-Fi (5 minute, apoi tableta se blochează singură la loc), reîncărcare, eliberarea tabletei.
- Added: o versiune nouă a aplicației, publicată odată cu site-ul, se instalează singură pe tabletă (verificată cu SHA-256).
- Added: documente PDF în prezentare: fiecare pagină (cel mult 20) rulează ca o imagine, întreagă pe ecran.
- Added: pe tabletă, secțiunea **Profile și culori**: sistemele de profile (Salamander, Aluprof, Reynaers) și pagina
  Culori, grupate pe PVC și aluminiu; din panou se poate alege altă selecție.
- Fixed: actele și afișele care nu au forma ecranului (de exemplu un certificat A4) nu apăreau deloc în prezentare,
  doar fundalul lor estompat. Acum se văd întregi, fără umbra de jos peste ele.
- Fixed: scripturile site-ului merg și pe tablete și telefoane cu motorul web (WebView/Chrome) mai vechi, de la Chrome 80.
- Securitate: tableta are o cheie proprie pentru site (pe server se păstrează doar amprenta ei); codul de asociere e de
  unică folosință, valabil 24 de ore și se anulează după 10 încercări greșite; PIN-ul se păstrează doar ca amprentă;
  parola Wi-Fi scrisă pentru codul QR nu se salvează. Cheia de semnare a aplicației nu este în cod.
- Tested: aplicația pe un emulator Android 11 (tabletă 2560×1800): configurare ca administrator al dispozitivului,
  asociere automată, blocare (Acasă și Recente nu ies din aplicație), comenzi din panou, PIN greșit / corect, Wi-Fi cu
  revenire după 5 minute, actualizare automată a aplicației, eliberarea tabletei. Configurarea cu cod QR la primul
  ecran **nu** a putut fi încercată aici (emulatorul nu are asistentul Google de configurare) și nici pe tableta Honor:
  se verifică la prima tabletă reală. PDF-urile, profilele și panoul: verificate în browser; 8 teste automate noi.

### 2026-12-22 — Paginile aranjate ca pe site-ul vechi: coloane, poze la mărimea lor, text îngroșat, butoane
- Fixed: cele 228 de pagini de produse și servicii (57 în română, plus EN, FR, HU) au din nou aranjarea de pe site-ul
  vechi. Am citit fiecare pagină din arhiva site-ului vechi, așa cum o afișa browserul, și am refăcut-o la fel:
  - coloanele, cu lățimile lor (de exemplu poza în stânga pe 41% și textul în dreapta pe 59%);
  - fiecare poză la mărimea pe care o avea în coloana ei: nu mai sunt poze uriașe sau prea mici;
  - pozele de fundal ale secțiunilor, care lipseau (de exemplu bărbatul la ușa cu plasă, pe Plase împotriva insectelor,
    și poza mare „evolutionDrive SF 76”, pe Uși culisante în plan). Se văd acum ca benzi late, cu textul lor pe poză;
  - textul îngroșat exact unde era, rândurile noi, textul centrat;
  - butoanele, cu textul și adresa lor;
  - galeriile cu textul de sub fiecare poză;
  - iconițele de lângă caracteristicile tehnice (Uși pivotante, Aluprof, Reynaers, Uși armonice);
  - paginile care pe site-ul vechi erau într-o coloană îngustă rămân înguste (Ferestre tip ghilotină, Jaluzele
    interioare, Pergole bioclimatice, Uși pivotante, Politicile);
  - întrebările pliabile de pe Sticlă păstrează textul îngroșat și rândurile.
- Fixed: un clic pe o poză o deschide mare, cu săgeți către celelalte poze ale paginii și închidere cu Esc. Pozele mici,
  iconițele și pozele care duc la o altă pagină nu se deschid.
- Fixed: pe paginile de politici textul îngroșat apărea ca text obișnuit.
- Fixed: Aluprof MB77HS și Reynaers MasterPatio își schimbau adresa (fără „/usi-culisante-de-aluminiu/”) când erau
  salvate în panou. Acum o păstrează pe cea de pe site-ul vechi.
- Changed: butoanele „Descoperă modelele” de pe prima pagină sunt roșii, ca pe site-ul vechi.
- Added: în editorul de pagini sunt blocurile noi: „Rând cu coloane” (lățimile în procente), „Coloana următoare”,
  „Sfârșit rând”, „Galerie”, „Poză lată (bandă)”, „Spațiu”, „Linie despărțitoare”. Paragraful și răspunsul la întrebări
  au butoane pentru îngroșat, cursiv, subliniat și link. La poză se alege lățimea (din coloană), alinierea și textul de
  sub ea.
- Added: în pagina de editare, butonul „Aranjarea de pe site-ul vechi” pune înapoi aranjarea originală a paginii
  (după confirmare; conținutul de dinainte se păstrează într-o copie pe server).
- Actualizarea pe server: la „Actualizează baza de date” se refac doar paginile care au încă textul de la instalare.
  O pagină pe care ați modificat-o în panou rămâne cum ați lăsat-o; o puteți reface cu butonul de mai sus. Conținutul
  înlocuit se salvează în `storage/app/backups/` și se poate pune înapoi cu
  `php artisan fp:legacy-layout --restore=<fișier>`.
- Nu am copiat: titlurile cu literele înalte Bebas din tema veche (rămâne fontul site-ului nou) și o poză din
  întrebările de pe Sticlă care era luată de pe site-ul altei firme.
- Verificat: 57 de pagini în română, comparate în browser cu arhiva site-ului vechi (numărul pozelor, mărimea lor,
  textul îngroșat, butoanele, înălțimea paginii); clic pe poză și navigarea în galerie; telefonul (fără defilare
  laterală); deschiderea și salvarea fără modificări în panou, pentru toate cele 57 de pagini, în toate limbile;
  actualizarea rulată pe o copie a bazei de date de la instalare (228 de pagini refăcute). 191 de teste automate (7 noi).

### 2026-12-21 — „Nu sunt robot” pe formulare, spam ușor de șters, poză nouă în popup, sensul de deschidere în configurator
- Added: caseta „Nu sunt robot” pe formularele Contact, Solicită ofertă, Configurator și Carieră. Browserul rezolvă un mic
  calcul în mai puțin de o secundă: pornește singur cât clientul completează formularul sau la bifarea casetei. Robotii
  care trimit formulare în masă nu rulează pagina, deci nu trec. Nu folosește Google, chei API sau cookie-uri. Fără
  JavaScript se cere o adunare simplă („cât fac 4 + 7?”). Fiecare verificare e valabilă pentru un singur mesaj, timp de
  2 ore. Rămân și protecțiile de dinainte: câmpul ascuns, timpul minim și limita pe IP.
- Added: mesajele care sunt aproape sigur spam (linkuri în nume sau mai multe linkuri în mesaj, alfabet chirilic sau
  asiatic, oferte SEO, crypto, casino) se salvează direct în fila „Spam”. Nu pleacă niciun e-mail, nici la birou, nici
  la expeditor, și nu se creează contact. O solicitare reală prinsă din greșeală se scoate cu „Nu e spam”.
- Added: CRM › Solicitări are două file:
  - „Solicitări”, lista de lucru, fără spam;
  - „Spam”, cu numărul mesajelor și butonul „Șterge tot spam-ul”: definitiv pentru administratori, în coș pentru restul
    echipei.
  Pe fiecare rând și în pagina solicitării sunt butoanele „E spam”, „Nu e spam” și „Șterge”.
- Added: CRM › Contacte: selecție multiplă cu „Șterge ca spam (cu solicitările lor)”, „Șterge selecția”, restaurare și
  ștergere definitivă (GDPR). Candidaturi: ștergere în bloc.
- Changed: popup-ul de la intrare are poza trimisă de firmă cu jaluzeaua orizontală maro (Biblioteca media, folderul
  „promo”). Proveniența e marcată „de verificat”, pentru că nu știm sursa pozei.
- Fixed: în configurator, simbolul de deschidere era invers. Acum liniile se unesc în partea cu mânerul: la un canat cu
  balamale în stânga, vârful e în dreapta, lângă mâner; la oscilobatant și basculant, vârful liniei punctate e sus.
  Același desen apare în panou, la solicitare. Sub desen scrie cum se citește.
- Verificat: 184 de teste (8 noi); în browser: caseta pe calculator și telefon (rezolvată în 0,4–0,6 s) și trimiterea
  unui mesaj real, fila Spam și ștergerea, desenele din configurator, popup-ul pe calculator și telefon.

### 2026-12-15 — Aplicație pentru tableta din showroom (/tableta/)
- Added: aplicație pe tot ecranul pentru tableta de la masa clienților, la adresa `/tableta/`. Nu apare în Google
  (noindex, `Disallow: /tableta` în robots.txt) și nu are legătură din site.
- Added: cât timp nimeni nu atinge ecranul, rulează o prezentare. Pozele se mișcă încet, iar actele firmei și afișele
  care nu au forma ecranului apar întregi, pe un fundal estompat, ca să se poată citi. Videoclipurile MP4 rulează fără
  sunet, până la capăt. Jos sunt sigla și invitația „Atingeți ecranul”.
- Added: la prima atingere, cele două canaturi ale unei ferestre se deschid și apar produsele. Sunt pe categorii, ca pe
  site: Tâmplărie din PVC, Tâmplărie aluminiu, umbrire, accesorii etc., apoi familiile (Ferestre, Uși rezidențiale,
  Uși culisante), apoi fiecare model cu textul, pozele, tabelele și întrebările de pe pagina lui. Mai sunt
  „Lucrări realizate” (filtrate pe tip), „Showroom” (adresă, program, telefon, poze) și „Despre noi”. Orice poză se
  deschide pe tot ecranul și se trece la următoarea cu degetul.
- Added: după o perioadă fără atingere (90 de secunde, reglabil), apare un mesaj cu 10 secunde de numărătoare și
  butonul „Continui să răsfoiesc”. Dacă nimeni nu apasă, canaturile se închid și prezentarea pornește din nou.
- Added: conținutul vine din site: categoriile și paginile publicate și afișate în meniu, Portofoliul, pozele din
  showroom. Nimic nu e scris separat pentru tabletă. Schimbările de pe site ajung pe tabletă în cel mult 10 minute.
  Tableta păstrează o copie a aplicației și a pozelor, deci prezentarea merge și dacă pică Wi-Fi-ul.
- Added: în panou, Conținut › Tabletă showroom:
  - pornire și oprire;
  - încărcare de poze, acte de firmă (JPG/PNG) și reclame (JPG/PNG/MP4);
  - lista de prezentare, cu ordinea schimbată prin tragere;
  - cât stă o poză și după cât timp revine prezentarea;
  - categorii ascunse;
  - „Lucrări realizate” și „Showroom” pornite sau oprite;
  - pașii de pregătire a tabletei.
  Panoul arată limita reală de upload a serverului. Lista goală = sliderul de pe prima pagină, afișul de angajare și
  pozele din showroom.
- Changed: încărcările din panou pot avea până la 200 MB (pentru video), în limita setărilor PHP ale hostingului.
- Verificat: tabletă orizontală (1280×800) și verticală (800×1280) în Chromium, fără erori JavaScript: prezentare,
  deschiderea canaturilor, toate ecranele, vizualizatorul, revenirea la prezentare. Teste: 176 trecute.
  Neverificat: pe o tabletă reală, redarea unui video și limita de upload pe hostingul vostru.

### 2026-12-15 — Pozele se văd întregi, fără tăieturi
- Fixed: scanare a tuturor celor 68 de pagini în română, pe calculator (1440 px) și pe telefon (390 px): 897 de imagini.
  Înainte, galeriile, cardurile de produse, showroom-ul și paginile de proiect puneau orice poză într-o casetă fixă 4:3
  și tăiau restul: până la 88% din poză (mostrele de culoare, sigla KÖMMERLING, desenele de geam, ușile).
- Changed: galeriile din paginile de produs, galeria showroom de la Contact și galeriile proiectelor din portofoliu
  aranjează pozele pe rânduri, fiecare cu proporția ei. Pozele de pe un rând au aceeași înălțime și umplu lățimea. O poză
  lată (mostre de culoare, sigle) ia un rând întreg.
- Changed: în cardurile de produse, o poză mult diferită de 4:3 (desen de produs, grilă lată) apare întreagă, pe alb.
- Changed: mozaicul showroom de pe prima pagină are un loc pentru o poză verticală (sediul) și locuri orizontale pentru
  celelalte, deci nicio poză nu mai e tăiată. Secțiunea „Uși rezidențiale” arată poza verticală întreagă, pe o coloană
  mai îngustă.
- Changed: cardurile-fereastră din portofoliu au acum proporția pozelor de proiect (aproape 16:9). Tăietura a scăzut de
  la 32% la 14% sau mai puțin, iar poza întreagă se vede la click.
- Rămase intenționat: pozele mari din sliderul de pe prima pagină umplu ecranul, deci marginile lor se taie (pe
  telefon mai mult). O singură poză de proiect, cu alte proporții, pierde 24% din margini în cardul-fereastră.
  Rezultat după corectare: 8 din 897 de imagini tăiate cu peste 12%, toate din aceste două cazuri.

### 2026-12-15 — Afișul de angajare și „Carieră” în meniul de sus
- Added: afișul „Căutăm coleg! Montator tâmplărie PVC” (primit de la firmă) apare sus pe pagina /cariera/, lângă
  formular. Este în Biblioteca media, folderul „cariera”. Pagina arată cea mai nouă poză din acel folder, deci afișul se
  schimbă încărcând altul acolo. Textul alternativ redă ce scrie pe afiș.
- Changed: „Carieră” apare în meniul principal, între „Despre noi” și „Contact” (și în meniul de pe telefon).
  Verificat: meniul rămâne pe un singur rând de la 1101 px în sus, în toate cele 4 limbi.

### 2026-12-15 — Prospectare automată, Carieră, poze showroom, popup, cron și SMTP în panou
- Added: la firmele găsite în prospectare, platforma caută adresa de e-mail pe site-ul fiecărei firme (pagina principală
  și paginile de contact). Păstrează doar adrese de firmă (office@, contact@ sau cu numele firmei), nu adrese de persoane,
  și nu ghicește adrese. Notează pagina unde a găsit adresa.
- Added: prospectare automată (Prospectare B2B › Prospectare automată). La câte zile alegi (implicit 3), dimineața,
  ia următorul județ în ordine alfabetică (începe cu Alba). Caută firme în categoriile alese, găsește-le adresele și
  alege cele mai potrivite (implicit 6). Apoi trimite un e-mail pe parteneraluplast@yahoo.com cu sugestiile și cu un
  mesaj de colaborare pentru fiecare. Mesajul către firmă pleacă doar după ce apeși „Sunt de acord — trimite” în e-mail.
  Textul se poate corecta înainte. Fiecare mesaj spune unde am găsit adresa și are un link de dezabonare. O firmă
  contactată nu mai este propusă.
- Added: Setări › Actualizare bază de date. După încărcarea unei actualizări, baza se actualizează dintr-un buton, fără
  terminal. Un banner din panou anunță când este nevoie.
- Added: pagina „Carieră” (/cariera/) pentru postul de montator tâmplărie PVC și aluminiu. Are un formular de aplicare
  cu nume, telefon, experiență și CV opțional (PDF, Word sau poză, cel mult 5 MB). Candidaturile apar în CRM ›
  Candidaturi, iar biroul primește un e-mail. CV-ul se descarcă doar din panou. Candidaturile se șterg automat după 12
  luni. Textul paginii se editează la Conținut › Pagini › Carieră. Nu conține salariu sau beneficii inventate. Link în
  subsolul site-ului. Date structurate JobPosting, fără salariu.
- Added: 14 poze din showroom și de la sediu, în Biblioteca media (folderul „showroom”), cu descrieri. Prima pagină are
  secțiunea „Showroom-ul nostru din Târgu Mureș”, cu cinci poze. Pagina Contact arată toate pozele, iar fiecare se
  deschide mărită în galerie.
- Added: popup la intrarea în site cu jaluzelele interioare (Conținut › Popup site). Apare după câteva secunde, o
  singură dată pentru fiecare vizitator, doar pe paginile în română. Nu apare pe paginile cu formulare și nici peste
  bannerul de cookie-uri. Pe telefon e mic, în partea de jos. Textul vine de pe pagina „Jaluzele interioare” și nu are
  prețuri. Se poate opri sau schimba din panou.
- Added: Setări › Cron și e-mail. Tab-ul „Cron” arată comanda exactă de pus în cPanel (cu buton Copiază) și dacă cron-ul
  rulează. Tab-ul „E-mail (SMTP)” salvează serverul de e-mail din panou, cu parola criptată în baza de date. Are și un
  buton pentru e-mail de test. Datele din panou au prioritate față de `.env`.
- Fixed: unele pagini aveau linkuri spre ferestrepartner.eu. Meniul era păstrat 10 minute cu adresa domeniului pe care
  intrase ultimul vizitator. Acum orice alt domeniu de pe același hosting trimite (301) la ferestrepartner.ro, iar
  linkurile folosesc mereu adresa din `APP_URL`.

### 2026-12-15 — Antet nou, gama de produse cu iconițe, paginile aranjate
- Changed: antetul site-ului are acum o bandă de sus, antracit, cu adresa (link spre hartă), programul, telefonul,
  e-mailul, Facebook, Instagram și limba. Banda dispare la derulare. Sub ea sunt logo-ul, meniul și butonul „Solicită
  ofertă”. Pe telefon, banda păstrează doar telefonul și limba, iar meniul se deschide de la butonul cu trei linii.
- Added: logo-ul ca fișier vectorial (`public/images/logo-ferestre-partner.svg`), clar la orice mărime și fără placa gri.
- Added: pe prima pagină, „Gama de produse și servicii” arată din nou cele 8 iconițe roșii de pe site-ul vechi, cu
  aceleași linkuri, în două rânduri de câte patru. Iconițele sunt desenate ca SVG. Fiecare duce la pagina publicată.
- Changed: conținutul paginilor (importat de pe site-ul vechi) se aranjează automat. Paginile cu subpagini primesc
  carduri cu poză, iar pozele cu text alăturat apar pe două coloane, alternând stânga și dreapta. Avantajele cu
  pictogramă apar într-o grilă, iar seriile de poze (modelele de uși, culorile) într-o galerie cu legendă. Lista
  „În această secțiune” stă în dreapta. Pozele tehnice nu mai sunt mărite peste dimensiunea lor. Textul nu se pierde și
  nu se modifică, se schimbă doar așezarea.
- Changed: animațiile la derulare pornesc mai devreme și durează mai puțin (circa 0,5–0,6 s în loc de circa 1 s), deci
  conținutul apare fără așteptare.
- Changed: linkurile din conținut către adrese vechi duc direct la adresa nouă, fără să mai treacă prin redirecționare.
- Fixed: butonul de meniu de pe telefon nu avea nume pentru cititoarele de ecran. În galerii, textul alternativ nu mai
  repetă legenda.

### 2026-12-15 — Instalare și pe hosting fără extensia PHP zip
- Changed: installer-ul nu mai blochează instalarea când lipsește extensia `zip`. O arată ca avertisment și explică
  ce înseamnă. Găsit la instalarea reală: hostingul clientului nu avea extensia activă.
- Added: fără `zip`, exportul cererilor și al prospecților iese în CSV (se deschide în Excel), cu un mesaj care spune de
  ce și cum se activează extensia. Rapoartele Excel cu mai multe foi (Rapoarte CRM, tabloul de bord) afișează un mesaj
  clar în loc de eroare.
- Fixed: exportul și importul Excel de la Conținut › Traduceri dădeau eroare fără `zip`. Acum afișează un mesaj care
  spune de ce și că traducerile se pot scrie direct în pagini.

### 2026-12-15 — Installer din browser, instalare direct în public_html
- Added: `install.php`, un installer din browser, ca la WordPress. Verifică serverul (PHP, extensii, fișiere, drepturi
  de scriere, HTTPS) și cere într-o singură pagină baza de date, contul de administrator, adresele pentru cereri și
  contul de e-mail. Apoi scrie `.env` cu o cheie nouă, importă baza, creează administratorul, construiește baza
  asistentului și cache-urile și trimite un e-mail de test. La final se blochează și se șterge singur. Acceptă doar o
  bază de pe același server (localhost) și nu rulează dacă există deja `.env`.
- Added: aplicația se poate instala direct în `public_html`. Un `.htaccess` în folderul principal trimite totul în
  `public/`, deci `.env`, codul și `storage/` nu sunt accesibile din internet. `.well-known` rămâne liber pentru
  certificatul SSL, iar `/public/...` duce la adresa normală. Adresele fără „/” la final primesc o singură redirecționare.
- Changed: fără `.env`, prima pagină trimite la installer.
- Docs: `INSTALARE.md` rescris pentru instalarea în `public_html` cu installer.

### 2026-12-14 — Verificare de instalare pe Apache; robots.txt și adresa canonică
- Fixed: fișierul static `public/robots.txt` (rămas de la instalarea Laravel) era servit direct de Apache în locul
  regulilor generate de aplicație. Pe staging nu bloca indexarea, iar în producție nu trimitea spre sitemap. Fișierul
  a fost șters; `/robots.txt` vine acum mereu din aplicație.
- Added: redirecționare permanentă (301) `www.ferestrepartner.ro` → `ferestrepartner.ro` și `http` → `https`, cum face
  site-ul vechi, ca să nu existe două adrese pentru aceeași pagină. Funcționează doar în producție, doar pentru
  GET/HEAD, și păstrează calea și parametrii. Se poate opri cu `FP_CANONICAL_REDIRECT=false`.
- Docs: `INSTALARE.md`, ghid pas cu pas de instalare pe hosting (backup WordPress, bază de date, fișiere, `.env`,
  comenzi, cron, primul cont de admin, verificări, trecerea domeniului și revenirea înapoi).

### 2026-12-14 — Sliderul principal, la fel ca pe site-ul vechi
- Changed: sliderul de pe prima pagină are acum aspectul și mișcarea sliderului de pe www.ferestrepartner.ro (Slider
  Revolution „slider-1”), refăcut fără pluginul comercial (CSS/JS propriu). Fotografie pe toată lățimea, care apare
  treptat și face un zoom lent. Titlu mare Bebas Neue, cu literele urcând pe rând, și un buton alb cu săgeată. Pe
  dreapta, bara verticală galbenă de progres cu numărul slide-ului (01/02). Facebook și Instagram stânga-jos,
  „Glisează în jos” dreapta-jos. Dimensiunile sunt preluate din grilele vechiului slider (1920×980, 1440×750,
  778×680, 480×600) și se micșorează odată cu ecranul.
- Added: `fp:import-legacy` (pasul `slider`) aduce cele 2 slide-uri vechi: aceleași fotografii, „Descoperă Produsele
  și Serviciile noastre” → Produse și Servicii, „Calitate Precizie Eficiență” → Contact, câte 9 secunde fiecare. Pasul
  rulează doar cât timp clientul nu a ales singur slide-urile.
- Added: în Admin › Prima pagină, la fiecare slide se pot edita fotografia, titlul (rând cu rând), textul butonului,
  pagina deschisă de buton și traducerile. Fără traducere se afișează textul în română, ca pe site-ul vechi. Butonul
  ia automat numele și adresa paginii în limba vizitatorului.
- Added: fontul Bebas Neue (OFL), găzduit local (`public/fonts`).
- Accessibility: un singur `h1` (deviza firmei, ascuns vizual). Cititoarele de ecran aud titlul întreg, nu literă cu
  literă. Butonul de pauză apare la navigarea cu tastatura. Cu `prefers-reduced-motion` sliderul nu mai derulează
  singur.

### 2026-12-09 — Corecție: „Marchează trimisă” la propunerile de colaborare
- Fixed: formularul „Marchează trimisă” respingea ora curentă („nu poate fi după …”). Câmpul arată ora României, dar
  limita „cel mult 5 minute în viitor” era comparată în UTC, deci orice oră locală din ultimele 2–3 ore era refuzată.
  Limita se calculează acum în același fus orar ca selectorul. Găsită la înregistrarea demonstrației video.
- Tests: testul propunerilor trimite acum ora locală (cum o completează un om) și verifică și refuzul unei ore viitoare.

### 2026-12-09 — Audit de paritate cu site-ul vechi, înainte de lansare
- Fixed: paginile Cortizo importate ca ciorne răspundeau 404; `fp:hide-empty-pages` tratează și ciornele venite din
  WordPress (fără text, fără redirecționare încă) → 302 către cea mai apropiată pagină publicată de deasupra.
- Fixed: pagina principală afișează din nou prezentările de produs ale clientului (titlu, text, imagine, „Descoperă
  modelele”) și fraza de deschidere, din conținutul importat; linkurile vechi trec prin harta de redirecționări.
- Changed: introducerea secțiunii „Gama de produse și servicii” folosește textul clientului, când există.
- Added: „Toate produsele și serviciile” în submeniul „Produse și servicii” (pagina-hub avea link în meniul vechi).
- Fixed: pe telefon, meniul deschis era tăiat la înălțimea antetului (`backdrop-filter` al antetului).
- Added: `migration/tools/08_parity_audit.py` — compară adresele, textul și imaginile site-ului vechi cu platforma.

### 2026-12-09 — Faza 12, felia 3: conținut asistat AI, cu aprobare editorială (§16, §19, §21)
- Added: Conținut › Sugestii AI — tot ce scrie asistentul AI pentru editori ajunge întâi aici, nu pe site. Pentru
  fiecare sugestie: textul actual alături de propunere, lista lucrurilor de verificat, „Aplică” (cu formular de
  corectare), „Respinge”, „Generează din nou”. Sugestiile se generează în coada de lucru (cronul de la minut).
- Added: traducere asistată AI (§16) — din „Traduceri” (pagini alese în masă, doar cele lipsă / ciornă / de actualizat
  sau toate) și din editorul paginii („Asistent AI › Traduce cu AI”). Se trimite textul românesc salvat și dicționarul
  tehnic (termenii aprobați obligatorii, cei propuși preferați). Se semnalează textele netraduse sau rămase în română,
  termenii aprobați nefolosiți, titlurile/descrierile prea lungi. Aplicarea alege starea: ciornă sau „De revizuit”.
- Added: ciornă AI pentru paginile locale (§21) — din pagina locală sau în masă din listă. Folosește doar datele reale
  ale zonei (distanța de la showroom, acoperirea, notele echipei, lucrările publicate din zonă) și conținutul aprobat;
  ce trebuie completat local apare ca „Ce trebuie să completeze editorul”. Editorul alege ce intră în pagină
  (introducere, secțiuni, deplasare, întrebări, Google); starea paginii și regulile de indexare nu se schimbă.
- Added: descriere Google propusă de AI (§19), pentru pagini și pagini locale, în orice limbă existentă.
- Added: valorile negăsite în sursă (prețuri, termene, garanții, valori tehnice) blochează aplicarea până sunt
  șterse sau corectate — bifa „am verificat” nu e suficientă. O traducere generată înainte de o modificare a textului
  românesc nu se mai poate aplica (se generează din nou).
- Changed: importul Excel de traduceri și traducerea AI folosesc aceeași funcție de scriere (`applyTexts`).
- Changed: `Guard` recunoaște și forma „10-year” (cifră-unitate legate prin cratimă).
- Security: permisiuni pe tip — traduceri (`translations.manage`), pagini locale (`seo.manage`), descrieri
  (`seo.manage` / `content.manage` / `translations.manage`); butoanele AI apar doar cu furnizor configurat și în buget.

### 2026-12-08 — Faza 12, felia 2: Partner Business Intelligence (§15) și tabloul de bord BI (§31)
- Added: Prospectare B2B › Firme potențiale — firmele care ar putea deveni parteneri, în cele 10 categorii din brief,
  cu filtre (țară, județ, localitate, categorie, dimensiune, tipuri de proiecte, relevanță, sursă, listă, stare),
  scor de oportunitate 0–100 cu motivele afișate (estimare după reguli, nu predicție) și relevanță ridicată/medie/scăzută.
- Added: căutare în Google Places (categorie, domeniu, țară, județ, localitate, rază până la 50 km, 20/40/60 rezultate).
  Fără cheie, butonul nu apare; administratorul vede în locul lui legătura spre setări. Duplicatele, firmele din CRM,
  cele respinse și cele închise definitiv sunt sărite și numărate. Istoric căutări.
- Added: respectarea condițiilor Google Places: se păstrează doar ID-ul locului; restul datelor Google se șterg după
  cel mult 30 de zile dacă nu sunt confirmate de un om (`fp:prospects-prune`, 03:35), nu apar în exporturi și nu se
  afișează pe altă hartă (harta folosește coordonatele noastre pe județe).
- Added: adăugare manuală și import CSV (sursa e obligatorie); se păstrează doar adresele de e-mail generale ale
  firmelor (office@, contact@ …), nu ale persoanelor.
- Added: verificare în registrul public ANAF după CUI (denumire, sediu, CAEN, activ/inactiv), verificarea site-ului
  (doar adrese publice), confirmarea datelor de către un om, istoric verificări pe fiecare firmă.
- Added: import în CRM (companie nouă sau legată de cea existentă, oportunitate B2B opțională, follow-up în calendar),
  liste de prospectare, export Excel, hartă interactivă pe județe și țări.
- Added: propuneri de colaborare — ciornă din șablon sau scrisă cu asistentul AI din datele firmei și conținutul aprobat;
  cifrele negăsite în conținutul firmei și formulările nepotrivite cu poziționarea premium sunt semnalate; aprobare
  obligatorie de către administrator (permisiunea nouă `prospecting.approve`); trimiterea e manuală, din e-mailul
  propriu, apoi „Marchează trimisă” (apare în istoricul de comunicări). Nimic nu se trimite automat.
- Added: tabloul de bord principal (§31): solicitări totale / noi / calificate / oferte transmise / câștigate /
  pierdute, conversie, timp de răspuns, valori, produse, județe, țări, surse, campanii, asistentul AI, B2B și
  prospectare, calitatea paginilor (scor intern, nu Lighthouse), starea integrărilor, backup și securitate. Filtru de
  perioadă și export Excel. Cifrele estimate sunt marcate „estimare”; fără predicții. Fiecare secțiune apare doar cu
  permisiunea ei.
- Changed: cardul „Bun venit” și statisticile vechi de pe prima pagină a panoului au fost înlocuite de tablou.
- Added: heartbeat la 5 minute pentru a arăta pe tablou dacă rulează cronul.
- Fixed: textul „filament::loading.label” afișat în timpul încărcării taburilor (traducere lipsă în Filament).

### 2026-12-08 — Faza 12, felia 1: Partner AI (§14)
- Added: asistentul Partner AI pe site, în RO/EN/FR/HU (nume și descriere editabile), cu furnizor la alegere:
  Anthropic Claude (implicit), OpenAI sau Google Gemini. Cheile se salvează criptat în admin sau în `.env`.
- Added: bază de cunoștințe doar din conținut aprobat: paginile publicate, portofoliul, datele firmei, zonele deservite
  și „Cunoștințe aprobate” (cu flux de aprobare). Reindexare noaptea (`fp:ai-index`) și la cerere.
- Added: recomandări, comparații, colectarea dimensiunilor și a zonei, cerere de ofertă și transfer la consultant prin
  formularul de sub răspuns (creează solicitarea în CRM cu transcrierea conversației).
- Added: protecții — nu inventează prețuri, garanții, termene sau valori tehnice (răspunsul e înlocuit dacă apare o
  cifră negăsită în surse), protecție la manipulare (sursele și mesajul vizitatorului sunt date, nu instrucțiuni),
  date de contact mascate, limite pe conexiune / conversație / zi, buget lunar cu oprire automată.
- Added: admin Partner AI — setări și consum (cost estimat), conversații (citite și de vânzări), cunoștințe aprobate.
  Conversațiile se șterg după perioada setată (`fp:ai-prune`).
- Note: asistentul nu funcționează până nu se salvează o cheie API și nu este pornit din admin.

### 2026-12-08 — Toate paginile la scorul intern SEO 100
- Fixed: ierarhia titlurilor — titlul paginii e singurul H1; titlurile din conținut (importate ca H1/H3/H4) se afișează
  fără niveluri sărite (48 de pagini).
- Fixed: descrieri Google — 49 de pagini fără descriere primesc una construită doar din textul paginii (paragrafe, sau
  titlul + subtitlurile / subpaginile prezentate) + numele firmei și serviciile reale; etichetele „Citește mai mult”
  salvate de WordPress ca descriere sunt ignorate. Descrierile scrise în admin au mereu prioritate.
- Fixed: text alternativ — imaginile din conținut fără descriere primesc titlul paginii pe care o ilustrează; imaginile
  din cardurile de portofoliu și de categorii sunt marcate decorative (cardul are deja textul); slide-urile de pe prima
  pagină au un text generic. Biblioteca media semnalează în continuare imaginile fără text propriu, de completat de echipă.
- Fixed: titlurile primei pagini în EN/FR/HU scurtate sub 65 de caractere.
- Added: link „Zone deservite” în subsolul site-ului (pagina nu avea niciun link intern).
- Added: `fp:hide-empty-pages` (rulat și de import) — pagina goală „Cortizo 4200 cu barieră termică” devine ciornă, cu
  redirecționare temporară 302 spre „Uși culisante din aluminiu” (conform deciziei pentru paginile Cortizo goale).
  Publicată din nou din admin, redirecționarea dispare sau, dacă adresa s-a schimbat, devine 301 spre adresa nouă.
- Fixed: o pagină cu text importat cu caractere invalide dădea eroare 500 (generarea descrierii).
- Changed: SEO Inspector — „Conținut puțin” și „noindex” intenționat sunt sugestii editoriale (afișate, fără să scadă
  scorul); paginile de formular, listare și juridice nu mai sunt judecate după lungime; imaginile din șabloane `<template>`
  (slide-uri încărcate ulterior) nu mai sunt numărate.
- Note: rezultat pe datele reale: 270/270 pagini cu scor intern 100. Rămân 128 de sugestii „conținut puțin” — se rezolvă
  doar scriind text real (nu s-a inventat conținut).

### 2026-12-08 — SEO Inspector (brief §18)
- Added: SEO › SEO Inspector — fiecare pagină publică (pagini, lucrări, pagini locale, „Zone deservite”, în toate
  limbile active) e randată exact ca pentru un vizitator și verificată: titlu (lipsă, lungime, duplicat), descriere
  Google (lipsă, lungime, duplicată), titlul principal H1 (lipsă / mai multe), ierarhia titlurilor, imagini fără text
  alternativ sau cu nume de fișier în loc de descriere, imagini fără dimensiuni, linkuri defecte (interne și către alte
  site-uri), linkuri prin redirecționări, canonical, hreflang (referință proprie, x-default, legături reciproce),
  conținut copiat între pagini, conținut puțin, pagini fără niciun link intern, Open Graph, JSON-LD invalid, noindex.
- Added: scor intern 0–100 pe pagină (critică −25, importantă −8, recomandare −2), cu explicația problemei, lista exactă
  (fișiere, linkuri, pagini duplicate) și butonul „Corectează în editor”. Ecranul spune explicit că scorul nu e
  Lighthouse și nu e poziția în Google.
- Added: analiza rulează în fiecare noapte la 04:40 (`fp:seo-inspect`) și la cerere („Analizează acum”, în fundal).
  Linkurile către alte site-uri se reverifică o dată la 7 zile (max. 200 pe rulare); site-urile care blochează roboții
  nu sunt raportate ca defecte. Analiza nu creează sesiuni și nu umflă contorul redirecționărilor.
- Fixed: în EN/FR/HU, pagina de start și „Solicită ofertă” aveau link către configurator în limba respectivă, deși
  acea traducere e ciornă (404). Linkurile către paginile de sistem folosesc acum versiunea publică, altfel pagina
  românească — găsit de SEO Inspector la prima rulare.
- Note: primul raport pe datele reale: 274 de pagini, scor intern mediu 92, 0 probleme critice; 155 de imagini fără text
  alternativ (moștenite din WordPress), 49 de pagini fără descriere Google, 8 pagini fără niciun link intern.

### 2026-12-08 — Faza 11: SEO local, național și GEO (brief §20–22)
- Added: pagina publică „Zone deservite” (/zone-deservite/, /en/service-areas/ …) cu harta interactivă a României
  (SVG inline, 21 KB gzip, fără bibliotecă externă): fiecare județ colorat după cum lucrăm acolo — zonă principală,
  deplasări regulate, proiecte analizate la cerere. Mureș = zonă principală; restul „la cerere” până confirmă clientul.
  Mesajul public: disponibilitatea, costurile de deplasare și termenele se confirmă individual (§17, §21).
- Added: pagini locale /zone-deservite/<județ>/[<localitate>/][<serviciu>/] — ex. /zone-deservite/mures/reghin/ferestre-termopan/.
  Conțin text scris pentru zonă, deplasare și montaj, întrebări frecvente, distanța aproximativă față de showroom,
  lucrări din portofoliu din județ (când sunt completate), legătura la pagina produsului și butonul de ofertă care
  precompletează județul și localitatea în formular.
- Added: control de calitate înainte de indexare: o pagină locală intră în Google și în sitemap doar dacă are ≥300 de
  cuvinte proprii, ≥2 întrebări frecvente, informații de deplasare, descriere Google și NU seamănă ≥50% cu altă pagină
  locală (comparație pe secvențe de 5 cuvinte, cu numele localităților scoase). Altfel rămâne „noindex”, cu motivele
  afișate în admin. Ciornele dau 404 vizitatorilor; echipa le poate previzualiza.
- Added: SEO › Zone deservite — acoperirea pe fiecare județ (schimbare și în masă), note interne, coordonate,
  localitățile deservite (14 din Mureș, din brief §20), numărul de solicitări din CRM din ultimele 12 luni pe județ
  (semnal pentru unde merită o pagină; nu apare public).
- Added: SEO › Pagini locale — editor pe limbi (introducere, blocuri ca la pagini, deplasare, FAQ, SEO), verificarea de
  indexare în timp real, refuzul paginilor duplicate (aceeași zonă + serviciu, inclusiv șterse).
- Added: SEO › Servicii locale — cele 13 servicii din brief §20, cu adresa pe fiecare limbă și pagina de produs legată.
- Added: date structurate reale: `Service` cu `areaServed` (oraș/județ) și furnizor = organizația; `FAQPage` din
  întrebările frecvente; în `Organization`, `areaServed` doar pentru județele cu acoperire confirmată. Fără ratinguri,
  prețuri sau recenzii.
- Added: bloc „Întrebări frecvente” în editorul de pagini (cu `FAQPage` automat) — pentru răspunsuri clare citate de
  motoarele AI (GEO/AEO, §22).
- Added: /llms.txt — harta site-ului în Markdown pentru instrumentele de căutare AI, construită doar din paginile
  publicate și indexabile și din datele firmei; dezactivat pe staging (`APP_NOINDEX`).
- Added: sitemap: pagina „Zone deservite” pe toate limbile + paginile locale indexabile.
- Note: nu s-au creat adrese sau sedii fictive; nu s-au generat pagini automate. Generarea asistată AI (cu aprobare
  editorială) vine în Faza 12.

### 2026-12-08 — Faza 10: multilingv — Translation Manager, limbi, dicționar tehnic, texte interfață (brief §16–17)
- Added: Conținut › Traduceri — pe fiecare limbă: câte pagini au versiune pe site, aprobate / de revizuit / de actualizat
  / lipsă, pagini fără descriere Google, lucrări din portofoliu traduse, texte de interfață traduse. Tabel pagini × limbi
  cu filtre („lipsă în maghiară”, „de actualizat în engleză”, „fără descriere Google”…).
- Added: stare pe fiecare traducere — Ciornă (nu apare pe site, nici în hreflang/sitemap), De revizuit (apare, de
  verificat de un vorbitor nativ), Aprobată (cine și când). Toate traducerile EN/FR/HU preluate din WordPress sunt
  „De revizuit”, ca înainte pe site.
- Added: „De actualizat” — când textul românesc se schimbă după traducere, traducerea e marcată automat; se rezolvă
  actualizând-o sau confirmând „Am verificat traducerea față de textul românesc actual”.
- Added: acțiuni pe mai multe pagini: aprobă, trimite la revizuire, ascunde (ciornă), marchează la zi, „Adrese traduse
  din titlu” (ex. /en/about-us/ → /en/who-we-are/; adresa veche → 301, inclusiv subpaginile; adresele românești nu se schimbă).
- Added: traduceri în masă prin Excel — export pe limbă (text român, traducere actuală, coloană de completat), import
  înapoi ca „De revizuit”; o pagină nouă se creează doar dacă toate textele ei sunt traduse.
- Added: Dicționar tehnic — termenul românesc și echivalentul folosit de meserie în fiecare limbă; mărcile (Salamander,
  Aluprof, Reynaers, Cortizo, MACO, bluEvolution…) marcate „nu se traduce”. 18 termeni de meserie propuși, toți
  „de verificat” de un vorbitor nativ; în editorul paginii apar termenii relevanți, iar cei aprobați se verifică automat.
- Added: Texte interfață — meniuri, butoane, formulare, mesaje de eroare, e-mailuri, configurator, editabile pe limbă
  în admin (salvate în baza de date, nu se pierd la actualizări); spaniola/italiana/bulgara/germana se pot completa aici.
- Added: Setări › Limbi — adăugarea unei limbi noi (creată inactivă), activare doar după ce prima pagină are versiune
  în acea limbă, dezactivare cu avertisment; directorul din adresă nu se mai poate schimba după creare.
- Added: la prima vizită, dacă limba browserului diferă de a paginii și pagina există în acea limbă, o propunere
  discretă („Ez az oldal magyarul is elérhető”) — fără redirecționare; alegerea se ține minte.
- Fixed: o lucrare din portofoliu fără traducere deschisă în /en/ avea canonical propriu (duplicat al paginii românești);
  acum canonical → versiunea românească, textul marcat `lang="ro"` și o notă pentru vizitator.
- Fixed: linkurile din meniu către o pagină fără versiune publică într-o limbă duc la pagina românească, nu la 404.
- Changed: `LanguageSeeder` doar creează limbile lipsă — activarea/ordinea schimbate în admin rămân după actualizări.
- Note: germana nu există pe site-ul vechi (/de/ dădea 404) — e pregătită, inactivă. Traducerea asistată AI vine în Faza 12.

### 2026-12-08 — CRM felia 3: contacte, companii, proiecte, oportunități B2B, comunicări, calendar (brief §13)
- Added: CRM › Contacte — o fișă pe persoană; solicitările cu același e-mail sau telefon ajung pe același contact
  (telefonul e comparat fără spații / prefix +40). Pe fișă: solicitări, comunicări, sarcini, oportunități, proiecte,
  acordul de marketing (cel mai recent). Clientul care revine e alocat automat aceluiași responsabil.
- Added: CRM › Companii — create automat din câmpul „Companie” (S.R.L., SRL, S.A. etc. sunt ignorate la comparare),
  tip (constructor, arhitect, dezvoltator, distribuitor…), CUI, persoane de contact, oportunități, proiecte.
- Added: CRM › Oportunități B2B — etapă (Identificată → Negociere → Câștigată / Pierdută), valoare estimată, șansă
  (implicită pe etapă, ajustabilă), valoare ponderată, decizie estimată, pasul următor; „Câștigată” poate crea proiectul.
- Added: CRM › Proiecte (execuție) — număr PR-AAAA-####, creat din solicitarea cu contract („Creează proiect”) sau din
  oportunitate; stări Planificare → Măsurători → Producție → Livrare → Montaj → Finalizat; schimbarea stării mută și
  solicitarea (Producție / Montaj / Finalizat).
- Added: CRM › Istoric comunicări — apel, e-mail, WhatsApp, întâlnire, vizită pe șantier, SMS; înregistrate de pe orice
  fișă, apar automat și pe contact și companie; prima comunicare inițiată de noi mută solicitarea în „Contactat”.
- Added: CRM › Calendar programări — lună (agendă pe telefon), ale mele / ale echipei / ale unei persoane, doar
  programări, bifare direct din calendar, montajele din proiecte; „Programare nouă”.
- Added: Rapoarte — oportunități B2B deschise pe etape (valoare și ponderată), câștigate/pierdute în perioadă, proiecte
  în lucru și finalizate (și în exportul Excel).
- Added: mesajele de validare în română pentru tot panoul de administrare (înainte apăreau chei ca „validation.required”).
- Changed: pe fișa solicitării, „Adaugă notă” → „Notă internă” (meniul ⋮); apelurile și e-mailurile se notează la „Comunicare”.
- Changed: retenție GDPR — contactele fără solicitări, oportunități sau proiecte și fără activitate 24 de luni se șterg;
  cele mutate la coș, după 30 de zile. Ștergerea definitivă a unui contact (doar admin) îi șterge și solicitările cu fișiere.
- Added: `php artisan fp:crm-link` (o dată după actualizare: leagă solicitările existente de contacte/companii).

### 2026-12-08 — Formularul de ofertă după brief §12
- Changed: „Solicită ofertă” are acum 4 pași — Produs (categorii + cine solicită: persoană fizică, firmă, arhitect,
  constructor…) → Proiect (tip, localitate, județ, țară, stadiul proiectului, termen, buget orientativ opțional) →
  Detalii (nr. elemente, dimensiuni aproximative, servicii, descriere, fișiere) → Contact.
- Added: stadiul proiectului și bugetul orientativ (opțional, cu „Prefer să nu spun”) și în configurator; aceeași
  componentă în ambele formulare.
- Added: acord separat, opțional, nebifat implicit, pentru noutăți/oferte pe e-mail (oferta, configuratorul, contactul);
  se salvează data și textul exact afișat doar dacă e bifat. Apare în fișa solicitării și în export.
- Added: câmpurile noi în fișa solicitării, formularul din admin, e-mailuri, export (4 coloane noi) și în scor
  (stadiu în construcție/gata +10, autorizație +5; buget peste 50.000 € +10, 15–50.000 € +5).
- Fixed: `consent.js` declara de două ori aceeași variabilă — `npm run build` eșua după commitul CRM.

### 2026-12-08 — CRM: pipeline, Kanban, sarcini, alerte, rapoarte (brief §12–13)
- Added: pipeline în 12 etape (Lead nou → Contactat → În calificare → Măsurători programate → Ofertă în pregătire →
  Ofertă transmisă → Negociere → Contract semnat → Producție → Montaj → Finalizat / Pierdut); la „Pierdut” se cere motivul.
  Solicitările existente au fost mutate automat (Calificată → În calificare, Câștigată → Contract semnat).
- Added: CRM › Pipeline (Kanban) — o coloană pe etapă, mutare prin tragere sau din lista de pe card (merge și pe telefon),
  filtre (responsabil, tip, prioritate, căutare), valoarea pe coloană.
- Added: prioritate, etichete, scor orientativ 0–100 cu motivele afișate (doar din datele trimise de client și ale echipei),
  alocare cu notificare pentru responsabil, alocare în masă.
- Added: CRM › Sarcini și programări (apel, revenire, măsurători, întâlnire, ofertă, montaj) cu reminder cu 15 minute înainte,
  în panou (clopoțel) și pe e-mail; pe panoul de control: „Necesită atenție” și „Sarcinile mele pentru azi”.
- Added: alerte (la 10 minute, între 8 și 20): solicitare necontactată după N ore (implicit 4), ofertă transmisă fără
  răspuns după N zile (implicit 7) — cel mult o dată pe zi pentru aceeași solicitare; pragurile în Setări.
- Added: CRM › Rapoarte — solicitări, conversie, timp de răspuns, valoarea oportunităților, evoluție, etape, județe/țări,
  produse, surse de marketing, tip client, responsabili, motive de pierdere; export Excel cu câte o foaie pe raport.
- Added: export Excel (.xlsx) și CSV al listei filtrate de solicitări (29 de coloane).
- Changed: e-mailurile solicitărilor se trimit imediat; dacă SMTP nu răspunde, se reîncearcă automat (6 încercări în ~7 ore)
  și rezultatul apare în istoricul solicitării.
- Added: conversii după acord — `generate_lead` (GTM/GA4), conversie Google Ads (cod opțional în Setări), Meta „Lead”.
- Added: `openspout/openspout` (export Excel), tabelul `notifications`, `lead_tasks`; `CrmTest` (6) → 52 teste.

### 2026-12-08 — Configurator tâmplărie (Faza 9, brief §11)
- Added: pagina „Configurator tâmplărie” (RO/EN/HU/FR, `fp:system-pages`), în 4 pași: proiect → elemente → servicii,
  locație, termen, fișiere → rezumat și contact. Mai multe elemente pe cerere (max. 30): tip, material, sistem (doar
  cele cu pagină publicată pe site, cu link spre ea), dimensiuni, bucăți, canate cu schiță tehnică (simboluri DIN; click
  pe canat schimbă deschiderea), culori interior/exterior, geam, accesorii, observații; duplicare, ștergere, editare.
  Fără prețuri. Funcționează și fără JavaScript (un element).
- Added: număr de cerere `FP-AAAA-#####` pentru toate solicitările, afișat vizitatorului și în e-mailuri.
- Added: același proiect trimis de două ori în 30 de minute nu mai creează două solicitări (și pentru Contact/Ofertă).
- Added: CRM — tip „Configurator”, coloană „Nr.”, fișa arată schița și descrierea fiecărui element, tip client, țară, termen.
- Added: link spre configurator în subsol și pe pagina „Solicită ofertă”.
- Added: `ConfiguratorTest` (8) → 46 teste (inclusiv forme corecte de plural: „un element”, „25 de bucăți”).

### 2026-12-08 — Slider pe prima pagină
- Added: hero-ul primei pagini devine slider cu fotografii reale din lucrări (legendă + link spre lucrare); trei
  tranziții inspirate din produse — canat, rulou, glisant; zoom lent, bare de progres, înainte/înapoi, pauză,
  swipe, tastatură; oprire automată la hover/focus, tab ascuns, hero ieșit din ecran și la „mai puțină animație”.
- Added: Admin › Conținut › Prima pagină — alegerea și ordinea fotografiilor (max. 6) și durata (4–15 s). Fără alegere:
  automat din lucrările verificate cu fotografie lată. Biblioteca media arată și blochează ștergerea imaginilor din slider.
- Changed: umbrire mai puternică pe partea cu text a hero-ului (lizibil și pe fotografii luminoase).
- Fixed: pe telefoane mici (≤ 480 px) butonul „Meniu” ieșea din ecran.
- Added: `HomeSliderTest` (3) → 38 teste.

### 2026-12-08 — Consimțământ cookie-uri (GDPR)
- Added: Admin › Setări › Măsurare și marketing: GA4, Google Tag Manager, Meta Pixel (opționale).
- Added: banner de cookie-uri (Necesare / Statistici / Marketing, „Doar necesare” și „Accept toate” egale ca greutate),
  link „Setări cookie-uri” în subsol; Google Consent Mode v2 cu totul refuzat implicit; scripturile terților se
  încarcă doar după acord; retragerea acordului reîncarcă pagina. Fără niciun cod configurat: fără banner, fără terți.
- Changed: CSP deschide doar domeniile instrumentelor configurate.
- Added: `CookieConsentTest` (3) → 35 teste.

### 2026-12-08 — Utilizatori și autentificare în doi pași
- Added: Admin › Setări › Utilizatori; profil personal (nume, e-mail, parolă, 2FA).
- Added: 2FA cu aplicație de autentificare (Google Authenticator etc.) + coduri de rezervă; obligatoriu în producție.
- Added: `fp:create-admin`; conturile inactive nu mai pot intra; se înregistrează ultima autentificare.
- Added: `bacon/bacon-qr-code` (cod QR pentru configurarea 2FA).
- Added: `UserManagementTest` (3) → 32 teste.

### 2026-12-08 — Bibliotecă media
- Added: Admin › Conținut › Bibliotecă media (alt text și legendă pe limbi, drepturi, utilizare, upload, ștergere sigură).
- Changed: pe site nu se mai publică texte alternative generate din nume de fișiere („Untitled design…”, „IMG 001”,
  hash-uri); se folosește textul bun din bibliotecă, altfel titlul lucrării sau `alt=""`. Legenda apare sub imagine.
- Added: `MediaLibraryTest` (4) → 29 teste.

### 2026-12-08 — Editor de pagini și meniu
- Added: Admin › Conținut › Pagini — editor pe blocuri pe limbi, SEO, structură; `App\Services\PageSaver` (căi pe
  limbă, unicitate, cuvinte rezervate, 301 automat la schimbarea adresei și la ștergere, fără lanțuri/bucle).
- Added: Admin › Conținut › Meniu — arborele „Produse și servicii” (nested set), ordine, părinte, vizibilitate.
- Added: bloc video YouTube încărcat doar la click (youtube-nocookie); liste numerotate.
- Changed: titlurile din admin nu mai folosesc Majuscule La Fiecare Cuvânt.
- Added: `PageEditorTest` (6), `MenuEditorTest` (1) → 25 teste.

### 2026-12-08 — Font din familia logo-ului, retenție GDPR
- Changed: tipografia site-ului și a adminului trece de la Archivo la „FP Sans” (Mona Sans, OFL, subset redenumit):
  titluri grele înclinate ca „PARTNER” din logo, date scurte late ca „FERESTRE”.
- Added: `fp:prune-leads` (zilnic 03:15): șterge definitiv spam-ul și coșul după 30 de zile și solicitările închise
  după 24 de luni; perioadele se pot schimba în Admin › Setări. Decizie client.
- Added: test pentru retenție (18 teste).

### 2026-12-08 — Faza 9 (Contact, Solicită ofertă, CRM)
- Added: pagina Contact (date firmă, ani de experiență calculați, formular, hartă Google încărcată doar la click).
- Added: Solicită ofertă în 3 pași (produse, detalii proiect + atașamente, date de contact); produsul se precompletează
  când vizitatorul vine dintr-o pagină de produs (`?produs=`).
- Added: `LeadController` — honeypot, timp minim de completare (token criptat), limită 5 trimiteri / 10 min / IP (hash),
  validare localizată (RO/EN/HU/FR), fișiere în disc privat, UTM + pagină sursă, consimțământ GDPR salvat cu textul exact,
  răspuns JSON + variantă fără JavaScript.
- Added: e-mail către birou (răspunsul merge direct la client) și confirmare către client, în limba lui.
- Added: CRM în admin — Solicitări (filtre, fișă, istoric, status, note/apeluri, WhatsApp, export CSV, spam, ștergere
  definitivă GDPR), widget-uri pe dashboard, pagina Setări firmă.
- Added: `tests/Feature/LeadFormTest.php` (10 teste).
- Changed: logo servit și în WebP; CSP permite iframe-ul Google Maps; titluri legale cu diacritice.
- Fixed: contrastul fundalului hărții pe Contact.

### 2026-12-08 — Fazele 3–8 (prima felie funcțională)
- Added: aplicația `platform/` (Laravel 12, Filament 4, spatie/permission, nestedset, intervention/image).
- Added: model de date pentru limbi, setări, media, pagini, categorii, redirect-uri, portofoliu; seedere (limbi, roluri,
  date firmă, categorii lucrări); comanda `fp:import-legacy`.
- Added: frontend Blade SSR cu design system propriu; portofoliu cu carduri-fereastră și galerie interactivă;
  pagină proiect; 404/410 localizate; sitemap cu hreflang și imagini; robots.
- Added: admin Filament — Lucrări efectuate (upload poze), Categorii lucrări, Redirecționări; culori de brand.
- Added: strat de animații (`resources/js/motion.js`) la cererea clientului.
- Added: teste de funcționalitate (`tests/Feature/PublicSiteTest.php`).
- Added: `migration/tools/07_portfolio.py`, `DESIGN.md`.

### 2026-12-08 — Faza 1 & 2: audit, arhivare și inventar
- Added: scripturi de migrare reproductibile `migration/tools/01–06` (export REST, crawl recursiv, descărcare media
  originale, extragere conținut pe blocuri, inventar + URL map + redirect map, clasificare utilizare media).
- Added: arhiva completă a site-ului public (HTML 650 pagini × 4 limbi, REST JSON, sitemap-uri, 737 fișiere media).
- Added: `MIGRATION_REPORT.md`, `ARCHITECTURE.md` v0.1, `PROJECT_STATE.md`, `TASKS.md`, `TEST_REPORT.md`.
