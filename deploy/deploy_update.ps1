# Update Aman Eduvay WebSaaS ke VPSIndonesia (/opt/websaas)
# PENTING: Mengecualikan folder storage/ agar master.sqlite dan seluruh tenant TIDAK PERNAH tertimpa!

$ErrorActionPreference = "Stop"

$ProjectDir = "C:\xampp\htdocs\websaas"
$RemoteHost = "deploy@38.101.58.133"
$RemotePort = 20193
$RemoteDir  = "/opt/websaas"
$Archive    = Join-Path $env:TEMP "websaas_upd.tar.gz"

if (Test-Path $Archive) { Remove-Item $Archive -Force }

Write-Host "[1/3] Mengemas kode websaas (tanpa .git, storage/, dan tests/)..." -ForegroundColor Cyan
tar --exclude=".git" --exclude="storage" --exclude="tests" -czf $Archive -C $ProjectDir .

Write-Host "[2/3] Mengunggah paket ke VPSIndonesia..." -ForegroundColor Cyan
scp -P $RemotePort $Archive "${RemoteHost}:/tmp/websaas_upd.tar.gz"
Remove-Item $Archive -Force

Write-Host "[3/3] Mengekstrak ke $RemoteDir dan merestart websaas-frankenphp..." -ForegroundColor Cyan
$RemoteCmd = "sudo mkdir -p $RemoteDir/storage/caddy_data $RemoteDir/storage/caddy_config && sudo tar -xzf /tmp/websaas_upd.tar.gz -C $RemoteDir && rm -f /tmp/websaas_upd.tar.gz && sudo chown -R www-data:www-data $RemoteDir && sudo -u www-data /usr/bin/frankenphp php-cli $RemoteDir/bin/init_db.php && sudo systemctl restart websaas-frankenphp && sudo systemctl is-active websaas-frankenphp"
ssh -p $RemotePort $RemoteHost $RemoteCmd

Write-Host "Selesai!" -ForegroundColor Green
