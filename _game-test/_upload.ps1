param([string]$Local, [string]$Remote, [string]$Out = "$env:TEMP\up.txt")
# Заливка одного файла на прод: pscp по SSH. Remote — путь относительно /home/n/novidesiru.
$hk = 'SHA256:1TaqtBVABiBA1890HrPjDDKooK933ChH8/c12rOyUPs'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$s = Get-Content (Join-Path $root 'content\secrets.json') -Raw -Encoding UTF8 | ConvertFrom-Json
& 'C:\Program Files\PuTTY\pscp.exe' -batch -q -pw $s.ftp.pass -hostkey $hk $Local "novidesiru@77.222.61.245:$Remote" 2>&1 | Out-File $Out -Encoding utf8
Add-Content -Path $Out -Value "pscp=$LASTEXITCODE"
