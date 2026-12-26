# Aplicația Android pentru tableta de prezentare

O aplicație mică (Java, fără biblioteci externe) care arată pe tot ecranul catalogul `https://ferestrepartner.ro/tableta/`
și blochează tableta pe ea, ca administrator al dispozitivului (Device Owner + Lock Task).

- `MainActivity`: catalogul (WebView), colțul ascuns (7 atingeri) + PIN, raportul către site la fiecare minut, comenzile.
- `MaintenanceActivity`: ecranul de administrare (asociere, Wi-Fi, reîncărcare, eliberare).
- `Policy`: regulile de blocare (lock task, ecran de pornire, bara de sus, restricții, actualizări Android noaptea).
- `ProvisioningModeActivity`, `PolicyComplianceActivity`, `KioskAdmin`: configurarea cu codul QR la primul ecran.
- `Updater`: instalează singur o versiune nouă publicată pe site (verificată cu SHA-256).

Site-ul îi răspunde la `/tableta/api/asociere` și `/tableta/api/stare` și îi servește fișierul la `/tableta/aplicatie.apk`.

## Construire

Cu Android SDK (platforma 35) și Gradle 8:

```bash
FP_KEYSTORE=/cale/ferestrepartner-tableta.jks FP_KEYSTORE_PASSWORD=... ./build-release.sh
```

Scriptul pune aplicația semnată și `aplicatie.json` (versiunea, SHA-256, amprenta semnăturii pentru codul QR) în
`platform/resources/tableta/`. Pentru o versiune nouă: `versionCode` mai mare (`-PfpVersionCode=2` sau în
`app/build.gradle`). Cheia de semnare nu intră în repository; fiecare versiune trebuie semnată cu aceeași cheie.
