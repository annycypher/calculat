<#
  check-google-txt.ps1 — проверка TXT-записи подтверждения Google для домена calc-doc.ru.

  Зачем: «Домен» в Search Console подтверждается TXT-записью вида
      google-site-verification=XXXX
  в зоне на апехе (@). Запись правится в панели SpaceWeb (cp.sweb.ru → Домены → DNS-записи),
  FTP/SSH туда не ходят — скрипт только смотрит со стороны.

  Что показывает:
    • есть ли запись у авторитетных NS SpaceWeb — источник истины: именно оттуда её читает Google
      сразу после сохранения зоны (кэша там нет);
    • что отдают публичные резолверы (1.1.1.1, 8.8.8.8, 9.9.9.9) — у них кэш до истечения TTL;
    • не потерялась ли заодно SPF-запись (удалять её нельзя) и какие ещё TXT есть на апехе;
    • вердикт: можно жать «Подтвердить» в Search Console или ещё подождать.

  Запуск разово:
    powershell -ExecutionPolicy Bypass -File sweb-migration\check-google-txt.ps1
  Наблюдение в цикле (Ctrl+C — выход), полезно сразу после сохранения записи в панели:
    powershell -ExecutionPolicy Bypass -File sweb-migration\check-google-txt.ps1 -Watch
  Другой токен (Google может выдать новый — старый перестанет работать):
    ... -Token (значение из Search Console)
#>
param(
  [string]$Token = 'XB0Qw_xODGDxPxr81wXWKzdfJUQqQGCg0ioEISvphmU',
  [switch]$Watch,
  [int]$Seconds = 60
)

$domain      = 'calc-doc.ru'
$nameservers = @('ns1.spaceweb.ru', 'ns2.spaceweb.ru', 'ns3.spaceweb.pro', 'ns4.spaceweb.pro')
$resolvers   = @('1.1.1.1', '8.8.8.8', '9.9.9.9')
$expected    = 'google-site-verification=' + $Token

# Возвращает список TXT-строк, как их отдаёт сервер (или текст ошибки одной строкой).
function Get-Txt([string]$name, [string]$server) {
  try {
    $r = Resolve-DnsName $name -Type TXT -Server $server -DnsOnly -ErrorAction Stop
    $list = @()
    foreach ($row in $r) {
      if ($row.Strings) { $list += ($row.Strings -join '') }
    }
    return $list
  } catch {
    return @('ошибка: ' + $_.Exception.Message.Split([char]10)[0])
  }
}

function Show-State {
  Write-Host ('===== ' + (Get-Date -Format 'dd.MM.yyyy HH:mm:ss') + ' =====') -ForegroundColor Cyan
  Write-Host ('Ищем запись: ' + $expected) -ForegroundColor DarkGray

  # 1) Авторитетные NS SpaceWeb — источник истины
  $foundAtNs = 0
  $spfAtNs   = 0
  $otherTxT  = @()
  foreach ($n in $nameservers) {
    $txt = Get-Txt $domain $n
    if ($txt.Count -eq 1 -and $txt[0] -like 'ошибка:*') {
      Write-Host ($n.PadRight(18) + ': ' + $txt[0]) -ForegroundColor Yellow
      continue
    }
    if ($txt.Count -eq 0) {
      Write-Host ($n.PadRight(18) + ': TXT на апехе нет') -ForegroundColor Yellow
      continue
    }
    $hasGoogle = @($txt | Where-Object { $_ -eq $expected }).Count -gt 0
    $hasSpf    = @($txt | Where-Object { $_ -like 'v=spf1*' }).Count -gt 0
    if ($hasGoogle) { $foundAtNs++ }
    if ($hasSpf)    { $spfAtNs++ }
    foreach ($t in $txt) {
      if ($t -ne $expected -and $t -notlike 'v=spf1*') { $otherTxT += $t }
    }
    $mark = if ($hasGoogle) { 'ЕСТЬ google-site-verification' } else { 'google-записи НЕТ' }
    $mark2 = if ($hasSpf) { 'SPF на месте' } else { 'SPF ПРОПАЛ' }
    $color = if ($hasGoogle -and $hasSpf) { 'Green' } elseif ($hasSpf) { 'Yellow' } else { 'Red' }
    Write-Host ($n.PadRight(18) + ': ' + $mark + '; ' + $mark2 + ' (всего TXT: ' + $txt.Count + ')') -ForegroundColor $color
    foreach ($t in $txt) { Write-Host ('    ' + $t) -ForegroundColor DarkGray }
  }

  # 2) Публичные резолверы — здесь возможен кэш до истечения TTL
  foreach ($srv in $resolvers) {
    $txt = Get-Txt $domain $srv
    if ($txt.Count -eq 1 -and $txt[0] -like 'ошибка:*') {
      Write-Host ('резолвер ' + $srv.PadRight(9) + ': ' + $txt[0]) -ForegroundColor Yellow
      continue
    }
    $hasGoogle = @($txt | Where-Object { $_ -eq $expected }).Count -gt 0
    $mark = if ($hasGoogle) { 'ЕСТЬ' } else { 'ещё нет (кэш/TTL или записи нет)' }
    $color = if ($hasGoogle) { 'Green' } else { 'Yellow' }
    Write-Host ('резолвер ' + $srv.PadRight(9) + ': ' + $mark) -ForegroundColor $color
  }

  # 3) Вердикт
  Write-Host ''
  if ($foundAtNs -gt 0) {
    Write-Host ('ИТОГ: запись есть у ' + $foundAtNs + ' из ' + $nameservers.Count + ' авторитетных NS — Google её увидит.') -ForegroundColor Green
    Write-Host '      Открывайте Search Console и жмите «Подтвердить» (если не пройдёт сразу — подождите 5–15 минут).' -ForegroundColor Green
  } else {
    Write-Host 'ИТОГ: в зоне записи ещё нет — её нужно добавить в панели SpaceWeb (cp.sweb.ru → Домены → DNS-записи).' -ForegroundColor Yellow
    Write-Host ('      Тип TXT, имя @, значение: ' + $expected + ' (TTL 600). Существующую TXT со SPF не трогать, добавить ВТОРОЙ строкой.') -ForegroundColor Yellow
  }
  if ($spfAtNs -lt $nameservers.Count) {
    Write-Host 'ВНИМАНИЕ: SPF-запись (v=spf1 include:_spf.spaceweb.ru ~all) видна не у всех NS — проверьте, не перезаписали ли её.' -ForegroundColor Red
  }
  if ($otherTxT.Count -gt 0) {
    Write-Host ('Прочие TXT на апехе: ' + (($otherTxT | Sort-Object -Unique) -join ' | ')) -ForegroundColor DarkGray
  }
  Write-Host ''
  return ($foundAtNs -gt 0)
}

$ok = Show-State
if ($Watch) {
  Write-Host ("Режим наблюдения: обновление каждые $Seconds сек. Выход — Ctrl+C.") -ForegroundColor DarkGray
  while ($true) { Start-Sleep -Seconds $Seconds; Show-State | Out-Null }
}
if (-not $ok) { exit 1 }
