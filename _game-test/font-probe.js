// font-probe.js — доказательство причины дельты .chip/.toast (шаг 4, вариант A, шаг 1).
// По правилу «проба computed > файл+строка»: снимаем метрики текста и коробки, чтобы
// отличить разницу шрифта от разницы padding/border.
// Запускается через _game-test/cdp-geom.ps1 (Runtime.evaluate, returnByValue).
(() => {
  const targets = ['html', 'body', '.chip', '.chip span', '.toast', '.toast svg',
    '.container', '.hero', '.hero-banner', '.grid', '.steps', '.stat'];
  const props = ['font-family', 'font-size', 'font-weight', 'font-stretch', 'font-variant',
    'letter-spacing', 'word-spacing', 'line-height', 'text-transform', 'text-rendering',
    'box-sizing', 'padding-top', 'padding-left', 'border-top-width', 'gap', 'width',
    'color', 'background-color'];

  const out = [];
  for (const sel of targets) {
    let el = null;
    try { el = document.querySelector(sel); } catch (e) { out.push(sel + ' | ОШИБКА СЕЛЕКТОРА'); continue; }
    if (!el) { out.push(sel + ' | нет элемента'); continue; }
    const cs = getComputedStyle(el);
    const r = el.getBoundingClientRect();
    out.push(sel + ' | w=' + (Math.round(r.width * 1000) / 1000) + ' | ' +
      props.map(p => p + '=' + cs.getPropertyValue(p).trim()).join('; '));
  }

  let fl = [];
  try { document.fonts.forEach(f => fl.push(f.family + '/' + f.weight + '/' + f.status)); }
  catch (e) { fl = ['FontFaceSet недоступен']; }
  out.push('шрифты: ' + fl.join(', '));
  out.push('док: ширина=' + document.documentElement.clientWidth +
    ' тема=' + (document.documentElement.getAttribute('data-theme') || 'нет'));

  // ── шаг 4-Б (28.10.2026): применён ли Manrope и что от него поехало ──
  const bcs = getComputedStyle(document.body);
  out.push('body font-family: ' + bcs.fontFamily);
  out.push('body font-size/line-height: ' + bcs.fontSize + ' / ' + bcs.lineHeight);
  out.push('check(400 16px Manrope): ' + document.fonts.check('400 16px Manrope') +
    '  check(600 16px Manrope): ' + document.fonts.check('600 16px Manrope'));
  const textW = (sel) => {
    const e = document.querySelector(sel);
    if (!e) return sel + ' | нет элемента';
    const r = document.createRange();
    r.selectNodeContents(e);
    const b = e.getBoundingClientRect();
    return sel + ' | коробка w=' + (Math.round(b.width * 100) / 100) +
      ' h=' + (Math.round(b.height * 100) / 100) +
      ' | текст w=' + (Math.round(r.getBoundingClientRect().width * 100) / 100);
  };
  out.push(textW('h1'));
  out.push(textW('p.hero-lead'));
  out.push(textW('.eyebrow'));
  out.push(textW('.grid .card h3'));
  const btns = [...document.querySelectorAll('.hero-actions .btn')]
    .map(b => Math.round(b.getBoundingClientRect().width * 100) / 100).join(' / ');
  out.push('кнопки hero: ' + btns);
  out.push('прокрутка: scrollWidth=' + document.documentElement.scrollWidth +
    ' innerWidth=' + window.innerWidth);
  return out.join('\n');
})()
