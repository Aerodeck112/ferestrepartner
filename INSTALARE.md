# Instalare FERESTRE PARTNER 2.0 pe hosting cPanel

Ghid pas cu pas pentru instalarea platformei noi pe un hosting cu cPanel (Apache, PHP, MySQL/MariaDB).
Durează aproximativ o oră. Tot ce scrie aici a fost încercat pe o instalare de probă, cu aceleași fișiere și
aceeași bază de date, pe Apache 2.4 cu PHP 8.3 și MariaDB 10.11. Ce nu s-a putut încerca este enumerat la final.

---

## 0. Ce primești

| Fișier | Ce conține | Unde ajunge |
|---|---|---|
| `ferestrepartner-aplicatie.zip` | aplicația (cod, `vendor/`, fișierele compilate ale site-ului și ale panoului) | în `/home/UTILIZATOR/ferestrepartner/` |
| `ferestrepartner-media.zip` | toate imaginile site-ului (aprox. 340 MB) | în `/home/UTILIZATOR/ferestrepartner/public/` |
| `ferestrepartner-baza-de-date.sql.gz` | baza de date: paginile în 4 limbi, meniul, portofoliul, cele 452 de redirecționări de la adresele vechi și sliderul | se importă în phpMyAdmin |
| `INSTALARE.md` | acest ghid | — |

`UTILIZATOR` este numele contului tău de cPanel. Îl vezi în cPanel, în dreapta sus, sau în calea din File Manager (`/home/UTILIZATOR`).

> Pachetul nu conține parole, chei API sau un fișier `.env`. Le completezi tu pe server, la pasul 5.

---

## 1. ÎNAINTE DE ORICE: backup complet al site-ului WordPress

Nu șterge nimic din site-ul vechi până când cel nou nu funcționează pe domeniu cel puțin câteva săptămâni.

1. cPanel → **Backup** (sau **Backup Wizard**) → **Download a Full Account Backup** → „Home Directory” → Generate.
   Când e gata, descarcă arhiva pe calculator.
2. Separat, tot din **Backup**: descarcă baza de date WordPress (secțiunea „Download a MySQL Database Backup”).
3. Păstrează ambele fișiere în cel puțin două locuri, de exemplu pe calculator și într-un cloud.

Toate textele, imaginile și adresele publice ale site-ului vechi sunt deja în platforma nouă și în arhiva
`migration/` din proiect. Backup-ul este plasa de siguranță dacă ai nevoie din nou de ceva din WordPress.

---

## 2. Ce trebuie să ofere hostingul

- **PHP 8.3** (minimum 8.2). În cPanel: **MultiPHP Manager** → alege domeniul sau subdomeniul → PHP 8.3.
- Extensii PHP, din cPanel → **Select PHP Version** → Extensions (cele mai multe sunt pornite implicit):
  `ctype, curl, dom, fileinfo, filter, gd, iconv, intl, json, mbstring, openssl, pdo_mysql, session, tokenizer, xml, xmlreader, zip, exif`.
  Recomandat: `imagick`, pentru imagini mai clare. Fără el se folosește `gd`.
- Opțiuni PHP (Select PHP Version → Options):
  `memory_limit = 256M`, `upload_max_filesize = 20M`, `post_max_size = 64M`, `max_execution_time = 120`.
- **MySQL 8 sau MariaDB 10.6+**.
- **Terminal** în cPanel sau acces SSH. E nevoie de el pentru câteva comenzi. Dacă nu apare în cPanel, cere-l de la firma de hosting.
- **Cron Jobs** în cPanel (există la orice cPanel).
- Certificat SSL: cPanel → **SSL/TLS Status** → AutoSSL (gratuit). Site-ul trebuie să ruleze pe `https://`.

---

## 3. Recomandat: instalează întâi pe un subdomeniu de probă

Pornește pe un subdomeniu, de exemplu `nou.ferestrepartner.ro`. Site-ul vechi rămâne pe domeniu cât timp
verifici totul. La final, la pasul 10, muți domeniul pe platforma nouă.

1. cPanel → **Domains** (sau **Subdomains**) → Create → `nou.ferestrepartner.ro`.
2. La **Document Root** scrie: `ferestrepartner/public`. Calea completă este `/home/UTILIZATOR/ferestrepartner/public`.
3. Pornește AutoSSL pentru subdomeniu.

> Important: aplicația stă în `/home/UTILIZATOR/ferestrepartner/`, **nu** în `public_html`. Doar folderul
> `public/` e vizibil din internet. Restul (codul, setările, jurnalele) rămâne inaccesibil vizitatorilor.

---

## 4. Baza de date

1. cPanel → **MySQL® Databases**:
   - Create New Database: de exemplu `UTILIZATOR_fp`.
   - Add New User: de exemplu `UTILIZATOR_fpuser`, cu o parolă lungă generată de cPanel. **Noteaz-o.**
   - Add User To Database: utilizatorul la baza de date, cu **ALL PRIVILEGES**.
2. cPanel → **phpMyAdmin** → alege baza `UTILIZATOR_fp` în stânga → tab-ul **Import** → fișierul
   `ferestrepartner-baza-de-date.sql.gz` → **Import**. Trebuie să apară aproximativ 59 de tabele.
   - Dacă phpMyAdmin refuză fișierul ca prea mare (limită mică la import), dezarhivează-l pe calculator și
     încarcă fișierul `.sql`. Sau importă din Terminal:
     `gunzip < ferestrepartner-baza-de-date.sql.gz | mysql -u UTILIZATOR_fpuser -p UTILIZATOR_fp`

---

## 5. Fișierele

1. cPanel → **File Manager** → intră în `/home/UTILIZATOR/` (folderul de deasupra lui `public_html`).
2. **Upload** → `ferestrepartner-aplicatie.zip`. După încărcare: click dreapta pe el → **Extract**. Rezultă
   folderul `ferestrepartner/`, cu `app/`, `public/`, `vendor/` și celelalte.
3. Intră în `ferestrepartner/public/` → **Upload** → `ferestrepartner-media.zip` → **Extract** acolo.
   Rezultă `ferestrepartner/public/media/`, cu imaginile.
4. Șterge cele două fișiere `.zip` după dezarhivare.
5. În `ferestrepartner/` creează fișierul de setări: copiază `.env.example` și numește copia `.env`. În File Manager:
   Settings → bifează „Show Hidden Files”, ca să vezi fișierele care încep cu punct.
6. Editează `.env` (click dreapta → Edit) și completează:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://nou.ferestrepartner.ro    # adresa pe care o deschizi acum; la lansare devine https://ferestrepartner.ro
APP_NOINDEX=1                             # 1 = Google NU indexează (probă); se trece pe 0 abia la lansare
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=UTILIZATOR_fp
DB_USERNAME=UTILIZATOR_fpuser
DB_PASSWORD=parola-de-la-pasul-4

# E-mail: contul de e-mail de pe hosting (cPanel → Email Accounts → Connect Devices arată datele)
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.ferestrepartner.ro
MAIL_PORT=465
MAIL_USERNAME=office@ferestrepartner.ro
MAIL_PASSWORD=parola-contului-de-email
MAIL_FROM_ADDRESS="office@ferestrepartner.ro"
MAIL_FROM_NAME="Ferestre Partner"

FP_REQUIRE_2FA=true                       # autentificare în doi pași obligatorie în panou
```

Restul valorilor din `.env` rămân cum sunt (`QUEUE_CONNECTION=database`, `SESSION_DRIVER=database`,
`CACHE_STORE=database`). Cheile API (AI, Google Places) sunt opționale; vezi pasul 8.

> `.env` conține parole. Nu-l trimite pe e-mail și nu-l pune în alt loc. Fă-i o copie de siguranță, pentru că
> `APP_KEY` (generat la pasul următor) criptează datele sensibile din bază și trebuie păstrat la fel.

---

## 6. Comenzile de pornire (Terminal)

cPanel → **Terminal**. Rulează comenzile pe rând:

```bash
cd ~/ferestrepartner
```

```bash
php -v
```
Trebuie să arate 8.3 (sau minimum 8.2). Dacă arată altă versiune, folosește calea completă, de exemplu
`/opt/cpanel/ea-php83/root/usr/bin/php`, în loc de `php`, în toate comenzile de mai jos și în cron.

```bash
php artisan key:generate --force
```

```bash
php artisan storage:link
```

```bash
chmod -R 775 storage bootstrap/cache
```

```bash
php artisan migrate --force
```
Pe baza importată spune „Nothing to migrate”. Comanda e aici ca să nu lipsească nimic.

```bash
php artisan fp:ai-index
```
Construiește baza de cunoștințe a asistentului Partner AI din paginile site-ului, pentru adresa din `APP_URL`.

```bash
php artisan fp:seo-inspect
```
Analizează toate paginile (titluri, descrieri, linkuri) și pune rezultatul în panou, la SEO › SEO Inspector.

```bash
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Contul de administrator. Comanda îți cere parola de două ori: minimum 12 caractere, cu litere mari, mici și cifre.

```bash
php artisan fp:create-admin office@ferestrepartner.ro --name="Nume Prenume"
```

---

## 7. Cron (obligatoriu)

cPanel → **Cron Jobs** → Add New Cron Job → „Once Per Minute (* * * * *)” → Command:

```bash
cd /home/UTILIZATOR/ferestrepartner && php artisan schedule:run >> /dev/null 2>&1
```

Fără cron nu pleacă e-mailurile reîncercate după o eroare SMTP și nu vin remindere și alerte pentru cereri.
Nu se refac nici analiza SEO și baza asistentului, iar datele vechi nu se mai șterg conform GDPR.
În panou, pe prima pagină, „Starea integrărilor” arată când a rulat ultima oară programatorul.

---

## 8. Prima intrare în panou

1. Deschide `https://nou.ferestrepartner.ro/admin` și intră cu e-mailul și parola de la pasul 6.
2. Panoul cere configurarea autentificării în doi pași. Instalează pe telefon Google Authenticator sau
   Microsoft Authenticator, scanează codul QR, scrie codul de 6 cifre și parola, apoi **Pasul următor**.
3. **Salvează codurile de recuperare** (butonul „descarcă”), apoi „Activează aplicația de autentificare”.
   Fără telefon și fără coduri nu mai poți intra.
4. **Setări › Date firmă**: verifică datele firmei și completează la „Notificări” adresele care primesc
   cererile de ofertă. Gol = se trimit la e-mailul firmei.
5. **Opțional**:
   - Google Analytics 4 / Google Ads: tot în Date firmă.
   - Partner AI (asistentul de pe site): Partner AI › Setări. Cheia API se pune acolo și se păstrează criptat.
   Fără cheie, asistentul și sugestiile AI rămân oprite. Restul site-ului funcționează normal.
6. Utilizatori pentru colegi: **Setări › Utilizatori**, cu rolul potrivit (editor, vânzări etc.).

---

## 9. Verificare pe subdomeniu, înainte de lansare

Bifează pe rând:

- [ ] Prima pagină se deschide; sliderul arată cele două imagini vechi, cu titlurile și butoanele lor.
- [ ] Meniul „Produse și Servicii” se deschide, pe calculator și pe telefon.
- [ ] O pagină de produs, Portofoliu (fereastra se deschide, galeria merge), Despre noi, Contact.
- [ ] Limbile EN / FR / HU: butonul de limbă din antet.
- [ ] Formularul de **Contact**, trimis cu e-mailul tău: apare mesajul cu numărul cererii, primești confirmarea
      pe e-mail, iar notificarea ajunge la adresele de la pasul 8.4.
- [ ] **Solicită ofertă** (4 pași) și **Configurator**: la fel.
- [ ] În panou, **Solicitări** (Leads): cererile de probă apar. Șterge-le după verificare.
- [ ] O adresă veche, de exemplu `https://nou.ferestrepartner.ro/services/concrete-works/`, duce la pagina nouă
      potrivită (redirecționare 301).
- [ ] `https://nou.ferestrepartner.ro/robots.txt` arată `Disallow: /`. Corect: proba nu se indexează.
- [ ] Panou → prima pagină → „Starea integrărilor”: programatorul a rulat în ultimele minute.

Dacă e-mailurile nu ajung: Solicitări → deschide cererea → la „Activitate” apare eroarea SMTP. Verifică
`MAIL_*` în `.env`, apoi rulează `php artisan config:cache`. Mesajele nereușite se retrimit automat.

---

## 10. Lansarea pe ferestrepartner.ro

Fă lansarea într-un moment liniștit. Durează aproximativ 15 minute.

1. Fă încă un backup WordPress (pasul 1). În paralel a putut intra conținut nou, cum ar fi comentarii sau formulare.
2. Mută domeniul principal pe platforma nouă, **fără să ștergi WordPress**. În Terminal:

```bash
cd ~ && mv public_html public_html_wordpress && ln -s ferestrepartner/public public_html
```

   WordPress rămâne neatins în `public_html_wordpress`. Revenirea la site-ul vechi este o singură comandă:

```bash
cd ~ && rm public_html && mv public_html_wordpress public_html
```

   Dacă firma de hosting permite schimbarea „Document Root” pentru domeniul principal, poți seta direct
   `ferestrepartner/public`, în loc de comanda de mai sus.
3. În `.env` schimbă:
   ```dotenv
   APP_URL=https://ferestrepartner.ro
   APP_NOINDEX=0
   ```
4. Terminal:

```bash
cd ~/ferestrepartner && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

```bash
php artisan fp:ai-index && php artisan fp:seo-inspect
```

5. Verifică:
   - `https://ferestrepartner.ro/robots.txt` arată liniile `Disallow: /admin` și `Sitemap: https://ferestrepartner.ro/sitemap.xml`.
   - `https://www.ferestrepartner.ro/` duce la `https://ferestrepartner.ro/`.
   - Formularul de contact funcționează (din nou, cu e-mailul tău).
6. Google Search Console: proprietatea `ferestrepartner.ro` → Sitemaps → adaugă `sitemap.xml`. Adresele vechi
   trec prin cele 452 de redirecționări 301, deci pozițiile din Google se transferă la paginile noi.
7. Subdomeniul de probă îl poți șterge sau păstra pentru teste. Dacă îl păstrezi, folosește o copie separată
   a aplicației și a bazei, cu `APP_NOINDEX=1`.

**Când poți șterge WordPress?** Abia după 4–6 săptămâni de funcționare fără probleme. Și atunci: păstrează
backup-urile de la pasul 1, apoi șterge `public_html_wordpress` și baza de date WordPress (cPanel → MySQL Databases).

---

## 11. Probleme frecvente

| Ce vezi | Cauza probabilă | Ce faci |
|---|---|---|
| „500 Server Error” | `.env` greșit sau permisiuni | `chmod -R 775 storage bootstrap/cache`; verifică datele bazei în `.env`; ultimele rânduri din `storage/logs/laravel.log` |
| Pagină fără stil (doar text) | Document Root greșit | trebuie să fie `.../ferestrepartner/public`, nu `.../ferestrepartner` |
| Imagini lipsă | `ferestrepartner-media.zip` nu e dezarhivat în `public/` | trebuie să existe `public/media/legacy/...` |
| „419 Page Expired” la trimitere sau la login | `APP_URL` nu se potrivește cu adresa din browser (http/https, www) | corectează `APP_URL`, apoi `php artisan config:cache` |
| Schimbări în `.env` care nu se văd | setările sunt în cache | `php artisan config:cache` după orice schimbare în `.env` |
| E-mailurile nu pleacă | `MAIL_*` greșite | Solicitări → cererea → Activitate arată eroarea; corectează și rulează `config:cache` |

---

## 12. Ce a fost verificat și ce nu

**Verificat** pe o instalare de probă identică (Apache 2.4 + PHP 8.3 + MariaDB, aceste fișiere și această bază importată):
- importul bazei, cu toate paginile, imaginile, redirecționările și sliderul;
- toate cele **713 adrese ale site-ului vechi**: niciuna fără răspuns corect; textul pe 260 de pagini; **2.080 de
  imagini, 0 pierdute**. Diferă doar 357 din 44.847 de cuvinte, reformulări deja documentate în `MIGRATION_REPORT.md` §9;
- crearea contului de admin, autentificarea în doi pași (configurare, coduri de recuperare, cod la a doua
  intrare) și toate cele 46 de ecrane ale panoului;
- formularul de contact și cererea de ofertă (cererile apar în panou, cu număr), generarea ambelor e-mailuri
  (notificare și confirmare), protecția la trimitere dublă;
- programatorul (`schedule:run`), redirecționarea fără „/” final, cache-ul pentru fișiere, pagina 404, `robots.txt`
  (probă / producție), sitemap, sliderul pe calculator și pe telefon, în română și în engleză.

**Neverificat**, pentru că depinde de serverul și conturile tale:
- trimiterea reală prin SMTP-ul hostingului. La probă, e-mailurile au fost scrise în jurnal, nu trimise;
- hostingul real (versiunea PHP, limitele, Terminalul), HTTPS și certificatul;
- integrările cu chei: Partner AI, Google Places (prospectare), GA4 / Google Ads. Rămân oprite până pui cheile și sunt
  afișate ca neconfigurate în panou;
- viteza pe serverul real. Măsoar-o după lansare cu PageSpeed Insights.

---

## 13. Actualizări ulterioare

La o versiune nouă primești un zip cu aplicația. Pași:
1. Fă backup la bază (phpMyAdmin → Export) și la `.env`.
2. Înlocuiește fișierele din `ferestrepartner/`, **păstrând** `.env`, `public/media/` și `storage/`.
3. Terminal, din `~/ferestrepartner`:

```bash
php artisan migrate --force
```

```bash
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

4. Dacă notele versiunii o cer: `php artisan fp:ai-index`, `php artisan fp:seo-inspect`.
