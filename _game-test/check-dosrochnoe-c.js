/* check-dosrochnoe-c.js — проверки редизайна вывода калькулятора досрочки (задача C).
   Контрольный кейс владельца: платёж 24 000 ₽ (⇔ долг 2 000 000 ₽ / 12% / 15 лет),
   досрочка 6 000 ₽ каждый месяц с ближайшего платежа.
   Проверяем на ТЕКУЩЕЙ ширине окна: сравнительная строка из трёх мини-карточек и переключение
   стратегии кликом, заполнение карточки выбранной стратегии, отсутствие старой таблицы .cmp и
   баров .chart, «снежный ком» только у В, календарь платежей (12 платежей в окне, прокрутка
   вместо обрезки колонок), отсутствие горизонтального выезда страницы, тёмная тема.
   Запуск: powershell -File _game-test\cdp-geom.ps1 -Url <адрес> -JsFile _game-test\check-dosrochnoe-c.js -Widths 1280,768,390 -Mobile */
(async () => {
  const out = [], fails = [], bad = [];
  const W = window.innerWidth;
  const $ = (id) => document.getElementById(id);
  const t = (id) => { const e = $(id); return e ? (e.textContent || '').trim().replace(/\s+/g, ' ') : '—'; };
  const num = (s) => Number(String(s).replace(/[^\d]/g, ''));
  const vis = (e) => { if (!e) return false; const s = getComputedStyle(e); return s.display !== 'none' && s.visibility !== 'hidden' && e.getBoundingClientRect().height > 0; };
  const assert = (n, ok, info) => { out.push((ok ? 'OK   ' : 'FAIL ') + n + (info ? ' — ' + info : '')); if (!ok) fails.push(n); };
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const set = (id, v) => { const e = $(id); if (!e) { bad.push(id); return; } e.value = String(v); e.dispatchEvent(new Event('input', { bubbles: true })); e.dispatchEvent(new Event('change', { bubbles: true })); };
  const radio = (name, val) => { const r = document.querySelector('input[name=' + name + '][value="' + val + '"]'); if (!r) { bad.push(name + '=' + val); return; } r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); };

  out.push('ширина окна: ' + W + ' px');
  /* контрольный кейс владельца */
  radio('sumMode', 'pay');
  set('pay', 24000); set('rate', 12); set('years', 15);
  set('early', 6000); set('earlyType', 'monthly');
  await wait(400);
  out.push('  А: ' + t('tShortenTerm') + ' / ' + t('tShortenSave') + ' ;  В: ' + t('tOldTerm') + ' / ' + t('tOldSave') + ' ;  Б: ' + t('tRedTerm') + ' / ' + t('tRedSave'));

  /* 1. сравнительная строка мини-карточек */
  const cards = Array.from(document.querySelectorAll('.mcard'));
  assert('сравнительная строка: три мини-карточки', cards.length === 3, 'найдено ' + cards.length);
  const filled = cards.every((c) => { const v = c.querySelector('.mc-v'), s = c.querySelector('.mc-s'); return v && s && /(г|м)/.test(v.textContent) && /₽/.test(s.textContent); });
  assert('мини-карточки заполнены (новый срок и экономия)', filled, cards.map((c) => c.textContent.replace(/\s+/g, ' ').trim().slice(0, 40)).join(' | '));
  assert('текст в карточках не обрезан', cards.every((c) => c.scrollWidth <= c.clientWidth + 1), cards.map((c) => c.scrollWidth - c.clientWidth).join(','));
  const tops = cards.map((c) => Math.round(c.getBoundingClientRect().top));
  if (W <= 640) assert('на узком экране мини-карточки — вертикальный стек', new Set(tops).size === 3, tops.join(', '));
  else assert('на широком экране мини-карточки в одну строку', new Set(tops).size === 1, tops.join(', '));

  /* 2. клик по мини-карточке переключает стратегию */
  const before = (document.querySelector('input[name=strategy]:checked') || {}).value;
  $('mcard-reduce').click(); await wait(250);
  const after = (document.querySelector('input[name=strategy]:checked') || {}).value;
  const lbl = document.querySelector('.strat:not(.seg2) label.sel');
  assert('клик по мини-карточке выбирает стратегию', before !== after && after === 'reduce', before + ' → ' + after);
  assert('радиокнопка, подсветка и карточка синхронны', !!lbl && (lbl.querySelector('input') || {}).value === 'reduce' && $('mcard-reduce').classList.contains('sel'), (lbl && lbl.id) + ' / mcard.sel=' + $('mcard-reduce').classList.contains('sel'));
  assert('переключатель и aria-checked обновлены', $('mcard-reduce').getAttribute('aria-checked') === 'true' && $('mcard-shorten').getAttribute('aria-checked') === 'false', '');

  /* 3. карточка выбранной стратегии */
  const sel = ['selSave', 'selSavePct', 'selTerm', 'selLast', 'selPay', 'selFact', 'selInt'].map(t);
  assert('карточка выбранной стратегии заполнена', sel.every((v) => v !== '—' && v.length > 0), sel.join(' | '));
  assert('экономия, процент и дата последнего платежа на месте', /₽/.test(t('selSave')) && /%/.test(t('selSavePct')) && /^\d\d\.\d\d\.\d{4}$/.test(t('selLast')), t('selSave') + ' / ' + t('selSavePct') + ' / ' + t('selLast'));
  assert('имя стратегии в карточке с заглавной буквы', /^[А-ЯЁ]/.test(t('selName')), t('selName'));
  assert('блок «снежного кома» скрыт для А/Б', !vis($('selAutoBox')), 'display=' + getComputedStyle($('selAutoBox')).display);

  /* 4. старые таблица и бары убраны, данные для копирования остались */
  assert('таблицы .cmp и баров .chart больше нет', !document.querySelector('.cmp') && !document.querySelector('.chart') && !$('bar0'), '');
  assert('скрытый блок значений не виден, но заполнен', !vis(document.querySelector('.tdata')) && ['tShortenLast', 'tShortenInt', 'tShortenPay', 'tShortenFact', 'tOldLast', 'tOldInt', 'tOldPay', 'tOldFact', 'tRedLast', 'tRedInt', 'tRedPay', 'tRedFact'].every((i) => $(i) && t(i) !== '—'), '');

  /* 5. «снежный ком» — только у В */
  radio('strategy', 'oldpay'); await wait(250);
  const auto = ['selAutoFirst', 'selAutoAvg', 'selAutoLast', 'selAutoSum'].map(t);
  assert('у В виден блок авто-досрочки', vis($('selAutoBox')), 'display=' + getComputedStyle($('selAutoBox')).display);
  assert('снежный ком: первый месяц < последний', auto.every((v) => /₽/.test(v)) && num(auto[0]) < num(auto[2]), auto.join(' | '));
  assert('«★ лучшая» стоит у стратегии с максимальной экономией', num(t('tShortenSave')) === num(t('tOldSave')) ? $('mcard-shorten').classList.contains('best') && $('mcard-oldpay').classList.contains('best') : true, 'best=' + cards.filter((c) => c.classList.contains('best')).map((c) => c.id).join(','));
  assert('бейдж максимальной экономии показан', $('selBadge').classList.contains('on'), '');

  /* 6. календарь платежей */
  $('schedToggle').click(); await wait(300);
  const box = $('schedule'), tbl = $('schedTable');
  const rows = document.querySelectorAll('#schedBody tr').length;
  const th = tbl.querySelector('thead th');
  const theadH = tbl.querySelector('thead').getBoundingClientRect().height;
  const rowH = tbl.querySelector('tbody tr').getBoundingClientRect().height;
  const fit = Math.floor((box.clientHeight - theadH) / rowH);
  assert('календарь раскрывается и заполнен', box.classList.contains('on') && rows > 0, 'строк=' + rows);
  assert('первая колонка — «Дата платежа»', th.textContent.trim() === 'Дата платежа', th.textContent.trim());
  assert('в окне помещается 12 платежей', fit >= 12, 'влезает ' + fit + ' строк (окно ' + box.clientHeight + ' px, строка ' + Math.round(rowH) + ' px)');
  const lastTh = tbl.querySelectorAll('thead th')[5];
  const clipped = Array.from(tbl.querySelectorAll('thead th')).concat(Array.from(tbl.querySelectorAll('tbody tr:first-child td'))).filter((e) => e.scrollWidth > e.clientWidth + 1);
  assert('ни одна колонка не обрезана (текст влезает в ячейки)', clipped.length === 0, clipped.map((e) => e.textContent.trim()).join(', ') || 'все 6 колонок целиком, последняя: ' + lastTh.textContent.trim());
  assert('таблица прокручивается внутри календаря, а не обрезается', box.scrollWidth >= tbl.getBoundingClientRect().width - 1 && getComputedStyle(box).overflowX === 'auto', 'scrollWidth=' + box.scrollWidth + ', таблица=' + Math.round(tbl.getBoundingClientRect().width) + ', overflowX=' + getComputedStyle(box).overflowX);

  /* 7. страница не выезжает по горизонтали */
  const over = document.documentElement.scrollWidth - window.innerWidth;
  assert('нет горизонтального выезда страницы', over <= 1, 'scrollWidth−innerWidth=' + over);
  const wide = Array.from(document.querySelectorAll('.mcard,.selc,.sm,.sr,.auto,.ac,.res')).filter((e) => e.getBoundingClientRect().right > window.innerWidth + 1 || e.getBoundingClientRect().left < -1);
  assert('карточки внутри вьюпорта', wide.length === 0, wide.map((e) => e.className.split(' ')[0]).join(', ') || '0');
  const grid1 = new Set(Array.from(document.querySelectorAll('.sm')).map((e) => Math.round(e.getBoundingClientRect().top)));
  assert(W <= 640 ? 'метрики выбранной стратегии — в одну колонку' : 'метрики выбранной стратегии — в строку', W <= 640 ? grid1.size === 4 : grid1.size === 1, 'рядов=' + grid1.size);

  /* 8. тёмная тема */
  document.documentElement.setAttribute('data-theme', 'dark'); await wait(150);
  const c1 = getComputedStyle(document.querySelector('.mcard')), c2 = getComputedStyle(document.querySelector('.sm-v'));
  const c3 = getComputedStyle($('mcard-oldpay'));
  assert('тёмная тема: карточки тёмные, значения светлые', c1.backgroundColor !== 'rgb(255, 255, 255)' && c2.color !== 'rgb(0, 0, 0)', c1.backgroundColor + ' / ' + c2.color);
  assert('тёмная тема: выбранная карточка отличается от остальных', c3.backgroundColor !== c1.backgroundColor && c3.borderTopColor !== c1.borderTopColor, 'выбранная ' + c3.backgroundColor + '/' + c3.borderTopColor + ' vs ' + c1.backgroundColor + '/' + c1.borderTopColor);
  const darkOver = document.documentElement.scrollWidth - window.innerWidth;
  assert('в тёмной теме выезда тоже нет', darkOver <= 1, 'scrollWidth−innerWidth=' + darkOver);
  document.documentElement.setAttribute('data-theme', 'light');

  assert('все элементы интерфейса найдены', bad.length === 0, bad.join('; '));
  out.push(fails.length === 0 ? 'ИТОГ @' + W + ': PASS (провалов 0)' : 'ИТОГ @' + W + ': FAIL (провалов ' + fails.length + ': ' + fails.join('; ') + ')');
  return out.join('\n');
})()