# _tools/wp/p7-parse-links.ps1 — только чтение: вытащить внутренние ссылки с хаба.
param([string]$Url = 'https://calc-doc.ru/calculators/')
$r = Invoke-WebRequest -Uri $Url -UseBasicParsing -TimeoutSec 40
$html = [string]$r.Content
$hrefs = [regex]::Matches($html, '(?is)<a\s[^>]*href="([^"]+)"') | ForEach-Object { $_.Groups[1].Value }
$hrefs | Where-Object { $_ -like 'https://calc-doc.ru/*' } | Sort-Object -Unique | ForEach-Object { $_ }
