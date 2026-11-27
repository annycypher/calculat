# check-canonical-host.ps1 — тесты канонического хоста (301 всех доменов, кроме calc-doc.ru).
#
# Что проверяет:
#   а) novi-design.ru            → 301 → https://calc-doc.ru/            (нужен рабочий DNS домена);
#   б) novi-design.ru/blog/…/    → 301 → https://calc-doc.ru/blog/…/     (редирект с сохранением пути);
#      б2) то же сохранение пути — на техническом адресе по http (его nginx sweb по https перехватывает);
#   в) novidesiru.temp.swtest.ru → 301 → https://calc-doc.ru/;
#   г) www.calc-doc.ru           → 301 → https://calc-doc.ru/ (правило www);
#      сам calc-doc.ru — без петли (200 и 0 редиректов);
#   д) calc-doc.ru — 200 на главной и внутренних страницах;
#   е) панель /_sysudh2xsye/login.php — 200 (редирект её не ломает).
#
# Плюс локальная сверка шаблона RewriteCond %{HTTP_HOST} !^(www\.)?calc-doc\.ru$ [NC]:
# calc-doc.ru и www.calc-doc.ru исключены (на себя не редиректят), чужие хосты пойманы.
#
# Запуск: powershell -File _game-test\check-canonical-host.ps1
# Отчёт:  shots\canonical-host.txt

param([string]$Main = 'calc-doc.ru')

$root = Split-Path -Parent $PSScriptRoot
$out = New-Object System.Collections.Generic.List[string]
$pass = 0; $fail = 0; $skip = 0

function Section($t) { $out.Add(''); $out.Add('=== ' + $t + ' ===') }
function Check($name, $ok, $detail, $skipped) {
  if ($skipped) { $script:skip++; $out.Add(('SKIP  {0}  — {1}' -f $name, $detail)); return }
  if ($ok) { $script:pass++; $out.Add(('OK    {0}  — {1}' -f $name, $detail)) }
  else { $script:fail++; $out.Add(('FAIL  {0}  — {1}' -f $name, $detail)) }
}

# ── 1. Локальная сверка шаблона канонического хоста ──
Section '1. Локально: шаблон RewriteCond %{HTTP_HOST} !^(www\.)?calc-doc\.ru$ [NC]'
$rx = [regex]::new('^(www\.)?calc-doc\.ru$', [System.Text.RegularExpressions.RegexOptions]::IgnoreCase)
foreach ($h in @('calc-doc.ru', 'www.calc-doc.ru')) {
  Check ("cond host '$h'") ($rx.IsMatch($h)) 'исключён из правила (на себя не редиректит)' $false
}
foreach ($h in @('novi-design.ru', 'novidesiru.temp.swtest.ru', 'calc-doc.ru.evil.com', 'xcalc-doc.ru')) {
  Check ("cond host '$h'") (-not $rx.IsMatch($h)) 'пойман правилом (301 на основной)' $false
}

# ── 2. Живые тесты ──
function Probe($url, [switch]$Insecure) {
  $a = @('-s', '-o', 'NUL', '-D', '-', '--max-time', '25'); if ($Insecure) { $a += '-k' }; $a += $url
  $raw = ((& curl.exe @a) 2>$null) -join "`n"
  $code = ''; if ($raw -match '(?m)^HTTP/[\d.]+\s+(\d{3})') { $code = [int]$matches[1] }
  $loc = ''; if ($raw -match '(?im)^Location:\s*(\S+)') { $loc = $matches[1].Trim() }
  return [pscustomobject]@{ Code = $code; Location = $loc }
}

Section '2. Живые тесты (curl)'

# а) novi-design.ru → 301 на главную
$r = Probe 'https://novi-design.ru/'
if (-not $r.Code) {
  Check 'а) novi-design.ru/ → 301 calc-doc.ru/' $false 'домен не разрешается (NXDOMAIN) — тест невозможен, нужен рабочий DNS' $true
} else {
  Check 'а) novi-design.ru/ → 301 calc-doc.ru/' (($r.Code -eq 301) -and ($r.Location -eq "https://$Main/")) "code=$($r.Code) Location=$($r.Location)"
}

# б) novi-design.ru/blog/otpusknye/ → 301 с сохранением пути
$r = Probe 'https://novi-design.ru/blog/otpusknye/'
if (-not $r.Code) {
  Check 'б) novi-design.ru/blog/otpusknye/ → 301 calc-doc.ru/blog/otpusknye/' $false 'домен не разрешается (NXDOMAIN) — тест невозможен' $true
} else {
  Check 'б) novi-design.ru/blog/otpusknye/ → 301 calc-doc.ru/blog/otpusknye/' (($r.Code -eq 301) -and ($r.Location -eq "https://$Main/blog/otpusknye/")) "code=$($r.Code) Location=$($r.Location)"
}

# б2) тот же путь на техническом адресе по http — доказывает сохранение пути
$r = Probe 'http://novidesiru.temp.swtest.ru/blog/otpusknye/' -Insecure
Check 'б2) temp + путь (http) → 301 calc-doc.ru/blog/otpusknye/' (($r.Code -eq 301) -and ($r.Location -eq "https://$Main/blog/otpusknye/")) "code=$($r.Code) Location=$($r.Location)"

# в) технический адрес → 301 на главную (по http правило .htaccess видно напрямую)
$r = Probe 'http://novidesiru.temp.swtest.ru/' -Insecure
Check 'в) novidesiru.temp.swtest.ru/ → 301 calc-doc.ru/' (($r.Code -eq 301) -and ($r.Location -eq "https://$Main/")) "code=$($r.Code) Location=$($r.Location)"

# г) www.calc-doc.ru → 301; сам calc-doc.ru — без петли
$r = Probe 'https://www.calc-doc.ru/'
Check 'г) www.calc-doc.ru/ → 301 calc-doc.ru/' (($r.Code -eq 301) -and ($r.Location -eq "https://$Main/")) "code=$($r.Code) Location=$($r.Location)"

$num = (((& curl.exe -s -o NUL -w '%{http_code} %{num_redirects}' --max-time 25 ("https://$Main/")) 2>$null) -join ' ').Trim()
$parts = $num.Split(' ')
Check 'г) calc-doc.ru/ сам на себя НЕ редиректит (петли нет)' (($parts.Count -ge 2) -and ($parts[0] -eq '200') -and ([int]$parts[1] -eq 0)) "code=$($parts[0]) redirects=$($parts[1])"

# д) страницы основного домена живы
foreach ($p in @('/', '/blog/', '/calculators/finance/mortgage/')) {
  $r = Probe ("https://$Main$p")
  Check ("д) https://$Main$p → 200") ($r.Code -eq 200) "code=$($r.Code)"
}

# е) панель доступна по основному домену
$r = Probe "https://$Main/_sysudh2xsye/login.php"
Check "е) панель https://$Main/_sysudh2xsye/login.php → 200" ($r.Code -eq 200) "code=$($r.Code)"

# ── Итог ──
$out.Add('')
$out.Add(("ИТОГ: OK=$script:pass  FAIL=$script:fail  SKIP=$script:skip"))
[IO.File]::WriteAllLines((Join-Path $root 'shots\canonical-host.txt'), $out, (New-Object Text.UTF8Encoding($false)))
$out | ForEach-Object { Write-Host $_ }
if ($fail -gt 0) { exit 1 } else { exit 0 }
