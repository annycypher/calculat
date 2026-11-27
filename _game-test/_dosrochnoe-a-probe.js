/* _dosrochnoe-a-probe.js — проверка задачи A (шрифты, токены, попутные дефекты) на странице
   /calculators/finance/dosrochnoe/ . Кейс расчётов проверяет отдельный check-dosrochnoe-case.js.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url http://127.0.0.1:8099/calculators/finance/dosrochnoe/ -JsFile _game-test\_dosrochnoe-a-probe.js */
(async () => {
  const out = [];
  const cs = (sel, prop) => { const e = document.querySelector(sel); return e ? getComputedStyle(e)[prop] : 'НЕТ узла ' + sel; };
  const res = performance.getEntriesByType('resource');
  const st = (r) => (r.responseStatus || '?');

  out.push('ШРИФТЫ (заявлено в CSS): body=' + cs('body','fontFamily') + ' | h1=' + cs('h1','fontFamily') + ' | кнопка=' + cs('.acts .btn','fontFamily'));
  try {
    const uniq = [...new Set([...document.fonts].map((f) => f.family + ':' + f.weight + ':' + f.status))].join(' ');
    out.push('ШРИФТЫ (факт): document.fonts.check → Manrope400=' + document.fonts.check('400 16px Manrope') + ', Manrope600=' + document.fonts.check('600 16px Manrope') + ', Unbounded600=' + document.fonts.check('600 16px Unbounded') + '; в FontFaceSet: ' + (uniq || 'пусто'));
  } catch (e) { out.push('ШРИФТЫ (факт): ошибка опроса ' + e.message); }
  const woff = res.filter((r) => /\.woff2/.test(r.name));
  out.push('woff2-запросов=' + woff.length + ' → ' + woff.map((r) => r.name.split('/').pop() + '=' + st(r)).join(', '));

  const tk = (n) => getComputedStyle(document.body).getPropertyValue(n).trim().slice(0, 54);
  out.push('ТОКЕНЫ: --bg=' + tk('--bg') + ' | --dc-bg=' + tk('--dc-bg') + ' | --border=' + tk('--border') + ' | --dc-border=' + tk('--dc-border'));
  out.push('ТОКЕНЫ: --shadow=' + tk('--shadow') + ' | --dc-shadow=' + tk('--dc-shadow'));

  out.push('ПОДВАЛОВ footer.site-footer=' + document.querySelectorAll('footer.site-footer').length +
           '; ссылка /glossary/ в подвале=' + [...document.querySelectorAll('footer.site-footer a')].filter((a) => a.getAttribute('href') === '/glossary/').length);
  const printBtn = document.querySelector('.acts .btn[onclick]');
  out.push('КНОПКА ПЕЧАТИ: «' + (printBtn ? printBtn.textContent.trim() : 'НЕТ') + '»; U+FFFD=' + (printBtn && printBtn.textContent.indexOf('\uFFFD') >= 0));
  const s = [...document.scripts].map((x) => x.getAttribute('src') || '').filter(Boolean);
  out.push('СКРИПТЫ: reviews.js=' + s.some((x) => /reviews\.js/.test(x)) + '; список=' + s.map((x) => x.split('/').pop()).join(', '));
  out.push('CSS: ' + res.filter((r) => /\.css/.test(r.name)).map((r) => r.name.split('/').pop() + '=' + st(r)).join(', '));
  const bad = res.filter((r) => r.responseStatus >= 400);
  out.push('HTTP>=400: ' + (bad.length ? bad.map((r) => r.name.split('/').pop() + '=' + st(r)).join(', ') : 'нет'));
  out.push('СТРАНИЦА: высота=' + document.documentElement.scrollHeight + ' px, ширина окна=' + innerWidth + ', тема=' + document.documentElement.getAttribute('data-theme'));
  out.push('КАРКАС: @font-face в документе=' + (document.head.innerHTML.match(/@font-face/g) || []).length + '; SLOT-маркеров=' + (document.documentElement.outerHTML.match(/SLOT:/g) || []).length + '; EDIT-маркеров=' + (document.documentElement.outerHTML.match(/EDIT:/g) || []).length);
  return out.join('\n');
})()