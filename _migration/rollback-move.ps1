# rollback-move.ps1 — restore the static site from cutover backups.
# Dry-run by default. Nothing changes without -Apply.
#
#   powershell -ExecutionPolicy Bypass -File _migration\rollback-move.ps1
#   powershell -ExecutionPolicy Bypass -File _migration\rollback-move.ps1 -Apply
#
# Restores the 31 moved trees/files and the root index.html; then uploads the
# baseline .htaccess (unless -SkipHtaccess). Backups are left in place.
param(
  [switch]$Apply,
  [string]$Manifest = '',
  [string]$Log = '',
  [switch]$SkipHtaccess
)
$ErrorActionPreference = 'Stop'
$script:ProjectRoot = Split-Path -Parent $PSScriptRoot
if (-not $Manifest) { $Manifest = Join-Path $PSScriptRoot 'cutover-manifest.json' }
if (-not (Test-Path $Manifest)) { throw "Missing manifest: $Manifest" }
$m = Get-Content -LiteralPath $Manifest -Raw | ConvertFrom-Json

$envFile = Join-Path $script:ProjectRoot 'sweb-migration\deploy.env'
if (-not (Test-Path $envFile)) { throw "Missing $envFile" }
$cfg = @{}
Get-Content -LiteralPath $envFile | ForEach-Object {
  $l = $_.Trim()
  if ($l -and -not $l.StartsWith('#') -and $l.Contains('=')) {
    $i = $l.IndexOf('='); $cfg[$l.Substring(0, $i).Trim()] = $l.Substring($i + 1).Trim()
  }
}
if ($cfg['MODE'] -ne 'ftp') { throw "This script needs MODE=ftp in deploy.env (got $($cfg['MODE']))" }
$script:HostName = $cfg['HOST']; $script:User = $cfg['USER']; $script:Remote = $cfg['REMOTE_PATH'].TrimEnd('/')
$script:Port = if ($cfg['PORT']) { [int]$cfg['PORT'] } else { 21 }
$script:Pass = $cfg['PASS']
if (-not $script:Pass) { throw 'Missing PASS in deploy.env' }

$script:LogPath = if ($Log) { $Log } else { Join-Path $PSScriptRoot ('rollback-move-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log') }
function Log([string]$msg) {
  $line = (Get-Date -Format 'HH:mm:ss') + ' ' + $msg
  Write-Host $line
  Add-Content -LiteralPath $script:LogPath -Value $line -Encoding UTF8
}

function New-FtpRequest([string]$method, [string]$rel) {
  $uri = "ftp://${script:HostName}:${script:Port}${script:Remote}/" + $rel.TrimStart('/')
  $r = [System.Net.FtpWebRequest]::Create($uri)
  $r.Method = $method
  $r.UseBinary = $true; $r.UsePassive = $true; $r.KeepAlive = $false; $r.Timeout = 30000
  $r.Credentials = New-Object System.Net.NetworkCredential($script:User, $script:Pass)
  return $r
}

function Get-FtpSize([string]$rel) {
  try {
    $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::GetFileSize) $rel
    $resp = $r.GetResponse()
    try { return [long]$resp.ContentLength } finally { $resp.Close() }
  } catch [System.Net.WebException] {
    $resp = $_.Exception.Response
    if ($resp -and [int]$resp.StatusCode -eq 550) { return [long]-1 }
    throw
  }
}

$lsRx = '^([dl-])[rwxst-]{9}\s+\d+\s+\S+\s+\S+\s+(\d+)\s+([A-Z][a-z]{2}\s+\d+\s+(?:\d{2}:\d{2}|\d{4}))\s+(.+)$'
function Get-FtpEntries([string]$rel) {
  $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::ListDirectoryDetails) $rel
  $resp = $r.GetResponse()
  try {
    $sr = New-Object System.IO.StreamReader($resp.GetResponseStream())
    try { $text = $sr.ReadToEnd() } finally { $sr.Close() }
  } finally { $resp.Close() }
  $out = @()
  foreach ($line in (($text -split "`r?`n") | Where-Object { $_.Trim() })) {
    if ($line -notmatch $lsRx) { throw "Cannot parse FTP listing line: $line" }
    $name = $Matches[4].Trim()
    if ($name -in @('.', '..')) { continue }
    $out += [pscustomobject]@{ Type = $Matches[1]; Size = [long]$Matches[2]; Date = $Matches[3]; Name = $name }
  }
  return $out
}
function Test-FtpDir([string]$rel) { try { $null = Get-FtpEntries $rel; return $true } catch { return $false } }
function Ensure-FtpDir([string]$rel) {
  $cur = ''
  foreach ($part in ($rel.Trim('/') -split '/')) {
    if (-not $part) { continue }
    $cur = if ($cur) { "$cur/$part" } else { $part }
    if (-not (Test-FtpDir $cur)) {
      $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::MakeDirectory) $cur
      $resp = $r.GetResponse(); $resp.Close()
      Log "  mkdir $cur"
    }
  }
}
function Move-Ftp([string]$from, [string]$to) {
  if ((Get-FtpSize $from) -lt 0 -and -not (Test-FtpDir $from)) { throw "Source missing: $from" }
  if ((Get-FtpSize $to) -ge 0 -or (Test-FtpDir $to)) { throw "Target already exists: $to" }
  Ensure-FtpDir (Split-Path -Parent $to)
  $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::Rename) $from
  $r.RenameTo = $to
  $resp = $r.GetResponse(); $resp.Close()
  if ((Get-FtpSize $from) -ge 0 -or (Test-FtpDir $from)) { throw "Source still exists after rename: $from" }
  if ((Get-FtpSize $to) -lt 0 -and -not (Test-FtpDir $to)) { throw "Target missing after rename: $to" }
}

function Get-FtpHash([string]$rel) {
  $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::DownloadFile) $rel
  $resp = $r.GetResponse()
  try {
    $ms = New-Object System.IO.MemoryStream
    try {
      $resp.GetResponseStream().CopyTo($ms)
      $sha = [System.Security.Cryptography.SHA256]::Create()
      try { return ([BitConverter]::ToString($sha.ComputeHash($ms.ToArray())) -replace '-', '') }
      finally { $sha.Dispose() }
    } finally { $ms.Dispose() }
  } finally { $resp.Close() }
}

function Upload-FtpFile([string]$local, [string]$remote) {
  $bytes = [System.IO.File]::ReadAllBytes($local)
  $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::UploadFile) $remote
  $r.ContentLength = $bytes.Length
  $stream = $r.GetRequestStream()
  try { $stream.Write($bytes, 0, $bytes.Length) } finally { $stream.Close() }
  $resp = $r.GetResponse(); $resp.Close()
}

$ops = @()
foreach ($o in @($m.operations.move_trees)) { $ops += [pscustomobject]@{ Kind='dir'; From=[string]$o.path; To=[string]$o.target } }
foreach ($o in @($m.operations.move_calc)) { $ops += [pscustomobject]@{ Kind='dir'; From=[string]$o.path; To=[string]$o.target } }
foreach ($o in @($m.operations.move_files)) { $ops += [pscustomobject]@{ Kind='file'; From=[string]$o.path; To=[string]$o.target } }

$htLocal = Join-Path $PSScriptRoot 'cutover\htaccess-current.txt'
$htHash = ''
if (-not $SkipHtaccess) {
  if (-not (Test-Path $htLocal)) { throw "Missing baseline .htaccess: $htLocal" }
  $htHash = (Get-FileHash -Algorithm SHA256 -LiteralPath $htLocal).Hash
  if ($htHash -ne [string]$m.baseline.htaccess_sha256) { throw ".htaccess baseline hash mismatch: $htHash" }
  if ((Get-Item -LiteralPath $htLocal).Length -ne [long]$m.baseline.htaccess_size) { throw '.htaccess baseline size mismatch' }
}

function Assert-RollbackPlan {
  if ((Get-FtpSize 'backups/.htaccess') -lt 0) { throw 'backups/.htaccess missing; refusing blind rollback' }
  foreach ($op in $ops) {
    if ($op.Kind -eq 'dir') {
      if (-not (Test-FtpDir $op.To)) { throw "Backup directory missing: $($op.To)" }
      if (Test-FtpDir $op.From) { throw "Original directory still exists: $($op.From)" }
    } else {
      if ((Get-FtpSize $op.To) -lt 0) { throw "Backup file missing: $($op.To)" }
      if ((Get-FtpSize $op.From) -ge 0) { throw "Original file still exists: $($op.From)" }
    }
  }
  if ((Get-FtpSize 'index.static.html') -ne [long]$m.baseline.index_html_size) { throw 'index.static.html missing or changed' }
  if ((Get-FtpSize 'index.html') -ge 0) { throw 'index.html already exists; rollback may have run' }
  if ((Get-FtpSize ([string]$m.keep.asset)) -ne [long]$m.keep.asset_size) { throw 'dosrochnoe.css missing or changed' }
  if (-not $SkipHtaccess) {
    $remoteHt = Get-FtpSize '.htaccess'
    if ($remoteHt -lt 0) { throw '.htaccess missing on remote' }
  }
  Log ('  rollback preconditions OK; {0} restore(s) + root index + .htaccess' -f $ops.Count)
}

Log ('rollback-move: ' + $(if ($Apply) { 'APPLY' } else { 'DRY-RUN' }))
Log ('manifest: ' + $Manifest)
Log ('remote: ' + $script:User + '@' + $script:HostName + ':' + $script:Port + $script:Remote)
Log 'validating backups...'
try { Assert-RollbackPlan } catch { Log ('FAILED: ' + $_.Exception.Message); throw }
foreach ($op in $ops) { Log ('  {0} {1} -> {2}' -f $op.Kind, $op.To, $op.From) }
Log '  RENAME index.static.html -> index.html'
if ($SkipHtaccess) { Log '  .htaccess: SKIPPED (-SkipHtaccess)' } else { Log ('  UPLOAD baseline .htaccess ' + $htHash) }

if (-not $Apply) {
  Log 'DRY-RUN complete; no changes made. Re-run with -Apply inside the confirmed window.'
  exit 0
}

try {
  foreach ($op in $ops) {
    Log ('restoring {0} -> {1}' -f $op.To, $op.From)
    Move-Ftp $op.To $op.From
  }
  Log 'restoring root index.static.html -> index.html'
  Move-Ftp 'index.static.html' 'index.html'
  if (-not $SkipHtaccess) {
    Log 'uploading baseline .htaccess'
    Upload-FtpFile $htLocal '.htaccess'
  }

  foreach ($op in $ops) {
    if ($op.Kind -eq 'dir') {
      if (-not (Test-FtpDir $op.From)) { throw "Restored directory missing: $($op.From)" }
      if (Test-FtpDir $op.To) { throw "Backup directory still exists: $($op.To)" }
    } else {
      if ((Get-FtpSize $op.From) -lt 0) { throw "Restored file missing: $($op.From)" }
      if ((Get-FtpSize $op.To) -ge 0) { throw "Backup file still exists: $($op.To)" }
    }
  }
  if ((Get-FtpSize 'index.html') -ne [long]$m.baseline.index_html_size) { throw 'restored index.html size mismatch' }
  if ((Get-FtpSize 'index.static.html') -ge 0) { throw 'index.static.html still exists' }
  if ((Get-FtpSize ([string]$m.keep.asset)) -ne [long]$m.keep.asset_size) { throw 'dosrochnoe.css missing or changed' }
  if (-not $SkipHtaccess) {
    $remoteHash = Get-FtpHash '.htaccess'
    if ($remoteHash -ne [string]$m.baseline.htaccess_sha256) { throw ".htaccess hash mismatch after upload: $remoteHash" }
  }
  Log 'APPLY complete: static restored, index.html back, .htaccess baseline restored (unless skipped).'
} catch {
  Log ('FAILED: ' + $_.Exception.Message)
  throw
}
