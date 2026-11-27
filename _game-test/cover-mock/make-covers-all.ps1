# make-covers-all.ps1 — массовая генерация обложек 1200×630 для всех статей без обложки.
#
# Данные берёт из контента (а не из ручных списков), чтобы обложки не расходились
# с сайтом:
#   заголовок — <h1> страницы статьи (blog\<slug>\index.html);
#   рубрика   — content\articles.json → fields.category, если пусто — <span class="eyebrow">
#               страницы, если пусто — эвристика по slug;
#   иконка    — SVG из карточки /blog/ (те же иконки, что видит посетитель).
#
# Делает по 2 картинки на статью:
#   <slug>-calc-doc-<hash4>.jpg       — версия для статьи (иконка + заголовок + рубрика);
#   <slug>-card-calc-doc-<hash4>.jpg  — версия для сетки /blog/ (без текста: в карточке
#                                       под обложкой уже есть <h3> с тем же заголовком).
#
# Рендер оптимизирован: страницы-обложки складываются в батч из -Batch iframe и снимаются
# одним headless-Edge, затем режутся на отдельные PNG (System.Drawing) → JPG q85.
# Только чтение сайта/контента + запись в -Out. Прод не трогаем.
param(
  [ValidateSet('A','B')] [string]$Variant = 'A',   # A — светлый, B — тёмный
  [string[]]$Only = @(),                            # ограничить набор slug-ами
  [int]$Batch = 8                                   # сколько обложек на один снимок
)
$ErrorActionPreference = 'Stop'
# -Only через командную строку приходит одной строкой "a,b" — разбираем сами
$Only = @($Only | ForEach-Object { $_ -split ',' } | Where-Object { $_.Trim() } | ForEach-Object { $_.Trim() })
$root  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$dir   = "$root\_game-test\cover-mock"
$out   = "$root\_migration\covers-2026-11-04"
$pages = "$out\pages\$Variant"
$pngs  = "$out\png\$Variant"
$jpgs  = "$out\jpg\$Variant"
$edge  = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
foreach ($d in @($out, $pages, $pngs, $jpgs)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }
if (-not (Test-Path $edge)) { throw "Edge не найден: $edge" }

# Статьи, у которых обложка уже стоит в теле (её не переделываем).
$alreadyCovered = @('vznosy-ip-2026', 'nalogovy-vychet-i-dosrochnoe')

$tpl = [IO.File]::ReadAllText("$dir\cover-template.html")
$profile = "$env:TEMP\edge-covers-all"

Add-Type -AssemblyName System.Drawing

# ---------- 1. данные ----------
# slug → SVG иконки из карточки /blog/
$hub = [IO.File]::ReadAllText("$root\blog\index.html")
$iconMap = @{}
foreach ($m in [regex]::Matches($hub, '(?s)<a class="card" href="/blog/([^/"]+)/">(.*?)</a>')) {
  $svg = ([regex]::Match($m.Groups[2].Value, '(?s)<svg.*?</svg>')).Value
  if ($svg) { $iconMap[$m.Groups[1].Value] = $svg }
}

# slug → рубрика из панели
$catMap = @{}
$json = [IO.File]::ReadAllText("$root\content\articles.json", [Text.Encoding]::UTF8) | ConvertFrom-Json
foreach ($a in $json.articles) { if ($a.fields.slug) { $catMap[$a.fields.slug] = [string]$a.fields.category } }

function Get-Rubric([string]$slug, [string]$eyebrow) {
  if ($catMap[$slug]) { return $catMap[$slug] }
  if ($eyebrow)       { return $eyebrow }
  if ($slug -match '^avto-') { return 'Авто' }
  if ($slug -match 'otoplen|kotla|nasos|rasshiritelnyy|gidrostrelka|teploventilyator|trub') { return 'Инженерные расчёты' }
  if ($slug -match 'dosrochn|sokrashchenie|gibridnaya|kombinirovannoe') { return 'Досрочное погашение' }
  return 'Статьи'
}

$defaultIcon = '<svg viewBox="0 0 24 24" fill="none"><rect class="ci-a" x="4" y="3" width="16" height="18" rx="4"/><path class="ci-b" d="M8 8h8M8 12h8M8 16h5"/></svg>'

function ConvertTo-HtmlText([string]$s) { return ($s -replace '&', '&amp;' -replace '<', '&lt;' -replace '>', '&gt;') }
function Get-FontSize([string]$t) {
  $n = $t.Length
  if ($n -le 30) { return 74 }
  elseif ($n -le 44) { return 66 }
  elseif ($n -le 58) { return 56 }
  elseif ($n -le 72) { return 48 }
  else { return 42 }
}
function Get-Hash4([string]$s) {
  $md5 = [Security.Cryptography.MD5]::Create()
  $b = $md5.ComputeHash([Text.Encoding]::UTF8.GetBytes($s))
  $md5.Dispose()
  return (($b[0], $b[1] | ForEach-Object { $_.ToString('x2') }) -join '')
}

$items = @()
foreach ($d in (Get-ChildItem "$root\blog" -Directory | Sort-Object Name)) {
  $slug = $d.Name
  if ($Only.Count -and $Only -notcontains $slug) { continue }
  if ($alreadyCovered -contains $slug) { continue }
  $page = "$($d.FullName)\index.html"
  if (-not (Test-Path $page)) { continue }
  $t = [IO.File]::ReadAllText($page)
  if ($t -match 'class="post-cover"') { continue }        # уже с обложкой
  $title = ([regex]::Match($t, '(?s)<h1[^>]*>(.*?)</h1>').Groups[1].Value -replace '<[^>]+>', '' -replace '\s+', ' ').Trim()
  if (-not $title) { Write-Warning "нет H1: $slug — пропуск"; continue }
  $eyebrow = ([regex]::Match($t, '<span class="eyebrow">(.*?)</span>').Groups[1].Value -replace '<[^>]+>', '').Trim()
  $items += [pscustomobject]@{
    Slug   = $slug
    Title  = $title
    Rubric = (Get-Rubric $slug $eyebrow)
    Icon   = $(if ($iconMap[$slug]) { $iconMap[$slug] } else { $defaultIcon })
    Hash4  = (Get-Hash4 $slug)
  }
}
if (-not $items.Count) { throw 'нечего рендерить' }
"Статей к рендеру: $($items.Count) (вариант $Variant)"

# ---------- 2. страницы-обложки ----------
$cls = if ($Variant -eq 'A') { 'v-a' } else { 'v-b' }
$k = 0
foreach ($it in $items) {
  foreach ($mode in @(@{ Cls = 'm-full'; Suffix = '' }, @{ Cls = 'm-card'; Suffix = '-card' })) {
    $k++
    $html = $tpl.Replace('@@CLASS@@', $cls).Replace('@@MODE@@', $mode.Cls).
                 Replace('@@TITLE@@', (ConvertTo-HtmlText $it.Title)).
                 Replace('@@EYEBROW@@', (ConvertTo-HtmlText $it.Rubric)).
                 Replace('@@FS@@', [string](Get-FontSize $it.Title)).Replace('@@ICON@@', $it.Icon)
    $name = 'p{0:00}-{1}{2}' -f $k, $it.Slug, $mode.Suffix
    [IO.File]::WriteAllText("$pages\$name.html", $html, (New-Object System.Text.UTF8Encoding($false)))
    $it | Add-Member -NotePropertyName $(if ($mode.Suffix) { 'CardName' } else { 'ArtName' }) -NotePropertyValue $name -Force
  }
}

# ---------- 3. рендер батчами + нарезка ----------
function New-Snapshot([string]$htmlPath, [string]$pngPath, [int]$w, [int]$h, [int]$budget = 15000) {
  if (Test-Path $pngPath) { Remove-Item $pngPath -Force }
  $a = @(
    '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
    '--no-default-browser-check', '--force-device-scale-factor=1',
    '--disable-extensions', '--disable-sync', '--disable-background-networking',
    "--user-data-dir=$profile", "--window-size=$w,$h",
    "--virtual-time-budget=$budget", '--run-all-compositor-stages-before-draw',
    "--screenshot=$pngPath", ([Uri]$htmlPath).AbsoluteUri
  )
  $p = Start-Process -FilePath $edge -ArgumentList $a -Wait -PassThru -WindowStyle Hidden
  for ($i = 0; $i -lt 60 -and -not (Test-Path $pngPath); $i++) { Start-Sleep -Milliseconds 150 }
  if (-not (Test-Path $pngPath)) { throw "скриншот не появился: $pngPath (exit $($p.ExitCode))" }
  Start-Sleep -Milliseconds 150
}

function Split-Batch([string]$batchPng, [object[]]$slice) {
  $src = [System.Drawing.Bitmap]::FromFile($batchPng)
  try {
    for ($i = 0; $i -lt $slice.Count; $i++) {
      $rect = New-Object System.Drawing.Rectangle 0, ($i * 630), 1200, 630
      $crop = $src.Clone($rect, $src.PixelFormat)
      try { $crop.Save("$pngs\$($slice[$i].Name).png", [System.Drawing.Imaging.ImageFormat]::Png) }
      finally { $crop.Dispose() }
    }
  } finally { $src.Dispose() }
}

function Convert-ToJpg([string]$pngPath, [string]$jpgPath, [int]$quality = 85) {
  $src = [System.Drawing.Image]::FromFile($pngPath)
  try {
    $bmp = New-Object System.Drawing.Bitmap 1200, 630
    try {
      $g = [System.Drawing.Graphics]::FromImage($bmp)
      $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
      $g.PixelOffsetMode  = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
      $g.DrawImage($src, 0, 0, 1200, 630)
      $g.Dispose()
      $codec = [System.Drawing.Imaging.ImageCodecInfo]::GetImageEncoders() | Where-Object { $_.MimeType -eq 'image/jpeg' }
      $ps = New-Object System.Drawing.Imaging.EncoderParameters 1
      $ps.Param[0] = New-Object System.Drawing.Imaging.EncoderParameter ([System.Drawing.Imaging.Encoder]::Quality), ([int]$quality)
      if (Test-Path $jpgPath) { Remove-Item $jpgPath -Force }
      $bmp.Save($jpgPath, $codec, $ps)
      $ps.Dispose()
    } finally { $bmp.Dispose() }
  } finally { $src.Dispose() }
}


# ---------- 4. рендер батчами ----------
$all = @()
foreach ($it in $items) { $all += [pscustomobject]@{ Name = $it.ArtName;  Slug = $it.Slug } }
foreach ($it in $items) { $all += [pscustomobject]@{ Name = $it.CardName; Slug = $it.Slug } }

$batchNo = 0
for ($start = 0; $start -lt $all.Count; $start += $Batch) {
  $batchNo++
  $slice  = $all[$start..([Math]::Min($start + $Batch, $all.Count) - 1)]
  $frames = ($slice | ForEach-Object { "  <iframe src=`"pages/$Variant/$($_.Name).html`" scrolling=`"no`"></iframe>" }) -join "`n"
  $bh = "<!DOCTYPE html><html><head><meta charset=`"utf-8`"><style>" +
        "html,body{margin:0;padding:0;background:#fff}" +
        "iframe{display:block;width:1200px;height:630px;border:0;overflow:hidden}" +
        "</style></head><body>`n" + $frames + "`n</body></html>"
  $bp = "$out\batch-$Variant-$batchNo.html"
  [IO.File]::WriteAllText($bp, $bh, (New-Object System.Text.UTF8Encoding($false)))
  $batchPng = "$out\batch-$Variant-$batchNo.png"
  New-Snapshot $bp $batchPng 1200 ($slice.Count * 630)
  Split-Batch $batchPng $slice
  "  батч $batchNo`: $($slice.Count) шт."
}

# ---------- 5. JPG + манифест ----------
$made = @()
foreach ($it in $items) {
  $articleJpg = "$($it.Slug)-calc-doc-$($it.Hash4).jpg"
  $cardJpg    = "$($it.Slug)-card-calc-doc-$($it.Hash4).jpg"
  Convert-ToJpg "$pngs\$($it.ArtName).png"  "$jpgs\$articleJpg" 85
  Convert-ToJpg "$pngs\$($it.CardName).png" "$jpgs\$cardJpg"    85
  $made += [pscustomobject]@{
    Slug = $it.Slug; Title = $it.Title; Rubric = $it.Rubric
    ArticleJpg = $articleJpg; CardJpg = $cardJpg
    ArticleKB = [math]::Round((Get-Item "$jpgs\$articleJpg").Length / 1KB)
    CardKB    = [math]::Round((Get-Item "$jpgs\$cardJpg").Length / 1KB)
  }
}
$made | Export-Csv -Path "$out\manifest-$Variant.csv" -NoTypeInformation -Encoding UTF8

# ---------- 6. галерея для проверки глазами ----------
$cards = ($made | ForEach-Object {
  "<figure><img src=`"jpg/$Variant/$($_.ArticleJpg)`" alt=`"$($_.Slug)`">" +
  "<figcaption><b>$($_.Title)</b><span>$($_.Rubric) · $($_.Slug) · $($_.ArticleKB) КБ</span></figcaption>" +
  "<img class=`"c`" src=`"jpg/$Variant/$($_.CardJpg)`" alt=`"карточка $($_.Slug)`"></figure>"
}) -join "`n"
$gallery = "<!DOCTYPE html><html lang=`"ru`"><head><meta charset=`"utf-8`"><title>Обложки статей — вариант $Variant</title>" +
"<style>body{font-family:system-ui,'Segoe UI',Arial,sans-serif;background:#f6f6fb;color:#1b1c2e;margin:0;padding:28px}" +
"h1{font-size:26px;margin:0 0 6px}p.lead{color:#5a5c72;margin:0 0 22px;font-size:15px}" +
".grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(600px,1fr));gap:22px}" +
"figure{margin:0;background:#fff;border:1px solid #e4e6f0;border-radius:16px;padding:14px}" +
"figure img{display:block;width:100%;height:auto;border-radius:10px;border:1px solid #eceef6}" +
"figure img.c{margin-top:10px;border-style:dashed}" +
"figcaption{display:flex;flex-direction:column;gap:4px;margin-top:10px;font-size:14px}" +
"figcaption span{color:#5a5c72;font-size:13px}</style></head><body>" +
"<h1>Обложки статей — вариант $Variant</h1>" +
"<p class=`"lead`">Сверху — версия для статьи (в тело, под H1), снизу пунктиром — версия для сетки /blog/ (без текста). Статей: $($made.Count).</p>" +
"<div class=`"grid`">`n$cards`n</div></body></html>"
[IO.File]::WriteAllText("$out\gallery-$Variant.html", $gallery, (New-Object System.Text.UTF8Encoding($false)))

""
"=== Готово: $($made.Count) статей × 2 файла (вариант $Variant) ==="
$made | Select-Object Slug, Rubric, ArticleKB, CardKB | Format-Table -AutoSize | Out-String -Width 110
"Каталог: $jpgs"
"Галерея: $out\gallery-$Variant.html"

