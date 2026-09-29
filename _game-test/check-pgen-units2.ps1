# check-pgen-units2.ps1 — приёмка партии units-2 (20 черновиков) до публикации.
#
# Что делает:
#   1) кладёт бэкап датасета content\pgen-items.json в _backup\2026-09-29-units2-scan\
#      (панельный скан записывает в датасет баллы и статусы — это и есть цель шага);
#   2) поднимает локальный PHP-сервер (127.0.0.1:8096) на корень сайта;
#   3) запускает _game-test\check-pgen-units2.php — тот входит в панель временным админом
#      по install-ключу, жмёт кнопку «Скан черновиков (QA по неопубликованным)» и проверяет
#      результаты, дубли, ссылки seo-links и карты сайта;
#   4) гасит сервер, возвращает живые данные сайта как было (users.json, журналы),
#      кладёт отчёт в ..\shots\pgen-units2.txt.
#
# Страницы сайта не публикуются и на хостинг не заливаются.
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-pgen-units2.ps1
# Вместе с другими panel-тестами не запускать.

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php    = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root   = Split-Path -Parent $PSScriptRoot                        # ...\calc_docs (корень сайта)
$shots  = Join-Path (Split-Path -Parent $root) 'shots'
$report = Join-Path $shots 'pgen-units2.txt'
$log    = Join-Path $env:TEMP 'calcdoc-pgen-units2-server.log'
$ca     = Join-Path $root 'cacert.pem'
$port   = 8096

if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }
if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }

# Бэкап датасета: скан запишет в него баллы и статусы черновиков.
$bakDir = Join-Path $root '_backup\2026-09-29-units2-scan'
if (-not (Test-Path $bakDir)) { New-Item -ItemType Directory -Path $bakDir | Out-Null }
Copy-Item (Join-Path $root 'content\pgen-items.json') (Join-Path $bakDir 'pgen-items.json.before') -Force

# Живые данные владельца: сохраняем до прогона и возвращаем после (чего не было — то убираем).
$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json')) {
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
    & $php -d extension=pdo_sqlite (Join-Path $PSScriptRoot 'check-pgen-units2.php') $report
    $code = $LASTEXITCODE
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

foreach ($g in $guard) {
  if ($null -ne $g[1]) { [System.IO.File]::WriteAllBytes($g[0], $g[1]) }
  else { Remove-Item $g[0] -Force -ErrorAction SilentlyContinue }
}

Write-Host ''
Write-Host "Код возврата: $code    Отчёт: $report    Бэкап датасета: $bakDir    Лог сервера: $log"
exit $code
