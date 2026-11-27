# cdp-ocr-probe.ps1 — функциональная проверка страницы /converters/ocr/ в headless Chrome.
# Сам навигирует на URL, затем выполняет probe-JS (файл $JsFile) и печатает его результат.
# Отличие от cdp-check-cls.ps1: длинный таймаут на ответ (OCR/WASM считает небыстро).
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\cdp-ocr-probe.ps1 -Url http://127.0.0.1:8099/converters/ocr/ -JsFile _game-test\ocr-probe.js
param(
  [Parameter(Mandatory = $true)][string]$Url,
  [Parameter(Mandatory = $true)][string]$JsFile,
  [int]$Port = 9345,
  [int]$WaitMs = 1500,
  [int]$TimeoutMs = 240000,
  [int]$Width = 390,
  [string]$Report = ''
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$js = [IO.File]::ReadAllText((Resolve-Path $JsFile))
$chrome = @(
  'C:\Program Files\Google\Chrome\Application\chrome.exe',
  'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
  'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $chrome) { throw 'Chrome/Edge не найден' }

$prof = Join-Path $env:TEMP ('cdp-ocr-' + $Port)
$proc = Start-Process -FilePath $chrome -PassThru -ArgumentList @(
  '--headless=new', '--disable-gpu', '--no-sandbox', '--no-first-run', '--disable-extensions',
  '--disable-features=Translate', "--window-size=$Width,844",
  "--remote-debugging-port=$Port", "--user-data-dir=$prof", 'about:blank') -WindowStyle Hidden

$ws = $null
try {
  for ($i = 0; $i -lt 60; $i++) {
    try { $null = Invoke-RestMethod "http://127.0.0.1:$Port/json/version" -TimeoutSec 2; break } catch { Start-Sleep -Milliseconds 250 }
  }
  $list = Invoke-RestMethod "http://127.0.0.1:$Port/json/list"
  $page = $list | Where-Object { $_.type -eq 'page' } | Select-Object -First 1
  if (-not $page) { throw 'нет вкладки в CDP' }

  $ws = New-Object System.Net.WebSockets.ClientWebSocket
  $ct = [Threading.CancellationToken]::None
  $ws.ConnectAsync([uri]$page.webSocketDebuggerUrl, $ct).Wait()
  $script:cdpId = 0

  function Send-Cdp([string]$method, $params) {
    $script:cdpId++
    $id = $script:cdpId
    $json = @{ id = $id; method = $method; params = $params } | ConvertTo-Json -Depth 20 -Compress
    $bytes = [Text.Encoding]::UTF8.GetBytes($json)
    $ws.SendAsync((New-Object ArraySegment[byte] -ArgumentList @(, $bytes)),
      [Net.WebSockets.WebSocketMessageType]::Text, $true, $ct).Wait()
    while ($true) {
      $buf = New-Object byte[] 262144
      $ms = New-Object IO.MemoryStream
      do {
        $task = $ws.ReceiveAsync((New-Object ArraySegment[byte] -ArgumentList @(, $buf)), $ct)
        if (-not $task.Wait($TimeoutMs)) { throw ('CDP не ответил на ' + $method) }
        $res = $task.Result
        $ms.Write($buf, 0, $res.Count)
      } while (-not $res.EndOfMessage)
      $obj = ([Text.Encoding]::UTF8.GetString($ms.ToArray())) | ConvertFrom-Json
      if ($obj.id -eq $id) { return $obj }
    }
  }

  Send-Cdp 'Page.enable' @{ } | Out-Null
  Send-Cdp 'Page.navigate' @{ url = $Url } | Out-Null
  Start-Sleep -Milliseconds $WaitMs

  $r = Send-Cdp 'Runtime.evaluate' @{ expression = $js; awaitPromise = $true; returnByValue = $true }
  $lines = New-Object System.Collections.Generic.List[string]
  $lines.Add('=== ' + $Url + ' ===')
  if ($r.result.exceptionDetails) {
    $lines.Add('  исключение: ' + $r.result.exceptionDetails.text)
    if ($r.result.exceptionDetails.exception) { $lines.Add('  ' + $r.result.exceptionDetails.exception.description) }
  } else {
    foreach ($l in ([string]$r.result.result.value -split "`n")) { $lines.Add('  ' + $l) }
  }
  foreach ($l in $lines) { Write-Output $l }
  if ($Report) { [IO.File]::WriteAllText($Report, ($lines -join "`r`n"), (New-Object Text.UTF8Encoding($true))) ; Write-Output ('отчёт: ' + $Report) }
} finally {
  if ($ws) { try { $ws.Dispose() } catch { } }
  try { Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue } catch { }
  Remove-Item -Recurse -Force $prof -ErrorAction SilentlyContinue
}
