# Panduan Lengkap Deploy VPSIndonesia & DNS Rumahweb — Eduvay WebSaaS

Dokumen ini disusun berdasarkan kondisi **live terverifikasi** VPSIndonesia (`2 vCPU / 3 GB RAM / 40 GB NVMe`, IP **`38.101.58.133`**, SSH port **`20193`**, Caddy `v2.11.9`, FrankenPHP `/usr/bin/frankenphp` PHP `8.5.14`).

---

## 1. Status Deploy VPSIndonesia (Sudah Terpasang & Aktif)

| Komponen | Lokasi / Nilai | Status |
| :--- | :--- | :--- |
| Aplikasi & Kode | `/opt/websaas` (bukan `/var/www`) | Aktif |
| Storage Persisten | `/opt/websaas/storage/` (`master.sqlite`, `tenants/`, `caddy_data/`, `caddy_config/`) | Terisolasi & `chown www-data` |
| Service Systemd | `websaas-frankenphp.service` (`127.0.0.1:8002`, `admin off`, `auto_https off`) | **`active` (enabled)** |
| Konfigurasi FrankenPHP | `/opt/websaas/deploy/frankenphp.Caddyfile` (`upload_max_filesize=55M`, `post_max_size=60M`, `opcache.validate_timestamps=1`) | Aktif |
| Caddy Proxy Depan | `/etc/caddy/Caddyfile` (backup lama: `/etc/caddy/Caddyfile.bak_`) | **`Valid configuration`, reloaded** |
| Ekstensi PHP | `pdo_sqlite: YES`, `zip: YES`, `gd: YES` | Lengkap |
| Beban RAM Tambahan | ~13 MB (`1221 MB` → `1234 MB` dari `2972 MB`) | Sangat ringan |

Seluruh layanan eksisting tetap **`active`** dan mengembalikan **HTTP `200`**:
- `https://eduvay.my.id` (`127.0.0.1:8000`) → `200`
- `https://vps.eduvay.my.id` (`127.0.0.1:8000`) → `200`
- `https://absen-vps.eduvay.my.id` (`127.0.0.1:8001`) → `200`
- `https://ws-vps.eduvay.my.id/health` (`127.0.0.1:3002`) → `200`

---

## 2. Langkah Wajib yang Tinggal Anda Lakukan di Rumahweb (2 A Record Baru)

Saat diverifikasi langsung ke `nsid1.rumahweb.com`, status DNS Anda saat ini:

| Host / Name | Target IP Saat Ini | Tindakan |
| :--- | :--- | :--- |
| `@` (`eduvay.my.id`) | `38.101.58.133` | **Pertahankan** |
| `www` | `38.101.58.133` | **Pertahankan** |
| `vps` | `38.101.58.133` | **Pertahankan** |
| `absen-vps` | `38.101.58.133` | **Pertahankan** |
| `ws-vps` | `38.101.58.133` | **Pertahankan** |
| `edu` | `202.104.43.231` | **Pertahankan** (shared hosting lama) |
| `emodul` | `202.104.43.231` | **Pertahankan** (shared hosting lama) |
| **`panel`** | *(belum ada)* | **TAMBAHKAN A Record → `38.101.58.133` (TTL `300`)** |
| **`*`** *(wildcard)* | *(belum ada)* | **TAMBAHKAN A Record → `38.101.58.133` (TTL `300`)** |

### Langkah Klik di Clientzone Rumahweb
1. Login ke **Clientzone Rumahweb** → menu **Domain** → pilih **`eduvay.my.id`** → **Manajemen DNS**.
2. Pastikan Nameserver tetap **Managed DNS Rumahweb**: `nsid1.rumahweb.com`, `nsid2.rumahweb.net`, `nsid3.rumahweb.biz`, `nsid4.rumahweb.org` *(jangan ubah ke `ns3/ns4.vpsindonesia.co.id`)*.
3. Tambahkan **2 record baru** berikut:
   - **Record 1**: Type = `A`, Name/Host = `panel`, Value/Target = `38.101.58.133`, TTL = `300`
   - **Record 2**: Type = `A`, Name/Host = `*`, Value/Target = `38.101.58.133`, TTL = `300`
   *(Catatan: record spesifik `edu` dan `emodul` tetap menang atas wildcard `*` sehingga shared hosting lama tetap aman. Bila masih memakai `mail`/`webmail`/`cpanel` di shared hosting lama, tambahkan juga A Record eksplisit ketiganya ke `202.104.43.231`.)*
4. Simpan perubahan, lalu verifikasi dari **PowerShell Windows**:
   ```powershell
   "panel.eduvay.my.id","sdnwarukulon.eduvay.my.id","edu.eduvay.my.id","emodul.eduvay.my.id","eduvay.my.id" | ForEach-Object {
       $r = Resolve-DnsName $_ -Type A -Server nsid1.rumahweb.com -ErrorAction SilentlyContinue
       if ($r) { "$_ -> $($r.IPAddress -join ', ')" } else { "$_ -> TIDAK ADA" }
   }
   ```
   **Output yang benar:** `panel` dan `sdnwarukulon` → `38.101.58.133`, sedangkan `edu` & `emodul` tetap → `202.104.43.231`.
5. Setelah DNS mengarah ke `38.101.58.133`, langsung buka **`https://panel.eduvay.my.id/superadmin/`** — Caddy otomatis menerbitkan sertifikat SSL Let's Encrypt (*On-Demand TLS*) dalam beberapa detik!

---

## 3. Login Pertama & Ganti Password Superadmin

- URL Panel: **`https://panel.eduvay.my.id/superadmin/`**
- Username awal: **`superadmin`**
- Password awal: **`EduvayAdmin#2026`** *(sistem wajib meminta Anda mengganti password saat login pertama)*

Atau langsung ganti password lewat CLI di SSH VPS kapan saja:
```bash
sudo -u www-data WEBSAAS_STORAGE_DIR=/opt/websaas/storage /usr/bin/frankenphp php-cli /opt/websaas/bin/reset_superadmin.php superadmin "PasswordKuatAnda#2026" "Super Admin"
```

---

## 4. Cara Pakai Harian (Buat Subdomain & Upload ZIP Web Sekolah)

1. Login ke `https://panel.eduvay.my.id/superadmin/`.
2. Klik **+ Subdomain Baru** → isi Nama Sekolah, Slug (mis. `sdnwarukulon`), pilih Mode (`PHP Native + SQLite` atau `HTML Statis`), lalu upload **`web sekolah.zip`** (opsional; bisa dibuat kosong dulu).
3. Setelah disimpan, langsung buka **`https://sdnwarukulon.eduvay.my.id`** — Caddy otomatis memeriksa `/api/check-domain.php`, menerbitkan SSL, dan menampilkan website sekolah!
4. **Update ZIP versi baru**: buka menu **Kelola / Upload ZIP** pada sekolah tersebut → centang *Pertahankan data persisten* (`data/`, `db/`, `storage/`, `uploads/`, `saas_data/`, `*.db`, `*.sqlite*`, `.env`) & *Backup kode lama otomatis*.

> **Catatan penting untuk `web sekolah.zip` Anda saat ini:**
> - Proyek `web sekolah.zip` berisi `firestore.rules` dan `storage.rules` serta 100% HTML/CSS/JS + Firebase (tanpa PHP). Gunakan mode **`PHP Native + SQLite`** jika tetap ingin mengunggah `.zip` berisi file `.rules`/`.md` apa adanya (karena mode `HTML Statis` memblokir ekstensi non-web seperti `.rules`), **atau** hapus file `firestore.rules`, `storage.rules`, `firebase.json`, `FIREBASE_SETUP.md` dari ZIP jika ingin memakai mode `HTML Statis`.

---

## 5. Cara Update Kode `websaas` Pusat ke VPS & Perintah Perawatan

**Update aman dari PowerShell Windows lokal** (otomatis mengecualikan `storage/` agar `master.sqlite` dan seluruh tenant tidak tertimpa):
```powershell
powershell -ExecutionPolicy Bypass -File "C:\xampp\htdocs\websaas\deploy\deploy_update.ps1"
```

**Cek status & log di SSH VPS:**
```bash
sudo systemctl status websaas-frankenphp --no-pager
sudo journalctl -u websaas-frankenphp -n 50 --no-pager
sudo systemctl status caddy --no-pager
```

**Rollback `/etc/caddy/Caddyfile` jika suatu saat diperlukan:**
```bash
sudo cp /etc/caddy/Caddyfile.bak_ /etc/caddy/Caddyfile && sudo systemctl reload caddy
```

---

## 6. Kontrak File ZIP Proyek Web Sekolah

1. `index.php` (mode PHP+SQLite) atau `index.html` (mode statis) boleh langsung di root ZIP **atau** di dalam 1 folder pembungkus tunggal (uploader otomatis mengupas 1 level — termasuk ZIP buatan Windows/7-Zip).
2. Pisahkan data persisten ke `data/`, `db/`, `storage/`, `uploads/`, `saas_data/` (serta file `*.db`, `*.sqlite*`, `.env`, `config.local.php`) agar selalu aman saat update ZIP.
3. Di form upload foto admin sekolah: validasi ekstensi (`jpg/jpeg/png/webp`), `getimagesize()`, MIME check, larang `.php` di `uploads/`, dan lakukan **auto-resize & kompresi WebP** agar sisa disk VPS **`30 GB`** tetap awet.
