# deploy-home-css-a.ps1 — боевая заливка варианта A «home.css инлайном в <head> главной».
#
# Что делает (шаг 4 плана от 27.10.2026, команда владельца получена):
#   page     — скачивает прод index.html, сверяет sha1 со слепком 27.10 (2121C5AF…);
#              только при совпадении заливает кандидат candidates\v3\index.html
#              (143 611 б, sha1 845DDD61…), затем скачивает обратно и сверяет sha1;
#   css      — то же для home.css: он лежит В КОРНЕ сайта (public_html/home.css),
#              не в css\. Ожидаемый прод — 35 916 б, sha1 07FAED04…;
#              заливается локальный home.css — 38 046 б, sha1 9BDDC1E1…;
#   verify   — сверяет живые страницы по HTTP со свежим ?cb=: размер и sha1 index.html
#              и home.css, отсутствие ссылки на home-inline.css, ровно один
#              <style id="home-critical">, две ссылки /bundle.css;
#   rollback — заливает обратно копии из prod-before (аварийный откат).
#
# Копии прод-файлов «до» и «после»: _backup\2026-10-27-home-css-a\prod-before|prod-after\
# Лог: _backup\2026-10-27-home-css-a\deploy-log.txt
#
# Запуск (из корня проекта):
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-css-a.ps1 -Step all -DryRun
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-css-a.ps1 -Step page
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-css-a.ps1 -Step verify
#   powershell -ExecutionPolicy Bypass -File _game-test\deploy-home-css-a.ps1 -Step rollback

param(
  [ValidateSet('page', 'css', 'verify', 'rollback', 'all')][string]$Step = 'all',
  [switch]$DryRun,
  [string]$ExpectIndexSha = '2121C5AF939A8F39825E6E3CE79DE8C1C3E6A8A7',
  [string]$ExpectHomeCssSha = '07FAED042CAB196DD3A77422D49FD1CA3E118873',
  # Шаг 4-Б (28.10.2026): Manrope на главной. Кандидат и каталог бэкапа вынесены в параметры,
  # чтобы не переписывать скрипт под каждую следующую правку (по умолчанию — шаг 4-A, v3).
  [string]$Candidate = '_migration\deploy\home-css-a\candidates\v3\index.html',
  [string]$BackupTag = '2026-10-27-home-css-a'
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$bkDir = Join-Path $root ('_backup\' + $BackupTag)
$bkBefore = Join-Path $bkDir 'prod-before'
$bkAfter = Join-Path $bkDir 'prod-after'
$log = Join-Path $bkDir 'deploy-log.txt'
foreach ($d in @($bkDir, $bkBefore, $bkAfter)) {
  if (-not (Test-Path $d)) { New-Item -ItemType Directory -Path $d -Force | Out-Null }
}

$candIndex = Join-Path $root $Candidate
$localHomeCss = Join-Path $root 'home.css'

function Write-Log([string]$msg) {
  Write-Host $msg
  Add-Content -LiteralPath $log -Value ((Get-Date -Format 'HH:mm:ss') + '  ' + $msg) -Encoding utf8
}

function Get-Sha1([byte[]]$bytes) {
  return ([BitConverter]::ToString([Security.Cryptography.SHA1]::Create().ComputeHash($bytes))).Replace('-', '')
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
      Write-Log ("  ... $rel : попытка $try не прошла ({0}), повтор" -f $_.Exception.Message)
      Start-Sleep -Seconds 3
    }
  }
}

function Http-Get([string]$url, [string]$dest) {
  [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
  $wc = New-Object Net.WebClient
  $wc.Headers.Add('Cache-Control', 'no-cache')
  $wc.Headers.Add('Pragma', 'no-cache')
  $wc.Headers.Add('User-Agent', 'calc-docs-deploy/1.0 (+home-css-a)')
  $wc.DownloadFile($url, $dest)
  $wc.Dispose()
}

# ── общая заливка одного файла с гейтом по ожидаемому sha1 прода ──
function Publish-File([string]$rel, [string]$localPath, [string]$expectSha, [string]$title) {
  Write-Log "── $title ($rel) ──"
  $before = Join-Path $bkBefore $rel.Replace('/', '\')
  Ftp-Get $rel $before
  $bb = [IO.File]::ReadAllBytes($before)
  $sb = Get-Sha1 $bb
  Write-Log ("  прод сейчас: {0} б  sha1 {1}" -f $bb.Length, $sb)
  $lb = [IO.File]::ReadAllBytes($localPath)
  $sl = Get-Sha1 $lb
  Write-Log ("  к заливке:   {0} б  sha1 {1}  ({2})" -f $lb.Length, $sl, (Split-Path -Leaf $localPath))
  if ($sb -ne $expectSha) {
    throw ("прод $rel не совпал с ожидаемым ({0}) — файл на сервере изменился после сверки 27.10, заливка остановлена" -f $expectSha)
  }
  Write-Log '  гейт пройден: прод равен ожидаемому состоянию «до»'
  if ($sb -eq $sl) { Write-Log '  файл уже такой же — заливать не нужно'; return }
  if ($DryRun) { Write-Log '  DryRun — заливка не выполняется'; return }
  Ftp-Put $rel $lb
  $after = Join-Path $bkAfter $rel.Replace('/', '\')
  Ftp-Get $rel $after
  $sa = Get-Sha1 ([IO.File]::ReadAllBytes($after))
  if ($sa -ne $sl) { throw ("после заливки $rel sha1 {0} не равен локальному {1}" -f $sa, $sl) }
  Write-Log ("  залито и перечитано: {0} б  sha1 {1}" -f $lb.Length, $sa)
}

function Step-Page {
  Publish-File 'index.html' $candIndex $ExpectIndexSha 'главная'
}

function Step-Css {
  Publish-File 'home.css' $localHomeCss $ExpectHomeCssSha 'исходник home.css (корень сайта)'
}

function Step-Verify {
  $stamp = [DateTime]::UtcNow.ToString('yyyyMMddHHmmss')
  Write-Log "── проверка живой главной по HTTP (?cb=$stamp) ──"
  $httpIndex = Join-Path $bkAfter 'index.http.html'
  Http-Get "https://calc-doc.ru/?cb=$stamp" $httpIndex
  $hb = [IO.File]::ReadAllBytes($httpIndex)
  $sh = Get-Sha1 $hb
  Write-Log ("  index.html живой: {0} б  sha1 {1}" -f $hb.Length, $sh)
  $t = [IO.File]::ReadAllText($httpIndex, [Text.Encoding]::UTF8)
  $crit = ([regex]::Matches($t, 'id="home-critical"')).Count
  $inlineLink = ([regex]::Matches($t, 'href="[^"]*home-inline\.css')).Count
  $bundle = ([regex]::Matches($t, '(href|src)="[^"]*/bundle\.css')).Count
  $critPos = $t.IndexOf('id="home-critical"')
  $bundlePos = $t.IndexOf('/bundle.css')
  Write-Log ("  home-critical: {0}   ссылок на home-inline.css: {1}   ссылок /bundle.css: {2}" -f $crit, $inlineLink, $bundle)
  Write-Log ("  позиции: bundle.css @{0}  home-critical @{1}" -f $bundlePos, $critPos)
  $ok = $true
  if ($crit -ne 1) { Write-Log '  [!] home-critical не один'; $ok = $false }
  if ($inlineLink -ne 0) { Write-Log '  [!] осталась ссылка на home-inline.css'; $ok = $false }
  if ($bundle -ne 2) { Write-Log '  [!] ожидалось 2 ссылки /bundle.css'; $ok = $false }
  if ($bundlePos -lt 0 -or $bundlePos -gt $critPos) { Write-Log '  [!] bundle.css стоит не перед home-critical'; $ok = $false }
  $candSha = Get-Sha1 ([IO.File]::ReadAllBytes($candIndex))
  if ($sh -ne $candSha) { Write-Log ("  [?] sha1 живой страницы {0} не равен кандидату {1} — на проде index.html собирается из БД (WP/панель) или отдаётся кэш" -f $sh, $candSha) }
  else { Write-Log '  sha1 живой страницы совпал с кандидатом' }

  Write-Log '── проверка home.css ──'
  $httpCss = Join-Path $bkAfter 'home.http.css'
  Http-Get "https://calc-doc.ru/home.css?cb=$stamp" $httpCss
  $cb2 = [IO.File]::ReadAllBytes($httpCss)
  $sc2 = Get-Sha1 $cb2
  $localCssSha = Get-Sha1 ([IO.File]::ReadAllBytes($localHomeCss))
  Write-Log ("  home.css живой: {0} б  sha1 {1}" -f $cb2.Length, $sc2)
  if ($sc2 -ne $localCssSha) { Write-Log ("  [!] sha1 {0} не равен локальному {1}" -f $sc2, $localCssSha); $ok = $false }
  else { Write-Log '  sha1 совпал с локальным home.css' }

  if (-not $ok) { throw 'проверка не пройдена — см. [!] выше' }
  Write-Log 'все проверки пройдены'
}

function Step-Rollback {
  Write-Log '── ОТКАТ: возвращаю prod-before на сервер ──'
  foreach ($rel in @('index.html', 'home.css')) {
    $src = Join-Path $bkBefore $rel
    if (-not (Test-Path $src)) { throw "нет копии «до»: $src — откат невозможен" }
    $bytes = [IO.File]::ReadAllBytes($src)
    Write-Log ("  {0}: {1} б  sha1 {2}" -f $rel, $bytes.Length, (Get-Sha1 $bytes))
    if ($DryRun) { Write-Log '  DryRun — откат не выполняется'; continue }
    Ftp-Put $rel $bytes
    $tmp = Join-Path $bkAfter ('rollback-' + $rel)
    Ftp-Get $rel $tmp
    $sa = Get-Sha1 ([IO.File]::ReadAllBytes($tmp))
    if ($sa -ne (Get-Sha1 $bytes)) { throw "откат $rel не свернулся: $sa" }
    Write-Log "  откат $rel подтверждён"
  }
}

Write-Log ("=== старт: Step=$Step DryRun=$DryRun ===")
Write-Log ("=== BackupTag: " + $BackupTag + "  (каталог бэкапа: _backup\" + $BackupTag + ") ===")
if ($Step -in @('page', 'all')) { Step-Page }
if ($Step -in @('css', 'all')) { Step-Css }
if ($Step -in @('verify', 'all')) { Step-Verify }
if ($Step -eq 'rollback') { Step-Rollback }
Write-Log '=== готово ==='

