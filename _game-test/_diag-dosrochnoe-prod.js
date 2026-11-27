/* _diag-dosrochnoe-prod.js — приборная проверка прода после заливки задачи B.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url 'https://calc-doc.ru/calculators/finance/dosrochnoe/?m=pay&pay=24000&rate=12&years=15&early=6000&et=monthly&st=oldpay&s=auto&gr=1' -JsFile _game-test\_diag-dosrochnoe-prod.js -WaitMs 4000 */
(async () => {
  const out = [];
  let fails = 0;
  const assert = (n, ok, i) => { out.push((ok ? 'OK   ' : 'FAIL ') + n + (i ? ' — ' + i : '')); if (!ok) fails++; };
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  await wait(500);

  const html = document.documentElement.outerHTML;
  const res = performance.getEntriesByType('resource');
  const failed = res.filter((e) => (e.responseStatus || 200) >= 400);
  const minJs = res.find((e) => e.name.indexOf('calc-dosrochnoe.min.js') > -1);
  const css = res.find((e) => e.name.indexOf('dosrochnoe.css') > -1);
  const sheets = [...document.styleSheets].map((s) => (s.href || 'inline'));
  let rules = 0;
  for (const s of document.styleSheets) { try { if ((s.href || '').indexOf('dosrochnoe.css') > -1) rules += s.cssRules.length; } catch (e) {} }
  const els = [document.getElementById('pay'), document.getElementById('early'), document.getElementById('schedToggle'), document.getElementById('balHint')];

  out.push('разметка: js=' + (html.match(/calc-dosrochnoe\.min\.js\?v=(\d+)/) || [])[0] + '; css=' + (html.match(/dosrochnoe\.css\?v=(\d+)/) || [])[0]);
  out.push('ресурсов=' + res.length + '; провалов=' + failed.length + (failed.length ? ' [' + failed.map((e) => e.responseStatus + ' ' + e.name).join(' | ') + ']' : ''));
  out.push('min.js: ответ=' + (minJs ? minJs.responseStatus : '—') + '; декодировано=' + (minJs ? minJs.decodedBodySize : '—') + ' Б');
  out.push('css: ответ=' + (css ? css.responseStatus : '—') + '; декодировано=' + (css ? css.decodedBodySize : '—') + ' Б; правил прочитано=' + rules);
  out.push('таблиц стилей на странице=' + sheets.length);
  out.push('подсказка: ' + document.getElementById('balHint').textContent.trim().replace(/\s+/g, ' '));
  out.push('тумблер: ' + document.getElementById('schedToggle').textContent.trim());

  assert('страница живая (все ключевые элементы на месте)', els.every((e) => !!e), 'pay/early/schedToggle/balHint');
  assert('все ресурсы отданы без ошибок', failed.length === 0, 'провалов=' + failed.length);
  assert('минифицированное ядро — это сборка v=46 (11 464 Б)', !!minJs && minJs.decodedBodySize === 11464, minJs ? minJs.decodedBodySize + ' Б' : '—');
  assert('в разметке js v=46 и css v=44', html.indexOf('calc-dosrochnoe.min.js?v=46') > -1 && html.indexOf('dosrochnoe.css?v=44') > -1, 'см. строку выше');
  assert('dosrochnoe.css реально применён (92 правила)', rules === 92, 'правил=' + rules);
  assert('неразрывный пробел перед ₽ в подсказке', /\d\u00a0\u20bd/.test(document.getElementById('balHint').textContent), document.getElementById('balHint').textContent.trim());
  assert('тумблер с заглавной буквой', /«Плати по-старому»/.test(document.getElementById('schedToggle').textContent), document.getElementById('schedToggle').textContent.trim());

  out.push(fails === 0 ? 'ИТОГ: PASS (провалов 0)' : 'ИТОГ: FAIL (провалов ' + fails + ')');
  return out.join('\n');
})()
