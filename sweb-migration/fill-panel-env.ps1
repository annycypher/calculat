# Заполняет sweb-migration\panel.env без вывода пароля в консоль/историю.
# Запуск:
#   powershell -ExecutionPolicy Bypass -File .\fill-panel-env.ps1
# Пароль вводится через Read-Host -AsSecureString.

$ErrorActionPreference = 'Stop'

$outFile = Join-Path $PSScriptRoot 'panel.env'

Write-Host 'Заполнение panel.env для панели sweb.'
Write-Host 'Пароль не отображается и не сохраняется в истории PowerShell.'
Write-Host ''

$url = Read-Host 'PANEL_URL (например https://cp.sweb.ru/)'
$url = $url.Trim()
if ([string]::IsNullOrWhiteSpace($url)) {
    throw 'PANEL_URL пустой.'
}
if ($url -notmatch '^https?://') {
    throw 'PANEL_URL должен начинаться с http:// или https://'
}

$login = Read-Host 'PANEL_USER (логин панели)'
$login = $login.Trim()
if ([string]::IsNullOrWhiteSpace($login)) {
    throw 'PANEL_USER пустой.'
}

$secure = Read-Host 'PANEL_PASS (пароль панели)' -AsSecureString
$bstr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure)
try {
    $pass = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($bstr)
}
finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
}

if ([string]::IsNullOrWhiteSpace($pass)) {
    throw 'PANEL_PASS пустой.'
}

$text = @"
# Доступ к панели sweb для cutover.
# Файл в .gitignore; в чат и git не попадает.
PANEL_URL=$url
PANEL_USER=$login
PANEL_PASS=$pass
"@

[IO.File]::WriteAllText($outFile, $text + "`n", (New-Object Text.UTF8Encoding($false)))

$pass = $null
$secure = $null
[GC]::Collect()

Write-Host ''
Write-Host "OK: $outFile"
Write-Host 'Ключи в файле:'
Get-Content -LiteralPath $outFile |
    Where-Object { $_ -match '^[A-Za-z_][A-Za-z0-9_]*=' } |
    ForEach-Object { ($_ -split '=', 2)[0] }
