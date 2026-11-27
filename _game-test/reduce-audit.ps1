# reduce-audit.ps1 — статический аудит: все ли анимации источника гасятся под prefers-reduced-motion.
#
# ЗАЧЕМ. Проба в браузере видит только те элементы, что реально есть в DOM на данной ширине
# (.float на мобильных уже погашен медиа-запросом, .eyebrow i — нет). Статический разбор ловит
# будущие утечки: добавили animation: в home.css и забыли про блок reduce — скрипт скажет.
#
# ЧТО СЧИТАЕТСЯ ПОКРЫТИЕМ. Правило внутри @media(prefers-reduced-motion:reduce), которое для
# селектора выставляет animation:none / animation-name:none / animation-duration:0s. Медиа-условие
# предка учитывается: правило внутри @media(max-width:960px) НЕ считается страховкой для десктопа.
#
# СТАТУСЫ:
#   покрыто       — есть reduce-правило с animation:none;
#   РАЗОВАЯ       — анимация без infinite и короче 1 с (срабатывает по действию, сама не крутится;
#                   пример: .stat b.bump i{animation:bump .45s}) — не провал, но видно в отчёте;
#   ПЕРЕКРЫТО ПОРЯДКОМ — reduce-правило есть, но стоит в файле РАНЬШЕ самого animation: при равной
#                   специфичности побеждает позднее правило, и браузер страховку игнорирует
#                   (так было с .float: список на строке 105 проигрывал правилу на строке 111);
#   НЕ ПОКРЫТО    — инфинитная/долгая анимация без страховки; это провал, код возврата 1.
#
# Запуск:
#   powershell -ExecutionPolicy Bypass -File _game-test\reduce-audit.ps1 -Css home.css
#   powershell -ExecutionPolicy Bypass -File _game-test\reduce-audit.ps1 -Css home.css -Out report.txt

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Css,
    [string]$Out = ''
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path $Css)) { Write-Host ('нет файла ' + $Css); exit 2 }
$text = [IO.File]::ReadAllText((Resolve-Path $Css).Path)

# комментарии заменяем пробелами, чтобы не ловить animation: в пояснениях
$text = [regex]::Replace($text, '(?s)/\*.*?\*/', { param($m) ($m.Value -replace '[^\r\n]', ' ') })

$records = New-Object System.Collections.Generic.List[object]

function Get-Body([string]$s, [int]$open) {
    # возвращает пару: текст тела и позицию закрывающей скобки
    $depth = 0
    for ($i = $open; $i -lt $s.Length; $i++) {
        $c = $s[$i]
        if ($c -eq '{') { $depth++ }
        elseif ($c -eq '}') {
            $depth--
            if ($depth -eq 0) { return @($s.Substring($open + 1, $i - $open - 1), $i) }
        }
    }
    return @($s.Substring($open + 1), $s.Length - 1)
}

function Walk([string]$s, [string]$media, [int]$base) {
    $i = 0
    while ($i -lt $s.Length) {
        $ch = $s[$i]

        if ([char]::IsWhiteSpace($ch)) { $i++; continue }

        if ($ch -eq '@') {
            $b = $s.IndexOf('{', $i)
            $semi = $s.IndexOf(';', $i)
            if ($semi -ge 0 -and ($b -lt 0 -or $semi -lt $b)) { $i = $semi + 1; continue }  # @import/@charset
            if ($b -lt 0) { break }
            $prelude = $s.Substring($i, $b - $i).Trim()
            $pair = Get-Body $s $b
            if ($prelude -match '(?i)^@media') {
                $cond = ($prelude -replace '(?i)^@media\s*', '').Trim()
                $next = ($media + ' && ' + $cond).Trim(' ', '&')
                Walk $pair[0] $next ($base + $b + 1)
            }
            elseif ($prelude -match '(?i)^@keyframes|^@(-webkit-)?font-face') {
                # содержимое не разбираем: селекторов и animation: там нет
            }
            else {
                Walk $pair[0] $media ($base + $b + 1)   # @supports, @layer и прочее медиа-условие не меняют
            }
            $i = $pair[1] + 1
            continue
        }

        $b2 = $s.IndexOf('{', $i)
        if ($b2 -lt 0) { break }
        $selector = $s.Substring($i, $b2 - $i).Trim()
        $pair2 = Get-Body $s $b2
        $body = $pair2[0]

        $anim = $null
        if ($body -match '(?im)(?:^|;)\s*animation\s*:\s*([^;}]+)') { $anim = $Matches[1].Trim() }
        elseif ($body -match '(?im)(?:^|;)\s*animation-name\s*:\s*([^;}]+)') { $anim = $Matches[1].Trim() }

        if ($anim) {
            $records.Add([pscustomobject]@{
                Selector = ($selector -replace '\s+', ' ')
                Media    = $media
                Anim     = $anim
                Pos      = ($base + $i)
                Covers   = [bool]($body -match '(?im)animation(?:-name)?\s*:\s*none|animation-duration\s*:\s*0(?:s|ms)?\b')
            })
        }
        $i = $pair2[1] + 1
    }
}

Walk $text '' 0

$animRecs = @($records | Where-Object { -not $_.Covers })
$coverRecs = @($records | Where-Object { $_.Covers -and $_.Media -match '(?i)prefers-reduced-motion' })

# селекторы, которые гасятся под reduce (условия, суженные шириной, страховкой не считаем)
$covered = New-Object System.Collections.Generic.HashSet[string]
$coverPos = @{}
foreach ($r in $coverRecs) {
    if ($r.Media -match '(?i)max-width|min-width') { continue }
    foreach ($s in ($r.Selector -split ',')) {
        $k = $s.Trim() -replace '\s+', ' '
        [void]$covered.Add($k)
        if (-not $coverPos.ContainsKey($k) -or $coverPos[$k] -lt $r.Pos) { $coverPos[$k] = $r.Pos }
    }
}

$rows = New-Object System.Collections.Generic.List[object]
$fail = 0
$info = 0

foreach ($r in $animRecs) {
    $infinite = [bool]($r.Anim -match '(?i)infinite')
    $durShort = $false
    if ($r.Anim -match '(?i)([0-9.]+)m?s') { $durShort = ([double]$Matches[1] -lt 1) }

    if ($covered.Contains($r.Selector)) {
        # каскад: при равной специфичности побеждает ПОЗДНЕЕ правило, поэтому страховка обязана идти
        # после самого animation: — иначе браузер её игнорирует (так было с .float до 28.10.2026)
        if ($r.Pos -gt $coverPos[$r.Selector]) { $status = 'ПЕРЕКРЫТО ПОРЯДКОМ'; $fail++ }
        else { $status = 'покрыто' }
    }
    elseif (@($covered | Where-Object { $r.Selector.StartsWith($_ + '-') -or $r.Selector.StartsWith($_ + ' ') -or $r.Selector.StartsWith($_ + '.') }).Count -gt 0) {
        # базовый класс: в разметке элемент носит оба класса (div.orb.orb-1), правило .orb его гасит;
        # такой случай подтверждается браузерной пробой (transform → none), см. probe\diff-rm-1280.txt
        $status = 'покрыто (базовый)'
    }
    elseif ((-not $infinite) -and $durShort) { $status = 'РАЗОВАЯ'; $info++ }
    else { $status = 'НЕ ПОКРЫТО'; $fail++ }

    $rows.Add([pscustomobject]@{
        Статус   = $status
        Селектор = $r.Selector
        Медиа    = $(if ($r.Media -eq '') { '—' } else { $r.Media })
        Анимация = $r.Anim
    })
}

$lines = @()
$lines += ('источник: ' + (Resolve-Path $Css).Path + '  (' + (Get-Item $Css).Length + ' б)')
$lines += ('правил с анимацией: ' + $animRecs.Count + '; reduce-правил с animation:none: ' + $coverRecs.Count)
$lines += ('покрыто: ' + (@($rows | Where-Object { $_.Статус -like 'покрыто*' }).Count) + '; разовых: ' + $info + '; НЕ ПОКРЫТО: ' + $fail)
$lines += ''
foreach ($row in $rows) {
    $lines += ('{0,-11} | {1,-40} | {2,-44} | {3}' -f $row.Статус, $row.Селектор, $row.Медиа, $row.Анимация)
}

$lines | ForEach-Object { Write-Host $_ }
if ($Out -ne '') {
    $full = [IO.Path]::GetFullPath($Out)
    $dir = Split-Path -Parent $full
    if ($dir -and -not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    [IO.File]::WriteAllText($full, (($lines -join "`r`n") + "`r`n"), (New-Object Text.UTF8Encoding($false)))
    Write-Host ('отчёт: ' + $full)
}

if ($fail -gt 0) { Write-Host ('ИТОГ: непокрытых анимаций ' + $fail) -ForegroundColor Red; exit 1 }
Write-Host 'ИТОГ: непокрытых анимаций 0'
exit 0
