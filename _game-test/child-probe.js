// child-probe.js — локализация расхождения высоты: печатает указанные группы элементов
// с геометрией, вертикальными отступами и типографикой. Запуск через cdp-geom.ps1.
(() => {
  const out = [];
  const dump = (label, list) => {
    out.push('## ' + label);
    list.forEach((el, i) => {
      if (!el) return;
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      const cls = (typeof el.className === 'string' ? el.className : '').trim().replace(/\s+/g, '.');
      out.push('  ' + i + ' ' + el.tagName.toLowerCase() + (cls ? '.' + cls : '') +
        ' | y=' + (Math.round(r.y * 100) / 100) + ' h=' + (Math.round(r.height * 100) / 100) +
        ' mt=' + cs.marginTop + ' mb=' + cs.marginBottom +
        ' pt=' + cs.paddingTop + ' pb=' + cs.paddingBottom +
        ' fs=' + cs.fontSize + ' lh=' + cs.lineHeight + ' fw=' + cs.fontWeight +
        ' ff=' + (cs.fontFamily || '').split(',')[0].replace(/["']/g, '') +
        ' d=' + cs.display + ' pos=' + cs.position + ' w=' + (Math.round(r.width * 100) / 100));
    });
  };
  dump('.hero > *', Array.from(document.querySelectorAll('.hero > *')));
  dump('.hero-row > *', Array.from(document.querySelectorAll('.hero-row > *')));
  const left = document.querySelector('.hero-row > div, .hero-row > *');
  dump('.hero-row > :first-child > *', left ? Array.from(left.children) : []);
  dump('main.wrap > *', Array.from(document.querySelectorAll('main.wrap > *')));
  dump('body > *', Array.from(document.body.children));
  return out.join('\n');
})()

