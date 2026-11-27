/* check-dosrochnoe-style.js — проверка, что страничный CSS реально применён (задача B).
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url <адрес> -JsFile _game-test\check-dosrochnoe-style.js */
(async () => {
  const out = [];
  const st = (e, p) => (e ? getComputedStyle(e)[p] : '—');
  const sheets = Array.from(document.styleSheets).map((s) => {
    let n = 'ERR';
    try { n = s.cssRules.length; } catch (e) { n = 'ERR(cors)'; }
    return (s.href || 'inline') + ' → ' + n + ' правил';
  });
  out.push('таблиц стилей: ' + sheets.length);
  sheets.forEach((s) => out.push('  ' + s));
  const bar = document.getElementById('bar1');
  const mc = document.getElementById('mcard-oldpay');
  const selCard = document.getElementById('selCard');
  const btn = document.getElementById('copyBtn');
  const td = document.querySelector('#schedBody td');
  const card = document.querySelector('.card') || document.querySelector('.calc') || document.body;
  out.push('body: font=' + st(document.body, 'fontFamily') + '; цвет=' + st(document.body, 'color'));
  out.push('мини-карточка «плати по-старому»: фон=' + st(mc, 'backgroundColor') + '; рамка=' + st(mc, 'borderTopWidth') + '; радиус=' + st(mc, 'borderRadius') + '; ширина=' + st(mc, 'width'));
  out.push('карточка выбранной стратегии: фон=' + st(selCard, 'backgroundColor') + '; рамка=' + st(selCard, 'borderTopWidth'));
  out.push('бары .chart (удалены в задаче C): ' + (bar ? 'есть' : 'нет'));
  out.push('кнопка «Скопировать»: background=' + st(btn, 'backgroundColor') + '; радиус=' + st(btn, 'borderRadius') + '; рамка=' + st(btn, 'borderTopWidth'));
  out.push('ячейка графика: рамка снизу=' + st(td, 'borderBottomWidth') + '; padding=' + st(td, 'padding'));
  out.push('карточка калькулятора: ' + (card.className || '(body)') + '; фон=' + st(card, 'backgroundColor') + '; радиус=' + st(card, 'borderRadius'));
  const css = Array.from(document.querySelectorAll('link[rel="stylesheet"]')).map((l) => l.getAttribute('href'));
  out.push('подключено: ' + css.join(' | '));
  return out.join('\n');
})()
