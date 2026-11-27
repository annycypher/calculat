# meta-pool3-upload.ps1 — выгрузка Пула 3: 26 страниц + glossary.json + articles.json + inc/glossary-lib.php.
# Запуск: powershell -File _game-test\meta-pool3-upload.ps1 [-DryRun]
param([switch]$DryRun)
$ErrorActionPreference = 'Stop'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$cfg = @{}
Get-Content (Join-Path $root 'sweb-migration\deploy.env') | ForEach-Object {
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
$pd = Join-Path $root '_backup\meta-20261020-pool3\prod'
$items = @()
Get-ChildItem $pd -Recurse -Filter *.html | ForEach-Object {
  $rel = $_.FullName.Substring($pd.Length + 1) -replace '\\', '/'
  $items += [pscustomobject]@{ Local = (Join-Path $root ($rel -replace '/', '\')); Remote = $rel }
}
$items += [pscustomobject]@{ Local = (Join-Path $root 'content\glossary.json'); Remote = 'content/glossary.json' }
$items += [pscustomobject]@{ Local = (Join-Path $root 'content\articles.json'); Remote = 'content/articles.json' }
$items += [pscustomobject]@{ Local = (Join-Path $root '_backup\meta-20261020-pool3\prod\panel\inc\glossary-lib.php'); Remote = '_sysudh2xsye/inc/glossary-lib.php' }

Write-Host "Хостинг: ${hostName}:${port}${remote}" -ForegroundColor Cyan
Write-Host "Файлов к выгрузке: $($items.Count)" -ForegroundColor Cyan
if ($DryRun) { foreach ($i in $items) { Write-Host ('  [upload] ' + $i.Remote) }; Write-Host 'DryRun.' -ForegroundColor Yellow; return }
$ok = 0; $bad = 0
foreach ($i in $items) {
  try { $msg = Put-FtpFile $i.Local $i.Remote; Write-Host ("  [+]{0} — {1}" -f $i.Remote, $msg) -ForegroundColor Green; $ok++ }
  catch { Write-Host ("  [!]{0} — {1}" -f $i.Remote, $_.Exception.Message) -ForegroundColor Red; $bad++ }
}
Write-Host ("Готово: залито {0}, ошибок {1}." -f $ok, $bad) -ForegroundColor Cyan