# _tools/wp/fetch-heads.ps1 — GET заголовков страниц (только чтение, правило 1 RULES.md).
# Собирает <title>, meta description, все og:* и сохраняет в JSON.
param(
    [string]$OutFile = "$PSScriptRoot\..\..\_backups\p7-heads-prod.json",
    [string[]]$Urls = @()
)

if (-not $Urls -or $Urls.Count -eq 0) {
    $Urls = @(
        'https://calc-doc.ru/',
        'https://calc-doc.ru/calculators/',
        'https://calc-doc.ru/about/'
    )
}

$rows = @()
foreach ($u in $Urls) {
    $row = [ordered]@{ url = $u; status = 0; bytes = 0; error = ''; title = ''; description = ''; descriptionRaw = ''; og = [ordered]@{} }
    try {
        $resp = Invoke-WebRequest -Uri $u -Method Get -UseBasicParsing -TimeoutSec 40
        $html = [string]$resp.Content
        $row.status = [int]$resp.StatusCode
        $row.bytes  = $html.Length

        $m = [regex]::Match($html, '(?is)<title[^>]*>(.*?)</title>')
        if ($m.Success) { $row.title = $m.Groups[1].Value.Trim() }

        $m = [regex]::Match($html, '(?is)<meta\s+[^>]*name\s*=\s*["'']description["''][^>]*>')
        if ($m.Success) {
            $row.descriptionRaw = $m.Value.Trim()
            $c = [regex]::Match($m.Value, '(?is)content\s*=\s*"([^"]*)"')
            if ($c.Success) { $row.description = $c.Groups[1].Value }
        }

        foreach ($tag in [regex]::Matches($html, '(?is)<meta\s+[^>]*property\s*=\s*["''](og:[^"'']+)["''][^>]*>')) {
            $prop = $tag.Groups[1].Value.ToLowerInvariant()
            $c = [regex]::Match($tag.Value, '(?is)content\s*=\s*"([^"]*)"')
            if (-not $c.Success) { $c = [regex]::Match($tag.Value, "(?is)content\s*=\s*'([^']*)'") }
            $row.og[$prop] = if ($c.Success) { $c.Groups[1].Value } else { '' }
        }
    } catch {
        $row.error = $_.Exception.Message
    }
    $rows += $row
}

$dir = Split-Path -Parent $OutFile
if (-not (Test-Path -LiteralPath $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$json = $rows | ConvertTo-Json -Depth 6
[IO.File]::WriteAllText($OutFile, $json, $utf8)

foreach ($r in $rows) {
    if ($r.error) { Write-Output ("=== " + $r.url + " === ОШИБКА: " + $r.error); continue }
    Write-Output ("=== " + $r.url + " === " + $r.status + " байт=" + $r.bytes)
    Write-Output ("  title: " + $r.title)
    Write-Output ("  desc[" + $r.description.Length + "]: " + $r.description)
    Write-Output ("  og: " + $r.og.Count + " -> " + (($r.og.Keys) -join ', '))
}
Write-Output ("JSON: " + $OutFile)
