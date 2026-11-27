# Copy legacy site static assets into WordPress root.
# Asset URLs stay unchanged: pages are imported with the original markup,
# which links to /styles.css, /js/..., /media/... etc.

$src = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\prod-2026-10-27\public_html'
$dst = 'C:\Users\krs3d\Local Sites\calcdocwp\app\public'
$log = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\assets-copy.txt'

$lines = @()
$lines += 'src = ' + $src
$lines += 'dst = ' + $dst

$dirs = @('css', 'js', 'libs', 'fonts', 'icons', 'images', 'img', 'media', 'api')

foreach ($d in $dirs) {
    $from = Join-Path $src $d
    $to = Join-Path $dst $d

    if (!(Test-Path $from)) {
        $lines += "SKIP missing in mirror: $d"
        continue
    }

    New-Item -ItemType Directory -Force -Path $to | Out-Null

    $files = Get-ChildItem $from -Recurse -File
    foreach ($f in $files) {
        $rel = $f.FullName.Substring($from.Length).TrimStart('\')

        if ($d -eq 'api' -and $rel -eq 'contact.php') {
            $lines += "EXCLUDE api\contact.php"
            continue
        }

        $target = Join-Path $to $rel
        New-Item -ItemType Directory -Force -Path (Split-Path $target -Parent) | Out-Null
        Copy-Item -LiteralPath $f.FullName -Destination $target -Force
    }

    $copied = (Get-ChildItem $to -Recurse -File | Measure-Object).Count
    $lines += "OK dir $d : $copied files"
}

$rootFiles = @(
    'ads.css', 'bundle.css', 'games.css', 'header.css', 'home.css', 'print.css',
    'seo-article.css', 'styles.css',
    'manifest.webmanifest', 'service-worker.js', 'robots.txt',
    'rss.xml', 'sitemap.xml', 'sitemap-units.xml',
    'search.html', 'offline.html', '404.html', 'popular.json',
    'favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png', 'apple-touch-icon.png',
    'og-cover.png', 'og-glossary_calc_doc.webp',
    'google4975606b16bf6ff1.html', 'yandex_3b32a6793b16fb8b.html',
    '626c0e04e4d89be55103d4e4cd3d19f0.txt'
)

foreach ($f in $rootFiles) {
    $from = Join-Path $src $f

    if (!(Test-Path $from)) {
        $lines += "MISS $f"
        continue
    }

    Copy-Item -LiteralPath $from -Destination (Join-Path $dst $f) -Force
    $lines += "OK file $f"
}

$lines += 'NOT COPIED: .htaccess (WP has own), .htpasswd, counts.php, index.html, backups/, content/, _sysudh2xsye/'

$lines | Set-Content $log -Encoding UTF8
$lines

