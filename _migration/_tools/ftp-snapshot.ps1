# ftp-snapshot.ps1 — read-only recursive FTP snapshot of public_html.
# Writes TSV: TYPE<TAB>REL_PATH<TAB>SIZE<TAB>DATE<TAB>PERMS
# Run: powershell -ExecutionPolicy Bypass -File _migration\_tools\ftp-snapshot.ps1
param(
  [string]$Out = '',
  [int]$MaxDepth = 8
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$envFile = Join-Path $root 'sweb-migration\deploy.env'
if (-not (Test-Path $envFile)) { throw "Missing $envFile" }
$cfg = @{}
Get-Content -LiteralPath $envFile | ForEach-Object {
  $l = $_.Trim()
  if ($l -and -not $l.StartsWith('#') -and $l.Contains('=')) {
    $i = $l.IndexOf('='); $cfg[$l.Substring(0, $i).Trim()] = $l.Substring($i + 1).Trim()
  }
}
if ($cfg['MODE'] -ne 'ftp') { throw "This script needs MODE=ftp (got $($cfg['MODE']))" }
$hostName = $cfg['HOST']; $user = $cfg['USER']; $remote = $cfg['REMOTE_PATH'].TrimEnd('/')
$port = if ($cfg['PORT']) { [int]$cfg['PORT'] } else { 21 }
$pass = $cfg['PASS']; if (-not $pass) { throw 'Missing PASS in deploy.env' }
if (-not $Out) { $Out = Join-Path $root '_migration\cutover-fs.tsv' }

$rows = New-Object System.Collections.Generic.List[string]
$errors = New-Object System.Collections.Generic.List[string]

function Get-FtpLines([string]$rel) {
  $url = "ftp://${hostName}:${port}${remote}/$rel"
  $req = [System.Net.FtpWebRequest]::Create($url)
  $req.Method = [System.Net.WebRequestMethods+Ftp]::ListDirectoryDetails
  $req.Credentials = New-Object System.Net.NetworkCredential($user, $pass)
  $req.UsePassive = $true; $req.KeepAlive = $false; $req.Timeout = 30000
  $resp = $req.GetResponse()
  try {
    $sr = New-Object System.IO.StreamReader($resp.GetResponseStream())
    try { return @(($sr.ReadToEnd() -split "`r?`n") | Where-Object { $_.Trim() }) }
    finally { $sr.Close() }
  } finally { $resp.Close() }
}

# Unix ls -l: perms links owner group size Mon day HH:MM|YYYY name
$rx = '^([dl-])[rwxst-]{9}\s+\d+\s+\S+\s+\S+\s+(\d+)\s+([A-Z][a-z]{2}\s+\d+\s+(?:\d{2}:\d{2}|\d{4}))\s+(.+)$'

function Walk([string]$rel, [int]$depth) {
  if ($depth -gt $MaxDepth) { $errors.Add("DEPTH $rel"); return }
  $lines = @()
  try { $lines = Get-FtpLines $rel }
  catch { $errors.Add("LIST $rel :: $($_.Exception.Message)"); return }
  foreach ($line in $lines) {
    if ($line -notmatch $rx) { $errors.Add("PARSE $rel :: $line"); continue }
    $type = $Matches[1]; $size = $Matches[2]; $date = $Matches[3]; $name = $Matches[4].Trim()
    if ($name -in @('.', '..')) { continue }
    if ($name -match ' -> ') { $name = ($name -split ' -> ')[0]; $type = 'l' }
    $child = if ($rel) { "$rel/$name" } else { $name }
    $rows.Add("$type`t$child`t$size`t$date")
    if ($type -eq 'd') { Walk $child ($depth + 1) }
  }
}

Write-Host "FTP snapshot: $user@$hostName$remote" -ForegroundColor Cyan
Walk '' 0
$outDir = Split-Path -Parent $Out
if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir -Force | Out-Null }
[IO.File]::WriteAllLines($Out, $rows, (New-Object System.Text.UTF8Encoding($false)))
$errFile = [IO.Path]::ChangeExtension($Out, '.errors.txt')
[IO.File]::WriteAllLines($errFile, $errors, (New-Object System.Text.UTF8Encoding($false)))
Write-Host ("Rows: {0}; errors: {1}" -f $rows.Count, $errors.Count) -ForegroundColor Green
Write-Host ("TSV:  $Out")
Write-Host ("ERR:  $errFile")
