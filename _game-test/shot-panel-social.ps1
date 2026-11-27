# shot-panel-social.ps1 — снимки раздела «Соцсети» (промпт 14, фаза 1).
#
# Что делает: поднимает свой PHP-сервер, входит в панель временным администратором,
# кладёт в content/social/stats-history.json демонстрационные снимки за 14 дней
# (чтобы график было видно, а не пустое состояние) и снимает четыре картинки в shots\:
#   panel-social-desktop.png          — 1500×1200, общий вид раздела;
#   mobile-360-admin-social.png       — 360×900, шапка + карточки каналов;
#   mobile-360-admin-social-card.png  — 360×900, раскрытое «Настроить» в карточке;
#   mobile-360-admin-social-add.png   — 360×900, раскрытая форма «Добавить канал»;
#   panel-social-bot-desktop.png      — 1500×1200, карточка «Бот @CalcDoc_bot» (якорь #bot);
#   mobile-360-admin-social-bot.png   — 360×900, та же карточка на телефоне.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\shot-panel-social.ps1
# Живые данные (пользователи, журналы, content/social/*.json) сохраняются до прогона
# и возвращаются после. Вместе с другими panel-скриптами не запускать.

param(
  [int]$Port = 8097,
  [string]$OutDir = '',
  [int]$WaitMs = 3500
)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php   = 'C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
if (-not (Test-Path $php)) { $php = (Get-Command php -ErrorAction SilentlyContinue).Source }
$root  = Split-Path -Parent $PSScriptRoot
$shots = if ($OutDir -ne '') { $OutDir } else { Join-Path (Split-Path -Parent $root) 'shots' }
$log   = Join-Path $env:TEMP 'calcdoc-shot-panel-social-server.log'
$base  = "http://127.0.0.1:$Port/admin-panel-x7k2"

if (-not $php)              { Write-Host 'Не найден php.exe'; exit 2 }
if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\logs\social-stats.log',
                   'content\social\channels.json', 'content\social\stats-history.json',
                   'content\social\posts-log.json', 'content\social\telegram.json',
                   'content\social\tg-allowlist.json', 'content\social\tg-state.json',
                   'content\social\tg-reminders.json')) {
  $abs = Join-Path $root $rel
  $bytes = $null
  if (Test-Path $abs) { $bytes = [System.IO.File]::ReadAllBytes($abs) }
  $guard += , @($abs, $bytes)
}

# Демо-история на 14 дней: ровная линия роста, чтобы график и «+7 дней» были не пустыми.
$snaps = @()
for ($i = 13; $i -ge 0; $i--) {
  $d = (Get-Date).AddDays(-$i).ToString('yyyy-MM-dd')
  $snaps += [pscustomobject]@{
    date = $d; channel_id = 'ch-tg-main'; subscribers = (1180 + (13 - $i) * 9)
    views = $null; source = 'api'; updated = "$d 09:00:00"
  }
}
$demo = [pscustomobject]@{ version = 1; updated = ((Get-Date).ToString('yyyy-MM-dd') + ' 09:00:00'); snapshots = $snaps }
# ВАЖНО: без BOM — json_decode() в PHP спотыкается на BOM и вернёт пустую историю.
[System.IO.File]::WriteAllText((Join-Path $root 'content\social\stats-history.json'),
  ($demo | ConvertTo-Json -Depth 6), (New-Object System.Text.UTF8Encoding($false)))

# Демо-состояние бота: белый список и «последний опрос», чтобы карточка не была пустой.
$allow = [pscustomobject]@{ version = 1; updated = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss'); users = @(
  [pscustomobject]@{ id = 100000001; name = 'Владелец'; role = 'owner'; added = '2026-10-24 10:00:00'; last_seen = '2026-10-25 08:40:00' },
  [pscustomobject]@{ id = 100000002; name = 'Помощник'; role = 'owner'; added = '2026-10-25 09:15:00'; last_seen = '2026-10-24 19:10:00' }
) }
[System.IO.File]::WriteAllText((Join-Path $root 'content\social\tg-allowlist.json'),
  ($allow | ConvertTo-Json -Depth 6), (New-Object System.Text.UTF8Encoding($false)))
$state = [pscustomobject]@{ version = 1; offset = 100000123; updated = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss');
  last_poll = '2026-10-25 08:55:00'; last_error = '';
  updates = 14; replies = 12 }
[System.IO.File]::WriteAllText((Join-Path $root 'content\social\tg-state.json'),
  ($state | ConvertTo-Json -Depth 4), (New-Object System.Text.UTF8Encoding($false)))

$srv = Start-Process -FilePath $php -ArgumentList @('-d', 'extension=pdo_sqlite', '-S', "127.0.0.1:$Port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
    $cookie = ((& $php (Join-Path $PSScriptRoot 'panel-session-cookie.php') $base) -join '')
    if ($LASTEXITCODE -ne 0 -or $cookie -eq '') { throw ('не удалось войти в панель (код ' + $LASTEXITCODE + ')') }
    Write-Host ('cookie сессии получена: ' + ($cookie -split '=')[0] + '=…')

    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php') `
        -Out (Join-Path $shots 'panel-social-desktop.png') -Cookie $cookie -WaitMs $WaitMs -Width 1500 -Height 1700
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php') `
        -Out (Join-Path $shots 'mobile-360-admin-social.png') -Cookie $cookie -WaitMs $WaitMs -Width 360 -Height 900 -Mobile
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php?open=card') `
        -Out (Join-Path $shots 'mobile-360-admin-social-card.png') -Cookie $cookie -WaitMs $WaitMs -Width 360 -Height 900 -Mobile
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php?open=add') `
        -Out (Join-Path $shots 'mobile-360-admin-social-add.png') -Cookie $cookie -WaitMs $WaitMs -Width 360 -Height 900 -Mobile
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php#bot') `
        -Out (Join-Path $shots 'panel-social-bot-desktop.png') -Cookie $cookie -WaitMs $WaitMs -Width 1500 -Height 1200
    & (Join-Path $PSScriptRoot 'cdp-shot.ps1') -Url ($base + '/social.php#bot') `
        -Out (Join-Path $shots 'mobile-360-admin-social-bot.png') -Cookie $cookie -WaitMs $WaitMs -Width 360 -Height 900 -Mobile
} finally {
    if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

foreach ($g in $guard) {
  if ($null -ne $g[1]) { [System.IO.File]::WriteAllBytes($g[0], $g[1]) }
  else { Remove-Item $g[0] -Force -ErrorAction SilentlyContinue }
}

Write-Host ''
Write-Host ('Куда смотреть: ' + $shots + '   Лог сервера: ' + $log)
