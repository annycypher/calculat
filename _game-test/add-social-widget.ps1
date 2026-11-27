<#
   add-social-widget.ps1 — подключение виджета «Соцсети» к статическим страницам сайта.

   Статьи на сайте — готовые HTML-файлы, PHP в них нет, поэтому две строки подключения
   нужно вписать прямо в файлы: стили в <head>, скрипт в конец <body> (перед </body>).
   Скрипт идемпотентный: если подключение уже есть, файл не трогается.

   Что обрабатывает: index.html в корне сайта и blog\<slug>\index.html у всех статей
   (страницы _game-test не трогаем — это стенд).

   Запуск из папки calc_docs:
     powershell -ExecutionPolicy Bypass -File _game-test\add-social-widget.ps1
     powershell -ExecutionPolicy Bypass -File _game-test\add-social-widget.ps1 -DryRun
#>
param(
    [switch]$DryRun,
    [string]$Version = '1'
)

$ErrorActionPreference = 'Stop'
$ProgressPreference    = 'SilentlyContinue'

$root = Split-Path -Parent (Split-Path -Parent $MyInvocation.MyCommand.Path)
$css  = '<link rel="stylesheet" href="/social-widget.css?v=' + $Version + '" />'
$js   = '<script src="/js/social-widget.js?v=' + $Version + '" defer></script>'

$files = @()
$homePage = Join-Path $root 'index.html'
if (Test-Path -LiteralPath $homePage) { $files += (Get-Item -LiteralPath $homePage) }
$files += Get-ChildItem -LiteralPath (Join-Path $root 'blog') -Directory |
          ForEach-Object { Join-Path $_.FullName 'index.html' } |
          Where-Object { Test-Path -LiteralPath $_ } |
          ForEach-Object { Get-Item -LiteralPath $_ }

if (-not (Test-Path -LiteralPath (Join-Path $root 'social-widget.css'))) { throw 'Нет social-widget.css в корне сайта' }
if (-not (Test-Path -LiteralPath (Join-Path $root 'js\social-widget.js'))) { throw 'Нет js\social-widget.js' }
if (-not (Test-Path -LiteralPath (Join-Path $root 'api\social.php')))     { throw 'Нет api\social.php' }

$write = 0; $skip = 0; $bad = 0
foreach ($f in $files) {
    $text = [System.IO.File]::ReadAllText($f.FullName, [System.Text.Encoding]::UTF8)
    $nl   = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }

    if ($text.Contains('social-widget.css') -and $text.Contains('js/social-widget.js')) { $skip++; continue }

    $headAt = $text.LastIndexOf('</head>')
    $bodyAt = $text.LastIndexOf('</body>')
    if ($headAt -lt 0 -or $bodyAt -lt 0) {
        Write-Host ("  ПРОПУСК (нет </head> или </body>): {0}" -f $f.FullName)
        $bad++; continue
    }

    $out = $text
    if (-not $text.Contains('social-widget.css')) {
        $out = $out.Insert($headAt, '  ' + $css + $nl)
    }
    if (-not $text.Contains('js/social-widget.js')) {
        $at = $out.LastIndexOf('</body>')
        $out = $out.Insert($at, '    ' + $js + $nl)
    }

    if ($DryRun) {
        Write-Host ("  [dry] {0}" -f $f.FullName.Replace($root + '\', ''))
    } else {
        [System.IO.File]::WriteAllText($f.FullName, $out, (New-Object System.Text.UTF8Encoding($false)))
        Write-Host ("  подключено: {0}" -f $f.FullName.Replace($root + '\', ''))
    }
    $write++
}

Write-Host ''
Write-Host ("Файлов проверено: {0}; изменено: {1}; уже было: {2}; без </head>/</body>: {3}" -f $files.Count, $write, $skip, $bad)
if ($DryRun) { Write-Host 'Режим -DryRun: файлы не изменялись.' }
if ($bad -gt 0) { exit 1 }
