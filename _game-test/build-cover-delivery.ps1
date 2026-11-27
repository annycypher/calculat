# build-cover-delivery.ps1 — сборка доставки «обложка + компактная сетка /blog/».
#
# ВАЖНО: база берётся с ЖИВОГО сайта (файлы _srv-check\live-*.html, скачаны 30.09),
# потому что локальная копия /blog/ отстала: на сервере есть блок отзывов.
#   * out\blog-index.html            — то, что заливать в /blog/index.html
#                                      (компактная сетка + карточка статьи с обложкой
#                                       + анонсы карточек с обрывом по слову);
#   * out\blog-otpusknye-index.html  — то, что заливать в /blog/otpusknye/index.html
#                                      (.post-cover: страница-образец, из неё стили едут в статьи);
#   * out\blog-nalogovy-index.html   — то, что заливать в статью: обложка-герой под H1;
#   * render-test\site\blog\...      — песочница для показа владельцу (копии тех же файлов).
# Версии bundle.css не трогаем: правки только в инлайн-CSS страниц, поэтому кэш не мешает.
#
# Почему карточку с обложкой правим руками, а не кнопкой «Опубликовать правки» в панели:
# карточки на /blog/ пересобираются только в момент публикации статьи. Если залить сетку
# без карточки, обложка появится на живой странице лишь после переопубликации статьи.
#
# Почему у .post-cover те же стили в двух местах (образец и статья): панель собирает новую
# статью из страницы-образца и берёт CSS оттуда, поэтому правила нужны и на образце, и на
# уже опубликованной статье, которую правим без переопубликации.

$ErrorActionPreference = 'Stop'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$srv  = "$root\_game-test\_srv-check"
$out  = "$srv\out"
$back = "$root\_backup\2026-09-30-cover"
$sand = "$srv\render-test\site\blog"
foreach ($d in @($out, $back, $sand, "$sand\nalogovy-vychet-i-dosrochnoe")) {
    New-Item -ItemType Directory -Force -Path $d | Out-Null
}
$enc = New-Object System.Text.UTF8Encoding($false)

function Get-Text([string]$p) { return ((([IO.File]::ReadAllText($p)) -replace "`r`n", "`n") -replace "`r", "`n") }
function Put-Text([string]$p, [string]$t) { [IO.File]::WriteAllText($p, $t, $enc) }
function One([string]$text, [string]$pattern, [string]$what) {
    $c = ([regex]::Matches($text, $pattern)).Count
    if ($c -ne 1) { throw "$what : якорь найден $c раз, ожидал 1" }
}

$hub = Get-Text "$srv\live-blog-now.html"
$don = Get-Text "$srv\live-otpusknye.html"
$art = Get-Text "$srv\live-article-nalog.html"

# 0. Копии живых файлов — как страховка перед заливкой.
Put-Text "$back\blog-index.live.html" $hub
Put-Text "$back\blog-otpusknye-index.live.html" $don
Put-Text "$back\live-article-nalog.live.html" $art

# Разметка обложки — ровно такая, какую собирает inc/media.php (media_snippet): те же
# srcset/sizes/размеры, что в сухом прогоне _srv-check\render-test\run-card.php.
$coverImg = '<img src="/media/uploads/compressed-e7ae.jpg" srcset="/media/uploads/compressed-e7ae-480.webp 480w, /media/uploads/compressed-e7ae-768.webp 768w" sizes="(max-width: 900px) 100vw, 800px" width="1200" height="630" loading="lazy" alt="Досрочное погашение ипотеки и налоговый вычет" />'
$slugRel  = 'nalogovy-vychet-i-dosrochnoe'

# ── 1. Компактная сетка для /blog/index.html ─────────────────────────────────
$aHub = '.card-cover img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}'
One $hub ([regex]::Escape($aHub)) 'хаб /blog/'

$hubCss = @'
/* Компактная сетка статей: карточки плотнее, на телефоне — две колонки, обложка сверху.
   Префикс main .grid нужен, чтобы перебить базовые правила .grid/.card из bundle.css
   (он подключается ниже по документу и иначе выигрывает) и не задеть карточки других страниц. */
main .grid { grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 14px; }
main .grid .card { padding: 16px; gap: 4px; }
main .grid .card-icon { width: 36px; height: 36px; font-size: 18px; border-radius: 11px; margin-bottom: 4px; }
main .grid .card h3 { font-size: 17px; line-height: 1.3; }
main .grid .card p { font-size: 13.5px; line-height: 1.45; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
main .grid .card-badge { margin-top: 4px; font-size: 11.5px; padding: 2px 9px; }
@media (max-width: 640px) {
  main .grid { grid-template-columns: 1fr 1fr; gap: 10px; }
  main .grid .card { padding: 10px; }
  main .grid .card-icon { width: 30px; height: 30px; font-size: 15px; border-radius: 9px; margin-bottom: 2px; }
  main .grid .card h3 { font-size: 14px; line-height: 1.25; }
  main .grid .card p { font-size: 11.5px; -webkit-line-clamp: 2; }
  main .grid .card-badge { font-size: 10.5px; padding: 2px 8px; }
  main .grid .card-badge:not(:last-child) { display: none; }
}
'@ -replace "`r`n", "`n"
$hubNew = $hub.Replace($aHub, $aHub + "`n" + $hubCss.TrimEnd() + "`n")

# ── 2. Карточка статьи: фото вместо значка раздела ───────────────────────────
#    Меняем только верх карточки (значок → обложка): заголовок, анонс и даты
#    остаются теми, что уже на живой странице. Разметка как у генератора —
#    <span class="card-cover"> без инлайн-стилей, оформление берёт CSS страницы.
$cardIcon = '<a class="card" href="/blog/' + $slugRel + '/"><span class="card-icon"'
$mIcon = [regex]::Match($hubNew, [regex]::Escape($cardIcon) + '[^>]*>.*?</span>', 'Singleline')
if (-not $mIcon.Success) { throw 'хаб /blog/: карточка со значком не найдена' }
$cardCover = '<a class="card" href="/blog/' + $slugRel + '/"><span class="card-cover">' + $coverImg + '</span>'
$hubCover = $hubNew.Substring(0, $mIcon.Index) + $cardCover + $hubNew.Substring($mIcon.Index + $mIcon.Length)
$oneCover = [regex]::Matches($hubCover, '<span class="card-cover">').Count
if ($oneCover -ne 1) { throw "хаб /blog/: обложек в карточках $oneCover, ожидал 1" }

# ── 3. Анонсы карточек: обрыв по слову ──────────────────────────────────────
#    Живые карточки обрезали анонс посреди слова («…вместе с уплаче…»). Правим
#    механически и ТОЛЬКО внутри карточек: убираем многоточие, отступаем до
#    последнего пробела и ставим «…» снова. Новых слов не появляется, текст
#    вне карточек (вопросы, отзывы) не трогаем совсем.
$cardRe = '<a class="card" href="[^"]*">.*?</a>'
$cardMatches = [regex]::Matches($hubCover, $cardRe, 'Singleline')
$sb  = New-Object System.Text.StringBuilder
$pos = 0
$recut = 0
foreach ($cm in $cardMatches) {
    $card = $cm.Value
    $ms = [regex]::Matches($card, '<p>([^<]{40,}?)…</p>')
    if ($ms.Count -gt 1) { throw "хаб: в карточке $($cm.Index) больше одного анонса — правку надо пересмотреть" }
    if ($ms.Count -eq 1) {
        $t  = $ms[0].Groups[1].Value
        $sp = $t.LastIndexOf(' ')
        if ($sp -ge 60) {
            $txt = $t.Substring(0, $sp).TrimEnd(' ', ',', '.', ';') + '…'
            if ($txt -ne ($t + '…')) {
                $card = $card.Substring(0, $ms[0].Index) + '<p>' + $txt + '</p>' + $card.Substring($ms[0].Index + $ms[0].Length)
                $recut++
            }
        }
    }
    [void]$sb.Append($hubCover.Substring($pos, $cm.Index - $pos)).Append($card)
    $pos = $cm.Index + $cm.Length
}
[void]$sb.Append($hubCover.Substring($pos))
$hubFinal = $sb.ToString()
if (([regex]::Matches($hubFinal, '<a class="card" href=')).Count -ne $cardMatches.Count) {
    throw 'хаб: при переобрезке анонсов число карточек изменилось'
}

Put-Text "$out\blog-index.html" $hubFinal
Put-Text "$sand\index.html" $hubFinal

# ── 2. Обложка-герой для страницы-образца (донора) статей ────────────────────
$aDon = '.tool-meta { color: var(--text-muted); font-size: 15px; }'
One $don ([regex]::Escape($aDon)) 'донор otpusknye'

$donCss = @'
/* Обложка-герой статьи: figure.post-cover стоит сразу под заголовком
   (разметку собирает inc/article-template.php, CSS едет в новые статьи из этой страницы-образца). */
.post-cover { margin: 18px 0 0; border-radius: var(--radius); overflow: hidden; }
.post-cover img { display: block; width: 100%; height: auto; }
@media (max-width: 640px) { .post-cover { border-radius: 12px; } }
'@ -replace "`r`n", "`n"
Put-Text "$out\blog-otpusknye-index.html" $don.Replace($aDon, $aDon + "`n" + $donCss.TrimEnd() + "`n")

# ── 4. Статья: обложка-герой под заголовком ─────────────────────────────────
#    figure.post-cover идёт сразу под «Обновлено» и без инлайн-стилей — точно как
#    её собирает inc/article-template.php; оформление берёт .post-cover из образца.
$aMeta = '<!--EDIT:updated--><p class="tool-meta">Обновлено: 22 сентября 2026</p><!--/EDIT:updated-->'
One $art ([regex]::Escape($aMeta)) 'страница статьи'
One $art ([regex]::Escape($aDon)) 'стили статьи'
$fig = "      <figure class=`"post-cover`">`n        $coverImg`n      </figure>"
$artFinal = $art.Replace($aMeta, $aMeta + "`n" + $fig).Replace($aDon, $aDon + "`n" + $donCss.TrimEnd() + "`n")
Put-Text "$out\blog-nalogovy-index.html" $artFinal
Put-Text "$sand\$slugRel\index.html" $artFinal

'готово:'
"  out\blog-index.html            $((Get-Item "$out\blog-index.html").Length) байт (карточек: $(([regex]::Matches($hubFinal, '<a class=\"card\" href=')).Count), обложек в карточках: $oneCover, анонсов переобрезано: $recut)"
"  out\blog-otpusknye-index.html  $((Get-Item "$out\blog-otpusknye-index.html").Length) байт (образец со стилями .post-cover)"
"  out\blog-nalogovy-index.html   $((Get-Item "$out\blog-nalogovy-index.html").Length) байт (обложка-герой в статье)"
"  песочница                     $sand\index.html и $sand\$slugRel\index.html"
