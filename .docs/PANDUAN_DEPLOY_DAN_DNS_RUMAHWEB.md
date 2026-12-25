# Panduan Deploy VPSIndonesia & DNS Rumahweb — Eduvay WebSaaS

Panduan ini disusun khusus untuk lingkungan aktif VPSIndonesia (`2 vCPU / 3 GB RAM / 40 GB NVMe`, IP **`38.101.58.133`**, SSH port **`20193`**) dan domain **`eduvay.my.id`** di Rumahweb.

---

## 1. Pengaturan DNS / A Record di Rumahweb (Zero Downtime)

> **Peringatan Penting:**
> - **Jangan ubah Nameserver ke `ns3/ns4.vpsindonesia.co.id`** (terbukti membalas `Query refused`).
> - Gunakan **Managed DNS Rumahweb**: `nsid1.rumahweb.com`, `nsid2.rumahweb.net`, `nsid3.rumahweb.biz`, `nsid4.rumahweb.org`.
> - **Pertahankan** seluruh record eksisting agar layanan lama di shared hosting (`202.104.43.231`) tidak mati.

Di **Clientzone Rumahweb → Domain → `eduvay.my.id` → Manajemen DNS**, pastikan A Record (TTL `300`) berisi:

| Type | Host / Name | Target IP | Keterangan |
| :--- | :--- | :--- | :--- |
| `A` | `@` | `202.104.43.231` | Eksisting shared hosting (pertahankan) |
| `A` | `www` | `202.104.43.231` | Eksisting shared hosting (pertahankan) |
| `A` | `edu` | `202.104.43.231` | Eksisting shared hosting (pertahankan) |
| `A` | `emodul` | `202.104.43.231` | Eksisting shared hosting (pertahankan) |
| `A` | `vps` | `38.101.58.133` | Eksisting Eduvay Octane (port `8000`) |
| `A` | `absen-vps` | `38.101.58.133` | Eksisting Warukulon (port `8001`) |
| `A` | `ws-vps` | `38.101.58.133` | Eksisting Realtime WS (port `3002`) |
| `A` | **`panel`** | **`38.101.58.133`** | **BARU — Panel Superadmin WebSaaS** |
| `A` | **`*`** *(wildcard)* | **`38.101.58.133`** | **BARU — Semua subdomain sekolah otomatis aktif** |

> *(Jika Anda masih memakai email/cPanel lama di `mail`, `webmail`, atau `cpanel`, tambahkan A Record eksplisit ketiganya ke `202.104.43.231` sebelum menambahkan wildcard `*`.)*

### Verifikasi DNS dari PowerShell Windows
```powershell
"panel.eduvay.my.id","sdn1uji.eduvay.my.id","edu.eduvay.my.id","eduvay.my.id" | ForEach-Object {
    $r = Resolve-DnsName $_ -Type A -Server nsid1.rumahweb.com -ErrorAction SilentlyContinue
    if ($r) { "$_ -> $($r.IPAddress -join ', ')" } else { "$_ -> TIDAK ADA" }
}
```
Hasil benar: `panel` dan `sdn1uji` → `38.101.58.133`, sementara `eduvay.my.id` dan `edu` tetap → `202.104.43.231`.

---

## 2. Instalasi Awal di VPSIndonesia (`/opt/websaas`, Port `8002`)

> **Wajib `/opt/websaas`, BUKAN `/var/www`** — direktori `/var/www` pernah hilang saat reboot di VPSIndonesia Anda.

1. Dari **PowerShell Windows lokal**, jalankan skrip update aman (otomatis mengecualikan `storage/`):
   ```powershell
   powershell -ExecutionPolicy Bypass -File "C:\xampp\htdocs\websaas\deploy\deploy_update.ps1"
   ```
   *(Untuk instalasi perdana sebelum service ada, jalankan langkah 2–5 di SSH VPS).*

2. Di **SSH VPS**, pasang `php-websaas.ini` dan unit `systemd`:
   ```bash
   sudo cp /opt/websaas/deploy/php-websaas.ini /etc/php-zts/conf.d/99-websaas.ini
   sudo cp /opt/websaas/deploy/websaas-frankenphp.service /etc/systemd/system/websaas-frankenphp.service
   sudo systemctl daemon-reload
   sudo systemctl enable --now websaas-frankenphp
   sudo systemctl status websaas-frankenphp --no-pager
   ```

3. Cek ekstensi wajib FrankenPHP (`pdo_sqlite`, `zip`, `gd`):
   ```bash
   /usr/local/bin/frankenphp php-cli -r "foreach(['pdo_sqlite','zip','gd'] as \$e) echo \$e.':'.(extension_loaded(\$e)?'YES':'NO').PHP_EOL;"
   ```

4. Reset / ganti password superadmin awal langsung dari CLI:
   ```bash
   sudo -u www-data php /opt/websaas/bin/reset_superadmin.php superadmin "PasswordKuatAnda#2026" "Super Admin"
   ```
   *(Kredensial default awal saat `master.sqlite` pertama kali dibuat: `superadmin` / `EduvayAdmin#2026` — sistem wajib meminta ganti password saat login pertama.)*

5. Tambahkan snippet `deploy/Caddyfile.snippet` ke `/etc/caddy/Caddyfile`, validasi, lalu reload Caddy:
   ```bash
   sudo caddy validate --config /etc/caddy/Caddyfile
   sudo systemctl reload caddy
   ```

6. Uji endpoint `ask` Caddy secara lokal:
   ```bash
   curl -i "http://127.0.0.1:8002/api/check-domain.php?domain=panel.eduvay.my.id"
   # Harus HTTP 200 "ok panel"
   curl -i "http://127.0.0.1:8002/api/check-domain.php?domain=edu.eduvay.my.id"
   # Harus HTTP 403 "reserved"
   ```

---

## 3. Kontrak File ZIP Proyek Web Sekolah

Agar proyek web sekolah yang Anda buat nanti **langsung jalan mulus & datanya aman saat update**:

1. **Struktur root ZIP**: `index.php` (mode PHP+SQLite) atau `index.html` (mode statis) boleh langsung di root ZIP **atau** di dalam 1 folder pembungkus tunggal (uploader otomatis mengupas 1 level).
2. **Pisahkan data persisten** ke folder berikut agar **otomatis dilewati (tidak ditimpa)** saat re-upload ZIP update:
   - `data/` (mis. `data/school.sqlite`)
   - `db/`
   - `storage/`
   - `uploads/` (foto dokumentasi yang di-upload admin sekolah)
   - `saas_data/`
   - File `*.db`, `*.sqlite*`, `.env`, `config.local.php`
3. **Wajib keamanan di form upload foto admin sekolah**:
   - Validasi ekstensi hanya `jpg`, `jpeg`, `png`, `webp`.
   - Verifikasi `getimagesize()` dan MIME type `finfo`.
   - Jangan pernah menaruh file `.php` di dalam folder `uploads/` (uploader & Caddy keduanya memblokirnya).
   - **Auto-resize & kompresi ke WebP** (max lebar `1280px`) agar kuota **250 MB/sekolah** & disk **40 GB NVMe** VPS tidak cepat penuh.
4. **Update kode `websaas` pusat**: selalu gunakan `deploy/deploy_update.ps1` (tidak pernah menyertakan `storage/`).
