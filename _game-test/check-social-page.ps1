# check-social-page.ps1 — живая проверка раздела «Соцсети» через HTTP (промпт 14, фаза 1).
#
# Зачем: check-social.php проверяет движок, а этот скрипт проверяет саму страницу:
# формы, CSRF, редиректы и то, что после POST данные действительно легли в JSON.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-social-page.ps1
# Что проверяем по шагам:
#   1) страница открывается и содержит заголовок раздела, карточку канала и блок «Отправки статей»;
#   2) «Добавить канал» → канал появляется в content/social/channels.json;
#   3) «Внести цифры» → снимок появляется в stats-history.json;
#   4) «Отметить отправку» → запись в posts-log.json, затем снятие отметки её убирает;
#   5) «Удалить канал» убирает ручной канал из реестра.
# Живые данные возвращаются как было; код возврата 0 — всё прошло, 1 — есть провалы.

param([int]$Port = 8096)

$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php  = (Get-Command php -ErrorAction SilentlyContinue).Source
$root = Split-Path -Parent $PSScriptRoot
$log  = Join-Path $env:TEMP 'calcdoc-check-social-page.log'
$base = "http://127.0.0.1:$Port/admin-panel-x7k2"
$fail = 0

function Say([string]$name, [bool]$ok, [string]$extra = '') {
  if ($ok) { Write-Host ('  OK   ' + $name) }
  else { $script:fail++; Write-Host ('  FAIL ' + $name + $(if ($extra -ne '') { ' — ' + $extra } else { '' })) }
}

$guard = @()
foreach ($rel in @('content\users.json', 'content\security\attempts.json', 'content\security\logins.json',
                   'content\logs\actions.json', 'content\social\channels.json',
                   'content\social\stats-history.json', 'content\social\posts-log.json',
                   'content\social\tg-allowlist.json', 'content\social\tg-state.json',
                   'content\social\tg-reminders.json')) {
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
  if ($LASTEXITCODE -ne 0 -or $cookie -eq '') { throw 'не удалось войти в панель' }
  $pair = $cookie -split '=', 2
  $ws = New-Object Microsoft.PowerShell.Commands.WebRequestSession
  $ws.Cookies.Add((New-Object System.Net.Cookie($pair[0], $pair[1], '/admin-panel-x7k2', '127.0.0.1')))

  $page = (Invoke-WebRequest -Uri ($base + '/social.php') -WebSession $ws -UseBasicParsing).Content
  $csrf = if ($page -match 'name="csrf" value="([^"]+)"') { $Matches[1] } else { '' }

  Say 'страница открылась' ($page -match 'Соцсети')
  Say 'блок каналов есть' ($page -match 'Добавить канал')
  Say 'блок отправок есть' ($page -match 'Отправки статей')
  Say 'карточка бота есть' ($page -match 'Бот @CalcDoc_bot')
  Say 'cron бота описан' ($page -match 'cron-tg-bot')
  Say 'CSRF-поле найдено' ($csrf -ne '')
  if ($csrf -eq '') { throw 'без CSRF дальше проверять нечего' }

  $form = @{ csrf = $csrf; op = 'add_channel'; platform = 'vk'; title = 'Test-channel-HTTP';
             url = 'https://vk.com/calcdoc_test'; handle = ''; mode = 'manual'; note = 'page check' }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $ch = (Get-Content (Join-Path $root 'content\social\channels.json') -Raw | ConvertFrom-Json).channels |
        Where-Object { $_.title -eq 'Test-channel-HTTP' } | Select-Object -First 1
  Say 'канал добавлен через форму' ($null -ne $ch)
  if ($null -eq $ch) { throw 'канал не добавился' }
  $cid = $ch.id

  $form = @{ csrf = $csrf; op = 'manual_stats'; id = $cid; date = (Get-Date).ToString('yyyy-MM-dd');
             subscribers = '777'; views = '8888' }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $snap = (Get-Content (Join-Path $root 'content\social\stats-history.json') -Raw | ConvertFrom-Json).snapshots |
          Where-Object { $_.channel_id -eq $cid } | Select-Object -First 1
  $subsOk = $false
  if ($null -ne $snap) { $subsOk = ([int]$snap.subscribers -eq 777) }
  Say 'цифры записались' $subsOk ('subs=' + $snap.subscribers)

  $form = @{ csrf = $csrf; op = 'add_post'; channel_id = $cid; article_no = '2'; date = (Get-Date).ToString('yyyy-MM-dd') }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $mark = (Get-Content (Join-Path $root 'content\social\posts-log.json') -Raw | ConvertFrom-Json).posts |
          Where-Object { $_.channel_id -eq $cid } | Select-Object -First 1
  Say 'отметка отправки поставлена' ($null -ne $mark)

  $form = @{ csrf = $csrf; op = 'del_post'; channel_id = $cid; article_no = '2'; date = (Get-Date).ToString('yyyy-MM-dd') }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $mark = (Get-Content (Join-Path $root 'content\social\posts-log.json') -Raw | ConvertFrom-Json).posts |
          Where-Object { $_.channel_id -eq $cid } | Select-Object -First 1
  Say 'отметка снята' ($null -eq $mark)

  $form = @{ csrf = $csrf; op = 'delete_channel'; id = $cid }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $ch = (Get-Content (Join-Path $root 'content\social\channels.json') -Raw | ConvertFrom-Json).channels |
        Where-Object { $_.id -eq $cid } | Select-Object -First 1
  Say 'канал удалён' ($null -eq $ch)

  $form = @{ csrf = $csrf; op = 'bot_allow_add'; tg_id = '555000111'; tg_name = 'HTTP test' }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $al = (Get-Content (Join-Path $root 'content\social\tg-allowlist.json') -Raw | ConvertFrom-Json).users |
        Where-Object { [int]$_.id -eq 555000111 } | Select-Object -First 1
  Say 'доступ к боту выдан через форму' ($null -ne $al)
  $page2 = (Invoke-WebRequest -Uri ($base + '/social.php') -WebSession $ws -UseBasicParsing).Content
  Say 'карточка бота показывает id' ($page2 -match '555000111')

  $form = @{ csrf = $csrf; op = 'bot_allow_remove'; tg_id = '555000111' }
  $null = Invoke-WebRequest -Uri ($base + '/social.php') -Method Post -Body $form -WebSession $ws -UseBasicParsing
  $al = (Get-Content (Join-Path $root 'content\social\tg-allowlist.json') -Raw | ConvertFrom-Json).users |
        Where-Object { [int]$_.id -eq 555000111 } | Select-Object -First 1
  Say 'доступ к боту отозван' ($null -eq $al)
} finally {
  if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
  foreach ($g in $guard) {
    if ($null -ne $g[1]) { [System.IO.File]::WriteAllBytes($g[0], $g[1]) }
    else { Remove-Item $g[0] -Force -ErrorAction SilentlyContinue }
  }
}

Write-Host ''
if ($fail -eq 0) { Write-Host 'итог: все проверки страницы прошли'; exit 0 }
Write-Host ('итог: провалов ' + $fail + ' — лог сервера: ' + $log); exit 1

