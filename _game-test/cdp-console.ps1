# cdp-console.ps1 — проверить, чистая ли консоль страницы (ошибки/предупреждения/исключения).
#
# Зачем отдельный раннер: cdp-check.ps1 выполняет скрипт на странице и не собирает события
# консоли. Здесь наоборот — ничего не выполняем, а слушаем DevTools Protocol от момента
# навигации до конца ожидания: Log.entryAdded (уровни error/warning), Runtime.exceptionThrown
# (необработанные исключения) и Runtime.consoleAPICalled (console.error/warning из скриптов).
#
# Запуск (из корня проекта):
#   powershell -ExecutionPolicy Bypass -File _game-test\cdp-console.ps1 -Url 'https://calc-doc.ru/...'
# Код возврата: 0 — чисто, 3 — найдены ошибки/исключения (предупреждения печатаются, но не валят).
param(
  [Parameter(Mandatory = $true)][string]$Url,
  [int]$Port = 9335,
  [int]$WaitMs = 6000
)
$ErrorActionPreference = 'Stop'

$chrome = @(
  'C:\Program Files\Google\Chrome\Application\chrome.exe',
  'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
  'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $chrome) { throw 'Chrome/Edge не найден' }

$prof = Join-Path $env:TEMP ('cdp-console-profile-' + $Port)
$proc = Start-Process -FilePath $chrome -PassThru -ArgumentList @(
  '--headless=new', '--disable-gpu', '--no-sandbox', '--no-first-run', '--disable-extensions',
  '--disable-features=Translate', "--remote-debugging-port=$Port", "--user-data-dir=$prof",
  'about:blank') -WindowStyle Hidden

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

  # Отправка команды без ожидания ответа (событийный режим — ответы читает Receive-Event).
  function Send-Cdp([string]$method, $params) {
    $script:cdpId++
    $json = @{ id = $script:cdpId; method = $method; params = $params } | ConvertTo-Json -Depth 20 -Compress
    $bytes = [Text.Encoding]::UTF8.GetBytes($json)
    $ws.SendAsync((New-Object ArraySegment[byte] -ArgumentList @(, $bytes)),
      [Net.WebSockets.WebSocketMessageType]::Text, $true, $ct).Wait()
  }

  # Ждём очередное сообщение не дольше $timeoutMs; $null — если не пришло.
  # ВАЖНО: за один вызов у WebSocket висит ровно один ReceiveAsync (иначе следующий вызов
  # падает с «already one outstanding ReceiveAsync»), поэтому по истечении ожидания вызывающий
  # цикл просто завершает прослушивание.
  function Receive-Event([int]$timeoutMs) {
    $buf = New-Object byte[] 262144
    $ms = New-Object IO.MemoryStream
    $task = $ws.ReceiveAsync((New-Object ArraySegment[byte] -ArgumentList @(, $buf)), $ct)
    if (-not $task.Wait($timeoutMs)) { return $null }
    $res = $task.Result
    $ms.Write($buf, 0, $res.Count)
    while (-not $res.EndOfMessage) {
      $t2 = $ws.ReceiveAsync((New-Object ArraySegment[byte] -ArgumentList @(, $buf)), $ct)
      if (-not $t2.Wait(20000)) { return $null }
      $res = $t2.Result; $ms.Write($buf, 0, $res.Count)
    }
    try { return ([Text.Encoding]::UTF8.GetString($ms.ToArray())) | ConvertFrom-Json } catch { return $null }
  }

  Send-Cdp 'Log.enable' @{}
  Send-Cdp 'Runtime.enable' @{}
  Send-Cdp 'Page.enable' @{}
  Send-Cdp 'Page.navigate' @{ url = $Url }

  $errors = New-Object System.Collections.Generic.List[string]
  $warns = New-Object System.Collections.Generic.List[string]
  $end = (Get-Date).AddMilliseconds($WaitMs)
  while ($true) {
    $left = [int]($end - (Get-Date)).TotalMilliseconds
    if ($left -le 0) { break }
    $msg = Receive-Event $left
    if (-not $msg) { break }              # тишина до конца окна — слушать больше нечего
    if (-not $msg.method) { continue }    # ответы на команды (Log/Runtime/Page enable, navigate)
    switch ($msg.method) {
      'Log.entryAdded' {
        $e = $msg.params.entry
        $line = '{0} [{1}] {2}' -f $e.level, $e.source, $e.text
        if ($e.level -eq 'error') { $errors.Add($line) } elseif ($e.level -eq 'warning') { $warns.Add($line) }
      }
      'Runtime.exceptionThrown' {
        $d = $msg.params.exceptionDetails
        $txt = if ($d.exception.description) { $d.exception.description } else { $d.text }
        $errors.Add('exception: ' + ($txt -split "`n")[0])
      }
      'Runtime.consoleAPICalled' {
        if ($msg.params.type -in @('error', 'warning')) {
          $args = @($msg.params.args | ForEach-Object { $_.value })
          $line = 'console.' + $msg.params.type + ': ' + (($args -join ' ') -replace "`n", ' ')
          if ($msg.params.type -eq 'error') { $errors.Add($line) } else { $warns.Add($line) }
        }
      }
    }
  }

  Write-Output ('=== консоль ' + $Url + ' ===')
  if ($errors.Count) { foreach ($x in $errors) { Write-Output ('  ОШИБКА  ' + $x) } } else { Write-Output '  ошибок нет' }
  if ($warns.Count) { foreach ($x in $warns) { Write-Output ('  ПРЕДУПР ' + $x) } } else { Write-Output '  предупреждений нет' }
  Write-Output ('ИТОГ: ' + $(if ($errors.Count) { 'НЕ ЧИСТО (ошибок ' + $errors.Count + ')' } else { 'ЧИСТО (ошибок 0, предупреждений ' + $warns.Count + ')' }))
  if ($errors.Count) { exit 3 }
} finally {
  if ($ws) { try { $ws.Dispose() } catch { } }
  try { Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue } catch { }
}
