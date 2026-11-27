# make-cover-mock.ps1 — макеты обложек статей 1200×630 (локально, прод не трогаем).
#
# Что делает:
#   1) из cover-template.html собирает по 2 варианта обложки (A светлый, B тёмный)
#      для двух статей и рендерит их headless-Edge в out\*.png;
#   2) пережимает PNG → JPG q85 (как будет на сайте) и печатает вес;
#   3) собирает «статью в контексте»: берёт живую страницу, ставит обложку
#      под H1 и делает скриншот — видно, как обложка садится на реальной вёрстке;
#   4) собирает «/blog/ в контексте»: в живой копии хаба заменяет иконку в карточке
#      на обложку и снимает скриншот.
#
# Только чтение с сайта + запись в _game-test\cover-mock и shots\. Никаких
# изменений в /media/uploads, метах и bundle.css.
param([switch]$CoversOnly)   # -CoversOnly: только перерендер обложек, без контекста
$ErrorActionPreference = 'Stop'
$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$dir  = "$root\_game-test\cover-mock"
$out  = "$dir\out"
$shots = "$root\shots"
$edge = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
foreach ($d in @($out, $shots)) { New-Item -ItemType Directory -Force -Path $d | Out-Null }

$tpl = [IO.File]::ReadAllText("$dir\cover-template.html")
$profile = "$env:TEMP\edge-cover-mock"
if (-not (Test-Path $edge)) { throw "Edge не найден: $edge" }

# --- статьи для макета: те же иконки, что в карточках /blog/ ---
$articles = @(
  @{
    Slug = 'otpusknye'; Rubric = 'Кадры и выплаты'; Title = 'Как рассчитать отпускные: формула и примеры';
    Alt  = 'Как рассчитать отпускные: формула и примеры — обложка статьи'
    Icon = '<svg viewBox="0 0 24 24" fill="none"><rect class="ci-a" x="3.5" y="5" width="17" height="15.5" rx="2"/><path class="ci-a" d="M3.5 9.8h17M8 3v3.6M16 3v3.6"/><circle class="ci-fb" cx="12" cy="15" r="2.6"/><path class="ci-b" d="M12 11v-1.2M12 20.2V19M7.9 15H6.7M17.3 15h-1.2"/></svg>'
  },
  @{
    Slug = 'moshchnost-kotla-raschet'; Rubric = 'Инженерные расчёты'; Title = 'Расчёт мощности котла отопления';
    Alt  = 'Расчёт мощности котла отопления — обложка статьи'
    Icon = '<svg viewBox="0 0 24 24" fill="none"><rect class="ci-a" x="3" y="6.5" width="18" height="9.5" rx="1.5"/><path class="ci-b" d="M6.6 6.5v9.5M10 6.5v9.5M13.4 6.5v9.5M16.8 6.5v9.5"/><path class="ci-b" d="M3 11.2h18M3 16v2.6M21 16v2.6"/><path class="ci-fa" d="M6.6 16h3v2.6h-3z"/></svg>'
  }
)

function Get-FontSize([string]$t) {
  $n = $t.Length
  if ($n -le 30) { return 74 }
  elseif ($n -le 44) { return 66 }
  elseif ($n -le 58) { return 56 }
  elseif ($n -le 72) { return 48 }
  else { return 42 }
}

function New-Snapshot([string]$htmlPath, [string]$pngPath, [int]$w, [int]$h, [int]$budget = 4000) {
  if (Test-Path $pngPath) { Remove-Item $pngPath -Force }
  $uri = ([Uri]$htmlPath).AbsoluteUri
  $a = @(
    '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
    '--no-default-browser-check', '--force-device-scale-factor=1',
    '--disable-extensions', '--disable-sync', '--disable-background-networking',
    "--user-data-dir=$profile", "--window-size=$w,$h",
    "--virtual-time-budget=$budget", '--run-all-compositor-stages-before-draw',
    "--screenshot=$pngPath", $uri
  )
  $p = Start-Process -FilePath $edge -ArgumentList $a -Wait -PassThru -WindowStyle Hidden
  for ($i = 0; $i -lt 40 -and -not (Test-Path $pngPath); $i++) { Start-Sleep -Milliseconds 150 }
  if (-not (Test-Path $pngPath)) { throw "Скриншот не появился: $pngPath (exit $($p.ExitCode))" }
  Start-Sleep -Milliseconds 120
}

Add-Type -AssemblyName System.Drawing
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

# ---------- 1-2. обложки ----------
$made = @()
$modes = @(
  @{ Cls = 'm-full'; Suffix = '';      Kind = 'статья' },
  @{ Cls = 'm-card'; Suffix = '-card'; Kind = 'сетка /blog/' }
)
foreach ($art in $articles) {
  foreach ($v in @('A', 'B')) {
    $cls = if ($v -eq 'A') { 'v-a' } else { 'v-b' }
    $fs  = Get-FontSize $art.Title
    foreach ($mode in $modes) {
      $html = $tpl.Replace('@@CLASS@@', $cls).Replace('@@MODE@@', $mode.Cls).
                   Replace('@@TITLE@@', $art.Title).Replace('@@EYEBROW@@', $art.Rubric).
                   Replace('@@FS@@', [string]$fs).Replace('@@ICON@@', $art.Icon)
      $base = "cover-$($art.Slug)-$v$($mode.Suffix)"
      $hp = "$out\$base.html"
      [IO.File]::WriteAllText($hp, $html, (New-Object System.Text.UTF8Encoding($false)))
      $png = "$out\$base.png"
      New-Snapshot $hp $png 1200 630
      $jpg = "$shots\cover-mock-$($art.Slug)-$v$($mode.Suffix).jpg"
      Convert-ToJpg $png $jpg 85
      $made += [pscustomobject]@{
        Файл = "cover-mock-$($art.Slug)-$v$($mode.Suffix).jpg"
        Вид  = "$v · $($mode.Kind)"
        PNG  = [math]::Round((Get-Item $png).Length / 1KB)
        JPG  = [math]::Round((Get-Item $jpg).Length / 1KB)
      }
    }
  }
}

if ($CoversOnly) {
  "`n=== Обложки (1200x630) ==="
  $made | Format-Table -AutoSize | Out-String -Width 90
  return
}

# ---------- 3. статья в контексте ----------
function Get-Live([string]$url) {
  $r = Invoke-WebRequest -UseBasicParsing $url -Headers @{ 'User-Agent' = 'Mozilla/5.0 CalcdocMock' }
  return $r.Content
}
function Absolutize([string]$h) {
  $h = $h -replace 'href="/(?!/)', 'href="https://calc-doc.ru/'
  $h = $h -replace 'src="/(?!/)',  'src="https://calc-doc.ru/'
  $h = $h -replace 'url\(/(?!/)', 'url(https://calc-doc.ru/'
  # srcset — список URL через запятую, абсолютным должен стать каждый
  $h = [regex]::Replace($h, 'srcset="([^"]*)"', {
    param($m)
    $list = $m.Groups[1].Value -split ',\s*' | ForEach-Object {
      if ($_ -match '^/(?!/)') { 'https://calc-doc.ru' + $_ } else { $_ }
    }
    'srcset="' + ($list -join ', ') + '"'
  })
  return $h
}
$coverCss = @'
<style>
.post-cover{margin:18px 0 0;border-radius:16px;overflow:hidden}
.post-cover img{display:block;width:100%;height:auto}
</style>
'@
$ctx = @()
foreach ($art in $articles) {
  $live = Absolutize (Get-Live "https://calc-doc.ru/blog/$($art.Slug)/")
  foreach ($v in @('A', 'B')) {
    # обложку ставим сразу под H1 — как это делает inc/article-template.php
    $fig = "<figure class=`"post-cover`"><img src=`"out/cover-$($art.Slug)-$v.png`" width=`"1200`" height=`"630`" alt=`"$($art.Alt)`"></figure>"
    $i = $live.IndexOf('</h1>')
    if ($i -lt 0) { throw "H1 не найден: $($art.Slug)" }
    $i += 5
    $page = $live.Substring(0, $i) + $fig + $live.Substring($i)
    $page = $page -replace '</head>', ($coverCss + '</head>')
    $hp = "$dir\ctx-$($art.Slug)-$v.html"
    [IO.File]::WriteAllText($hp, $page, (New-Object System.Text.UTF8Encoding($false)))
    $png = "$shots\cover-ctx-$($art.Slug)-$v.png"
    New-Snapshot $hp $png 1280 1450 12000
    $ctx += "cover-ctx-$($art.Slug)-$v.png"
  }
}

# ---------- 4. /blog/ в контексте ----------
$hubLive = Absolutize (Get-Live 'https://calc-doc.ru/blog/')
foreach ($art in $articles) {
  foreach ($v in @('A', 'B')) {
    $card = "<span class=`"card-cover`"><img src=`"out/cover-$($art.Slug)-$v-card.png`" alt=`"$($art.Alt)`" loading=`"lazy`"></span>"
    # меняем иконку на обложку только в карточке нужной статьи
    # ссылки после Absolutize стали абсолютными — учитываем оба вида
    $pattern = '(<a class="card" href="(?:https://calc-doc\.ru)?/blog/' + [regex]::Escape($art.Slug) + '/">)<span class="card-icon"[^>]*>.*?</span>'
    if ($hubLive -notmatch $pattern) { throw "карточка не найдена: $($art.Slug)" }
    $hubV = [regex]::Replace($hubLive, $pattern, { param($m) $m.Groups[1].Value + $card })
    $hp = "$dir\ctx-hub-$($art.Slug)-$v.html"
    [IO.File]::WriteAllText($hp, $hubV, (New-Object System.Text.UTF8Encoding($false)))
    $png = "$shots\cover-ctx-hub-$($art.Slug)-$v.png"
    New-Snapshot $hp $png 1280 2600 20000
  }
}

"`n=== Обложки (1200x630) ==="
$made | Format-Table -AutoSize | Out-String -Width 90
"=== Контекст статьи (1280 px) ==="
$ctx | ForEach-Object { "  shots\$_" }
"=== Контекст хаба ==="
"  shots\cover-ctx-hub-*.png"

