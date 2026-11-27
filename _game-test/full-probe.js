// full-probe.js — полная computed-проба: по строке на каждый элемент body (в порядке DOM).
// Нужна, чтобы найти ВСЕ расхождения «прод vs кандидат», а не только по фиксированному списку.
// Запуск через cdp-geom.ps1; сравнение — построчно (индексы совпадают, т.к. DOM идентичен).
(() => {
  const skip = new Set(['SCRIPT', 'STYLE', 'LINK', 'META', 'TITLE', 'NOSCRIPT', 'TEMPLATE']);
  const props = ['display', 'position', 'width', 'height',
    'margin-top', 'margin-bottom', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
    'font-family', 'font-size', 'font-weight', 'line-height', 'letter-spacing', 'text-align',
    'gap', 'grid-template-columns', 'border-top-width', 'border-radius',
    'color', 'background-color', 'opacity', 'transform'];
  const out = [];
  // Детерминированность: гасим анимации/переходы на t=0, иначе transform/opacity
  // у .float/.eyebrow i снимаются в разной фазе и дают ложные расхождения.
  try {
    document.getAnimations().forEach(a => { try { a.pause(); a.currentTime = 0; } catch (e) { } });
    const st = document.createElement('style');
    st.textContent = '*,*::before,*::after{animation-play-state:paused !important}';
    document.head.appendChild(st);
  } catch (e) { }
  let i = 0;
  document.body.querySelectorAll('*').forEach(el => {
    if (skip.has(el.tagName)) return;
    if (el.namespaceURI && el.namespaceURI.indexOf('svg') >= 0 && el.tagName.toLowerCase() !== 'svg') return;
    const cls = (typeof el.className === 'string' ? el.className : '').trim().replace(/\s+/g, '.');
    const cs = getComputedStyle(el);
    const vals = props.map(p => {
      let v = cs.getPropertyValue(p).trim();
      if (p === 'font-family') v = v.split(',')[0].replace(/["']/g, '');
      if (p === 'width' || p === 'height') v = String(Math.round(parseFloat(v) * 100) / 100);
      return p + '=' + v;
    });
    out.push(i + ' ' + el.tagName.toLowerCase() + (cls ? '.' + cls : '') + ' | ' + vals.join('; '));
    i++;
  });
  out.push('всего элементов: ' + i);
  return out.join('\n');
})()
