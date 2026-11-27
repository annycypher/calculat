# check-blog-cards.ps1 — сквозной тест кнопки «Обновить карточки блога» (раздел «Статьи»).
#
# Что делает:
#   1) поднимает локальный PHP-сервер на корень сайта (127.0.0.1:8096);
#   2) запускает проверки _game-test\check-blog-cards.php;
#   3) гасит сервер и сохраняет отчёт в ..\shots\panel-blog-cards.txt.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-blog-cards.ps1
#
# Тест работает своим пользователем и своим файлом данных: в конце возвращает
# content\articles.json, content\users.json, content\changes.json, blog\index.html, rss.xml
# и убирает созданные им копии в backups\files\. Важно: тесты нельзя запускать параллельно
# — они делят content\users.json (см. PROGRESS.md).

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) { $php = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe' }
$root   = Split-Path -Parent $PSScriptRoot                      # ...\calc_docs (корень сайта)
$shots  = Join-Path $root 'shots'
$report = Join-Path $shots 'panel-blog-cards.txt'
$log    = Join-Path $env:TEMP 'calcdoc-panel-blog-cards-server.log'
$port   = 8096

if (-not (Test-Path $php)) { Write-Host "Не найден php.exe: $php"; exit 2 }
if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

# Журнал входов панели — живые данные владельца: сервер и тест его пишут, поэтому возвращаем как было.
$loginsPath = Join-Path $root 'content\security\logins.json'
$loginsBak  = if (Test-Path $loginsPath) { [System.IO.File]::ReadAllBytes($loginsPath) } else { $null }

$srv = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
    & $php (Join-Path $PSScriptRoot 'check-blog-cards.php') $port 2>&1 | Tee-Object -FilePath $report
    $code = $LASTEXITCODE
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

if ($null -ne $loginsBak) { [System.IO.File]::WriteAllBytes($loginsPath, $loginsBak) }
else { Remove-Item $loginsPath -Force -ErrorAction SilentlyContinue }

Write-Host ''
Write-Host "Код возврата: $code    Отчёт: $report    Лог сервера: $log"
exit $code
