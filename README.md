# Eduvay WebSaaS

Platform manajemen subdomain website sekolah untuk **Eduvay** (`panel.eduvay.my.id` → `*.eduvay.my.id`) berbasis **PHP Native + SQLite (WAL)** tanpa dependensi Node/Composer.

## Fitur Utama
- **Panel Superadmin (`panel.eduvay.my.id`)**: CRUD subdomain sekolah, filter status/mode, indikator kuota disk, suspend/aktifkan (maintenance + blokir On-Demand TLS), multi-superadmin, log aktivitas, *reserved subdomain list*, dan mode terang/gelap.
- **Upload & Update File ZIP Aman**:
  - Anti *Zip-Slip* (`../`, path absolut, null byte), anti symlink, batas ukuran ZIP (default `50 MB`) & ekstrak (`150 MB`), *strip* otomatis 1 folder pembungkus root.
  - **Preserve Rules**: saat update ZIP, folder/file persisten (`data/`, `db/`, `storage/`, `uploads/`, `saas_data/`, `*.db`, `*.sqlite*`, `.env`, `config.local.php`) **tidak ditimpa**.
  - **Backup & Rollback 1 Klik**: auto-backup kode lama sebelum update, backup penuh (kode + data), download ZIP backup, dan rollback kode.
- **Dual Mode Tenant**: `php_sqlite` (PHP Native + SQLite) & `static` (HTML/CSS/JS statis murni).
- **Siap Caddy On-Demand TLS**: endpoint internal `/api/check-domain.php` + snippet `deploy/Caddyfile.snippet` dengan blokir publik file sensitif (`*.db`, `*.sqlite*`, `*.sql`, `*.zip`, `*.log`, `.env`) & blokir eksekusi PHP di folder `uploads/`.

## Menjalankan Secara Lokal
```powershell
php bin/init_db.php
php -S 127.0.0.1:8002 -t public public/router.php
```
- Panel Superadmin: `http://127.0.0.1:8002/superadmin/`
- Akun awal: `superadmin` / `EduvayAdmin#2026` *(wajib diganti saat login pertama)*
- Uji subdomain tenant di lokal: `http://127.0.0.1:8002/?__tenant=<slug>`

## Dokumentasi & Deploy VPSIndonesia
- [Panduan Deploy VPSIndonesia & DNS Rumahweb](.docs/PANDUAN_DEPLOY_DAN_DNS_RUMAHWEB.md)
- Skrip update aman (mengecualikan `storage/`): `deploy/deploy_update.ps1`
- Suite test otomatis: `php tests/run_tests.php`
