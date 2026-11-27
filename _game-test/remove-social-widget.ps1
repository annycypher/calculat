<#
  remove-social-widget.ps1 — снять подключение виджета «Соцсети» v1
  (social-widget.css + js/social-widget.js) со всех страниц, где он подключён:
  index.html и blog\<slug>\index.html (23 страницы).

  Зачем: виджет v1 (.sm-fab, right/bottom 14px, z-index 9990) наезжал на .action-bar
  (right/bottom 12px, 46px, z-index 80) на телефонах. Владелец решил убрать v1 с прода
  и заменить его одной кнопкой внутри .action-bar.

  Скрипт идемпотентный: убирает ровно две известные строки подключения (вместе с их
  переводом строки) и больше ничего не трогает. Повторный запуск даёт «изменено 0».
  BOM и переводы строк сохраняются как были: страницы сайта — UTF-8 без BOM, но
  проверяем, а не предполагаем.

  Запуск (из корня проекта):
    powershell -ExecutionPolicy Bypass -File _game-test\remove-social-widget.ps1 -DryRun
    powershell -ExecutionPolicy Bypass -File _game-test\remove-social-widget.ps1
    powershell -ExecutionPolicy Bypass -File _game-test\remove-social-widget.ps1 -LogFile _backup\2026-10-26-social-widget\rollback-pages.log
#>
param(
  [switch]$DryRun,
  [string]$LogFile
)
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

$lines = @(
  '<link rel="stylesheet" href="/social-widget.css?v=1" />',
  '<script src="/js/social-widget.js?v=1" defer></script>'
)
$rx = @($lines | ForEach-Object { [regex]('(?m)^[ \t]*' + [regex]::Escape($_) + '[ \t]*\r?\n') })

$files = New-Object System.Collections.Generic.List[string]
$files.Add('index.html')
foreach ($d in (Get-ChildItem (Join-Path $root 'blog') -Directory | Sort-Object Name)) {
  $rel = 'blog/' + $d.Name + '/index.html'
  if (Test-Path -LiteralPath (Join-Path $root ($rel -replace '/', '\'))) { $files.Add($rel) }
}

$log = New-Object System.Collections.Generic.List[string]
$changed = 0; $already = 0; $leftover = 0
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
$utf8Bom = New-Object System.Text.UTF8Encoding($true)

foreach ($rel in $files) {
  $full = Join-Path $root ($rel -replace '/', '\')
  $bytes = [System.IO.File]::ReadAllBytes($full)
  $hasBom = ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF)
  $text = [System.Text.Encoding]::UTF8.GetString($bytes)
  if ($hasBom) { $text = $text.Substring(1) }

  $orig = $text
  foreach ($r in $rx) { $text = $r.Replace($text, '') }

  if ($text -ceq $orig) {
    $already++
    $log.Add('БЕЗ ИЗМЕНЕНИЙ ' + $rel)
  } else {
    $changed++
    $log.Add('ОЧИЩЕНО       ' + $rel)
    if (-not $DryRun) {
      $enc = if ($hasBom) { $utf8Bom } else { $utf8NoBom }
      [System.IO.File]::WriteAllText($full, $text, $enc)
    }
  }
  if ($text.IndexOf('social-widget', [System.StringComparison]::Ordinal) -ge 0) {
    $leftover++
    $log.Add('ВНИМАНИЕ: остались вхождения social-widget — ' + $rel)
  }
}

$log.Add('')
$log.Add(('ИТОГО: страниц {0}, очищено {1}, без изменений {2}, с остатками {3}{4}' -f $files.Count, $changed, $already, $leftover, $(if ($DryRun) { ' (РЕЖИМ ПРОВЕРКИ, файлы не тронуты)' } else { '' })))
$log | ForEach-Object { Write-Host $_ }
if ($LogFile) {
  $logPath = Join-Path $root $LogFile
  New-Item -ItemType Directory -Force -Path (Split-Path -Parent $logPath) | Out-Null
  [System.IO.File]::WriteAllLines($logPath, $log, $utf8NoBom)
  Write-Host ('Лог: ' + $logPath)
}
if ($leftover -gt 0) { exit 1 }
