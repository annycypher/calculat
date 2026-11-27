# shot-widget-social.ps1 — снимки боевого виджета «Соцсети» с тестовой страницы.
#
# Зачем: макет согласован по демо, а здесь снимаем уже настоящую связку —
# social-widget.css + js/social-widget.js + /api/social.php (данные из реестра панели).
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\shot-widget-social.ps1
# Снимки кладутся в calc_docs\shots\:
#   widget-site-desktop-tab.png    — 1280×800, язычок у правого края;
#   widget-site-desktop-panel.png  — 1280×800, панель открыта (адрес + #social);
#   widget-site-mobile-fab.png     — 390×800, круглая кнопка внизу справа;
#   widget-site-mobile-sheet.png   — 390×800, нижний лист открыт.
# Живые данные не меняются: страница только читает реестр каналов.

param(
  [int]$Port = 8099,
  [string]$OutDir = '',
  [int]$WaitMs = 2500
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php  = (Get-Command php -ErrorAction SilentlyContinue).Source
$root = Split-Path -Parent $PSScriptRoot
$shots = if ($OutDir -ne '') { $OutDir } else { Join-Path $root 'shots' }
$log  = Join-Path $env:TEMP 'calcdoc-shot-widget-social-server.log'
$base = "http://127.0.0.1:$Port/_game-test/widget-social-demo.html"

if (-not $php) { Write-Host 'Не найден php.exe'; exit 2 }
if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

$srv = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$Port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
  $shot = Join-Path $PSScriptRoot 'cdp-shot.ps1'

  & $shot -Url $base -Out (Join-Path $shots 'widget-site-desktop-tab.png') `
      -WaitMs $WaitMs -Width 1280 -Height 800 -NoFullPage
  & $shot -Url ($base + '#social') -Out (Join-Path $shots 'widget-site-desktop-panel.png') `
      -WaitMs $WaitMs -Width 1280 -Height 800 -NoFullPage
  & $shot -Url $base -Out (Join-Path $shots 'widget-site-mobile-fab.png') `
      -WaitMs $WaitMs -Width 390 -Height 800 -Mobile -NoFullPage
  & $shot -Url ($base + '#social') -Out (Join-Path $shots 'widget-site-mobile-sheet.png') `
      -WaitMs $WaitMs -Width 390 -Height 800 -Mobile -NoFullPage
} finally {
  if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

Write-Host ''
Write-Host ('снимки: ' + $shots)
