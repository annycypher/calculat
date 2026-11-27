# meta-pool1-upload.ps1 — выгрузка мет Пула 1 на прод (без sitemap/robots/счётчиков).
# Запуск: powershell -File _game-test\meta-pool1-upload.ps1 [-DryRun]
param([switch]$DryRun)

$ErrorActionPreference = 'Stop'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'

$envFile = Join-Path $root 'sweb-migration\deploy.env'
$cfg = @{}
Get-Content $envFile | ForEach-Object {
  $l = $_.Trim()
  if ($l -and -not $l.StartsWith('#') -and $l.Contains('=')) {
    $i = $l.IndexOf('='); $cfg[$l.Substring(0, $i).Trim()] = $l.Substring($i + 1).Trim()
  }
}
$hostName = $cfg['HOST']; $user = $cfg['USER']; $pass = $cfg['PASS']
$port = if ($cfg['PORT']) { [int]$cfg['PORT'] } else { 21 }
$remote = $cfg['REMOTE_PATH'].TrimEnd('/')

function Put-FtpFile([string]$local, [string]$rel) {
  $bytes = [IO.File]::ReadAllBytes($local)
  for ($try = 1; $try -le 4; $try++) {
    try {
      $req = [System.Net.FtpWebRequest]::Create("ftp://${hostName}:${port}${remote}/${rel}")
      $req.Method = [System.Net.WebRequestMethods+Ftp]::UploadFile
      $req.UseBinary = $true; $req.UsePassive = $true; $req.KeepAlive = $false; $req.Timeout = 60000
      $req.Credentials = New-Object System.Net.NetworkCredential($user, $pass)
      $req.ContentLength = $bytes.Length
      $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
      $r = $req.GetResponse(); $r.Close()
      return ('OK ' + $bytes.Length + ' B')
    } catch {
      if ($try -eq 4) { throw $_.Exception.Message }
      Start-Sleep -Seconds 3
    }
  }
}
$rels = @(
  'index.html', 'reviews/index.html',
  'calculators/index.html', 'calculators/finance/index.html', 'calculators/construction/index.html',
  'calculators/auto/index.html', 'calculators/engineering/index.html',
  'generators/index.html', 'generators/auto/index.html',
  'converters/index.html', 'converters/unit-converter/index.html',
  'blog/index.html', 'glossary/index.html'
)
$rels += (Get-ChildItem (Join-Path $root 'converters\unit-converter') -Directory | ForEach-Object { 'converters/unit-converter/' + $_.Name + '/index.html' })

$items = @()
foreach ($rel in $rels) {
  $items += [pscustomobject]@{ Local = (Join-Path $root ($rel -replace '/', '\')); Remote = $rel }
}
$blogRel = 'blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/index.html'
$items += [pscustomobject]@{ Local = (Join-Path $root ('_backup\meta-20261020\prod\' + ($blogRel -replace '/', '\'))); Remote = $blogRel }
$items += [pscustomobject]@{ Local = (Join-Path $root '_backup\meta-20261020\prod\panel\inc\pgen.php'); Remote = '_sysudh2xsye/inc/pgen.php' }
$items += [pscustomobject]@{ Local = (Join-Path $root '_backup\meta-20261020\prod\panel\inc\reviews-site.php'); Remote = '_sysudh2xsye/inc/reviews-site.php' }

Write-Host "Хостинг: ${hostName}:${port}${remote}" -ForegroundColor Cyan
Write-Host "Файлов к выгрузке: $($items.Count)" -ForegroundColor Cyan

if ($DryRun) {
  foreach ($i in $items) { Write-Host ('  [upload] ' + $i.Remote + '  <-  ' + $i.Local) }
  Write-Host 'DryRun: ничего не отправлено.' -ForegroundColor Yellow
  return
}

$ok = 0; $bad = 0
foreach ($i in $items) {
  try {
    $msg = Put-FtpFile $i.Local $i.Remote
    Write-Host ("  [+]{0} — {1}" -f $i.Remote, $msg) -ForegroundColor Green
    $ok++
  } catch {
    Write-Host ("  [!]{0} — {1}" -f $i.Remote, $_.Exception.Message) -ForegroundColor Red
    $bad++
  }
}
Write-Host ("Готово: залито {0}, ошибок {1}." -f $ok, $bad) -ForegroundColor Cyan