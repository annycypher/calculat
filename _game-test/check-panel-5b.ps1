# check-panel-5b.ps1 — функциональный тест фазы 5 (задание MASTER-FINAL.md, «Отзывы» 5.1–5.2).
#
# Что делает:
#   1) поднимает локальный PHP-сервер на корень сайта (127.0.0.1:8097);
#   2) запускает проверки _game-test\check-panel-5b.php;
#   3) гасит сервер и сохраняет отчёт в ..\shots\panel-5b.txt.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-panel-5b.ps1
# Тест работает со своим файлом content\reviews.json и своим пользователем: в конце возвращает
# content\reviews.json, content\users.json, лог действий и прежние версии файлов.
# Раздел 6 печатает отзывы в слоты страниц сайта и собирает страницу /reviews/, после чего
# все страницы сайта, sitemap.xml, копии в backups/files/ и сама /reviews/ возвращаются как было.
# Важно: тесты нельзя запускать параллельно — они делят content/users.json (см. PROGRESS.md).

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php    = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root   = Split-Path -Parent $PSScriptRoot                        # ...\calc_docs (корень сайта)
$shots  = Join-Path (Split-Path -Parent $root) 'shots'
$report = Join-Path $shots 'panel-5b.txt'
$log    = Join-Path $env:TEMP 'calcdoc-panel-5b-server.log'
$port   = 8097

if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

# Журнал входов панели (content\security\logins.json) — живые данные владельца: сервер и тест его пишут,
# поэтому сохраняем файл до прогона и возвращаем после. Не было файла — убираем следы теста.
$loginsPath = Join-Path $root 'content\security\logins.json'
$loginsBak  = if (Test-Path $loginsPath) { [System.IO.File]::ReadAllBytes($loginsPath) } else { $null }
if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }

$srv = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
    & $php (Join-Path $PSScriptRoot 'check-panel-5b.php') $report
    $code = $LASTEXITCODE
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

Write-Host ''
Write-Host "Код возврата: $code    Отчёт: $report    Лог сервера: $log"
# возвращаем журнал входов панели как было (или убираем, если его не было)
if ($null -ne $loginsBak) { [System.IO.File]::WriteAllBytes($loginsPath, $loginsBak) }
else { Remove-Item $loginsPath -Force -ErrorAction SilentlyContinue }

exit $code
