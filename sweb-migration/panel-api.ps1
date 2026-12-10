$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$script:PanelRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$script:PanelEnvFile = Join-Path $script:PanelRoot 'deploy.env'
$script:PanelVersion = '1.353.20261209105422'
# NOTE: when SpaceWeb panel updates, API answers code -32604 ("panel updated, session expired"),
# and the SAME response body carries the current version, e.g.:
#   {"jsonrpc":"2.0","version":"1.353.20261209105422",...}
# Take that value and update the line above (verified 2026-12-10).


function Get-EnvValue([string]$Name) {
    $line = Get-Content -LiteralPath $script:PanelEnvFile | Where-Object { $_ -match ('^' + [regex]::Escape($Name) + '=') } | Select-Object -First 1
    if (-not $line) { throw "Missing $Name in deploy.env" }
    return ($line -split '=', 2)[1]
}

function Set-EnvValues([hashtable]$Values) {
    $lines = [IO.File]::ReadAllLines($script:PanelEnvFile)
    $out = New-Object System.Collections.Generic.List[string]
    foreach ($line in $lines) {
        $key = ($line -split '=', 2)[0]
        if (-not $Values.ContainsKey($key)) { $out.Add($line) }
    }
    foreach ($key in ($Values.Keys | Sort-Object)) {
        $out.Add($key + '=' + $Values[$key])
    }
    [IO.File]::WriteAllLines($script:PanelEnvFile, $out, (New-Object System.Text.UTF8Encoding($false)))
}

function Connect-Panel {
    $user = 'novidesiru'
    $pass = Get-EnvValue 'PASS'
    $session = $null
    $null = Invoke-WebRequest -Uri 'https://cp.sweb.ru/' -MaximumRedirection 10 -SessionVariable session -UseBasicParsing -TimeoutSec 20
    $darksecret = $session.Cookies.GetCookies('https://mcp.sweb.ru/')['darksecret'].Value
    if (-not $darksecret) { throw 'No darksecret cookie' }
    $null = Invoke-WebRequest -Uri 'https://mcp.sweb.ru/main/auth_submit/' -Method Post -Body @{
        login = $user
        password = $pass
        new_panel = '1'
        to = '//cp.sweb.ru/main/index/'
        savepref = ''
        darksecret = $darksecret
    } -WebSession $session -MaximumRedirection 10 -UseBasicParsing -TimeoutSec 20
    return [pscustomobject]@{ User = $user; Session = $session; Darksecret = $darksecret }
}

function Invoke-PanelApi($Context, [string]$Endpoint, [string]$Method, [hashtable]$Params) {
    $payload = @{
        jsonrpc = '2.0'
        version = $script:PanelVersion
        id = 1
        user = $Context.User
        method = $Method
        params = $Params
    } | ConvertTo-Json -Compress -Depth 12
    $url = 'https://cp.sweb.ru' + $Endpoint.TrimEnd('/') + '/'
    $r = Invoke-WebRequest -Uri $url -Method Post -Body $payload -ContentType 'application/json' -Headers @{ Darksecret = $Context.Darksecret; Accept = 'application/json' } -WebSession $Context.Session -UseBasicParsing -TimeoutSec 90
    $data = $r.Content | ConvertFrom-Json
    if ($data.error) { throw ('API error: ' + ($data.error | ConvertTo-Json -Compress -Depth 8)) }
    return $data
}
