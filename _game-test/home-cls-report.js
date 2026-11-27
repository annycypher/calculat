// home-cls-report.js — отчёт CLS по коллектору cdp-check-cls.ps1.
// Печатает: суммарный CLS, вклад каждого сдвига с источниками, paint, LCP,
// вставки в DOM (баннер cookie и пр.) и геометрию шапки/hero.
// Запуск: _game-test\cdp-check-cls.ps1 -Url 'https://calc-doc.ru/?cb=1' -JsFile _game-test\home-cls-report.js -Mobile
(() => {
  const out = [];
  const cls = window.__cls || [];
  const total = cls.reduce((a, e) => a + e.v, 0);
  const paint = window.__paint || [];
  const ins = window.__ins || [];
  out.push('url=' + location.href);
  out.push('ready=' + document.readyState + '  collector=' + (window.__MARK ? 'впрыснут' : 'НЕТ'));
  out.push('totalCLS=' + total.toFixed(4) + '  сдвигов=' + cls.length +
    '  вердикт=' + (total <= 0.1 ? 'ХОРОШО (<=0.1)' : total <= 0.25 ? 'нужно улучшить (0.1-0.25)' : 'ПЛОХО (>0.25)'));
  out.push('paint=' + (paint.length ? paint.join(', ') : 'нет'));
  try {
    const lcp = window.__lcp && window.__lcp.length
      ? window.__lcp
      : performance.getEntriesByType('largest-contentful-paint');
    if (lcp.length) {
      const l = lcp[lcp.length - 1];
      const el = l.element || null;
      const t = l.startTime !== undefined ? l.startTime : l.t;
      out.push('LCP=' + Math.round(t) + 'ms  ' + Math.round(l.size) + 'px2  ' +
        (l.el || (el ? el.tagName.toLowerCase() + '.' + String(el.className || '').trim().split(/\s+/).join('.') : 'n/a')));
    } else out.push('LCP=нет');
  } catch (e) { out.push('LCP=err:' + e.message); }
  const sorted = cls.slice().sort((a, b) => b.v - a.v);
  out.push('-- сдвиги (по убыванию, все, если их <= 12) --');
  sorted.slice(0, 12).forEach(e => {
    out.push('  ' + e.v.toFixed(4) + ' @' + e.t + 'ms :: ' + ((e.s || []).join(' ; ') || 'без источников'));
  });
  if (sorted.length > 12) out.push('  ... ещё ' + (sorted.length - 12));
  out.push('-- вставки в DOM (' + ins.length + ') --');
  ins.slice(0, 15).forEach(x => out.push('  +' + x));
  if (ins.length > 15) out.push('  ... ещё ' + (ins.length - 15));
  const g = (sel) => {
    const el = document.querySelector(sel);
    if (!el) return sel + '=нет';
    const r = el.getBoundingClientRect();
    return sel + ' y=' + Math.round(r.y) + ' h=' + Math.round(r.height) + ' w=' + Math.round(r.width);
  };
  out.push('-- геометрия --');
  ['.hero', '.hero h1', 'header.site-header', 'header', 'main', '.grid', 'footer'].forEach(s => out.push('  ' + g(s)));
  out.push('документ h=' + document.documentElement.scrollHeight + '  вьюпорт=' + innerWidth + 'x' + innerHeight);
  return out.join('\n');
})();
