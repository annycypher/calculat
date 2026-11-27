# deploy-home-inline-v2.ps1 — точечная заливка правки «горизонтальный вылет на мобильной главной».
#
# Что делает (шаг 3 плана от 27.10.2026):
#   css    — скачивает прод-файл css/home-inline.css, сверяет sha1 с прод-версией ДО правки
#            (49ADF689…), дописывает блок @media(max-width:640px){.grid … .steps …} и заливает;
#   page   — скачивает прод index.html, меняет только номера версий home-inline.css?v=1 → ?v=2
#            (2 ссылки), заливает обратно. Локальные HTML не заливаются: они отстают от прода
#            (в блоке отзывов меньше свежих записей) — как и в deploy-cookie-space.ps1;
#   verify — сверяет живой CSS и страницу по HTTP (размер, sha1, номера версий).
#
# Копии прод-файлов «до» и «после» кладутся в
#   _backup\2026-10-27-home-inline-v2\prod-before|prod-after\<путь>
# — из prod-before можно откатиться, просто залив их обратно.
#
# Запуск (из корня проекта):
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-inline-v2.ps1 -Step all -DryRun
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-inline-v2.ps1 -Step css
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-inline-v2.ps1 -Step page
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-inline-v2.ps1 -Step verify

param(
  [ValidateSet('css', 'page', 'verify', 'all')][string]$Step = 'all',
  [switch]$DryRun,
  [int]$VerFrom = 1,
  [int]$VerTo = 2
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$bkDir = Join-Path $root '_backup\2026-10-27-home-inline-v2'
$log = Join-Path $bkDir 'deploy-log.txt'
if (-not (Test-Path $bkDir)) { New-Item -ItemType Directory -Path $bkDir -Force | Out-Null }

function Write-Log([string]$msg) {
  Write-Host $msg
  Add-Content -LiteralPath $log -Value ((Get-Date -Format 'HH:mm:ss') + '  ' + $msg) -Encoding utf8
}

function Get-Sha1([byte[]]$bytes) {
  return ([BitConverter]::ToString([Security.Cryptography.SHA1]::Create().ComputeHash($bytes))).Replace('-', '')
}

# ожидаемые значения: прод ДО правки и результат ПОСЛЕ (равен копии песочницы и копии проекта)
$shaBefore = '49ADF6890BB0C874CA888CDE27607E4A8652B265'   # 23 633 б
$shaAfter = '2EF1D637'                                    # префикс: 24 600 б

# ── блок, который дописывается в конец файла (текст байт-в-байт как в песочнице) ──
$block = @'
/* Мобильная главная (27.10.2026): этот файл подключён ПОСЛЕ инлайнового блока home-critical
   и без правила ниже перебивает его @media(max-width:760px){.grid{1fr}}. Из-за этого на
   телефоне треки 1fr упирались в min-content: три карточки по 174 px давали документ
   606 px при экране 390 px, и Chrome зумил страницу до 0,64. Там же .steps: три колонки
   с gap 36px требуют минимум 360 px (3x96 + 72), то есть экран от 408 px. Ниже 640 px —
   одна колонка в обеих сетках (значения как в источнике home.css, @media 960/760);
   от 641 px и выше вёрстка не меняется. */
@media(max-width:640px){.grid{grid-template-columns:1fr}.steps{grid-template-columns:1fr;gap:26px}}
'@
$block = ($block -replace "`r`n", "`n") -replace "`n", "`r`n"

# ── настройки FTP (тот же deploy.env, что у deploy.ps1/upload-file.ps1) ──
$cfg = @{}
foreach ($l0 in (Get-Content (Join-Path $root 'sweb-migration\deploy.env'))) {
  $l = $l0.Trim()
  if ($l -and -not $l.StartsWith('#') -and $l.Contains('=')) {
    $i = $l.IndexOf('='); $cfg[$l.Substring(0, $i).Trim()] = $l.Substring($i + 1).Trim()
  }
}
$mode = if ($cfg['MODE']) { $cfg['MODE'].ToLower() } else { 'sftp' }
if ($mode -ne 'ftp') { throw "Скрипт рассчитан на MODE=ftp (в deploy.env: $mode)" }
$ftpHost = $cfg['HOST']; $ftpUser = $cfg['USER']; $remote = $cfg['REMOTE_PATH'].TrimEnd('/')
$ftpPort = if ($cfg['PORT']) { [int]$cfg['PORT'] } else { 21 }
$ftpPass = $cfg['PASS']; if (-not $ftpPass -and -not $DryRun) { throw 'В deploy.env нет PASS' }
$base = "ftp://${ftpHost}:${ftpPort}${remote}"
$cred = New-Object System.Net.NetworkCredential($ftpUser, $ftpPass)

function Ftp-Get([string]$rel, [string]$dest) {
  $dir = Split-Path -Parent $dest
  if ($dir -and -not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  $r = [System.Net.FtpWebRequest]::Create("$base/$rel")
  $r.Method = [System.Net.WebRequestMethods+Ftp]::DownloadFile
  $r.UseBinary = $true; $r.UsePassive = $true; $r.KeepAlive = $false
  $r.Credentials = $cred
  $resp = $r.GetResponse(); $st = $resp.GetResponseStream(); $fs = [IO.File]::Create($dest)
  $st.CopyTo($fs); $fs.Close(); $st.Close(); $resp.Dispose()
}

function Ftp-Put([string]$rel, [byte[]]$bytes) {
  # sweb троттлит частые запросы (553 File name not allowed) — 3 попытки с паузой.
  for ($try = 1; $try -le 3; $try++) {
    try {
      $r = [System.Net.FtpWebRequest]::Create("$base/$rel")
      $r.Method = [System.Net.WebRequestMethods+Ftp]::UploadFile
      $r.UseBinary = $true; $r.UsePassive = $true; $r.KeepAlive = $false
      $r.Credentials = $cred
      $r.ContentLength = $bytes.Length
      $s = $r.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
      $r.GetResponse().Close()
      return
    } catch {
      if ($try -eq 3) { throw ("Не удалось залить $rel : " + $_.Exception.Message) }
      Write-Host ("  ... $rel : попытка $try не прошла ({0}), повтор" -f $_.Exception.Message) -ForegroundColor DarkYellow
      Start-Sleep -Seconds 3
    }
  }
}

# ── шаг css ──
function Step-Css {
  Write-Log "── css/home-inline.css ──"
  $rel = 'css/home-inline.css'
  $before = Join-Path $bkDir 'prod-before\css\home-inline.css'
  $after = Join-Path $bkDir 'prod-after\css\home-inline.css'
  Ftp-Get $rel $before
  $b = [IO.File]::ReadAllBytes($before)
  $sb = Get-Sha1 $b
  Write-Log ("  скачано: {0} б  sha1 {1}" -f $b.Length, $sb)
  if ($sb -ne $shaBefore) {
    Write-Log ("  [!] sha1 не совпал с ожидаемым ДО правки ({0}) — проверьте diff перед заливкой" -f $shaBefore)
  } else {
    Write-Log '  sha1 совпал с до-правочной копией песочницы'
  }
  $t = [IO.File]::ReadAllText($before, [Text.Encoding]::UTF8)
  if ($t -match 'max-width:640px\)\s*\{\s*\.grid\s*\{\s*grid-template-columns:1fr') {
    Write-Log '  блок уже присутствует — дописывать не нужно'
    return
  }
  if (-not $t.EndsWith("`r`n")) { $t = $t.TrimEnd() + "`r`n" }
  $t = $t + $block
  # here-string не содержит завершающего перевода строки, а эталон песочницы заканчивается CRLF
  if (-not $t.EndsWith("`r`n")) { $t = $t + "`r`n" }
  $dir = Split-Path -Parent $after
  if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  [IO.File]::WriteAllText($after, $t, (New-Object Text.UTF8Encoding($false)))
  $a = [IO.File]::ReadAllBytes($after)
  $sa = Get-Sha1 $a
  Write-Log ("  подготовлено: {0} б  sha1 {1}  (эталон 24600 б, sha1 {2}…)" -f $a.Length, $sa, $shaAfter)
  if ($a.Length -ne 24600 -or -not $sa.StartsWith($shaAfter)) {
    throw 'Результат не совпал с эталоном песочницы — заливка остановлена.'
  }
  if ($DryRun) { Write-Log '  DryRun: не залито.'; return }
  Ftp-Put $rel $a
  Write-Log '  залито (FTP)'
}

# ── шаг page ──
function Step-Page {
  Write-Log "── index.html (подъём версии $VerFrom → $VerTo) ──"
  $rel = 'index.html'
  $before = Join-Path $bkDir 'prod-before\index.html'
  $after = Join-Path $bkDir 'prod-after\index.html'
  Ftp-Get $rel $before
  $raw = [IO.File]::ReadAllBytes($before)
  $t = [IO.File]::ReadAllText($before, [Text.Encoding]::UTF8)
  $needle = 'home-inline.css?v=' + $VerFrom
  $n = ([regex]::Matches($t, [regex]::Escape($needle))).Count
  Write-Log ("  скачано: {0} б  вхождений «{1}»: {2}" -f $raw.Length, $needle, $n)
  if ($n -eq 0) {
    $n2 = ([regex]::Matches($t, 'home-inline\.css\?v=' + $VerTo)).Count
    Write-Log ("  заменять нечего: «v=$VerTo» уже стоит {0} раз" -f $n2)
    return
  }
  $t2 = $t.Replace($needle, 'home-inline.css?v=' + $VerTo)
  $dir = Split-Path -Parent $after
  if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  [IO.File]::WriteAllText($after, $t2, (New-Object Text.UTF8Encoding($false)))
  Write-Log ("  подготовлено: {0} б  замен: {1}" -f ([IO.File]::ReadAllBytes($after)).Length, $n)
  if ($n -ne 2) { Write-Log ("  [!] ожидали 2 замены, получили {0} — проверьте страницу" -f $n) }
  if ($DryRun) { Write-Log '  DryRun: не залито.'; return }
  Ftp-Put $rel ([IO.File]::ReadAllBytes($after))
  Write-Log '  залито (FTP)'
}

# ── шаг verify ──
function Step-Verify {
  Write-Log '── проверка по HTTP ──'
  $null = [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
  $wc = New-Object Net.WebClient
  $wc.Headers.Add('Cache-Control', 'no-cache')
  $cb = (Get-Date).Ticks
  $b = $wc.DownloadData("https://calc-doc.ru/css/home-inline.css?cb=$cb")
  $sb = Get-Sha1 $b
  Write-Log ("  css: {0} б  sha1 {1}  {2}" -f $b.Length, $sb, $(if ($sb.StartsWith($shaAfter)) { 'OK' } else { '[!] не совпал с prod-after' }))
  $html = $wc.DownloadString("https://calc-doc.ru/?cb=$cb")
  $v1 = ([regex]::Matches($html, 'home-inline\.css\?v=' + $VerFrom)).Count
  $v2 = ([regex]::Matches($html, 'home-inline\.css\?v=' + $VerTo)).Count
  Write-Log ("  index: v={0} — {1}, v={2} — {3}  {4}" -f $VerFrom, $v1, $VerTo, $v2, $(if ($v1 -eq 0 -and $v2 -eq 2) { 'OK' } else { '[!] ожидали 0 и 2' }))
}

Write-Log ("=== {0} deploy-home-inline-v2 step={1}{2} ===" -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Step, $(if ($DryRun) { ' DRYRUN' } else { '' }))
if ($Step -eq 'css' -or $Step -eq 'all') { Step-Css }
if ($Step -eq 'page' -or $Step -eq 'all') { Step-Page }
if ($Step -eq 'verify' -or $Step -eq 'all') { Step-Verify }
Write-Log '=== готово ==='

