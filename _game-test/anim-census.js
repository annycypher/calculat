// anim-census.js — перепись анимаций на странице: какие элементы реально анимируются,
// какими именами, в каком состоянии, и нет ли горизонтальной прокрутки.
// Запуск через cdp-geom.ps1 (в т.ч. с -ReduceMotion, который эмулирует медиа-условие).
// Зачем: проба по геометрии слепа к анимациям — transform/none может совпасть случайно.
(() => {
  const out = [];
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  out.push('prefers-reduced-motion: ' + (reduce ? 'reduce' : 'no-preference'));

  const all = document.getAnimations ? document.getAnimations() : [];
  const rows = [];
  all.forEach(a => {
    // CSSAnimation — инфинитные/декоративные; CSSTransition — реакция на :hover и т.п., не считаем
    if (typeof CSSAnimation !== 'undefined' && !(a instanceof CSSAnimation)) return;
    const el = a.effect && a.effect.target;
    const tag = el ? el.tagName.toLowerCase() : '?';
    const cls = el && typeof el.className === 'string' ? el.className.trim().replace(/\s+/g, '.') : '';
    rows.push({
      name: a.animationName || '(нет имени)',
      sel: tag + (cls ? '.' + cls : ''),
      state: a.playState,
      timing: (a.effect.getTiming().iterations === Infinity ? 'infinite' : String(a.effect.getTiming().iterations))
    });
  });

  out.push('анимаций CSSAnimation: ' + rows.length);
  const byName = {};
  rows.forEach(r => { byName[r.name] = (byName[r.name] || 0) + 1; });
  const names = Object.keys(byName).sort();
  out.push('имена: ' + (names.length ? names.map(n => n + '×' + byName[n]).join(', ') : '—'));
  rows.forEach((r, i) => {
    out.push('  ' + i + ' ' + r.sel + ' | ' + r.name + ' (' + r.timing + ') | ' + r.state);
  });

  const sw = document.documentElement.scrollWidth;
  const iw = window.innerWidth;
  out.push('scrollWidth=' + sw + ' innerWidth=' + iw + ' | горизонтальная прокрутка: ' + (sw > iw ? 'ЕСТЬ (+' + (sw - iw) + ')' : 'нет'));
  return out.join('\n');
})()
