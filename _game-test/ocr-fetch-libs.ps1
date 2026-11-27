# ocr-fetch-libs.ps1 — локальные библиотеки для инструмента «OCR — распознавание текста» (/converters/ocr/).
# Кладём в /libs/tesseract : движок Tesseract.js 5.1.1 (UMD + worker), ядро WASM (simd-lstm + lstm,
# ровно те два файла, что запрашивает движок при oem=LSTM_ONLY), языковые пакеты fast (rus, eng) в .gz.
# Без CDN в рантайме — стандарт сайта «self». Запуск:
#   powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\ocr-fetch-libs.ps1
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

$root   = Split-Path -Parent $PSScriptRoot
$tess   = Join-Path $root 'libs\tesseract'
$core   = Join-Path $tess 'core'
$lang   = Join-Path $tess 'lang'
foreach ($d in @($tess, $core, $lang)) {
  if (-not (Test-Path $d)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }
}

$npmJs   = 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist'
$npmCore = 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5.1.1'
$ghFast  = 'https://cdn.jsdelivr.net/gh/tesseract-ocr/tessdata_fast@main'

function Get-File([string]$url, [string]$out) {
  Write-Host ('-> ' + $out)
  for ($i = 1; $i -le 3; $i++) {
    try { Invoke-WebRequest -Uri $url -OutFile $out -UseBasicParsing -TimeoutSec 180; return }
    catch { if ($i -eq 3) { throw } ; Start-Sleep -Seconds 3 }
  }
}

# 1. Движок (UMD-скрипт + воркер)
Get-File "$npmJs/tesseract.min.js" (Join-Path $tess 'tesseract.min.js')
Get-File "$npmJs/worker.min.js"    (Join-Path $tess 'worker.min.js')

# 2. Ядро WASM — только варианты LSTM (движку при oem=1 нужны ровно эти два)
Get-File "$npmCore/tesseract-core-simd-lstm.wasm.js" (Join-Path $core 'tesseract-core-simd-lstm.wasm.js')
Get-File "$npmCore/tesseract-core-lstm.wasm.js"      (Join-Path $core 'tesseract-core-lstm.wasm.js')

# 3. Языки fast (rus, eng): качаем сырой .traineddata и жмём в .traineddata.gz (движок ждёт *.traineddata.gz при gzip=true)
foreach ($l in @('rus', 'eng')) {
  $tmp = Join-Path $lang ($l + '.traineddata')
  Get-File "$ghFast/$l.traineddata" $tmp
  $gz  = Join-Path $lang ($l + '.traineddata.gz')
  if (Test-Path $gz) { Remove-Item $gz -Force }
  $in  = [IO.File]::OpenRead($tmp)
  $out = [IO.File]::Create($gz)
  $gzs = New-Object System.IO.Compression.GZipStream($out, [System.IO.Compression.CompressionLevel]::Optimal)
  try { $in.CopyTo($gzs) } finally { $gzs.Close(); $out.Close(); $in.Close() }
  Remove-Item $tmp -Force
}

Write-Host '--- итог ---'
Get-ChildItem $tess -Recurse -File | Sort-Object FullName | ForEach-Object {
  Write-Host ('{0,12:N0}  {1}' -f $_.Length, $_.FullName.Substring($root.Length + 1))
}
