/* home-css-hit.js — сравнить, какие правила CSS реально доехали до страницы.
   Считает совпадения по ключевым селекторам во всех таблицах стилей и размеры
   подгруженных .css (по PerformanceResourceTiming). Запуск:
     powershell -File _game-test\cdp-geom.ps1 -Url 'https://calc-doc.ru/' -JsFile '_game-test\home-css-hit.js' -Widths 1280 */
(async () => {
  const keys = ['.stats', '.stat', '.card', '.sec-head', '.qa', '.kicker', '.drop', '.t-inp', '.chip', '.reveal'];
  const counts = {};
  keys.forEach(k => counts[k] = 0);
  let total = 0, inlineTotal = 0, zeroSheets = [];
  for (const s of document.styleSheets) {
    let rules;
    try { rules = [...s.cssRules]; } catch (e) { continue; }
    if (s.href) { if (!rules.length) zeroSheets.push(s.href.replace(/^https?:\/\/[^/]+/, '')); }
    else inlineTotal += rules.length;
    total += rules.length;
    for (const r of rules) {
      const t = r.cssText || '';
      for (const k of keys) if (t.indexOf(k) !== -1) counts[k]++;
    }
  }
  const css = performance.getEntriesByType('resource')
    .filter(e => /\.css(\?|$)/.test(e.name))
    .map(e => e.name.replace(/^https?:\/\/[^/]+/, '') + '=' + e.encodedBodySize + 'B');
  return [
    'всего правил: ' + total + ' (из них inline: ' + inlineTotal + ')',
    'пустые внешние таблицы (не загрузились): ' + (zeroSheets.join(', ') || 'нет'),
    keys.map(k => k + ':' + counts[k]).join('  '),
    'CSS-файлы: ' + css.join(', '),
    'длина HTML (симв.): ' + document.documentElement.outerHTML.length
  ].join('\n');
})()
