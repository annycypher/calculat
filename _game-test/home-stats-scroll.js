/* home-stats-scroll.js — прокрутить страницу к #statsBlock, дождаться счётчика
   и вернуть короткую сводку. Используется вместе с -Shot в cdp-geom.ps1, чтобы
   получить крупный снимок именно плашек (снимок вьюпорта, не всей страницы).
   Пример:
     powershell -File _game-test\cdp-geom.ps1 -Url 'https://calc-doc.ru/' -JsFile '_game-test\home-stats-scroll.js' -Widths 1280 -Shot shots\stats-prod-1280.png */
(async () => {
  const g = (el, p) => (el ? getComputedStyle(el)[p] : '—');
  const block = document.getElementById('statsBlock');
  if (!block) return 'нет #statsBlock';
  block.scrollIntoView({ block: 'center' });
  await new Promise(r => setTimeout(r, 2600));
  const b = document.querySelector('#statsBlock .stat b');
  const iv = document.getElementById('stVisits');
  const it = document.getElementById('stTools');
  const lab = document.getElementById('stVisitsLabel');
  return [
    'прокручено, scrollY=' + Math.round(window.scrollY),
    'класс блока: ' + block.className,
    '.stats display=' + g(block, 'display') + ', border-top=' + g(block, 'borderTopWidth') +
      ', margin-top=' + g(block, 'marginTop'),
    '.stat b: font=' + g(b, 'fontFamily').split(',')[0] + ', size=' + g(b, 'fontSize') +
      ', display=' + g(b, 'display'),
    'числа: #stVisits="' + (iv ? iv.textContent : '—') + '" (цвет ' + g(iv, 'color') + '), #stTools="' +
      (it ? it.textContent : '—') + '" (цвет ' + g(it, 'color') + ')',
    'подпись="' + (lab ? lab.textContent : '—') + '"'
  ].join('\n');
})()
