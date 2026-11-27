# check-wordstat-page.ps1 — живой HTTP-тест раздела «Спрос (Вордстат)» (панель).
# Поднимает локальный PHP-сервер (127.0.0.1:8097), гоняет check-wordstat-page.php,
# возвращает живые данные как было, кладёт отчёт в ..\shots\wordstat-page.txt.
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-wordstat-page.ps1

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php    = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root   = Split-Path -Parent $PSScriptRoot
$shots  = Join-Path (Split-Path -Parent $root) 'shots'
$report = Join-Path $shots 'wordstat-page.txt'
$log    = Join-Path $env:TEMP 'calcdoc-wordstat-server.log'
$port   = 8097

if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }
if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }

$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\wordstat.sqlite')) {
  $abs = Join-Path $root $rel
  $bytes = $null
  if (Test-Path $abs) { $bytes = [System.IO.File]::ReadAllBytes($abs) }
  $guard += , @($abs, $bytes)
}

$srv = Start-Process -FilePath $php `
       -ArgumentList @('-d', 'extension=pdo_sqlite', '-S', "127.0.0.1:$port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2

try {
    & $php -d extension=pdo_sqlite (Join-Path $PSScriptRoot 'check-wordstat-page.php') $report
    $code = $LASTEXITCODE
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

foreach ($g in $guard) {
  if ($null -ne $g[1]) { [System.IO.File]::WriteAllBytes($g[0], $g[1]) }
  else { Remove-Item $g[0] -Force -ErrorAction SilentlyContinue }
}

Write-Host ''
Write-Host "Код возврата: $code    Отчёт: $report    Лог сервера: $log"
exit $code
