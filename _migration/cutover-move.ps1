# cutover-move.ps1 — move static cutover files on the SpaceWeb FTP root.
# Dry-run by default. Nothing changes without -Apply.
#
#   powershell -ExecutionPolicy Bypass -File _migration\cutover-move.ps1
#   powershell -ExecutionPolicy Bypass -File _migration\cutover-move.ps1 -Apply
#
# Preconditions:
#   - .htaccess already edited and wp rewrite flush --hard already run;
#   - cutover-manifest.json is current;
#   - backups/.htaccess still denies web access.
param(
  [switch]$Apply,
  [string]$Manifest = '',
  [string]$Log = ''
)
$ErrorActionPreference = 'Stop'
$script:ProjectRoot = Split-Path -Parent $PSScriptRoot
if (-not $Manifest) { $Manifest = Join-Path $PSScriptRoot 'cutover-manifest.json' }
if (-not (Test-Path $Manifest)) { throw "Missing manifest: $Manifest" }
$m = Get-Content -LiteralPath $Manifest -Raw | ConvertFrom-Json

# deploy.env parser (same convention as sweb-migration\*.ps1)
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

$script:LogPath = if ($Log) { $Log } else { Join-Path $PSScriptRoot ('cutover-move-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.log') }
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

function Test-FtpDir([string]$rel) {
  try { $null = Get-FtpEntries $rel; return $true } catch { return $false }
}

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

function Get-FtpTreeFiles([string]$rel) {
  $out = @()
  foreach ($e in (Get-FtpEntries $rel)) {
    $child = if ($rel) { "$rel/$($e.Name)" } else { $e.Name }
    if ($e.Type -eq 'd') { $out += Get-FtpTreeFiles $child }
    else { $out += [pscustomobject]@{ Path = $child; Size = $e.Size } }
  }
  return $out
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

$movedExpected = @{}
foreach ($f in @($m.moved_files)) { $movedExpected[[string]$f.path] = [long]$f.size }

function Assert-TreeMatches([string]$rootPath) {
  $expected = @{}
  foreach ($k in $movedExpected.Keys) {
    if ($k -eq $rootPath -or $k.StartsWith($rootPath + '/')) { $expected[$k] = $movedExpected[$k] }
  }
  if ($expected.Count -eq 0) { throw "No manifest files under $rootPath" }
  $actual = @{}
  foreach ($f in (Get-FtpTreeFiles $rootPath)) { $actual[$f.Path] = $f.Size }
  $extra = @($actual.Keys | Where-Object { -not $expected.ContainsKey($_) })
  $missing = @($expected.Keys | Where-Object { -not $actual.ContainsKey($_) })
  $sizeBad = @($expected.Keys | Where-Object { $actual.ContainsKey($_) -and $actual[$_] -ne $expected[$_] })
  if ($extra.Count -or $missing.Count -or $sizeBad.Count) {
    throw ("Inventory mismatch under ${rootPath}: extra=$($extra.Count) missing=$($missing.Count) size=$($sizeBad.Count); extra=[$($extra -join ', ')] missing=[$($missing -join ', ')]")
  }
  Log "  inventory OK: $rootPath ($($actual.Count) files)"
}

function Assert-TopLevelAllowlist {
  $dirs = @{}
  foreach ($d in @($m.operations.move_trees | ForEach-Object { $_.path })) { $dirs[$d] = $true }
  $dirs['calculators'] = $true
  foreach ($d in @($m.wp_core.dirs)) { $dirs[$d] = $true }
  foreach ($d in @($m.stay.dirs)) { $top = ($d -split '/')[0]; $dirs[$top] = $true }
  $files = @{}
  foreach ($f in @($m.stay.files)) { if ($f.path -notmatch '/') { $files[$f.path] = $true } }
  foreach ($f in @($m.wp_core.root_files)) { $files[$f] = $true }
  foreach ($f in @('.htaccess', '.htpasswd', 'index.html')) { $files[$f] = $true }
  foreach ($e in (Get-FtpEntries '')) {
    if ($e.Type -eq 'd' -and -not $dirs.ContainsKey($e.Name)) { throw "Unknown top-level directory: $($e.Name)" }
    if ($e.Type -ne 'd' -and -not $files.ContainsKey($e.Name)) { throw "Unknown top-level file: $($e.Name)" }
  }
  Log '  top-level allowlist OK'
}

function Get-FtpText([string]$rel) {
  $r = New-FtpRequest ([System.Net.WebRequestMethods+Ftp]::DownloadFile) $rel
  $resp = $r.GetResponse()
  try {
    $ms = New-Object System.IO.MemoryStream
    try {
      $resp.GetResponseStream().CopyTo($ms)
      return [System.Text.Encoding]::UTF8.GetString($ms.ToArray()).TrimStart([char]0xFEFF)
    } finally { $ms.Dispose() }
  } finally { $resp.Close() }
}

function Assert-Baseline {
  $ht = Get-FtpText '.htaccess'
  $begin = $ht.IndexOf('# BEGIN WordPress')
  $end = $ht.IndexOf('# END WordPress')
  if ($begin -lt 0 -or $end -lt 0 -or $end -lt $begin) { throw 'WordPress block missing or malformed in .htaccess' }
  if (($ht -split '# BEGIN WordPress').Count -ne 2) { throw 'More than one # BEGIN WordPress in .htaccess' }
  if (($ht -split '# END WordPress').Count -ne 2) { throw 'More than one # END WordPress in .htaccess' }
  foreach ($rule in @($m.keep.pre_wp_rules)) {
    $pos = $ht.IndexOf([string]$rule)
    if ($pos -lt 0) { throw "Pre-WP rule missing: $rule" }
    if ($pos -gt $begin) { throw "Pre-WP rule is after # BEGIN WordPress: $rule" }
  }
  if ($ht -notmatch '(?m)^\s*DirectoryIndex\s+index\.php\s*$') { throw 'DirectoryIndex index.php missing' }
  if ($ht -match '(?m)^\s*DirectoryIndex\b.*index\.html') { throw 'DirectoryIndex still mentions index.html' }
  if ($ht -notmatch '(?m)^\s*ErrorDocument\s+404\s+/index\.php\?error=404\s*$') { throw 'ErrorDocument 404 /index.php?error=404 missing' }
  if ($ht -match '(?m)^\s*ErrorDocument\s+404\s+/?404\.html\s*$') { throw 'ErrorDocument 404 still points to 404.html' }
  $idx = Get-FtpSize 'index.html'
  if ($idx -ne [long]$m.baseline.index_html_size) { throw "index.html size $idx != $($m.baseline.index_html_size)" }
  if (-not (Test-FtpDir 'backups')) { throw 'backups/ directory missing' }
  $guard = Get-FtpSize 'backups/.htaccess'
  if ($guard -lt 0) { throw 'backups/.htaccess missing; refusing to store backups in a web-readable directory' }
  $guardText = Get-FtpText 'backups/.htaccess'
  if ($guardText -notmatch 'Require all denied' -and $guardText -notmatch 'Deny from all') {
    throw 'backups/.htaccess does not deny web access'
  }
  $css = Get-FtpSize ([string]$m.keep.asset)
  if ($css -ne [long]$m.keep.asset_size) { throw "Kept asset size $css != $($m.keep.asset_size): $($m.keep.asset)" }
  foreach ($d in @($m.keep.dirs)) { if (-not (Test-FtpDir $d)) { throw "Kept directory missing: $d" } }
  Log ('  baseline OK: .htaccess=wp-block+rules, index={0}, css={1}' -f $idx, $css)
}

function Get-Operations {
  $ops = @()
  foreach ($o in @($m.operations.move_trees)) { $ops += [pscustomobject]@{ Kind='dir'; From=[string]$o.path; To=[string]$o.target } }
  foreach ($o in @($m.operations.move_calc)) { $ops += [pscustomobject]@{ Kind='dir'; From=[string]$o.path; To=[string]$o.target } }
  foreach ($o in @($m.operations.move_files)) { $ops += [pscustomobject]@{ Kind='file'; From=[string]$o.path; To=[string]$o.target } }
  return $ops
}

function Assert-Plan {
  Assert-Baseline
  Assert-TopLevelAllowlist
  foreach ($op in (Get-Operations)) {
    if ($op.Kind -eq 'dir') {
      if (-not (Test-FtpDir $op.From)) { throw "Move source is not a directory: $($op.From)" }
      Assert-TreeMatches $op.From
    } else {
      $sz = Get-FtpSize $op.From
      if ($sz -ne $movedExpected[$op.From]) { throw "File size mismatch: $($op.From) = $sz, expected $($movedExpected[$op.From])" }
    }
    if ((Get-FtpSize $op.To) -ge 0 -or (Test-FtpDir $op.To)) { throw "Backup target already exists: $($op.To)" }
  }
  if ((Get-FtpSize 'index.static.html') -ge 0) { throw 'index.static.html already exists' }
}

Log ('cutover-move: ' + $(if ($Apply) { 'APPLY' } else { 'DRY-RUN' }))
Log ('manifest: ' + $Manifest)
Log ('remote: ' + $script:User + '@' + $script:HostName + ':' + $script:Port + $script:Remote)
Log 'validating live tree against manifest...'
try { Assert-Plan } catch { Log ('FAILED: ' + $_.Exception.Message); throw }
$ops = @(Get-Operations)
Log ('plan: {0} move(s) + root rename last' -f $ops.Count)
foreach ($op in $ops) { Log ('  {0} {1} -> {2}' -f $op.Kind, $op.From, $op.To) }
Log '  RENAME index.html -> index.static.html (last)'

if (-not $Apply) {
  Log 'DRY-RUN complete; no changes made. Re-run with -Apply inside the confirmed window.'
  exit 0
}

try {
  foreach ($op in $ops) {
    Log ('moving {0} -> {1}' -f $op.From, $op.To)
    Move-Ftp $op.From $op.To
  }
  Log 'renaming root index.html -> index.static.html'
  Move-Ftp 'index.html' 'index.static.html'

  foreach ($op in $ops) {
    if ($op.Kind -eq 'dir') {
      if (Test-FtpDir $op.From) { throw "Source directory still exists: $($op.From)" }
      if (-not (Test-FtpDir $op.To)) { throw "Backup directory missing: $($op.To)" }
    } else {
      if ((Get-FtpSize $op.From) -ge 0) { throw "Source file still exists: $($op.From)" }
      if ((Get-FtpSize $op.To) -lt 0) { throw "Backup file missing: $($op.To)" }
    }
  }
  if ((Get-FtpSize 'index.html') -ge 0) { throw 'index.html still exists after rename' }
  if ((Get-FtpSize 'index.static.html') -ne [long]$m.baseline.index_html_size) { throw 'index.static.html size mismatch' }
  if ((Get-FtpSize ([string]$m.keep.asset)) -ne [long]$m.keep.asset_size) { throw "Kept asset disappeared or changed: $($m.keep.asset)" }
  foreach ($d in @($m.keep.dirs)) { if (-not (Test-FtpDir $d)) { throw "Kept directory disappeared: $d" } }
  Log 'APPLY complete: static moved, index.static.html in place, dosrochnoe.css retained.'
  Log 'Now verify /calculators/, /calculators/finance/, /calculators/finance/dosrochnoe/ and the 116 URLs.'
} catch {
  Log ('FAILED: ' + $_.Exception.Message)
  throw
}

