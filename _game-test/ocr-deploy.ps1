<#
  ocr-deploy.ps1 — заливка инструмента «OCR — распознавание текста» на прод (calc-doc.ru).

  Запуск из корня проекта:
    powershell -ExecutionPolicy Bypass -File _game-test\ocr-deploy.ps1 -DryRun   # только план
    powershell -ExecutionPolicy Bypass -File _game-test\ocr-deploy.ps1           # залить

  Что делает:
   1) берёт с прода sitemap.xml в _backup\2026-10-12-ocr-tool\prod-sitemap.before.xml;
   2) точечно вставляет блок /converters/ocr/ (если его ещё нет) -> prod-sitemap.after.xml;
   3) создаёт на проде новые папки (libs\tesseract\core, libs\tesseract\lang, libs\fonts);
   4) заливает страницу, скрипты, библиотеки, каталог и индекс поиска;
   5) синхронизирует ЛОКАЛЬНУЮ копию sitemap.xml с пропатченным прод-файлом и заливает её
      (то есть на прод уходит именно прод-файл + точка OCR, а не отставшая локальная копия).

  Важно: правило 12 — локальный sitemap.xml никогда не заливается сам по себе; здесь он
  сначала заменяется скачанным с прода + правкой, и только потом уезжает.
  Секреты берутся из sweb-migration\deploy.env штатными скриптами. Запускать по команде владельца.
#>
param([switch]$DryRun)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$root = Split-Path -Parent $PSScriptRoot
$bk   = Join-Path $root '_backup\2026-10-12-ocr-tool'
$um   = Join-Path $root 'sweb-migration\upload-file.ps1'
$gm   = Join-Path $root 'sweb-migration\ftp-get-file.ps1'
$mk   = Join-Path $root 'sweb-migration\ftp-mkdir.ps1'

$dirs = @('converters/ocr', 'libs/tesseract/core', 'libs/tesseract/lang', 'libs/fonts')
$files = @(
  'converters/ocr/index.html',
  'converters/index.html',
  'js/convert-ocr.js',
  'js/convert-ocr.min.js',
  'js/search-index.js',
  'libs/tesseract/tesseract.min.js',
  'libs/tesseract/worker.min.js',
  'libs/tesseract/core/tesseract-core-simd-lstm.wasm.js',
  'libs/tesseract/core/tesseract-core-lstm.wasm.js',
  'libs/tesseract/lang/rus.traineddata.gz',
  'libs/tesseract/lang/eng.traineddata.gz',
  'libs/fonts/pt-sans-regular.ttf'
)
$loc   = 'https://calc-doc.ru/converters/ocr/'
$block = "  <url>`r`n    <loc>$loc</loc>`r`n    <lastmod>2026-10-12</lastmod>`r`n    <changefreq>monthly</changefreq>`r`n    <priority>0.9</priority>`r`n  </url>"

Write-Host '=== OCR deploy: план ==='
foreach ($d in $dirs) { Write-Host ('  mkdir   ' + $d) }
foreach ($f in $files) { Write-Host ('  upload  ' + $f) }
Write-Host '  sitemap: скачать прод + вставить /converters/ocr/ + залить + синхронизировать локаль'
if ($DryRun) { Write-Host 'DryRun: ничего не тронуто.' -ForegroundColor Yellow; return }

foreach ($f in $files) { if (-not (Test-Path (Join-Path $root $f))) { throw ('Нет локального файла: ' + $f) } }
if (-not (Test-Path $bk)) { New-Item -ItemType Directory -Force -Path $bk | Out-Null }

# 1. прод-sitemap
$before = Join-Path $bk 'prod-sitemap.before.xml'
$after  = Join-Path $bk 'prod-sitemap.after.xml'
& powershell -NoProfile -ExecutionPolicy Bypass -File $gm -Path 'sitemap.xml' -Local $before
if (-not (Test-Path $before)) { throw 'Не удалось скачать прод-sitemap' }

# 2. точечный патч (идемпотентно)
$xml = [IO.File]::ReadAllText($before, [Text.Encoding]::UTF8)
if ($xml.Contains($loc)) {
  Write-Host 'sitemap: /converters/ocr/ уже есть — правка не нужна'
} else {
  $anchor = '<loc>https://calc-doc.ru/converters/pdf-to-word/</loc>'
  $idx = $xml.IndexOf($anchor)
  if ($idx -lt 0) { throw 'В прод-sitemap не найден якорь pdf-to-word' }
  $close = $xml.IndexOf('</url>', $idx)
  if ($close -lt 0) { throw 'В прод-sitemap не найден </url> после pdf-to-word' }
  $xml = $xml.Insert($close + 6, "`r`n" + $block)
  Write-Host ('sitemap: добавлен /converters/ocr/ (всего URL: ' + ([regex]::Matches($xml, '<url>')).Count + ')')
}
[IO.File]::WriteAllText($after, $xml, (New-Object Text.UTF8Encoding($false)))

# 3. папки
foreach ($d in $dirs) { & powershell -NoProfile -ExecutionPolicy Bypass -File $mk -Path $d }

# 4. файлы инструмента
$list = Join-Path $bk 'upload-list.txt'
$files | Set-Content $list -Encoding UTF8
& powershell -NoProfile -ExecutionPolicy Bypass -File $um -ListFile $list

# 5. sitemap: сначала синхронизируем локаль с пропатченным прод-файлом, потом заливаем
Copy-Item $after (Join-Path $root 'sitemap.xml') -Force
& powershell -NoProfile -ExecutionPolicy Bypass -File $um -Path 'sitemap.xml'

# 6. живая проверка
Start-Sleep -Seconds 2
try {
  $r = Invoke-WebRequest 'https://calc-doc.ru/converters/ocr/' -UseBasicParsing -TimeoutSec 20
  Write-Host ('живая страница: HTTP ' + $r.StatusCode + ', байт ' + $r.RawContentLength)
} catch { Write-Host ('живая страница: ОШИБКА ' + $_.Exception.Message) }
try {
  $sm = Invoke-WebRequest 'https://calc-doc.ru/sitemap.xml' -UseBasicParsing -TimeoutSec 20
  Write-Host ('живой sitemap: есть /converters/ocr/ = ' + $sm.Content.Contains('converters/ocr/'))
} catch { Write-Host ('живой sitemap: ОШИБКА ' + $_.Exception.Message) }
Write-Host 'Готово.'
