
param(
    [ValidateSet('WEBJS', 'NOWEB', 'GOWS')]
    [string]$Engine = 'WEBJS'
)

$ErrorActionPreference = 'Stop'

$name      = 'wa-chatbot-waha'
$volume    = 'wa_chatbot_waha_sessions'
$image     = 'devlikeapro/waha:latest'
$session   = 'ADMIN'
$apiKey    = '4c96327648574c9b9b470b290efb8513'
$dashPass  = 'acc59c9a8f67495ca9739bd5e9b41e1e'
$swaggerPw = 'acc59c9a8f67495ca9739bd5e9b41e1e'
$baseUrl   = 'http://127.0.0.1:3000'

Write-Host "==> Paksa hapus container lama ($name)..." -ForegroundColor Cyan
$rmProc = Start-Process -FilePath 'docker.exe' -ArgumentList 'rm','-f',$name `
    -PassThru -NoNewWindow -RedirectStandardOutput (Join-Path $env:TEMP 'waha-rm.out') -RedirectStandardError (Join-Path $env:TEMP 'waha-rm.err')
if (-not $rmProc.WaitForExit(30000)) {
    try { $rmProc.Kill() } catch { }
    Write-Host 'Peringatan: docker rm timeout, tapi lanjutkan comunque...' -ForegroundColor Yellow
}

Write-Host "==> Buat container baru (engine: $Engine)..." -ForegroundColor Cyan

$runArgs = @(
    'run', '-d',
    '--name', $name,
    '--restart', 'unless-stopped',
    '-p', '127.0.0.1:3000:3000',
    '--shm-size=1g',
    '--cap-add=SYS_ADMIN',
    '-v', "${volume}:/app/.sessions",
    '-e', "WAHA_API_KEY=$apiKey",
    '-e', "WAHA_API_KEY_PLAIN=$apiKey",
    '-e', 'WAHA_DASHBOARD_USERNAME=admin',
    '-e', "WAHA_DASHBOARD_PASSWORD=$dashPass",
    '-e', 'WHATSAPP_SWAGGER_USERNAME=admin',
    '-e', "WHATSAPP_SWAGGER_PASSWORD=$swaggerPw",
    '-e', "WHATSAPP_DEFAULT_ENGINE=$Engine",
    '-e', 'WAHA_ZIPPER=ZIPUNZIP',
    '-e', 'GODEBUG=netdns=cgo',
    '-e', 'CHOKIDAR_USEPOLLING=1',
    '-e', 'CHOKIDAR_INTERVAL=5000',
    '-e', 'NODE_OPTIONS=--max-old-space-size=2048',
    '-e', 'WAHA_WEBJS_PUPPETER_ARGS=--no-sandbox --disable-setuid-sandbox --disable-dev-shm-usage --disable-gpu',
    $image
)

docker @runArgs | Out-Null

Write-Host '==> Tunggu API WAHA siap...' -ForegroundColor Cyan
$headers = @{ 'X-Api-Key' = $apiKey }
$status  = $null

for ($i = 1; $i -le 40; $i++) {
    Start-Sleep -Seconds 3
    try {
        $info = Invoke-RestMethod -Uri "$baseUrl/api/sessions/$session" -Headers $headers -TimeoutSec 5
        $status = $info.status
        Write-Host "    [$i] status sesi: $status"
        if ($status -in @('WORKING', 'SCAN_QR_CODE', 'FAILED', 'STOPPED')) { break }
    } catch {
        Write-Host "    [$i] WAHA belum menjawab..."
    }
}

if ($status -eq 'STOPPED') {
    Write-Host '==> Sesi STOPPED, coba start...' -ForegroundColor Yellow
    try {
        Invoke-RestMethod -Method Post -Uri "$baseUrl/api/sessions/$session/start" -Headers $headers -TimeoutSec 30 | Out-Null
    } catch {
        Write-Host "    gagal start: $($_.Exception.Message)" -ForegroundColor Yellow
    }
}

Write-Host ''
Write-Host '==> Selesai.' -ForegroundColor Green
Write-Host "Dashboard : http://127.0.0.1:3000/dashboard  (admin / $dashPass)"
Write-Host "Status    : $status"

switch ($status) {
    'WORKING'        { Write-Host 'WhatsApp sudah terhubung.' -ForegroundColor Green }
    'SCAN_QR_CODE'   { Write-Host 'Buka dashboard lalu scan QR dari WhatsApp > Perangkat tertaut.' -ForegroundColor Yellow }
    'FAILED'         { Write-Host 'Sesi gagal. Cek log: docker logs --tail 80 wa-chatbot-waha' -ForegroundColor Red }
    default          { Write-Host 'Cek log: docker logs --tail 80 wa-chatbot-waha' -ForegroundColor Yellow }
}

