# check-seo-cron-line.ps1 — живой тест блока «Cron-строка для планировщика sweb»: страница настройки
# seo/setup.php, карточка того же блока на GSC-дашборде seo/index.php и пункт меню «Настройка GSC».
#
# Что делает:
#   1) поднимает локальный PHP-сервер (127.0.0.1:8097) на корень сайта;
#   2) запускает _game-test\check-seo-cron-line.php — тот создаёт временного админа по install-ключу,
#      входит в панель и проверяет настоящий HTML страниц seo/setup.php и seo/index.php (включая
#      вызов cron-gsc.php с верным и неверным токеном);
#   3) гасит сервер, возвращает данные сайта как было, кладёт отчёт в ..\shots\seo-cron-line.txt.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-seo-cron-line.ps1
# Тест трогает живые данные (users.json, журнал входов, content/seo/gsc.sqlite) — они копируются
# в память до прогона и возвращаются после. Вместе с другими panel-тестами не запускать.

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php    = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root   = Split-Path -Parent $PSScriptRoot                        # ...\calc_docs (корень сайта)
$shots  = Join-Path (Split-Path -Parent $root) 'shots'
$report = Join-Path $shots 'seo-cron-line.txt'
$log    = Join-Path $env:TEMP 'calcdoc-seo-cron-line-server.log'
$port   = 8097

if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }
if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }

# Живые данные владельца: сохраняем до прогона и возвращаем после (чего не было — то убираем).
$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\seo\gsc.sqlite')) {
  $abs = Join-Path $root $rel
  $bytes = $null
  if (Test-Path $abs) { $bytes = [System.IO.File]::ReadAllBytes($abs) }
  $guard += , @($abs, $bytes)
}

$srv = Start-Process -FilePath $php -ArgumentList @('-d', 'extension=pdo_sqlite', '-S', "127.0.0.1:$port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
    & $php -d extension=pdo_sqlite (Join-Path $PSScriptRoot 'check-seo-cron-line.php') $report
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
