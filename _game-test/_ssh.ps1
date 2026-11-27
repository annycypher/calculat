param([string]$Script, [string]$Out = "$env:TEMP\sshout.txt")
$hk = 'SHA256:1TaqtBVABiBA1890HrPjDDKooK933ChH8/c12rOyUPs'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$s = Get-Content (Join-Path $root 'content\secrets.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$name = Split-Path $Script -Leaf
$t = [IO.File]::ReadAllText($Script).Replace("`r`n", "`n")
[IO.File]::WriteAllText($Script, $t, (New-Object System.Text.UTF8Encoding($false)))
& 'C:\Program Files\PuTTY\pscp.exe' -batch -q -pw $s.ftp.pass -hostkey $hk $Script "novidesiru@77.222.61.245:/tmp/$name" *>> $Out
$up = $LASTEXITCODE
& 'C:\Program Files\PuTTY\plink.exe' -batch -ssh -P 22 -hostkey $hk -pw $s.ftp.pass novidesiru@77.222.61.245 "sh /tmp/$name" 2>&1 | Out-File $Out -Encoding utf8
Add-Content -Path $Out -Value "upload=$up run=$LASTEXITCODE"


