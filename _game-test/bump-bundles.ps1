# bump-bundles.ps1 — поднять версию бандлов на страницах (?v=42 → ?v=43 и т. п.).
#
# Зачем: на sweb файлы /js/* отдаются с кэшем на год (Cache-Control: public, max-age=31536000),
# поэтому после правки ui-bundle.js или home-bundle.js версию в адресе нужно поднять,
# иначе браузеры год будут держать старую копию.
#
# Запуск (из корня проекта):
#   powershell -File _game-test\bump-bundles.ps1 -DryRun
#   powershell -File _game-test\bump-bundles.ps1 -From 42 -To 43 -Apply
#   powershell -File _game-test\bump-bundles.ps1 -CssFrom 1 -CssTo 2 -DryRun   # только css/home-inline.css
#
# Правила складываются в список: js-бандлы (если заданы -From/-To) и css/home-inline.css
# (если заданы -CssFrom/-CssTo). Файл home-inline.css подключён только на главной,
# Cache-Control у него тоже годовой — версию поднимаем там же, где правим содержимое.

param([int]$From = 42, [int]$To = 43, [int]$CssFrom = 0, [int]$CssTo = 0, [switch]$DryRun, [switch]$Apply)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
if (-not $DryRun -and -not $Apply) { throw 'Укажите режим: -DryRun или -Apply.' }

$ex = '\\backups\\|\\_backup\\|\\_archive\\|\\_game-test\\|\\shots\\|\\admin-panel|\\sweb-migration\\|\\content\\|\\_migration\\|Инженерные\\|Досрочное'
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupDir = Join-Path $root ('backups\files\bump-' + $stamp)
# .min.js тоже под замену: с 22.09 страницы зовут минифицированные бандлы
# (/js/ui-bundle.min.js?v=55), а прежний шаблон ловил только -bundle.js?.
# Набор правил: js-бандлы и (по флагам -CssFrom/-CssTo) css/home-inline.css.
$rules = New-Object System.Collections.Generic.List[object]
if ($From -gt 0 -and $To -gt 0) {
  $rules.Add(@{ name = 'js-бандлы'; p = '(/js/(?:ui|home)-bundle(?:\.min)?\.js\?v=)' + $From + '\b'; r = '${1}' + $To })
}
if ($CssFrom -gt 0 -and $CssTo -gt 0) {
  $rules.Add(@{ name = 'css/home-inline.css'; p = '(/css/home-inline\.css\?v=)' + $CssFrom + '\b'; r = '${1}' + $CssTo })
}
if ($rules.Count -eq 0) { throw 'Нечего бампать: задайте -From/-To (js-бандлы) и/или -CssFrom/-CssTo (home-inline.css).' }
foreach ($ru in $rules) { Write-Host ('правило: ' + $ru.name) }

$pages = Get-ChildItem -LiteralPath $root -Recurse -Filter '*.html' -File | Where-Object { $_.FullName -notmatch $ex }
$changed = New-Object System.Collections.Generic.List[string]
$hitsTotal = 0

foreach ($p in $pages) {
  $rel = $p.FullName.Substring($root.Length).TrimStart('\')
  $text = [IO.File]::ReadAllText($p.FullName, [Text.Encoding]::UTF8)
  $new = $text
  $hits = 0
  foreach ($ru in $rules) {
    $c = ([regex]::Matches($new, $ru.p)).Count
    if ($c -gt 0) { $hits += $c; $new = [regex]::Replace($new, $ru.p, $ru.r) }
  }
  if ($hits -eq 0) { continue }
  $hitsTotal += $hits
  $changed.Add(($rel -replace '\\', '/'))
  if ($DryRun) { Write-Host ('  ' + $rel + ' — замен ' + $hits); continue }
  $dir = Split-Path -Parent (Join-Path $backupDir $rel)
  if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
  Copy-Item -LiteralPath $p.FullName -Destination (Join-Path $backupDir $rel) -Force
  [IO.File]::WriteAllText($p.FullName, $new, (New-Object Text.UTF8Encoding($false)))
}

if ($DryRun) {
  Write-Host ('РЕЖИМ ПРОВЕРКИ — файлы не менялись. Страниц с заменой: ' + $changed.Count + ', замен: ' + $hitsTotal) -ForegroundColor Yellow
  return
}
[IO.File]::WriteAllLines((Join-Path $root 'shots\_upload-bump.txt'), $changed, (New-Object Text.UTF8Encoding($false)))
Write-Host ('[+] ' + $From + ' → ' + $To + ': страниц ' + $changed.Count + ', замен ' + $hitsTotal) -ForegroundColor Green
Write-Host ('[+] бэкапы: backups\files\bump-' + $stamp + ' | список к заливке: shots\_upload-bump.txt') -ForegroundColor Green
