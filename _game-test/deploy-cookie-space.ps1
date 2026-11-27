# deploy-cookie-space.ps1 — точечная заливка правки «плашка cookie перекрывает подвал».
#
# Что делает (шаг 1 плана от 27.10.2026):
#   js     — заливает 5 локальных файлов js\ (ui.js, ui-bundle.js, ui-bundle.min.js,
#            home-bundle.js, home-bundle.min.js);
#   pages  — НЕ заливает локальные HTML (они отстают от прода: в блоке отзывов
#            меньше свежих записей). Скачивает страницу с сервера, меняет в ней
#            только номер версии (?v=55 → 56, ?v=58 → 59) и заливает обратно;
#   verify — сверяет живые файлы и страницы по HTTP (размер + номер версии).
#
# Копии прод-страниц «до» и «после» кладутся в
#   _backup\2026-10-27-cookie-footer-space\prod-before|prod-after\<путь>
# — из prod-before можно откатиться, просто залив их обратно.
#
# Запуск (из корня проекта):
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-cookie-space.ps1 -Step pages -DryRun
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-cookie-space.ps1 -Step js
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-cookie-space.ps1 -Step pages
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-cookie-space.ps1 -Step verify

param(
  [ValidateSet('js', 'pages', 'verify', 'all')][string]$Step = 'pages',
  [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$bkDir = Join-Path $root '_backup\2026-10-27-cookie-footer-space'
$log = Join-Path $bkDir 'deploy-log.txt'

function Write-Log([string]$msg) {
  Write-Host $msg
  Add-Content -LiteralPath $log -Value ((Get-Date -Format 'HH:mm:ss') + '  ' + $msg) -Encoding utf8
}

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
$ftpPass = $cfg['PASS']; if (-not $ftpPass) { throw 'В deploy.env нет PASS' }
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

# страницы, у которых поднята версия (список берём из локальных файлов — они уже
# обновлены bump-bundles.ps1), содержимое при этом читаем с сервера
function Get-TargetPages {
  $ex = '\\backups\\|\\_backup\\|\\_archive\\|\\_game-test\\|\\shots\\|\\admin-panel|\\sweb-migration\\|\\content\\|\\_migration\\|Инженерные\\|Досрочное'
  $list = New-Object System.Collections.Generic.List[string]
  foreach ($p in (Get-ChildItem -LiteralPath $root -Recurse -Filter '*.html' -File | Where-Object { $_.FullName -notmatch $ex })) {
    $t = [IO.File]::ReadAllText($p.FullName)
    if ($t -match 'ui-bundle(?:\.min)?\.js\?v=56' -or $t -match 'home-bundle(?:\.min)?\.js\?v=59') {
      $list.Add(($p.FullName.Substring($root.Length).TrimStart('\') -replace '\\', '/'))
    }
  }
  return $list
}

# ── шаги ──
$jsFiles = @('js/ui.js', 'js/ui-bundle.js', 'js/ui-bundle.min.js', 'js/home-bundle.js', 'js/home-bundle.min.js')

if ($Step -eq 'js' -or $Step -eq 'all') {
  Write-Log '── шаг js: 5 файлов из js\ ──'
  foreach ($rel in $jsFiles) {
    $src = Join-Path $root ($rel -replace '/', '\')
    if (-not (Test-Path $src)) { throw "Нет локального файла $src" }
    $bytes = [IO.File]::ReadAllBytes($src)
    if ($DryRun) { Write-Log ("  [dry] {0}  {1} Б" -f $rel, $bytes.Length); continue }
    Ftp-Put $rel $bytes
    Write-Log ("  + {0}  {1} Б" -f $rel, $bytes.Length)
  }
}

if ($Step -eq 'pages' -or $Step -eq 'all') {
  $pages = Get-TargetPages
  Write-Log ("── шаг pages: страниц к правке версии — " + $pages.Count + " ──")
  $done = 0; $skip = 0; $fail = New-Object System.Collections.Generic.List[string]
  foreach ($rel in $pages) {
    $before = Join-Path $bkDir ('prod-before\' + ($rel -replace '/', '\'))
    $after = Join-Path $bkDir ('prod-after\' + ($rel -replace '/', '\'))
    try {
      if (-not (Test-Path $before)) { Ftp-Get $rel $before }
      $txt = [IO.File]::ReadAllText($before, [Text.Encoding]::UTF8)
      $new = [regex]::Replace($txt, '(ui-bundle(?:\.min)?\.js\?v=)55\b', '${1}56')
      $new = [regex]::Replace($new, '(home-bundle(?:\.min)?\.js\?v=)58\b', '${1}59')
      if ($new -eq $txt) { $skip++; Write-Log ("  = {0}: на сервере уже новая версия, пропуск" -f $rel); continue }
      $dirA = Split-Path -Parent $after
      if (-not (Test-Path $dirA)) { New-Item -ItemType Directory -Path $dirA -Force | Out-Null }
      [IO.File]::WriteAllText($after, $new, (New-Object Text.UTF8Encoding($false)))
      if ($DryRun) { Write-Log ("  [dry] {0}: {1} → {2} Б" -f $rel, $txt.Length, $new.Length); continue }
      Ftp-Put $rel ([IO.File]::ReadAllBytes($after))
      $done++
      Write-Log ("  + {0}  {1} → {2} Б" -f $rel, $txt.Length, $new.Length)
    } catch {
      $fail.Add(($rel + ' :: ' + $_.Exception.Message))
      Write-Log ("  ! {0}: {1}" -f $rel, $_.Exception.Message)
    }
  }
  Write-Log ("итог pages: залито $done, пропущено $skip, ошибок " + $fail.Count)
  if ($fail.Count -gt 0) { $fail | ForEach-Object { Write-Log ('  ошибка: ' + $_) } }
}

if ($Step -eq 'verify' -or $Step -eq 'all') {
  Write-Log '── шаг verify: живые файлы и страницы ──'
  $expect = @{
    'js/ui.js'              = 20026
    'js/ui-bundle.js'       = 62426
    'js/ui-bundle.min.js'   = 33064
    'js/home-bundle.js'     = 93565
    'js/home-bundle.min.js' = 50078
  }
  foreach ($rel in $expect.Keys) {
    $u = 'https://calc-doc.ru/' + $rel + '?chk=' + (Get-Random)
    try {
      $resp = Invoke-WebRequest -Uri $u -UseBasicParsing -TimeoutSec 30
      $len = $resp.RawContentLength
      $ok = if ($len -eq $expect[$rel]) { 'OK' } else { 'ЖДЁМ ' + $expect[$rel] }
      Write-Log ("  {0}: {1} Б  {2}" -f $rel, $len, $ok)
    } catch { Write-Log ("  {0}: ошибка запроса — {1}" -f $rel, $_.Exception.Message) }
  }
  foreach ($u in @('https://calc-doc.ru/', 'https://calc-doc.ru/blog/', 'https://calc-doc.ru/about/',
                   'https://calc-doc.ru/calculators/finance/credit/', 'https://calc-doc.ru/converters/qr-generator/',
                   'https://calc-doc.ru/games/2048/', 'https://calc-doc.ru/search.html')) {
    try {
      $resp = Invoke-WebRequest -Uri ($u + '?chk=' + (Get-Random)) -UseBasicParsing -TimeoutSec 30
      $v = [regex]::Matches($resp.Content, '(?:ui|home)-bundle(?:\.min)?\.js\?v=\d+') |
           ForEach-Object { $_.Value } | Sort-Object -Unique
      Write-Log ("  {0}  →  {1}" -f $u, ($v -join ', '))
    } catch { Write-Log ("  {0}: ошибка запроса — {1}" -f $u, $_.Exception.Message) }
  }
}
