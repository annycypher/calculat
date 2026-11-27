# build-home-css.ps1 — голова главной из одного источника: home.css -> <style id="home-critical">
#
# ЗАЧЕМ. Инлайновый блок главной и css/home-inline.css собирались вручную и разъехались с
# источником home.css. Теперь источник один, и он же последний в каскаде.
#
# ПОЧЕМУ НЕЛЬЗЯ «ПРОСТО ЗАМЕНИТЬ БЛОК». Замер головы прода (27.10.2026) дал порядок:
#   #home-critical (@19 053) -> bundle.css (@31 256) -> css/home-inline.css (@31 419).
# Оба файла подключены асинхронно (media="print" onload + <noscript>), но в каскаде они ВСЁ
# РАВНО идут после инлайна. bundle.css перебивает 61 селектор источника (:root с --bg:#ffffff,
# body, html, .card, .hero, .grid, .container, .btn, .chip ...) — сегодня главную спасает
# home-inline.css, который стоит последним. Поэтому правка тройная.
#
# ТРИ ПРАВКИ (и ни одной больше):
#   Т1. содержимое <style id="home-critical"> := home.css;
#   Т2. группа подключения css/home-inline.css (async-ссылка + <noscript>) удаляется;
#   Т3. группа подключения bundle.css переносится ВЫШЕ блока home-critical.
# После Т1-Т3 каскад: bundle.css -> home.css -> (noscript .reveal) -> dark-theme-anchor,
# то есть тот же relative order, что на проде (bundle раньше, стили главной позже).
#
# ЗАПУСК:
#   .\build-home-css.ps1 -Input backup\index.prod.html -Css ..\home.css -Out candidates\index.html -DryRun
#   .\build-home-css.ps1 -Input backup\index.prod.html -Css ..\home.css -Out candidates\index.html
#
# ИНВАРИАНТЫ (любой провал = отказ, файл не пишется):
#   (а) текст входа декодируется строгим UTF-8 и кодируется обратно БАЙТ-В-БАЙТ
#       (иначе строковые правки не эквивалентны байтовым);
#   (б) содержимое тега побайтово равно home.css;
#   (в) в CSS нет подстроки "</style";
#   (г) CSS меньше 40 КБ, UTF-8 без BOM, переводы строк только CRLF;
#   (д) ВСЁ ОСТАЛЬНОЕ не изменилось: если из входа убрать старое содержимое тега и обе группы
#       подключения, а из результата — новое содержимое и группу bundle, остатки совпадают
#       побайтово (доказательство «правок ровно три»);
#   (е) в результате нет "home-inline.css", блок home-critical один, bundle стоит выше него,
#       в голове осталось ровно два упоминания bundle.css (async-ссылка + noscript).

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Source,
    [Parameter(Mandatory = $true)][string]$Css,
    [Parameter(Mandatory = $true)][string]$Out,
    [switch]$DryRun,
    [switch]$NoMoveBundle
)

$ErrorActionPreference = 'Stop'

function Fail([string]$code, [string]$text) {
    Write-Host ("ОТКАЗ [" + $code + "]: " + $text) -ForegroundColor Red
    exit 2
}

$utf8Strict = New-Object Text.UTF8Encoding($false, $true)
$utf8NoBom  = New-Object Text.UTF8Encoding($false)

# ── 1. Вход и CSS ──────────────────────────────────────────────────────────────

if (-not (Test-Path $Source)) { Fail 'input' ('нет файла ' + $Source) }
if (-not (Test-Path $Css))   { Fail 'css'   ('нет файла ' + $Css) }

$inPath  = (Resolve-Path $Source).Path
$cssPath = (Resolve-Path $Css).Path

$inBytes  = [IO.File]::ReadAllBytes($inPath)
$cssBytes = [IO.File]::ReadAllBytes($cssPath)
$cssSize  = $cssBytes.Length

# (г) размер
if ($cssSize -ge 40960) { Fail 'size' ('CSS ' + $cssSize + ' б — больше лимита 40 960') }

# (г) BOM
if ($cssSize -ge 3 -and $cssBytes[0] -eq 0xEF -and $cssBytes[1] -eq 0xBB -and $cssBytes[2] -eq 0xBF) {
    Fail 'bom' 'CSS начинается с BOM — нужен UTF-8 без BOM'
}

# (г) только CRLF
$loneLf = 0
for ($i = 0; $i -lt $cssSize; $i++) {
    if ($cssBytes[$i] -ne 0x0A) { continue }
    if ($i -eq 0 -or $cssBytes[$i - 1] -ne 0x0D) { $loneLf++ }
}
if ($loneLf -gt 0) { Fail 'eol' ('в CSS ' + $loneLf + ' одиночных LF — нужен CRLF') }

try { $cssText = $utf8Strict.GetString($cssBytes) } catch { Fail 'utf8' 'CSS не декодируется как UTF-8' }

# (в) нет </style
if ($cssText.IndexOf('</style', [StringComparison]::OrdinalIgnoreCase) -ge 0) {
    Fail 'closetag' 'в CSS есть подстрока </style — она закроет тег в HTML'
}

# (а) вход: строгое декодирование + обратное кодирование байт-в-байт
try { $inText = $utf8Strict.GetString($inBytes) } catch { Fail 'utf8' 'HTML не декодируется как UTF-8' }
$rt = $utf8NoBom.GetBytes($inText)
if ($rt.Length -ne $inBytes.Length) { Fail 'roundtrip' 'перекодирование меняет длину HTML' }
for ($i = 0; $i -lt $inBytes.Length; $i++) {
    if ($rt[$i] -ne $inBytes[$i]) { Fail 'roundtrip' ('перекодирование меняет байт в позиции ' + $i) }
}

# ── 2. Группы подключения в голове ────────────────────────────────────────────

$reBundle = [regex]'(?m)^<link rel="stylesheet" href="/bundle\.css\?v=\d+" media="print" onload="this\.media=''all''" />\r\n<noscript><link rel="stylesheet" href="/bundle\.css\?v=\d+" /></noscript>\r\n'
$reInline = [regex]'(?m)^<link rel="stylesheet" href="/css/home-inline\.css\?v=\d+" media="print" onload="this\.media=''all''" />\r\n<noscript><link rel="stylesheet" href="/css/home-inline\.css\?v=\d+" /></noscript>\r\n'

$mBundle = $reBundle.Matches($inText)
if ($mBundle.Count -ne 1) { Fail 'bundle' ('групп подключения bundle.css: ' + $mBundle.Count + ', ожидалась 1') }
$mInline = $reInline.Matches($inText)
if ($mInline.Count -ne 1) { Fail 'inline' ('групп подключения home-inline.css: ' + $mInline.Count + ', ожидалась 1') }

$bundleGroup = $mBundle[0].Value
$inlineGroup = $mInline[0].Value

# ── 3. Границы блока home-critical во входе (для инварианта «д») ──────────────

$styleTag = '<style id="home-critical">'
$firstTag = $inText.IndexOf($styleTag)
if ($firstTag -lt 0) { Fail 'marker' 'в HTML нет <style id="home-critical">' }
if ($inText.IndexOf($styleTag, $firstTag + 1) -ge 0) { Fail 'marker' 'блок home-critical встречается дважды' }

$tagEnd = $inText.IndexOf('>', $firstTag) + 1
$close  = $inText.IndexOf('</style>', $tagEnd)
if ($tagEnd -le 0 -or $close -lt 0) { Fail 'marker' 'не разобрать границы блока home-critical' }
$oldCssText = $inText.Substring($tagEnd, $close - $tagEnd)

# ── 4. Т1-Т3 ──────────────────────────────────────────────────────────────────

$text = $inText
if ($mInline[0].Index -lt $mBundle[0].Index) { Fail 'order' 'home-inline.css стоит выше bundle.css — разметка головы не та, что ожидалась' }
$text = $text.Remove($mInline[0].Index, $inlineGroup.Length)          # Т2
if (-not $NoMoveBundle) {                                             # Т3 (по умолчанию)
    $text = $text.Remove($mBundle[0].Index, $bundleGroup.Length)      # Т3.1: снять с места
    $pos = $text.IndexOf($styleTag)
    $text = $text.Insert($pos, $bundleGroup)                          # Т3.2: поставить выше блока
}

$pos2    = $text.IndexOf($styleTag)                                   # Т1
$tagEnd2 = $text.IndexOf('>', $pos2) + 1
$close2  = $text.IndexOf('</style>', $tagEnd2)
$text = $text.Substring(0, $tagEnd2) + $cssText + $text.Substring($close2)

# ── 5. Инварианты на результате ───────────────────────────────────────────────

# (д) «правок ровно три»: остатки совпадают
$inRest  = $inText.Replace($oldCssText, '').Replace($bundleGroup, '').Replace($inlineGroup, '')
$outRest = $text.Replace($cssText, '').Replace($bundleGroup, '')
if (-not [string]::Equals($inRest, $outRest, [StringComparison]::Ordinal)) {
    Fail 'inv-d' 'кроме тега и двух групп подключения изменилось что-то ещё'
}

# (е) структура
# ищем именно ссылку (/css/home-inline.css), а не упоминание имени в комментариях источника
if ($text.IndexOf('/css/home-inline.css') -ge 0) { Fail 'inv-e' 'осталась ссылка на /css/home-inline.css' }
$cntStyle = ([regex]::Matches($text, [regex]::Escape($styleTag))).Count
if ($cntStyle -ne 1) { Fail 'inv-e' ('блоков home-critical ' + $cntStyle + ', ожидался 1') }
$iStyle  = $text.IndexOf($styleTag)
$iBundle = $text.IndexOf('/bundle.css?v=')
if ($iBundle -lt 0) { Fail 'inv-e' 'в результате нет подключения bundle.css' }
if ((-not $NoMoveBundle) -and ($iBundle -gt $iStyle)) { Fail 'inv-e' 'bundle.css остался ниже блока home-critical — каскад неверен' }
if (([regex]::Matches($text, '/bundle\.css\?v=')).Count -ne 2) {
    Fail 'inv-e' 'подключение bundle.css встречается не дважды (async-ссылка + noscript)'
}

$outBytes = $utf8NoBom.GetBytes($text)

# (б) содержимое тега == home.css, побайтово
$tagEnd3 = $text.IndexOf('>', $text.IndexOf($styleTag)) + 1
$close3  = $text.IndexOf('</style>', $tagEnd3)
$tagCss  = $utf8NoBom.GetBytes($text.Substring($tagEnd3, $close3 - $tagEnd3))
if ($tagCss.Length -ne $cssBytes.Length) { Fail 'inv-b' 'длина CSS в теге не совпала с home.css' }
for ($i = 0; $i -lt $cssBytes.Length; $i++) {
    if ($tagCss[$i] -ne $cssBytes[$i]) { Fail 'inv-b' ('CSS в теге расходится с home.css в позиции ' + $i) }
}

if ($outBytes.Length -ge 3 -and $outBytes[0] -eq 0xEF -and $outBytes[1] -eq 0xBB -and $outBytes[2] -eq 0xBF) {
    Fail 'inv-g' 'итоговый HTML начинается с BOM'
}

# ── 6. Запись ─────────────────────────────────────────────────────────────────

$outFull = [IO.Path]::GetFullPath($Out)
$outDir  = Split-Path $outFull -Parent
if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Force -Path $outDir | Out-Null }

if ($DryRun) {
    $target = [IO.Path]::Combine($outDir, ([IO.Path]::GetFileNameWithoutExtension($outFull) + '_candidate.html'))
} else {
    $target = $outFull
}

[IO.File]::WriteAllBytes($target, $outBytes)

$shaIn  = (Get-FileHash $inPath  -Algorithm SHA1).Hash
$shaCss = (Get-FileHash $cssPath -Algorithm SHA1).Hash
$shaOut = (Get-FileHash $target  -Algorithm SHA1).Hash

$modeText = 'боевой'
if ($DryRun) { $modeText = 'DryRun (кандидат)' }

$lines = @(
    ('режим:          ' + $modeText),
    ('вход:           ' + $inPath),
    ('вход:           ' + $inBytes.Length + ' б, sha1 ' + $shaIn),
    ('css:            ' + $cssPath),
    ('css:            ' + $cssSize + ' б, sha1 ' + $shaCss + ' (CRLF, UTF-8 без BOM, </style нет)'),
    ('блок был/стал:  ' + $oldCssText.Length + ' / ' + $cssText.Length + ' симв.'),
    ('Т2: удалено     ' + $inlineGroup.Length + ' симв. подключения home-inline.css'),
    ('Т3: bundle.css  ' + $bundleGroup.Length + ' симв. перенесены выше блока (было @' + $mBundle[0].Index + ', стало @' + $iBundle + ')'),
    ('результат:      ' + $target),
    ('результат:      ' + $outBytes.Length + ' б, sha1 ' + $shaOut),
    ('инварианты:     (а) UTF-8 round-trip OK  (б) тег == home.css OK  (в) нет </style OK  (г) < 40 КБ/CRLF OK  (д) правок ровно три OK  (е) структура головы OK')
)

Write-Host ''
foreach ($l in $lines) { Write-Host ('  ' + $l) }
Write-Host ''

$reportPath = [IO.Path]::Combine($outDir, ([IO.Path]::GetFileNameWithoutExtension($outFull) + '.build-report.txt'))
[IO.File]::WriteAllText($reportPath, ($lines -join "`r`n") + "`r`n", $utf8NoBom)
Write-Host ('  отчёт: ' + $reportPath) -ForegroundColor DarkGray
exit 0


