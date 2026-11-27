# shot-widget-site.ps1 — снимки виджета «Соцсети» на настоящих страницах сайта.
#
# Отличие от shot-widget-social.ps1: там стенд _game-test/widget-social-demo.html,
# а здесь боевые файлы — blog/vznosy-ip-2026/index.html и главная index.html
# (в них подключение уже вписано). Нужен, чтобы проверить виджет рядом с настоящей
# шапкой, меню и баннерами сайта: язычок не должен налезать на них и на cookie-плашку.
#
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\shot-widget-site.ps1
# Снимки в calc_docs\shots\:
#   widget-real-article-tab.png     — 1280×800, статья, язычок;
#   widget-real-article-panel.png   — 1280×800, статья, панель открыта (#social);
#   widget-real-home-tab.png        — 1280×800, главная, язычок;
#   widget-real-article-mobile.png  — 390×800, статья, нижний лист открыт.

param(
  [int]$Port = 8099,
  [string]$OutDir = '',
  [int]$WaitMs = 3000
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$php   = (Get-Command php -ErrorAction SilentlyContinue).Source
$root  = Split-Path -Parent $PSScriptRoot
$shots = if ($OutDir -ne '') { $OutDir } else { Join-Path $root 'shots' }
$log   = Join-Path $env:TEMP 'calcdoc-shot-widget-site-server.log'
$base  = "http://127.0.0.1:$Port"
$article = $base + '/blog/vznosy-ip-2026/'

if (-not $php) { Write-Host 'Не найден php.exe'; exit 2 }
if (-not (Test-Path $shots)) { New-Item -ItemType Directory -Path $shots | Out-Null }

$srv = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$Port", '-t', $root) `
       -PassThru -WindowStyle Hidden -RedirectStandardError $log
Start-Sleep -Seconds 2
try {
  $shot = Join-Path $PSScriptRoot 'cdp-shot.ps1'

  & $shot -Url $article -Out (Join-Path $shots 'widget-real-article-tab.png') `
      -WaitMs $WaitMs -Width 1280 -Height 800 -NoFullPage
  & $shot -Url ($article + '#social') -Out (Join-Path $shots 'widget-real-article-panel.png') `
      -WaitMs $WaitMs -Width 1280 -Height 800 -NoFullPage
  & $shot -Url ($base + '/') -Out (Join-Path $shots 'widget-real-home-tab.png') `
      -WaitMs $WaitMs -Width 1280 -Height 800 -NoFullPage
  & $shot -Url ($article + '#social') -Out (Join-Path $shots 'widget-real-article-mobile.png') `
      -WaitMs $WaitMs -Width 390 -Height 800 -Mobile -NoFullPage
} finally {
  if ($srv -and -not $srv.HasExited) { Stop-Process -Id $srv.Id -Force }
}

Write-Host ''
Write-Host ('снимки: ' + $shots)