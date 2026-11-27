# css-parity.ps1 — сверка источника home.css с тем, что реально раздаётся на главной.
#
# Что считает:
#   * сколько правил и уникальных селекторов в источнике (home.css);
#   * сколько в инлайновом блоке <style id="home-critical"> и во внешнем css/home-inline.css;
#   * есть ли в раздаче правила, которых нет в источнике (ключ «селектор + медиа»);
#   * сколько селекторов объявлено в двух источниках одновременно (дубли = риск перебивания).
#
# Запуск:
#   .\css-parity.ps1 -Css ..\home.css -Html ..\_migration\deploy\home-css-a\backup\index.prod.html `
#                    -External ..\css\home-inline.css
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)][string]$Css,
    [Parameter(Mandatory = $true)][string]$Html,
    [string]$External,
    [switch]$Brief
)

$ErrorActionPreference = 'Stop'

function Parse-Css([string]$text) {
    $text = [regex]::Replace($text, '(?s)/\*.*?\*/', { param($m) ($m.Value -replace '[^\n]', ' ') })
    $rules = New-Object System.Collections.ArrayList
    $stack = New-Object System.Collections.Stack
    $buf = ''; $i = 0; $n = $text.Length
    while ($i -lt $n) {
        $c = $text[$i]
        if ($c -eq '{') {
            $prelude = $buf.Trim(); $buf = ''
            $ctx = @(); foreach ($s in $stack) { $ctx += $s.sel }
            if ($prelude.StartsWith('@')) {
                $stack.Push(@{ sel = $prelude; kind = 'at'; ctx = '' })
            } else {
                $stack.Push(@{ sel = $prelude; kind = 'rule'; ctx = ($ctx -join ' '); body = '' })
            }
            $i++; continue
        }
        if ($c -eq '}') {
            $top = $stack.Pop()
            if ($top.kind -eq 'rule') {
                [void]$rules.Add([pscustomobject]@{
                    sel   = ($top.sel -replace '\s+', ' ')
                    body  = ($top.body -replace '\s+', ' ').Trim()
                    media = $top.ctx
                })
            }
            $buf = ''; $i++; continue
        }
        if ($stack.Count -gt 0 -and $stack.Peek().kind -eq 'rule') { $stack.Peek().body += $c }
        else { $buf += $c }
        $i++
    }
    return $rules
}

function Key($r) { return $r.sel + ' || ' + $r.media }

$srcRules = Parse-Css ([IO.File]::ReadAllText((Resolve-Path $Css).Path, [Text.Encoding]::UTF8))
$srcSel = @{}; foreach ($r in $srcRules) { $srcSel[$r.sel] = 1 }
$srcKeys = @{}; foreach ($r in $srcRules) { $srcKeys[(Key $r)] = $r.body }

$htmlText = [IO.File]::ReadAllText((Resolve-Path $Html).Path, [Text.Encoding]::UTF8)
$m = [regex]::Match($htmlText, '(?s)<style id="home-critical">(.*?)</style>')
if (-not $m.Success) { throw 'в HTML нет блока <style id="home-critical">' }
$inlRules = Parse-Css $m.Groups[1].Value
$inlSel = @{}; foreach ($r in $inlRules) { $inlSel[$r.sel] = 1 }

$extRules = @()
if ($External -and (Test-Path $External)) {
    $extRules = Parse-Css ([IO.File]::ReadAllText((Resolve-Path $External).Path, [Text.Encoding]::UTF8))
}
$extSel = @{}; foreach ($r in $extRules) { $extSel[$r.sel] = 1 }

# раздача главной = инлайн, затем внешний файл (он подключён последним и перебивает при равенстве)
$servedKeys = @{}
foreach ($r in $inlRules) { $servedKeys[(Key $r)] = $r.body }
foreach ($r in $extRules) { $servedKeys[(Key $r)] = $r.body }
$servedSel = @{}
foreach ($k in $inlSel.Keys) { $servedSel[$k] = 1 }
foreach ($k in $extSel.Keys) { $servedSel[$k] = 1 }

$inBoth = @($inlSel.Keys | Where-Object { $extSel.ContainsKey($_) } | Sort-Object)

$missing = @($servedKeys.Keys | Where-Object { -not $srcKeys.ContainsKey($_) } | Sort-Object)
$drift   = @($servedKeys.Keys | Where-Object { $srcKeys.ContainsKey($_) -and $srcKeys[$_] -ne $servedKeys[$_] } | Sort-Object)
$unused  = @($srcSel.Keys | Where-Object { -not $servedSel.ContainsKey($_) } | Sort-Object)

Write-Host ''
Write-Host ('источник ' + (Split-Path $Css -Leaf) + ': правил ' + $srcRules.Count + ', уникальных селекторов ' + $srcSel.Count)
Write-Host ('инлайн:   правил ' + $inlRules.Count + ', уникальных селекторов ' + $inlSel.Count)
if ($extRules.Count -gt 0) { Write-Host ('внешний:  правил ' + $extRules.Count + ', уникальных селекторов ' + $extSel.Count) }
$bothText = ''
if ($inBoth.Count -gt 0) {
    $head = ($inBoth | Select-Object -First 12) -join ', '
    if ($inBoth.Count -gt 12) { $head += ' …' }
    $bothText = ' — ' + $head
}
Write-Host ('в обоих:  селекторов ' + $inBoth.Count + $bothText)
Write-Host ''
Write-Host ('в раздаче, но НЕ в источнике: ' + $missing.Count)
if (-not $Brief) { foreach ($k in $missing) { Write-Host ('   + ' + $k) } }
Write-Host ('действующие тела расходятся с источником: ' + $drift.Count)
if ($Brief) {
    foreach ($k in $drift) { Write-Host ('   * ' + $k) }
} else {
    foreach ($k in $drift) {
        Write-Host ('   * ' + $k)
        Write-Host ('       источник: ' + $srcKeys[$k])
        Write-Host ('       раздача:  ' + $servedKeys[$k])
    }
}
Write-Host ('в источнике, но НЕ в раздаче (потеряется при переходе на источник): ' + $unused.Count)
if (-not $Brief) { foreach ($k in $unused) { Write-Host ('   - ' + $k) } }
Write-Host ''
