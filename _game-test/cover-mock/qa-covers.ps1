# qa-covers.ps1 — проверка обложек без глаз: не вылезает ли текст за пределы макета.
#
# Открывает готовые страницы-обложки (pages\<вариант>\*.html) в headless-Edge через
# локальный предпросмотр (http://127.0.0.1:8099 — нужен same-origin, чтобы читать
# iframe из JS), для каждой меряет, влез ли блок с заголовком в .row и не растянулся
# ли .cover за 630 px. Печатает ok/FAIL по каждому файлу.
#
#   powershell -File .\qa-covers.ps1 -Variant A
param([ValidateSet('A','B')] [string]$Variant = 'A')
$ErrorActionPreference = 'Stop'
$root  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs'
$out   = "$root\_migration\covers-2026-11-04"
$edge  = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
$base  = 'http://127.0.0.1:8099/_migration/covers-2026-11-04'
$profile = "$env:TEMP\edge-qa-covers"

$names = @(Get-ChildItem "$out\pages\$Variant" -Filter '*.html' |
           Where-Object { $_.BaseName -notmatch '-card$' } |
           Sort-Object Name | ForEach-Object { $_.Name })
if (-not $names.Count) { throw "нет страниц: $out\pages\$Variant" }

$list = ($names | ForEach-Object { "'$_'" }) -join ','
$qa = @"
<!DOCTYPE html><html><head><meta charset="utf-8"><title>QA</title>
<style>body{margin:0;font:12px/1.4 monospace}#frames{position:absolute;left:-5000px;top:0}</style>
</head><body>
<div id="frames"></div><pre id="out">PENDING</pre>
<script>
var V = '$Variant', names = [$list], res = [], done = 0;
names.forEach(function (n) {
  var f = document.createElement('iframe');
  f.width = 1200; f.height = 630; f.src = 'pages/' + V + '/' + n;
  f.onload = function () {
    try {
      var d = f.contentDocument, inner = d.querySelector('.inner'),
          row = d.querySelector('.row'), h1 = d.querySelector('h1');
      var hb = h1.getBoundingClientRect(), rb = row.getBoundingClientRect();
      var over = [];
      // .inner — реальная «рабочая» область 630 px (декор .wm/.glow из макета намеренно
      // выходит за край и обрезается overflow:hidden, поэтому меряем не .cover)
      if (inner.scrollHeight > inner.clientHeight + 1) over.push('inner=' + inner.scrollHeight + '/' + inner.clientHeight);
      if (hb.bottom > rb.bottom + 1) over.push('h1_ниже_row на ' + Math.round(hb.bottom - rb.bottom) + 'px');
      if (hb.right > 1140) over.push('h1_правее на ' + Math.round(hb.right - 1140) + 'px');
      res.push((over.length ? 'FAIL ' : 'ok   ') + n + (over.length ? ' — ' + over.join(', ') : ''));
    } catch (e) { res.push('ERR  ' + n + ' — ' + e.message); }
    if (++done === names.length) document.getElementById('out').textContent = res.sort().join('\n');
  };
  document.getElementById('frames').appendChild(f);
});
</script></body></html>
"@
$qaPath = "$out\qa-$Variant.html"
[IO.File]::WriteAllText($qaPath, $qa, (New-Object System.Text.UTF8Encoding($false)))

# --dump-dom: msedge.exe на Windows не отдаёт stdout в пайп, поэтому пишем через cmd-редирект
$domFile = "$env:TEMP\qa-covers-$Variant.html"
if (Test-Path $domFile) { Remove-Item $domFile -Force }
$argLine = "--headless=new --disable-gpu --hide-scrollbars --no-first-run " +
           "--no-default-browser-check --disable-extensions --disable-sync " +
           "--user-data-dir=`"$profile`" --window-size=1200,900 " +
           "--virtual-time-budget=20000 --dump-dom `"$base/qa-$Variant.html`""
cmd /c "`"$edge`" $argLine > `"$domFile`" 2>nul"
if (-not (Test-Path $domFile)) { throw "Edge не отдал DOM: $domFile" }
$txt = [IO.File]::ReadAllText($domFile)
$m = [regex]::Match($txt, '(?s)<pre id="out">(.*?)</pre>')
if (-not $m.Success) { throw 'не удалось прочитать результат QA (страница не отдала <pre>)' }
$report = [System.Net.WebUtility]::HtmlDecode($m.Groups[1].Value)
""
"=== QA обложек, вариант ${Variant}: $($names.Count) шт. ==="
$report
$fails = ([regex]::Matches($report, '(?m)^(FAIL|ERR)')).Count
""
if ($fails) { "Проблем: $fails — правьте размеры шрифта/макет." } else { "Проблем нет: текст везде внутри макета." }
