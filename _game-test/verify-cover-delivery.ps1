# verify-cover-delivery.ps1 — проверка подготовленных файлов ПЕРЕД заливкой.
#
# Базы сравнения — живые страницы, сохранённые сборкой в _backup\2026-09-30-cover\*.live.html.
# По каждому файлу проверяем, что он отличается от живой страницы ТОЛЬКО нашими правками:
#   * blog/index.html            — карточки: те же адреса, заголовки и даты; у статьи обложка
#                                 вместо значка; анонсы отличаются только обрывом по слову;
#                                 вне карточек — ровно одна вставка (компактная сетка);
#   * blog/otpusknye/index.html  — ровно один вставленный блок CSS (.post-cover), всё
#                                 остальное символ в символ как на живой странице;
#   * blog/nalogovy-…/index.html — одна фигура обложки + тот же блок CSS, остальное
#                                 символ в символ как на живой странице.
# Ничего не заливает и не меняет: только читает файлы и печатает отчёт.
# Запуск: powershell -NoProfile -ExecutionPolicy Bypass -File _game-test\verify-cover-delivery.ps1

$ErrorActionPreference = 'Stop'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$srv  = "$root\_game-test\_srv-check"
$out  = "$srv\out"
$back = "$root\_backup\2026-09-30-cover"
$slug = 'nalogovy-vychet-i-dosrochnoe'

# Разметка обложки — та же строка, что собирает inc/media.php и что вписывает сборка.
$coverImg = '<img src="/media/uploads/compressed-e7ae.jpg" srcset="/media/uploads/compressed-e7ae-480.webp 480w, /media/uploads/compressed-e7ae-768.webp 768w" sizes="(max-width: 900px) 100vw, 800px" width="1200" height="630" loading="lazy" alt="Досрочное погашение ипотеки и налоговый вычет" />'
$figExact = "      <figure class=`"post-cover`">`n        $coverImg`n      </figure>"
$cardRe   = '<a class="card" href="[^"]*">.*?</a>'

$script:fail = 0
function Say($ok, $text) {
    if ($ok) { Write-Host "  OK   $text" } else { Write-Host "  СТОП $text" -ForegroundColor Red; $script:fail++ }
}
function Read([string]$p) { return ((([IO.File]::ReadAllText($p)) -replace "`r`n", "`n") -replace "`r", "`n") }

# Анонс «по слову»: ровно та же правка, которую делает сборка.
function RecutText([string]$card) {
    $ms = [regex]::Matches($card, '<p>([^<]{40,}?)…</p>')
    if ($ms.Count -eq 0) { return $card }
    $sb  = New-Object System.Text.StringBuilder
    $pos = 0
    foreach ($mm in $ms) {
        $t   = $mm.Groups[1].Value
        $sp  = $t.LastIndexOf(' ')
        $txt = if ($sp -ge 60) { $t.Substring(0, $sp).TrimEnd(' ', ',', '.', ';') + '…' } else { $t + '…' }
        [void]$sb.Append($card.Substring($pos, $mm.Index - $pos)).Append('<p>' + $txt + '</p>')
        $pos = $mm.Index + $mm.Length
    }
    [void]$sb.Append($card.Substring($pos))
    return $sb.ToString()
}

# Карточка, какой она должна стать: значок → обложка (где нужно) и анонс по слову.
function ExpectedCard([string]$liveCard, [bool]$withCover) {
    $t = $liveCard
    if ($withCover) {
        $m = [regex]::Match($t, '<span class="card-icon"[^>]*>.*?</span>', 'Singleline')
        if (-not $m.Success) { return '' }
        $t = $t.Substring(0, $m.Index) + '<span class="card-cover">' + $coverImg + '</span>' + $t.Substring($m.Index + $m.Length)
    }
    return (RecutText $t)
}

# ── 1. Хаб /blog/: карточки и одна вставка CSS ───────────────────────────────
Write-Host 'blog/index.html:'
$hubLive = Read "$back\blog-index.live.html"
$hubNew  = Read "$out\blog-index.html"
$cl = [regex]::Matches($hubLive, $cardRe, 'Singleline')
$cn = [regex]::Matches($hubNew,  $cardRe, 'Singleline')
Say ($cl.Count -eq 21) "на живой странице карточек: $($cl.Count) (ожидалось 21)"
Say ($cn.Count -eq $cl.Count) "в подготовленном файле карточек: $($cn.Count)"
$covers = ([regex]::Matches($hubNew, '<span class="card-cover">')).Count
Say ($covers -eq 1) "карточек с обложкой: $covers (ожидалась 1)"
$iconsL = ([regex]::Matches($hubLive, '<span class="card-icon"')).Count
$iconsN = ([regex]::Matches($hubNew,  '<span class="card-icon"')).Count
Say ($iconsN -eq ($iconsL - 1)) "значков разделов: $iconsL -> $iconsN (один стал обложкой)"
Say ($hubNew.Contains($coverImg)) 'в карточке — та же разметка картинки, что у генератора (srcset 480/768, 1200x630)'

$badCards = 0
$changedCards = 0
for ($i = 0; $i -lt [Math]::Min($cl.Count, $cn.Count); $i++) {
    $l = $cl[$i].Value; $n = $cn[$i].Value
    $hl = [regex]::Match($l, 'href="([^"]*)"').Groups[1].Value
    $hn = [regex]::Match($n, 'href="([^"]*)"').Groups[1].Value
    $tl = [regex]::Match($l, '<h3>(.*?)</h3>', 'Singleline').Groups[1].Value
    $tn = [regex]::Match($n, '<h3>(.*?)</h3>', 'Singleline').Groups[1].Value
    if ($hl -cne $hn -or $tl -cne $tn) {
        $badCards++
        Write-Host "  СТОП карточка #$i ($hl): адрес или заголовок изменились" -ForegroundColor Red
        continue
    }
    $exp = ExpectedCard $l ($hl -like "*$slug*")
    if ($exp -eq '' -or $n -cne $exp) {
        $badCards++
        Write-Host "  СТОП карточка #$i ($hl): изменилось не только оформление обложки и обрыв анонса" -ForegroundColor Red
    } elseif ($n -cne $l) {
        $changedCards++
    }
}
$coveredCard = ([regex]::Match($hubNew, '<a class="card" href="/blog/' + [regex]::Escape($slug) + '/">.*?</a>', 'Singleline')).Value
Say ($coveredCard.Contains('<span class="card-cover">')) "обложка стоит в карточке статьи $slug, порядок карточек не менялся"
Say ($badCards -eq 0) "все $($cn.Count) карточек: изменились только обложка и анонсы (карточек с правками: $changedCards)"

$pl = [regex]::Split($hubLive, $cardRe)
$pn = [regex]::Split($hubNew,  $cardRe)
$diffIdx = @()
for ($i = 0; $i -lt [Math]::Min($pl.Count, $pn.Count); $i++) {
    if ($pl[$i] -cne $pn[$i]) { $diffIdx += $i }
}
Say ($pl.Count -eq $pn.Count) "кусков страницы вне карточек: $($pl.Count) -> $($pn.Count)"
$insOk = $false
$ins = ''
foreach ($di in $diffIdx) {
    $d = 0; $lim2 = [Math]::Min($pl[$di].Length, $pn[$di].Length)
    while ($d -lt $lim2 -and $pl[$di][$d] -ceq $pn[$di][$d]) { $d++ }
    $tailLen = $pl[$di].Length - $d
    $added   = $pn[$di].Length - $pl[$di].Length
    $tailOk  = ($added -gt 0) -and ($pn[$di].Substring($pn[$di].Length - $tailLen, $tailLen) -ceq $pl[$di].Substring($d))
    if ($tailOk -and $diffIdx.Count -eq 1) {
        $ins = $pn[$di].Substring($d, $added)
        $insOk = $true
    } else {
        Write-Host ("  СТОП кусок {0}: live {1} симв. -> new {2} симв.; вставка одна: {3}" -f $di, $pl[$di].Length, $pn[$di].Length, $tailOk) -ForegroundColor Red
        $from = [Math]::Max(0, $d - 40)
        Write-Host ('    LIVE: [' + $pl[$di].Substring($from, [Math]::Min(150, $pl[$di].Length - $from)).Replace("`n", '\n') + ']') -ForegroundColor DarkGray
        Write-Host ('    NEW : [' + $pn[$di].Substring($from, [Math]::Min(150, $pn[$di].Length - $from)).Replace("`n", '\n') + ']') -ForegroundColor DarkGray
    }
}
Say ($diffIdx.Count -eq 1) "кусков вне карточек изменено: $($diffIdx.Count) (ожидался 1)"
Say $insOk 'вне карточек — ровно одна вставка (остальное совпало символ в символ)'
Say ($ins.Contains('minmax(230px') -and $ins.Contains('-webkit-line-clamp: 3') -and $ins.Contains('@media (max-width: 640px)')) 'вставка — компактная сетка: плотность, три строки анонса, две колонки на телефоне'
$deltaCards = 0
for ($i = 0; $i -lt [Math]::Min($cl.Count, $cn.Count); $i++) { $deltaCards += ($cn[$i].Value.Length - $cl[$i].Value.Length) }
Say ((($hubNew.Length - $hubLive.Length)) -eq ($deltaCards + $ins.Length)) "размер вырос ровно на карточки + вставку: $($hubLive.Length) -> $($hubNew.Length) символов (+$($hubNew.Length - $hubLive.Length))"

# ── 2. Страница-образец: один блок CSS ───────────────────────────────────────
Write-Host 'blog/otpusknye/index.html:'
$donLive = Read "$back\blog-otpusknye-index.live.html"
$donNew  = Read "$out\blog-otpusknye-index.html"
$first = 0; $lim = [Math]::Min($donNew.Length, $donLive.Length)
while ($first -lt $lim -and $donNew[$first] -ceq $donLive[$first]) { $first++ }
$tailLen  = $donLive.Length - $first
$headSame = ($donNew.Substring(0, $first) -ceq $donLive.Substring(0, $first))
$tailSame = ($donNew.Substring($donNew.Length - $tailLen, $tailLen) -ceq $donLive.Substring($first))
$addedDon = $donNew.Length - $donLive.Length
$insDon   = if ($addedDon -gt 0) { $donNew.Substring($first, $addedDon) } else { '' }
Say ($headSame -and $tailSame -and $addedDon -gt 0) "вставка одна: слева совпало $headSame, справа совпало $tailSame, добавлено $addedDon символов"
Say ($insDon.Contains('.post-cover { margin: 18px 0 0') -and $insDon.Contains('.post-cover img { display: block')) 'вставка — правила .post-cover'

# ── 3. Статья: обложка-герой + тот же CSS ────────────────────────────────────
Write-Host 'blog/nalogovy-vychet-i-dosrochnoe/index.html:'
$artLive = Read "$back\live-article-nalog.live.html"
$artNew  = Read "$out\blog-nalogovy-index.html"
Say (([regex]::Matches($artNew, '<figure class="post-cover">')).Count -eq 1) 'фигура обложки ровно одна'
Say ($artNew.Contains($figExact)) 'разметка обложки — как у генератора (figure.post-cover + media_snippet)'
$stripped = $artNew.Replace("`n$figExact", '').Replace($insDon, '')
Say ($stripped -ceq $artLive) 'кроме обложки и правил .post-cover статья не изменилась (символ в символ)'
Say ($artNew.IndexOf('figure class="post-cover"') -lt $artNew.IndexOf('<!--SLOT:banner-top-->')) 'обложка стоит до рекламного слота — сразу под заголовком'

# ── 4. Служебное: разметка страниц не поехала ────────────────────────────────
foreach ($p in @(@{n='blog/index.html'; l=$hubLive; v=$hubNew},
                 @{n='blog/otpusknye/index.html'; l=$donLive; v=$donNew},
                 @{n='blog/nalogovy-…/index.html'; l=$artLive; v=$artNew})) {
    $ok = $true
    foreach ($tag in @('<style', '</style>', '</html>', '<main>', '</main>')) {
        if (([regex]::Matches($p.v, [regex]::Escape($tag))).Count -ne ([regex]::Matches($p.l, [regex]::Escape($tag))).Count) {
            $ok = $false; Write-Host "  СТОП $($p.n): поехало число $tag" -ForegroundColor Red
        }
    }
    if (([regex]::Matches($p.v, '<a class="card" href=')).Count -ne ([regex]::Matches($p.l, '<a class="card" href=')).Count) {
        $ok = $false; Write-Host "  СТОП $($p.n): изменилось число карточек" -ForegroundColor Red
    }
    Say $ok "$($p.n): разметка на месте (стили, main, карточки)"
}

Write-Host ''
if ($script:fail -eq 0) { Write-Host 'Итог: всё сходится — можно заливать.' -ForegroundColor Green; exit 0 }
Write-Host "Итог: проверок не прошло: $($script:fail)" -ForegroundColor Red
exit 1

