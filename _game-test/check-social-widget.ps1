# check-social-widget.ps1 — проверка виджета «Соцсети» на сайте (продолжение промпта 14).
#
# Зачем: виджет живёт на статичных страницах, поэтому проверяем связку целиком —
# публичный API реестра, файлы стилей и скрипта и тестовую страницу.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\check-social-widget.ps1
# Что проверяем:
#   1) /api/social.php отвечает 200, валидный JSON, ok=true;
#   2) в ответе только включённые каналы с заполненной ссылкой (пустые не утекают);
#   3) в ответе нет секретов: ни токена, ни служебных полей вида mode/note/last_error;
#   4) все ссылки https и ведут на известные площадки;
#   5) /social-widget.css и /js/social-widget.js отдаются 200 и не пустые;
#   6) тестовая страница _game-test/widget-social-demo.html подключает оба файла;
#   7) api/social.php не читает telegram.json (токен бота в публичный код не попадает);
#   8) подключение виджета есть в шаблоне статей панели и на всех боевых страницах
#      (index.html + blog/*/index.html, ровно по одному разу).
# Живые данные не меняются; код возврата 0 — всё прошло, 1 — есть провалы.

param([int]$Port = 8098)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'   # без полос «Reading web response…» в отчёте
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php  = (Get-Command php -ErrorAction SilentlyContinue).Source
$root = Split-Path -Parent $PSScriptRoot
$log  = Join-Path $env:TEMP 'calcdoc-check-social-widget.log'
$base = "http://127.0.0.1:$Port"
$fail = 0

if (-not $php) { Write-Host 'Не найден php.exe'; exit 2 }

function Say([string]$name, [bool]$ok, [string]$extra = '') {
  if ($ok) { Write-Host ('  OK   ' + $name) }
  else { $script:fail++; Write-Host ('  FAIL ' + $name + $(if ($extra -ne '') { ' — ' + $extra } else { '' })) }
}

$srv = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$Port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
  # ── 1. ответ API ─────────────────────────────────────────────────────────
  $res  = Invoke-WebRequest -Uri ($base + '/api/social.php') -UseBasicParsing
  $json = $null
  try { $json = $res.Content | ConvertFrom-Json } catch { }
  Say 'api/social.php отвечает 200' ($res.StatusCode -eq 200) ('код ' + $res.StatusCode)
  Say 'ответ — валидный JSON' ($null -ne $json)
  Say 'ok=true' ($null -ne $json -and $json.ok -eq $true) $(if ($json) { 'error=' + $json.error } else { '' })
  Say 'кэш 5 минут в заголовке' ($res.Headers['Cache-Control'] -match 'max-age=300') ('Cache-Control: ' + $res.Headers['Cache-Control'])

  $channels = @()
  if ($null -ne $json -and $null -ne $json.channels) { $channels = @($json.channels) }
  Say 'каналы пришли' ($channels.Count -gt 0) ('каналов ' + $channels.Count)

  # ── 2. только включённые и только с ссылкой ─────────────────────────────
  $empty = @($channels | Where-Object { [string]::IsNullOrWhiteSpace($_.url) })
  Say 'пустых ссылок нет' ($empty.Count -eq 0) ('пустых ' + $empty.Count)

  # ── 3. никаких секретов и служебных полей ───────────────────────────────
  $raw = [string]$res.Content
  Say 'в ответе нет токена' (-not ($raw -match '(?i)token|bot\d{6,}:[A-Za-z0-9_-]{20,}'))
  Say 'в ответе нет служебных полей' (-not ($raw -match '"(mode|note|last_error|last_checked|enabled)"'))

  # ── 4. ссылки https и на известные площадки ─────────────────────────────
  $known = @('t.me','telegram.me','vk.com','vk.ru','max.ru','wa.me','chat.whatsapp.com',
             'whatsapp.com','instagram.com','dzen.ru','zen.yandex.ru','vc.ru','youtube.com','youtu.be')
  $badUrl = @()
  $badHost = @()
  foreach ($c in $channels) {
    $u = [string]$c.url
    if (-not ($u -match '^https://')) { $badUrl += $u; continue }
    $host_ = ([uri]$u).Host.ToLower()
    if (-not ($known | Where-Object { $host_ -eq $_ -or $host_.EndsWith('.' + $_) })) { $badHost += $host_ }
  }
  Say 'все ссылки https' ($badUrl.Count -eq 0) ($badUrl -join ', ')
  Say 'площадки из списка' ($badHost.Count -eq 0) (($badHost | Select-Object -Unique) -join ', ')

  $vk = @($channels | Where-Object { $_.platform -eq 'vk' }) | Select-Object -First 1
  Say 'ВКонтакте в виджете есть' ($null -ne $vk) ''
  if ($null -ne $vk) { Say 'ссылка ВК — vk.ru/calcdoc' ($vk.url -eq 'https://vk.ru/calcdoc') $vk.url }

  # ── 5. файлы виджета ────────────────────────────────────────────────────
  $css = Invoke-WebRequest -Uri ($base + '/social-widget.css') -UseBasicParsing
  Say 'social-widget.css отдаётся' ($css.StatusCode -eq 200 -and $css.Content.Length -gt 1000) ('символов ' + $css.Content.Length)
  Say 'в CSS есть панель и язычок' (($css.Content -match '\.sm-panel') -and ($css.Content -match '\.sm-tab') -and ($css.Content -match '\.sm-fab'))

  $js = Invoke-WebRequest -Uri ($base + '/js/social-widget.js') -UseBasicParsing
  Say 'js/social-widget.js отдаётся' ($js.StatusCode -eq 200 -and $js.Content.Length -gt 3000) ('символов ' + $js.Content.Length)
  Say 'скрипт рисует панель и грузит API' (($js.Content -match 'smPanel') -and ($js.Content -match "/api/social\.php"))

  # ── 6. тестовая страница ────────────────────────────────────────────────
  $page = Invoke-WebRequest -Uri ($base + '/_game-test/widget-social-demo.html') -UseBasicParsing
  Say 'тестовая страница открылась' ($page.StatusCode -eq 200)
  Say 'страница подключает CSS' ($page.Content -match '/social-widget\.css\?v=')
  Say 'страница подключает скрипт' ($page.Content -match '/js/social-widget\.js\?v=')

  # ── 7. публичный API не читает секреты ──────────────────────────────────
  $apiSrc = [System.IO.File]::ReadAllText((Join-Path $root 'api\social.php'), [System.Text.Encoding]::UTF8)
  # Комментарии выкидываем: в пояснении слово telegram.json упоминается намеренно.
  $apiCode = [regex]::Replace($apiSrc, '/\*[\s\S]*?\*/', '')
  Say 'api/social.php не читает telegram.json' (-not ($apiCode -match 'telegram\.json'))
  Say 'api/social.php читает реестр каналов' ($apiCode -match 'content/social/channels\.json')

  # ── 8. подключение на боевых страницах ──────────────────────────────────
  # Страницы сайта статичные: две строки подключения вписаны прямо в HTML.
  # Если шаблон панели их не печатает, новые статьи выйдут без виджета —
  # поэтому проверяем и шаблон, и уже собранные страницы.
  $tpl = [System.IO.File]::ReadAllText((Join-Path $root 'admin-panel-x7k2\inc\article-template.php'), [System.Text.Encoding]::UTF8)
  Say 'шаблон статей печатает CSS виджета' ($tpl -match 'social-widget\.css\?v=')
  Say 'шаблон статей печатает скрипт виджета' ($tpl -match 'js/social-widget\.js\?v=')

  $pages = @((Join-Path $root 'index.html'))
  $pages += @(Get-ChildItem -LiteralPath (Join-Path $root 'blog') -Directory |
              ForEach-Object { Join-Path $_.FullName 'index.html' } |
              Where-Object { Test-Path -LiteralPath $_ })
  $noCss = @(); $noJs = @(); $twice = @()
  foreach ($p in $pages) {
    $h = [System.IO.File]::ReadAllText($p, [System.Text.Encoding]::UTF8)
    $rel = $p.Replace($root + '\', '')
    if (-not ($h -match '/social-widget\.css\?v=')) { $noCss += $rel }
    if (-not ($h -match '/js/social-widget\.js\?v=')) { $noJs += $rel }
    if (([regex]::Matches($h, '/js/social-widget\.js\?v=')).Count -gt 1) { $twice += $rel }
  }
  Say ('CSS виджета на всех страницах (' + $pages.Count + ')') ($noCss.Count -eq 0) ($noCss -join ', ')
  Say 'скрипт виджета на всех страницах' ($noJs.Count -eq 0) ($noJs -join ', ')
  Say 'скрипт не подключён дважды' ($twice.Count -eq 0) ($twice -join ', ')

  $srvPage = Invoke-WebRequest -Uri ($base + '/blog/vznosy-ip-2026/') -UseBasicParsing
  Say 'статья с сервера подключает виджет' (($srvPage.Content -match '/social-widget\.css\?v=') -and ($srvPage.Content -match '/js/social-widget\.js\?v='))
} finally {
  if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

Write-Host ''
if ($fail -eq 0) { Write-Host 'итог: виджет соцсетей проверен, провалов нет'; exit 0 }
Write-Host ('итог: провалов ' + $fail + ' — лог сервера: ' + $log); exit 1
