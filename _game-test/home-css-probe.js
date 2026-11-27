// home-css-probe.js — снимок вычисленных стилей главной для сверки «прод vs кандидат».
// Возвращает по строке на элемент: селектор | геометрия | ключевые свойства.
// Запускается через _game-test/cdp-geom.ps1 (Runtime.evaluate, returnByValue).
(() => {
  const targets = [
    'body', '.container', '.hero', '.hero-title', '.hero-lead', '.hero-hint', '.hero-banner',
    '.popular-bar', '.chip', '.grid', '.card', '.card h3', '.card-icon',
    '.stats', '.stat', '.stat + .stat', '.steps', '.step', '.step-num',
    '.section', '.sec-head', '.sec-head h2', '.faq', '.qa', '.qa-q',
    '.tool-of-day', '.t-inp', '.t-res', '.t-all', '.t-actions',
    'header.app-header', '.logo', '.main-nav', 'footer', '.foot-in', '.foot-links',
    '.cookie-banner', '.action-bar', '.toast'
  ];
  const props = ['display', 'position', 'width', 'max-width', 'margin-top', 'margin-bottom',
    'padding-top', 'padding-bottom', 'padding-left', 'padding-right', 'gap',
    'grid-template-columns', 'flex-direction', 'font-size', 'line-height', 'font-weight',
    'color', 'background-color', 'border-top-color', 'text-align', 'overflow-x'];

  const out = [];
  for (const sel of targets) {
    let el = null;
    try { el = document.querySelector(sel); } catch (e) { out.push(sel + ' | ОШИБКА СЕЛЕКТОРА'); continue; }
    if (!el) { out.push(sel + ' | нет элемента'); continue; }
    const r = el.getBoundingClientRect();
    const cs = getComputedStyle(el);
    const vals = props.map(p => p + '=' + cs.getPropertyValue(p).trim());
    out.push(sel + ' | ' + [r.x, r.y, r.width, r.height].map(v => Math.round(v * 100) / 100).join(',') + ' | ' + vals.join('; '));
  }
  out.push('док: ширина=' + document.documentElement.clientWidth +
    ' прокруткаX=' + (document.documentElement.scrollWidth > document.documentElement.clientWidth) +
    ' высота=' + document.documentElement.scrollHeight +
    ' тема=' + (document.documentElement.getAttribute('data-theme') || 'нет') +
    ' класс=' + document.documentElement.className);
  return out.join('\n');
})()
