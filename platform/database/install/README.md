# Baza de date pentru installer

`public/install.php` importă `ferestrepartner.sql.gz` din acest folder. Fișierul nu e în git: se generează la fiecare
pachet de livrare, dintr-o bază nouă în care s-a importat conținutul site-ului vechi:

```bash
php artisan migrate:fresh --force          # pe o bază goală, ex. DB_DATABASE=fp_release
php artisan fp:import-legacy && php artisan fp:crm-link
# tabelele care conțin adresa serverului de build se golesc; installer-ul și cron-ul le refac pentru adresa reală
mysql fp_release -e "TRUNCATE cache; TRUNCATE cache_locks; TRUNCATE sessions; TRUNCATE ai_chunks; TRUNCATE seo_audits; TRUNCATE seo_link_checks;"
mysqldump --single-transaction --no-tablespaces fp_release | grep -v '^/\*M!999999' | gzip -9 > database/install/ferestrepartner.sql.gz
```

Fără utilizatori, cereri sau parole: contul de administrator îl creează installer-ul.
