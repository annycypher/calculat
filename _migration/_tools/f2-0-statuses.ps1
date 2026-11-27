# f2-0-statuses.ps1 — подшаг 0 Фазы 2: закрыть 16 статусов «обсудить» в §1 map-transfer.md
# Решения владельца от 28.10.2026. Скрипт идемпотентен по смыслу: если «обсудить» уже нет — падает с ошибкой.
$ErrorActionPreference = 'Stop'
$p = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\map-transfer.md'
$L = @([IO.File]::ReadAllLines($p, [Text.Encoding]::UTF8))

$status = @{
  '3'  = '→ F2-аналитика'
  '15' = 'не требуется — потребителя на фронте нет (§4.2)'
  '19' = '→ F1-SEO'
  '20' = '→ F1-SEO'
  '21' = '→ F1-SEO'
  '22' = '→ Э3'
  '23' = '→ Э3'
  '24' = 'не требуется — реестр пуст'
  '25' = 'не требуется — доска пуста'
  '27' = '→ F2-аналитика'
  '30' = 'не требуется — штатный экран WP'
  '31' = 'не требуется — журнал старой панели'
  '32' = '→ Э3'
  '33' = 'не требуется — `login_hours` пуст и на проде'
  '34' = '→ блок D'
  '35' = 'не требуется — раздела `imap` нет в `secrets.json`'
}
$block = @{
  '3'  = '**F2-аналитика**'
  '15' = 'не требуется'
  '19' = '**F1-SEO**'
  '20' = '**F1-SEO**'
  '21' = '**F1-SEO**'
  '22' = '**Э3**'
  '23' = '**Э3**'
  '24' = 'не требуется'
  '25' = 'не требуется'
  '27' = '**F2-аналитика**'
  '30' = 'не требуется'
  '31' = 'не требуется'
  '32' = '**Э3**'
  '33' = 'не требуется'
  '34' = '**D**'
  '35' = 'не требуется'
}

$rx = [regex]'\| обсудить(?: \(БЛОК В п\.\d+\))? \|'
$statDone = 0; $blkDone = 0
foreach ($n in 3, 15, 19, 20, 21, 22, 23, 24, 25, 27, 30, 31, 32, 33, 34, 35) {
  $i = -1
  for ($k = 38; $k -lt 75; $k++) { if ($L[$k].StartsWith("| $n |")) { $i = $k; break } }
  if ($i -lt 0) { throw "строка $n не найдена в §1" }
  $line = $L[$i]
  $ms = $rx.Matches($line)
  if ($ms.Count -eq 2) {
    $m = $ms[1]
    $line = $line.Substring(0, $m.Index) + '| ' + $status[$n] + ' |' + $line.Substring($m.Index + $m.Length)
    $m2 = $rx.Match($line)
    $line = $line.Substring(0, $m2.Index) + '| ' + $block[$n] + ' |' + $line.Substring($m2.Index + $m2.Length)
    $statDone++; $blkDone++
  }
  elseif ($ms.Count -eq 1) {
    $m = $ms[0]
    $line = $line.Substring(0, $m.Index) + '| ' + $status[$n] + ' |' + $line.Substring($m.Index + $m.Length)
    $statDone++
    if ($n -eq '3') {
      $line = $line.Replace('**F частично** + обсудить', '**F2-аналитика**'); $blkDone++
    }
  }
  else { throw "строка ${n}: ячеек «обсудить» не найдено (уже правили?)" }
  $L[$i] = $line
}

# строки 13 и 14: блок F → F2 (рендер слотов уходит в аналитику)
foreach ($n in 13, 14) {
  $i = -1
  for ($k = 38; $k -lt 75; $k++) { if ($L[$k].StartsWith("| $n |")) { $i = $k; break } }
  if ($i -lt 0) { throw "строка $n не найдена" }
  $before = $L[$i]
  $L[$i] = $L[$i].Replace('+ **F** (рендер слотов)', '+ **F2** (рендер слотов)').Replace('+ **F** (РСЯ по', '+ **F2** (РСЯ по')
  if ($L[$i] -ne $before) { $blkDone++ }
}

$enc = New-Object Text.UTF8Encoding($false)
[IO.File]::WriteAllLines($p, $L, $enc)
"status=$statDone block=$blkDone"
