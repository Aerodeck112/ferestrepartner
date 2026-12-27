# Instalare FERESTRE PARTNER 2.0 în public_html, cu installer

Platforma se instalează direct în `public_html`, din browser, ca un WordPress: urci o arhivă, o dezarhivezi și
completezi o pagină. Nu ai nevoie de Terminal. Durează cam 30 de minute, din care cele mai multe pentru încărcarea
arhivei.

Instalarea a fost încercată exact așa, pe Apache 2.4 + PHP 8.3 + MariaDB 10.11, cu un `public_html` gol. Ce nu s-a
putut încerca este la final.

---

## 0. Ce primești

| Fișier | Ce conține |
|---|---|
| `ferestrepartner-instalare.zip` (390 MB) | aplicația, imaginile site-ului, baza de date (paginile în 4 limbi, meniul, portofoliul, cele 468 de redirecționări, sliderul) și installer-ul |
| `INSTALARE.md` | acest ghid |

Arhiva nu conține parole sau chei API. Le scrii tu în installer și ajung doar în fișierul `.env` de pe server.

`UTILIZATOR` = numele contului tău de cPanel (în dreapta sus în cPanel sau în calea `/home/UTILIZATOR`).

---

## 1. Backup complet al WordPress-ului (obligatoriu, înainte de orice)

1. cPanel → **Backup** → **Download a Full Account Backup** → „Home Directory” → Generate. Când e gata, descarcă arhiva.
2. Tot în **Backup**, la „Download a MySQL Database Backup”, descarcă baza de date WordPress.
3. Păstrează ambele fișiere în două locuri, de exemplu pe calculator și în cloud.

---

## 2. Ce trebuie să aibă hostingul

- **PHP 8.3** (minimum 8.2) pentru domeniu: cPanel → **MultiPHP Manager** → bifezi domeniul → PHP 8.3 → Apply.
- **Extensii PHP** (cPanel → **Select PHP Version** → Extensions): `ctype, curl, dom, fileinfo, filter, gd, iconv,
  intl, json, mbstring, openssl, pdo_mysql, session, tokenizer, xml, xmlreader`. Recomandate: `zip` și `exif`.
  Installer-ul le verifică și îți spune dacă lipsește ceva.
  - Fără `zip` totul funcționează, doar exporturile ies în CSV în loc de Excel (.xlsx). CSV-ul se deschide tot în Excel.
    Rapoartele Excel cu mai multe foi (Rapoarte CRM, tabloul de bord) nu se pot descărca până activezi extensia.
  - Dacă în Select PHP Version nu poți bifa extensii (scrie „native”), alege acolo versiunea 8.3 sau cere firmei de
    hosting: „activați extensia PHP zip pentru PHP 8.3 pe contul meu”.
- **Opțiuni PHP** (Select PHP Version → Options): `memory_limit = 256M`, `max_execution_time = 120`, `upload_max_filesize = 20M`, `post_max_size = 64M`.
- **MySQL 8** sau **MariaDB 10.6+**.
- **Certificat SSL** activ pe domeniu: cPanel → **SSL/TLS Status** → AutoSSL. Domeniul are deja certificat dacă
  site-ul vechi se deschide cu `https://`.

---

## 3. Golește public_html, fără să ștergi WordPress-ul

Mută WordPress-ul alături, nu-l șterge: așa poți reveni oricând.

1. cPanel → **File Manager** → Settings (dreapta sus) → bifează **Show Hidden Files** → Save.
2. În `/home/UTILIZATOR/` creează folderul `wordpress-vechi` (+ Folder).
3. Intră în `public_html` → **Select All** → **Move** → scrie `/wordpress-vechi` → Move Files.
   Pot rămâne în `public_html` doar `cgi-bin` și `.well-known`, dacă există.

Din acest moment site-ul vechi nu mai apare pe domeniu. Continuă imediat cu pașii următori.

---

## 4. Baza de date

cPanel → **MySQL® Databases**:
1. **Create New Database**: de exemplu `fp` (cPanel o numește `UTILIZATOR_fp`).
2. **Add New User**: de exemplu `fpuser` (devine `UTILIZATOR_fpuser`), cu parola generată de cPanel. **Noteaz-o.**
3. **Add User To Database**: utilizatorul la bază → **ALL PRIVILEGES** → Make Changes.

Baza trebuie să fie goală. Nu folosi baza WordPress.

---

## 5. Urcă și dezarhivează

1. File Manager → intră în `public_html` → **Upload** → `ferestrepartner-instalare.zip`. Așteaptă până bara ajunge la 100%.
2. Înapoi în `public_html`: click dreapta pe arhivă → **Extract** → lasă calea `/public_html` → Extract Files.
3. Verifică: în `public_html` trebuie să vezi folderele `app`, `public`, `vendor`, `storage` și fișierul `.htaccess`.
4. Șterge `ferestrepartner-instalare.zip`.

---

## 6. Installer-ul

1. Deschide în browser `https://ferestrepartner.ro`. Te duce singur la `https://ferestrepartner.ro/install.php`.
2. **Verificarea serverului**: toate rândurile trebuie să fie cu ✓. Un ✕ spune exact ce lipsește și unde se rezolvă.
3. Completezi:
   - **Site**: adresa e completată singură (`https://ferestrepartner.ro`). Nu bifa „Site de probă”.
   - **Baza de date**: numele bazei, utilizatorul și parola de la pasul 4. Server `localhost`, port `3306`.
   - **Contul de administrator**: numele, e-mailul și parola ta, de minimum 12 caractere, cu litere mari, mici și cifre.
     La „Cine primește cererile de ofertă” pui adresele, separate prin virgulă.
   - **E-mail**: contul de e-mail de pe hosting prin care pleacă notificările și confirmările. Datele sunt în cPanel →
     **Email Accounts** → la cont, **Connect Devices** („Outgoing Server”, de obicei `mail.ferestrepartner.ro`, port 465, SSL/TLS).
     Lasă bifat „Trimite la sfârșit un e-mail de test”.
4. **Instalează**. Durează în jur de un minut. Nu închide pagina.
5. La final vezi lista pașilor făcuți. Installer-ul se șterge singur și nu mai poate fi rulat.
   Dacă scrie că `install.php` nu s-a putut șterge, șterge-l tu din `public_html/public/`.
6. Verifică dacă a sosit e-mailul de test, inclusiv în Spam.

Dacă instalarea se oprește cu o eroare, mesajul spune cauza. Corectezi și apeși din nou **Instalează**. Dacă baza are
deja tabele de la încercarea eșuată, bifează „Șterge toate tabelele…”, care apare sub datele bazei.

---

## 7. Cron (obligatoriu)

Pagina de final îți arată comanda exactă. cPanel → **Cron Jobs** → Common Settings: **Once Per Minute (\* \* \* \* \*)** → la Command lipește:

```bash
cd /home/UTILIZATOR/public_html && php artisan schedule:run >> /dev/null 2>&1
```

Dacă hostingul folosește altă versiune de PHP pentru comenzi, scrie `/usr/local/bin/ea-php83` în loc de `php`.

Fără cron nu se retrimit e-mailurile eșuate și nu vin remindere pentru cereri. Nici analiza SEO și baza asistentului nu
se mai refac în fiecare noapte. În panou, la **Setări › Cron și e-mail**, tab-ul „Cron” arată comanda exactă pentru
serverul tău, cu buton „Copiază”, și dacă cron-ul rulează.

---

## 8. Prima intrare în panou

1. Deschide `https://ferestrepartner.ro/admin` și intră cu e-mailul și parola din installer.
2. Panoul cere autentificarea în doi pași. Instalează pe telefon **Google Authenticator** sau **Microsoft Authenticator**,
   scanează codul QR, scrie codul de 6 cifre și parola, apoi **Pasul următor**.
3. **Descarcă codurile de recuperare**, apoi „Activează aplicația de autentificare”. Fără telefon și fără coduri nu mai poți intra.
4. **Setări › Date firmă**: verifică datele firmei. Tot aici sunt Google Analytics 4 și Google Ads, opționale.
5. Opțional: cheia pentru asistentul AI se pune în **Partner AI › Setări**. Fără ea, doar asistentul rămâne oprit.
6. Conturile colegilor le faci din **Setări › Utilizatori**.

---

## 9. Verificare după instalare

- [ ] Prima pagină se deschide, cu sliderul (cele două imagini, titlurile și butoanele).
- [ ] Meniul, o pagină de produs, Portofoliu, Despre noi și Contact merg, pe calculator și pe telefon.
- [ ] Limbile EN / FR / HU, din butonul de limbă.
- [ ] Formularul de **Contact**, trimis cu e-mailul tău: primești confirmarea, iar notificarea ajunge la adresele din installer.
- [ ] **Solicită ofertă** și **Configurator**: la fel.
- [ ] Cererile apar în panou, la **Solicitări**. Pe cele de probă le ștergi.
- [ ] O adresă veche, de exemplu `https://ferestrepartner.ro/services/concrete-works/`, duce la pagina nouă.
- [ ] `https://www.ferestrepartner.ro/` duce la `https://ferestrepartner.ro/`.
- [ ] `https://ferestrepartner.ro/robots.txt` are liniile `Disallow: /admin` și `Sitemap: https://ferestrepartner.ro/sitemap.xml`.

Apoi, în **Google Search Console** → proprietatea `ferestrepartner.ro` → Sitemaps → adaugă `sitemap.xml`.

---

## 10. Revenire la site-ul vechi (dacă e nevoie)

1. File Manager → creează `/home/UTILIZATOR/ferestrepartner-nou` → în `public_html` **Select All** → **Move** → `/ferestrepartner-nou`.
2. Intră în `/home/UTILIZATOR/wordpress-vechi` → **Select All** → **Move** → `/public_html`.

WordPress-ul revine exact cum era. **Șterge `wordpress-vechi`** și baza WordPress abia după 4–6 săptămâni de
funcționare fără probleme. Păstrează backup-urile de la pasul 1.

---

## 11. Probleme frecvente

| Ce vezi | Ce faci |
|---|---|
| Lista de fișiere în loc de site, sau „Index of /” | Lipsește `.htaccess` din `public_html`: dezarhivează din nou, cu „Show Hidden Files” bifat. |
| „500 Internal Server Error” chiar la `install.php` | Versiunea PHP e prea veche: MultiPHP Manager → PHP 8.3. |
| ✕ la „Drepturi de scriere” | File Manager → click dreapta pe `storage` și `bootstrap/cache` → Change Permissions → 755. |
| Installer-ul spune că nu se poate conecta la bază | Numele bazei și al utilizatorului au prefixul contului (`UTILIZATOR_fp`). Utilizatorul trebuie adăugat la bază cu ALL PRIVILEGES. |
| E-mailul de test nu a putut fi trimis | Mesajul spune cauza. Corectezi datele `MAIL_` în `.env`, ca la pasul 12. |
| „419 Page Expired” la login sau la formulare | Adresa din browser nu e aceeași cu `APP_URL` din `.env` (https, fără www). |

---

## 12. Schimbarea datelor de e-mail mai târziu

Ai ales „Completez mai târziu” sau s-a schimbat parola contului de e-mail? Cel mai simplu: în panou, **Setări › Cron
și e-mail › E-mail (SMTP)**, completezi serverul, portul, utilizatorul și parola, apoi apeși „Salvează și trimite un
e-mail de test”. Parola se păstrează criptată în baza de date. Datele salvate în panou au prioritate față de `.env`.

Varianta fără panou, din `.env`:

1. File Manager → `public_html` → click dreapta pe `.env` → **Edit** și completezi:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.ferestrepartner.ro
MAIL_PORT=465
MAIL_USERNAME=office@ferestrepartner.ro
MAIL_PASSWORD='parola-contului-de-email'
MAIL_FROM_ADDRESS=office@ferestrepartner.ro
MAIL_FROM_NAME='Ferestre Partner'
```

2. Ca setările să se aplice: din Terminal rulezi `cd ~/public_html && php artisan config:cache`. Fără Terminal, șterge
   fișierul `public_html/bootstrap/cache/config.php`. Site-ul citește atunci setările direct din `.env`, puțin mai lent,
   până rulezi comanda.

`.env` conține parole: nu-l trimite pe e-mail. Păstrează o copie, pentru că `APP_KEY` din el criptează date din bază.

---

## 13. Ce a fost verificat și ce nu

**Verificat**, pe o instalare identică (Apache 2.4 + PHP 8.3 + MariaDB 10.11, `public_html` gol, această arhivă, doar
din browser):
- installer-ul: verificarea serverului; refuzul unei parole greșite a bazei și al unei baze care nu e goală, cu
  ștergerea tabelelor la cerere; importul (59 de tabele, 66 de pagini); `.env` cu parole care conțin `$`, `#` și
  spații; contul de admin; adresele pentru cereri; e-mailul de test prin SMTP cu autentificare. După instalare,
  installer-ul se șterge singur și nu mai poate fi rulat;
- securitatea: din internet nu se pot citi `.env`, codul, `storage/`, `vendor/` sau baza de import (toate dau 404 sau
  403). Adresele `/public/...` duc la adresa normală;
- site-ul: toate cele **713 adrese ale site-ului vechi** răspund corect; textul pe 260 de pagini (diferă doar 357 din
  44.847 de cuvinte, reformulări deja documentate); **2.080 de imagini, 0 pierdute**; toate linkurile de pe prima
  pagină; o singură redirecționare pentru adresele fără „/” la final; `www` → fără `www`;
- panoul: autentificarea în doi pași (configurare, coduri de recuperare, cod la a doua intrare) și toate cele 46 de ecrane;
- formularele de contact și de ofertă: cererile apar în panou. Cron-ul trimite prin SMTP notificarea către adresele
  din installer și confirmarea către client.

**Neverificat**, pentru că depinde de hostingul și conturile tale:
- serverul de e-mail real al hostingului (testul a folosit un server SMTP de probă) și livrarea în Inbox, nu în Spam;
- HTTPS-ul real și limitele hostingului (PHP, upload, timp de execuție);
- MySQL 8: proba a fost pe MariaDB. Baza e compatibilă și cu MySQL 8, dar nu a fost importată acolo;
- integrările cu chei (Partner AI, Google Places, GA4 / Google Ads): rămân oprite până pui cheile.

---

## 14. Actualizări ulterioare

**Actualizare din panou (fără Terminal):** dezarhivează arhiva de actualizare în `public_html` și suprascrie fișierele.
Arhiva nu conține `.env`, `public/media/` sau `storage/`. Intră apoi în panou. Dacă actualizarea aduce modificări de
bază de date, apare un banner. Apeși **Setări › Actualizare bază de date › Actualizează baza de date**. Prima
actualizare cu pozele din showroom durează până la un minut, pentru că pregătește pozele în mai multe mărimi.

**Din panou (de la versiunea 2026.12.27):** Setări › **Actualizări** (doar super-admin) → alegi arhiva primită →
„Încarcă și verifică”. Panoul arată ce se schimbă (fișiere înlocuite, noi, modificări ale bazei de date) și abia apoi
„Instalează actualizarea”. Se face singur și pasul cu baza de date. Fișierele înlocuite se păstrează deoparte: butonul
„Anulează” din Istoric pune la loc versiunea de dinainte. Arhiva se trimite în bucăți de 1 MB, deci limita de încărcare a
serverului nu contează. Panoul acceptă doar arhivele de actualizare cu lista lor de fișiere (`actualizare.json`) și refuză
o arhivă deteriorată sau incompletă înainte să scrie ceva. Nu scrie niciodată `.env`, `public/media/` sau `storage/`.
Când se schimbă bibliotecile PHP, arhiva le conține și pe ele (folderul `vendor`, ~14 MB). Cât se scriu fișierele, site-ul
public afișează „revenim imediat” (câteva secunde); panoul rămâne deschis. Dacă instalarea se oprește la jumătate, pagina
Actualizări arată „Repornește site-ul public” și „Actualizează baza de date”.
Recomandat înainte: backup la bază (phpMyAdmin → Export).

La o versiune nouă completă primești o arhivă cu aplicația. Fă backup la bază (phpMyAdmin → Export) și la `.env`. Înlocuiești
fișierele din `public_html`, **păstrând** `.env`, `public/media/` și `storage/`. Apoi, din Terminal:

```bash
cd ~/public_html && php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## 15. Tableta de prezentare (showroom)

Tableta de pe masa clienților rulează aplicația Android **Ferestre Partner** și doar pe ea: fără bara de sus, fără
butoanele Android, fără alte aplicații. Se gestionează din panou, din tabul **Tabletă de prezentare** (sus, în meniu).

Pregătirea unei tablete (o singură dată):

1. Tableta trebuie să fie resetată la setările din fabrică (o tabletă nouă este). Nu adăuga cont Google înainte.
2. În panou: **Tabletă de prezentare › Pregătește o tabletă nouă**, scrii numele și parola Wi-Fi-ului din showroom și
   apeși **Generează codul QR** (codul e bun 24 de ore, pentru o tabletă; parola Wi-Fi nu se salvează).
3. Pe tabletă, la primul ecran („Bun venit”), atingi de 6 ori același loc: se deschide cititorul QR. Scanezi codul.
   Tableta descarcă aplicația de pe site, verifică semnătura ei și termină singură configurarea.
4. Tableta apare în panou la **Tabletele din showroom**, cu starea ei (funcționează / nu răspunde, baterie, ce arată).
5. Tot acolo setezi **PIN-ul de administrare**. Pe tabletă: 7 atingeri rapide în colțul din stânga sus + PIN deschid
   ecranul de administrare (Wi-Fi, reîncărcare, scoaterea din modul de prezentare).

Dacă tableta nu deschide cititorul QR după cele 6 atingeri, se configurează cu un calculator și cablu USB (`adb`);
comenzile sunt scrise în panou, la același loc.

Din panou se mai pot: trimite comenzi tabletei (reîncarcă, golește memoria, repornește aplicația), încărca poze,
documente PDF (fiecare pagină rulează ca o imagine), afișe și reclame video MP4 pentru prezentare, alege ordinea lor,
ascunde categorii, alege ce apare la „Profile și culori”. Dacă panoul arată o limită mică la încărcare (de ex. 2 MB),
mărește `upload_max_filesize` și `post_max_size` din cPanel → Select PHP Version → Options.

Fișierul aplicației vine cu actualizarea site-ului (`resources/tableta/`). O versiune nouă a aplicației se instalează
singură pe tabletă. Cheia cu care e semnată aplicația **nu** este în arhivă: se păstrează separat, pentru versiunile
viitoare (fără ea, tableta trebuie resetată ca să primească o aplicație semnată altfel).

## 16. Panoul VITIM AI

Site-ul se poate lega de panoul VITIM AI (ai.vitim.ro): un semnal pe oră cu date tehnice și remedieri SEO pornite din
panou, care completează doar ce lipsește pe o pagină publică. Echipa VITIM adaugă în `.env` rândul
`VITIM_CONNECTION_CODE=...` (codul conține secretul site-ului: nu se trimite pe e-mail și nu intră în arhive). Fără el,
legătura nu face nimic. `VITIM_REMOTE_FIXES=false` oprește comenzile venite de la panou. Starea se vede în
**Tablou de bord › Starea integrărilor › Panoul VITIM AI**. Detalii: `docs/INTEGRARE-VITIM-AI.md`.
