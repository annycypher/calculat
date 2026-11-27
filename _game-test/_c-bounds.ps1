# _c-bounds.ps1 — контроль захвата зоны правки (задача C, редизайн вывода «досрочного»).
#
# ТЗ задачи C: зона правки — от конца блока ввода до <!--SLOT:banner-after-tool-->.
# Всё остальное (шапка, подвал, SEO/FAQ, слоты, EDIT-маркеры) должно остаться
# байт-в-байт; ссылки ?v=N нормализуются, потому что bump версии разрешён ТЗ.
#
# Части отпечатка:
#   head  — начало файла … (исключая) <div class="res">   (блок ввода и выше)
#   zone  — <div class="res"> … <!--SLOT:banner-after-tool-->  (ЗОНА, меняется)
#   seo   — <!--EDIT:seo--> … <!--/EDIT:faq-->  (внутри зоны, но не трогаем)
#   slots — все блоки <!--SLOT:x--> … </SLOT:x--> подряд
#   tail  — <!--SLOT:banner-after-tool--> … конец файла (с нормализацией ?v=N)
#
# Запуск:
#   powershell -File _game-test\_c-bounds.ps1 -Mode Save    # базовый отпечаток ДО правок
#   powershell -File _game-test\_c-bounds.ps1 -Mode Check   # сверка ПОСЛЕ правок
param(
  [ValidateSet('Save', 'Check')][string]$Mode = 'Check',
  [string]$Page = 'calculators\finance\dosrochnoe\index.html'
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$root = Split-Path -Parent $PSScriptRoot
$file = Join-Path $root $Page
$baseFile = Join-Path $PSScriptRoot '_c-bounds-baseline.txt'
$txt = [IO.File]::ReadAllText($file)

function Part([string]$text, [string]$from, [string]$to, [switch]$NormVer) {
  $a = $text.IndexOf($from)
  if ($a -lt 0) { throw ('не найден якорь начала: ' + $from) }
  $b = if ($to) { $text.IndexOf($to, $a) } else { $text.Length }
  if ($b -lt 0) { throw ('не найден якорь конца: ' + $to) }
  $s = $text.Substring($a, $b - $a)
  if ($NormVer) { $s = $s -replace '\?v=\d+', '?v=N' }
  return $s
}
function Sha([string]$s) {
  $sha = [Security.Cryptography.SHA256]::Create()
  return ([BitConverter]::ToString($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($s))) -replace '-', '').ToLower()
}
$slots = ([regex]::Matches($txt, '(?s)<!--SLOT:[^>]*-->.*?<!--/SLOT:[^>]*-->') | ForEach-Object { $_.Value }) -join '|'

$parts = [ordered]@{
  head  = Part $txt '<!DOCTYPE html>' '<!-- ВИД КАЛЬКУЛЯТОРА' -NormVer   # bump ?v=N разрешён ТЗ
  input = Part $txt '<!-- ВИД КАЛЬКУЛЯТОРА' '<div class="res">'           # блок ввода — не трогаем
  zone  = Part $txt '<div class="res">' '<!--SLOT:banner-after-tool-->'
  seo   = Part $txt '<!--EDIT:seo-->' '<!--/EDIT:faq-->'
  slots = $slots
  tail  = Part $txt '<!--SLOT:banner-after-tool-->' $null -NormVer
}
$now = [ordered]@{}
foreach ($k in $parts.Keys) { $now[$k] = (Sha $parts[$k]) + ' ' + $parts[$k].Length }

Write-Output ('файл: ' + $Page + '  (' + (Get-Item $file).Length + ' Б, строк ' + ($txt -split "`n").Count + ')')
if ($Mode -eq 'Save') {
  ($now.Keys | ForEach-Object { $_ + ' ' + $now[$_] }) | Set-Content $baseFile -Encoding UTF8
  Write-Output ('базовый отпечаток сохранён: ' + $baseFile)
  foreach ($k in $now.Keys) { Write-Output ('  ' + $k.PadRight(6) + $now[$k]) }
} else {
  if (-not (Test-Path $baseFile)) { throw ('нет базового отпечатка: ' + $baseFile) }
  $base = @{}
  Get-Content $baseFile -Encoding UTF8 | ForEach-Object {
    $p = $_ -split ' ', 3
    if ($p.Count -ge 2) { $base[$p[0]] = $p[1] + ' ' + $p[2] }
  }
  $fail = 0
  foreach ($k in $now.Keys) {
    $ok = ($base[$k] -eq $now[$k])
    if (-not $ok -and $k -ne 'zone') { $fail++ }
    $mark = if ($ok) { 'OK   ' } else { 'ИЗМЕНЕНО' }
    if ($k -eq 'zone' -and -not $ok) { $mark = 'ИЗМЕНЕНО (ожидаемо)' }
    Write-Output ('  ' + $k.PadRight(6) + $mark + '  было: ' + $base[$k] + '  стало: ' + $now[$k])
  }
  Write-Output $(if ($fail -eq 0) { 'ГРАНИЦЫ: PASS — вне зоны правок изменений нет' } else { 'ГРАНИЦЫ: FAIL — изменено вне зоны: ' + $fail })
}
