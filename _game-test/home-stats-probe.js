/* home-stats-probe.js — замер плашек статистики главной (#statsBlock) через CDP.
   Зачем: сверить вычисленные стили на живом сайте и локально — проверить, что
   блок теряет оформление из-за 404 на /css/home-inline.css (см. deploy.ps1, папка css
   не в белом списке). Запуск:
     powershell -File _game-test\cdp-geom.ps1 -Url 'https://calc-doc.ru/' -JsFile '_game-test\home-stats-probe.js' -Widths 1280
     powershell -File _game-test\cdp-geom.ps1 -Url 'http://127.0.0.1:8099/' -JsFile '_game-test\home-stats-probe.js' -Widths 1280
   Мобильная ширина — те же команды с -Widths 390 -Mobile. */
(async () => {
  const g = (el, p) => (el ? getComputedStyle(el)[p] : '—');
  const box = el => {
    if (!el) return '—';
    const r = el.getBoundingClientRect();
    return Math.round(r.left) + 'x' + Math.round(r.width);
  };
  const out = [];
  const block = document.getElementById('statsBlock');
  const st1 = document.querySelector('#statsBlock .stat');
  const b = document.querySelector('#statsBlock .stat b');
  const iv = document.getElementById('stVisits');
  const it = document.getElementById('stTools');
  const lab = document.getElementById('stVisitsLabel');

  out.push('вьюпорт: ' + window.innerWidth + 'x' + window.innerHeight);
  out.push('#statsBlock найден: ' + !!block + '; .stat найдено: ' + document.querySelectorAll('#statsBlock .stat').length);
  out.push('.stats: display=' + g(block, 'display') + ', flex-direction=' + g(block, 'flexDirection') +
    ', border-top=' + g(block, 'borderTopWidth') + ', border-bottom=' + g(block, 'borderBottomWidth') +
    ', margin-top=' + g(block, 'marginTop') + ', gap=' + g(block, 'gap'));
  out.push('.stat: flex=' + g(st1, 'flex') + ', padding=' + g(st1, 'padding') +
    ', border-left=' + g(st1, 'borderLeftWidth') + ', text-align=' + g(st1, 'textAlign'));
  out.push('.stat b: font=' + g(b, 'fontFamily') + ', size=' + g(b, 'fontSize') +
    ', weight=' + g(b, 'fontWeight') + ', display=' + g(b, 'display') + ', color=' + g(b, 'color'));
  out.push('#stVisits текст="' + (iv ? iv.textContent : '—') + '" цвет=' + g(iv, 'color') +
    ', style=' + g(iv, 'fontStyle'));
  out.push('#stTools текст="' + (it ? it.textContent : '—') + '" цвет=' + g(it, 'color'));
  out.push('подпись #stVisitsLabel="' + (lab ? lab.textContent : '—') + '"');
  out.push('колонки (left x width): ' +
    [...document.querySelectorAll('#statsBlock .stat')].map(box).join(' | '));
  let bump = false;
  for (const s of document.styleSheets) {
    try {
      bump = [...s.cssRules].some(r => r.type === 7 && r.name === 'bump') ? true : bump;
    } catch (e) { /* внешний домен — пропускаем */ }
  }
  out.push('@keyframes bump в CSSOM: ' + bump);
  const sheets = [...document.styleSheets].map(s => {
    const href = s.href ? s.href.replace(/^https?:\/\/[^/]+/, '') : 'inline';
    let n = 0;
    try { n = s.cssRules.length; } catch (e) { n = -1; }
    return href + '(' + n + ')';
  });
  out.push('таблицы стилей: ' + sheets.join(', '));

  await new Promise(r => setTimeout(r, 1700));
  out.push('через 1,7 с: #stVisits="' + (document.getElementById('stVisits') || {}).textContent +
    '", подпись="' + (document.getElementById('stVisitsLabel') || {}).textContent +
    '", #stTools="' + (document.getElementById('stTools') || {}).textContent + '"');
  return out.join('\n');
})()
