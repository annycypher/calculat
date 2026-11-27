# geom-diff.ps1 — построчный дифф двух дампов full-probe.js (старая и новая голова).
# Зачем: full-probe печатает по строке на элемент body в порядке DOM; здесь строки
# сопоставляются по индексу внутри каждой ширины, расхождения группируются по селектору и свойству.
#
# Запуск:
#   powershell -ExecutionPolicy Bypass -File _game-test\geom-diff.ps1 `
#     -Old _migration\deploy\home-css-a\probe\geom-old-A.txt `
#     -New _migration\deploy\home-css-a\probe\geom-new-A.txt
param(
  [Parameter(Mandatory = $true)][string]$Old,
  [Parameter(Mandatory = $true)][string]$New,
  [int]$MaxRows = 40
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

function Read-Probe([string]$path) {
  $lines = [IO.File]::ReadAllLines($path)
  $map = @{}          # "ширина|индекс" -> объект
  $perWidth = @{}      # ширина -> всего элементов (из строки «всего элементов»)
  $w = 0
  foreach ($raw in $lines) {
    $line = $raw.Trim()
    if ($line -match '@(\d+)\s*===$') { $w = [int]$Matches[1]; continue }
    if ($line -eq '' -or $line -match '^===' -or $line -match '^снимок:' -or $line -match 'исключение:') { continue }
    if ($line -match '^всего элементов:\s*(\d+)$') { $perWidth[$w] = [int]$Matches[1]; continue }
    if ($line -notmatch '^(\d+) (\S+) \| (.*)$') { continue }
    $idx = [int]$Matches[1]; $head = $Matches[2]; $body = $Matches[3]
    $props = @{}
    foreach ($pair in ($body -split '; ')) {
      $kv = $pair -split '=', 2
      if ($kv.Count -eq 2) { $props[$kv[0].Trim()] = $kv[1].Trim() }
    }
    # Ключ строковый: у OrderedDictionary целочисленный индекс означает ПОЗИЦИЮ, а не ключ.
    $map["$w|$idx"] = [pscustomobject]@{ Head = $head; Props = $props }
  }
  return @{ Map = $map; PerWidth = $perWidth }
}

$oldR = Read-Probe $Old
$newR = Read-Probe $New
$oldM = $oldR.Map
$newM = $newR.Map

$widths = @($oldM.Keys | ForEach-Object { [int]($_ -split '\|')[0] } | Sort-Object -Unique)
Write-Output ('ширины в дампе: ' + ($widths -join ', '))
Write-Output ''

$grandElems = 0; $grandProps = 0; $grandShift = 0
foreach ($w in $widths) {
  $keys = @($oldM.Keys | Where-Object { $_.StartsWith("$w|") })
  $onlyOld = @($keys | Where-Object { -not $newM.ContainsKey($_) })
  $bySel = [ordered]@{}
  $shifted = 0; $diffElems = 0; $diffProps = 0
  foreach ($k in $keys) {
    if (-not $newM.ContainsKey($k)) { continue }
    $a = $oldM[$k]; $b = $newM[$k]
    if ($a.Head -ne $b.Head) { $shifted++; continue }
    $pk = @($a.Props.Keys) + @($b.Props.Keys) | Sort-Object -Unique
    $local = 0
    foreach ($p in $pk) {
      $va = $a.Props[$p]; $vb = $b.Props[$p]
      if ($va -ne $vb) {
        $local++; $diffProps++
        if (-not $bySel.Contains($a.Head)) { $bySel[$a.Head] = [ordered]@{} }
        if (-not $bySel[$a.Head].Contains($p)) { $bySel[$a.Head][$p] = New-Object System.Collections.Generic.List[string] }
        if ($bySel[$a.Head][$p].Count -lt 6) { $bySel[$a.Head][$p].Add("$va → $vb") }
      }
    }
    if ($local) { $diffElems++ }
  }
  $total = if ($oldR.PerWidth.ContainsKey($w)) { $oldR.PerWidth[$w] } else { $keys.Count }
  Write-Output ('=== ширина ' + $w + ': элементов ' + $total + ' / ' + $newR.PerWidth[$w] +
    ' | с отличиями ' + $diffElems + ', свойств ' + $diffProps + ', сдвиг нумерации ' + $shifted +
    $(if ($onlyOld.Count) { ', индексов нет в новой: ' + $onlyOld.Count } else { '' }))
  if ($bySel.Count) {
    $i = 0
    foreach ($sel in $bySel.Keys) {
      if ($i -ge $MaxRows) { Write-Output ('   ... ещё селекторов: ' + ($bySel.Keys.Count - $i)); break }
      $pairs = @()
      foreach ($p in $bySel[$sel].Keys) { $pairs += ($p + ': ' + (($bySel[$sel][$p]) -join ' | ')) }
      Write-Output ('   ' + $sel + ' — ' + ($pairs -join '; '))
      $i++
    }
  } else {
    Write-Output '   отличий нет'
  }
  Write-Output ''
  $grandElems += $diffElems; $grandProps += $diffProps; $grandShift += $shifted
}

Write-Output ('ИТОГ: ширин ' + $widths.Count + ', элементов с отличиями ' + $grandElems +
  ', свойств ' + $grandProps + ', сдвигов нумерации ' + $grandShift)

