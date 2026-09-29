# check-pgen-tracker.ps1 — живой тест трекера партий pSEO (pgen.php): дедупликация партий,
# источник URL только из опубликованных партий, удаление неверных партий, проверка индексации
# через URL Inspection API и контрольный тест проверки.
#
# Что делает:
#   1) поднимает локальный PHP-сервер (127.0.0.1:8095) на корень сайта с pdo_sqlite и CA-сертификатами
#      (тест ходит в живой Google API URL Inspection);
#   2) запускает _game-test\check-pgen-tracker.php — тот входит в панель временным админом
#      по install-ключу и проверяет настоящий HTML страницы pgen.php и настоящие операции трекера;
#   3) гасит сервер, возвращает данные сайта как было, кладёт отчёт в ..\shots\pgen-tracker.txt.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-pgen-tracker.ps1
# Тест трогает живые данные (users.json, журнал входов, content/seo/gsc.sqlite) — они копируются
# в память до прогона и возвращаются после. Вместе с другими panel-тестами не запускать.

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php    = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root   = Split-Path -Parent $PSScriptRoot                        # ...\calc_docs (корень сайта)
$shots  = Join-Path (Split-Path -Parent $root) 'shots'
$report = Join-Path $shots 'pgen-tracker.txt'
$log    = Join-Path $env:TEMP 'calcdoc-pgen-tracker-server.log'
$ca     = Join-Path $root 'cacert.pem'
$port   = 8095

if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }
if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }
if (-not (Test-Path $ca))    { Write-Host "Не найден cacert.pem: $ca"; exit 2 }

# Живые данные владельца: сохраняем до прогона и возвращаем после (чего не было — то убираем).
$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\seo\gsc.sqlite', 'content\seo\gsc.sqlite-wal',
                   'content\seo\gsc.sqlite-shm')) {
  $abs = Join-Path $root $rel
  $bytes = $null
  if (Test-Path $abs) { $bytes = [System.IO.File]::ReadAllBytes($abs) }
  $guard += , @($abs, $bytes)
}

$srv = Start-Process -FilePath $php `
       -ArgumentList @('-d', 'extension=pdo_sqlite', '-d', "curl.cainfo=$ca", '-S', "127.0.0.1:$port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2

try {
    & $php -d extension=pdo_sqlite -d "curl.cainfo=$ca" (Join-Path $PSScriptRoot 'check-pgen-tracker.php') $report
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
