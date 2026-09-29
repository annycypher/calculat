# shot-panel-cron.ps1 — скриншоты блока «Cron-строка для планировщика sweb» в панели.
#
# Зачем: локальный предпросмотр SEO-раздела отдаёт 500 — в локальном php.ini выключен pdo_sqlite,
# а включать его владельцу не хочется. Этот скрипт поднимает свой PHP-сервер с включённым драйвером,
# входит в панель временным админом и снимает две страницы в shots\:
#   seo-cron-setup.png     — страница настройки GSC (блок первым, выше «Как подключить»);
#   seo-cron-dashboard.png — GSC-дашборд (карточка со строкой перед метриками) и пункт меню.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\shot-panel-cron.ps1
# Живые данные (users.json, журналы, content/seo/gsc.sqlite) сохраняются до прогона и возвращаются
# после. Вместе с другими panel-тестами и скриншотами не запускать.

param(
  [int]$Port = 8098,
  [string]$OutDir = '',
  [int]$WaitMs = 4000
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php   = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
$root  = Split-Path -Parent $PSScriptRoot                       # ...\calc_docs
$shots = if ($OutDir -ne '') { $OutDir } else { Join-Path (Split-Path -Parent $root) 'shots' }
$log   = Join-Path $env:TEMP 'calcdoc-shot-panel-cron-server.log'
$base  = "http://127.0.0.1:$Port/admin-panel-x7k2"

if (-not (Test-Path $php))   { Write-Host "Не найден php.exe: $php"; exit 2 }
if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

# Живые данные владельца: сохраняем до прогона и возвращаем после (чего не было — то убираем).
$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\seo\gsc.sqlite')) {
  $abs = Join-Path $root $rel
  $bytes = $null
  if (Test-Path $abs) { $bytes = [System.IO.File]::ReadAllBytes($abs) }
  $guard += , @($abs, $bytes)
}

$srv = Start-Process -FilePath $php -ArgumentList @('-d', 'extension=pdo_sqlite', '-S', "127.0.0.1:$Port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
    $cookie = ((& $php (Join-Path $PSScriptRoot 'panel-session-cookie.php') $base) -join '')
    if ($LASTEXITCODE -ne 0 -or $cookie -eq '') { throw ('не удалось войти в панель (код ' + $LASTEXITCODE + ')') }
    Write-Host ('cookie сессии получена: ' + ($cookie -split '=')[0] + '=…')

    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/seo/index.php') `
        -Out (Join-Path $shots 'seo-cron-dashboard.png') -Cookie $cookie -WaitMs $WaitMs -Width 1500 -Height 1000
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/seo/setup.php') `
        -Out (Join-Path $shots 'seo-cron-setup.png') -Cookie $cookie -WaitMs $WaitMs -Width 1500 -Height 1000
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

foreach ($g in $guard) {
  if ($null -ne $g[1]) { [System.IO.File]::WriteAllBytes($g[0], $g[1]) }
  else { Remove-Item $g[0] -Force -ErrorAction SilentlyContinue }
}

Write-Host ''
Write-Host ('Куда смотреть: ' + $shots + '   Лог сервера: ' + $log)
