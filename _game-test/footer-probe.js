// footer-probe.js — зонд подвала главной: есть ли блок, виден ли он, каким цветом.
// Зачем: 30.09.2026 владелец сообщил «на главной пропал подвал со ссылками». Замеряем
// не наличие в разметке, а фактическую видимость: rect, display/visibility/opacity,
// итоговый цвет ссылок, фактический фон под ними, контраст по WCAG и elementFromPoint
// (не перекрыт ли подвал баннером/панелью/формой). Обе темы замеряются в одном прогоне.
//
// Запуск (примеры):
//   powershell -File _game-test\cdp-geom.ps1 -Url 'https://calc-doc.ru/' -JsFile '_game-test\footer-probe.js' -Widths 1280 -Shot 'shots\footer-live-1280.png'
//   powershell -File _game-test\cdp-geom.ps1 -Url 'http://127.0.0.1:8099/index.html' -JsFile '_game-test\footer-probe.js' -Widths 390 -Mobile -Shot 'shots\footer-local-390.png'
(function () {
  var lines = [];

  function rgb(s) {
    var m = /rgba?\(([^)]+)\)/.exec(s || '');
    if (!m) return null;
    var p = m[1].split(/[\s,\/]+/).filter(function (x) { return x !== ''; }).map(parseFloat);
    return { r: p[0], g: p[1], b: p[2], a: (p.length > 3 ? p[3] : 1) };
  }
  function over(fg, bg) {
    return { r: fg.r * fg.a + bg.r * (1 - fg.a), g: fg.g * fg.a + bg.g * (1 - fg.a), b: fg.b * fg.a + bg.b * (1 - fg.a), a: 1 };
  }
  function effBg(el) {
    var stack = [], node = el, base = { r: 255, g: 255, b: 255, a: 1 }, done = false;
    while (node && node.nodeType === 1) {
      var c = rgb(getComputedStyle(node).backgroundColor);
      if (c && c.a > 0) { stack.push(c); if (c.a >= 0.999) { done = true; break; } }
      node = node.parentElement;
    }
    if (!done) { var hb = rgb(getComputedStyle(document.documentElement).backgroundColor); if (hb && hb.a >= 0.999) base = hb; }
    var res = base;
    for (var i = stack.length - 1; i >= 0; i--) res = over(stack[i], res);
    return res;
  }
  function lum(c) {
    function f(v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }
    return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
  }
  function contrast(a, b) {
    var l1 = lum(a), l2 = lum(b), hi = Math.max(l1, l2), lo = Math.min(l1, l2);
    return (hi + 0.05) / (lo + 0.05);
  }
  function hex(c) {
    function h(v) { v = Math.round(v); var s = v.toString(16); return s.length < 2 ? '0' + s : s; }
    return '#' + h(c.r) + h(c.g) + h(c.b);
  }
  function desc(el) {
    if (!el) return 'нет';
    var cn = (typeof el.className === 'string' && el.className.trim()) ? '.' + el.className.trim().replace(/\s+/g, '.') : '';
    return el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + cn;
  }
  function box(el) {
    if (!el) return 'нет элемента';
    var r = el.getBoundingClientRect();
    return 'y ' + Math.round(r.top + window.scrollY) + '…' + Math.round(r.bottom + window.scrollY) +
      ' (страница), x ' + Math.round(r.left) + '…' + Math.round(r.right) + ', ' + Math.round(r.width) + 'x' + Math.round(r.height);
  }
  function chain(el) {
    var out = [], n = el;
    while (n && n.nodeType === 1) { out.push(desc(n)); n = n.parentElement; }
    return out.join(' < ');
  }
  var orig = document.documentElement.getAttribute('data-theme');

  lines.push('viewport: innerW=' + window.innerWidth + ' clientW=' + document.documentElement.clientWidth +
    ' scrollW=' + document.documentElement.scrollWidth + ' scrollH=' + document.documentElement.scrollHeight +
    ' dpr=' + window.devicePixelRatio + ' узкий-экран=' + (window.matchMedia('(max-width: 640px)').matches ? 'да' : 'нет'));
  lines.push('html: theme=' + orig + ' data-home-dark=' + (document.documentElement.hasAttribute('data-home-dark') ? 'да' : 'нет') +
    ' localStorage.theme=' + (function () { try { return localStorage.getItem('theme') || '(нет)'; } catch (e) { return '(недоступен)'; } })());

  var sheets = [];
  for (var i = 0; i < document.styleSheets.length; i++) {
    var sh = document.styleSheets[i];
    var href = sh.href || '';
    if (/home-inline|home\.css|bundle\.css|styles\.css|header\.css/.test(href) || !href) {
      var cnt = 0;
      try { cnt = sh.cssRules ? sh.cssRules.length : -1; } catch (e) { cnt = 'чужие правила (CORS)'; }
      sheets.push((href ? href.replace('https://calc-doc.ru', '') : 'inline <style>') + ' → правил: ' + cnt);
    }
  }
  lines.push('css-файлы: ' + (sheets.length ? sheets.join(' | ') : 'нет'));

  var foot = document.querySelector('footer');
  lines.push('footer: ' + (foot ? 'найден, родитель: ' + chain(foot.parentElement) : 'НЕ НАЙДЕН'));
  lines.push('всего <footer>: ' + document.querySelectorAll('footer').length +
    ', .foot-in: ' + document.querySelectorAll('.foot-in').length +
    ', .foot-links: ' + document.querySelectorAll('.foot-links').length +
    ', ссылок в .foot-links: ' + document.querySelectorAll('.foot-links a').length);

  var mainEl = document.querySelector('main');
  if (mainEl) {
    var k = mainEl.children, kids = [], fi = -1;
    for (var j = 0; j < k.length; j++) {
      kids.push(j + '. ' + desc(k[j]) + ' (y ' + Math.round(k[j].getBoundingClientRect().top + window.scrollY) + ')');
      if (k[j].tagName === 'FOOTER') fi = j;
    }
    lines.push('порядок блоков внутри <main> (' + k.length + '), подвал — №' + fi + ':');
    for (var q = 0; q < kids.length; q++) lines.push('   ' + kids[q]);
  }
  function measure(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    var cs = getComputedStyle(document.documentElement);
    function v(n) { return cs.getPropertyValue(n).trim() || '(не задано)'; }
    lines.push('--- тема ' + theme + ': --txt=' + v('--txt') + ' --mut=' + v('--mut') + ' --bg=' + v('--bg') + ' --line=' + v('--line') +
      ' | --text=' + v('--text') + ' --text-muted=' + v('--text-muted') + ' --border=' + v('--border'));
    var bs = getComputedStyle(document.body), bbg = effBg(document.body);
    lines.push('    body: color=' + bs.color + ', фон фактический=' + hex(bbg) + ', фон css=' + bs.backgroundColor);

    var f = document.querySelector('footer');
    if (!f) { lines.push('    подвал отсутствует — мерить нечего'); return; }
    f.scrollIntoView({ block: 'center' });
    var fs = getComputedStyle(f);
    lines.push('    footer: ' + box(f) + ' display=' + fs.display + ' visibility=' + fs.visibility + ' opacity=' + fs.opacity +
      ' position=' + fs.position + ' z-index=' + fs.zIndex + ' bg=' + fs.backgroundColor);
    var fin = f.querySelector('.foot-in');
    if (fin) {
      var fis = getComputedStyle(fin);
      lines.push('    .foot-in: ' + box(fin) + ' display=' + fis.display + ' padding=' + fis.padding +
        ' border-top=' + fis.borderTopWidth + ' ' + fis.borderTopColor + ' зазор=' + fis.gap);
    } else { lines.push('    .foot-in: НЕ НАЙДЕН'); }
    var fl = f.querySelector('.foot-links');
    if (fl) {
      var fls = getComputedStyle(fl);
      lines.push('    .foot-links: ' + box(fl) + ' display=' + fls.display + ' flex-wrap=' + fls.flexWrap + ' gap=' + fls.gap);
    } else { lines.push('    .foot-links: НЕ НАЙДЕН'); }

    var links = f.querySelectorAll('.foot-links a');
    for (var t = 0; t < links.length; t++) {
      var a = links[t], as = getComputedStyle(a), bg = effBg(a);
      var fg = rgb(as.color); fg = fg ? over(fg, bg) : { r: 0, g: 0, b: 0, a: 1 };
      var r = a.getBoundingClientRect();
      var hit = document.elementFromPoint(Math.round(r.left + r.width / 2), Math.round(r.top + r.height / 2));
      var covered = hit ? (a === hit || a.contains(hit) ? 'свободна' : 'ПЕРЕКРЫТА: ' + desc(hit)) : 'вне вьюпорта';
      lines.push('      ' + (t + 1) + ') «' + a.textContent.trim() + '» color=' + as.color + ' на фоне ' + hex(bg) +
        ' контраст=' + contrast(fg, bg).toFixed(2) + ':1 font=' + as.fontSize + '/' + as.fontWeight +
        ' opacity=' + as.opacity + ' visibility=' + as.visibility +
        (r.width > 0 && r.height > 0 ? ' размер ' + Math.round(r.width) + 'x' + Math.round(r.height) : ' НУЛЕВОЙ РАЗМЕР') + ' → ' + covered);
    }
    var logo = f.querySelector('.logo b');
    if (logo) {
      var ls = getComputedStyle(logo), lbg = effBg(logo), lfg = rgb(ls.color) || { r: 0, g: 0, b: 0, a: 1 };
      lines.push('    логотип «' + logo.textContent.trim() + '»: color=' + ls.color +
        ' контраст=' + contrast(over(lfg, lbg), lbg).toFixed(2) + ':1 ' + box(logo));
    }
    var rev = document.querySelector('.reviews, #reviews-form');
    lines.push('    блок отзывов: ' + (rev ? desc(rev) + ' ' + box(rev) + ' (ниже подвала на ' +
      Math.round(rev.getBoundingClientRect().top - f.getBoundingClientRect().top) + ' px)' : 'не найден'));
    var next = f.nextElementSibling;
    lines.push('    следующий элемент ПОСЛЕ подвала: ' + (next ? desc(next) + ' ' + box(next) : '(нет — подвал последний)'));
    var last = mainEl ? mainEl.lastElementChild : null;
    lines.push('    последний элемент <main>: ' + (last ? desc(last) + ' ' + box(last) : '(нет)'));
  }

  measure('light');
  measure('dark');
  if (orig) { document.documentElement.setAttribute('data-theme', orig); }

  lines.push('ИТОГ: подвал в разметке — ' + (foot ? 'да' : 'НЕТ') +
    '; ссылок .foot-links a — ' + document.querySelectorAll('.foot-links a').length + ' шт.; ' +
    'подвал ' + (foot && foot.nextElementSibling ? 'НЕ последний (после него ' + desc(foot.nextElementSibling) + ')' : 'последний в родителе'));
  return lines.join('\n');
})();
