# Menjalankan demo online SKKKPS CRM lewat Cloudflare Tunnel (gratis, tanpa akun).
#
# Cara pakai (dari folder project):
#   powershell -ExecutionPolicy Bypass -File scripts\demo-online.ps1
#
# Yang dijalankan:
#   1. Server Laravel di http://127.0.0.1:8000 (jendela terpisah)
#   2. Scheduler antrian WhatsApp (jendela terpisah; selama WA_DRY_RUN=true hanya simulasi)
#   3. Cloudflare Tunnel -> URL publik https://xxxx.trycloudflare.com (tampil di jendela ini)
#
# Syarat: MySQL (Laragon/XAMPP) sudah menyala. URL berganti setiap kali skrip dijalankan,
# dan demo hanya online selama komputer ini menyala. Tekan Ctrl+C untuk mematikan tunnel.

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$cloudflared = (Get-Command cloudflared -ErrorAction SilentlyContinue).Source
if (-not $cloudflared) {
    $candidates = @(
        "$env:ProgramFiles\cloudflared\cloudflared.exe",
        "${env:ProgramFiles(x86)}\cloudflared\cloudflared.exe"
    )
    $cloudflared = $candidates | Where-Object { Test-Path $_ } | Select-Object -First 1
}
if (-not $cloudflared) {
    Write-Host 'cloudflared belum terpasang. Jalankan: winget install --id Cloudflare.cloudflared' -ForegroundColor Red
    exit 1
}

php artisan optimize:clear | Out-Null

# Beberapa worker supaya halaman & aset bisa dilayani bersamaan (php artisan serve default 1 proses).
Start-Process powershell -ArgumentList '-NoExit', '-Command', "`$env:PHP_CLI_SERVER_WORKERS=4; Set-Location '$root'; php artisan serve --host=127.0.0.1 --port=8000" -WindowStyle Minimized
Start-Process powershell -ArgumentList '-NoExit', '-Command', "Set-Location '$root'; php artisan schedule:work" -WindowStyle Minimized

Start-Sleep -Seconds 3
Write-Host ''
Write-Host 'Membuka tunnel... cari baris "https://....trycloudflare.com" di bawah.' -ForegroundColor Cyan
Write-Host 'Landing page : <URL>/'
Write-Host 'Admin panel  : <URL>/admin'
Write-Host ''

& $cloudflared tunnel --no-autoupdate --url http://127.0.0.1:8000
