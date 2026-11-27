/* check-dosrochnoe-case.js — контрольный кейс досрочного погашения (задача B, новое ядро).
   Кейс владельца: платёж 24 000 ₽ (⇔ долг 2 000 000 ₽ / 12% / 15 лет), досрочка 6 000 ₽
   каждый месяц с ближайшего платежа. Ждём: Б снижает обязательный платёж, В совпадает с А
   по сроку/переплате/экономии и имеет растущую авто-досрочку (снежный ком), даты платежей
   заполнены. Отдельно: сверка с числами статей кластера (3 000 000 ₽ / 18% / 20 лет /
   500 000 ₽ в дату 2-го платежа → А 113 мес и 5 408 815 ₽; Б 240 мес и ≈38 579 ₽) и
   юнит-проверка аннуитета (независимая формула + брутфорс-амортизация).
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url <адрес> -JsFile _game-test\check-dosrochnoe-case.js */
(async () => {
  const out = [];
  const bad = [];
  let fails = 0;
  const $ = (id) => document.getElementById(id);
  const t = (id) => { const e = $(id); return e ? (e.textContent || '').trim().replace(/\s+/g, ' ') : '—'; };
  const set = (id, v) => { const el = $(id); if (!el) { bad.push('нет поля ' + id); return; } el.value = String(v); el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); };
  const radio = (name, val) => { const r = document.querySelector('input[name=' + name + '][value="' + val + '"]'); if (!r) { bad.push('нет радио ' + name + '=' + val); return; } r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); };
  const click = (id) => { const e = $(id); if (!e) { bad.push('нет элемента ' + id); return; } e.click(); };
  const num = (id, k) => { const m = (t(id).match(/\d[\d\s\u00a0]*/g) || []); return m.length > k ? Number(m[k].replace(/[^\d]/g, '')) : NaN; };
  const toM = (s) => Number(((s.match(/(\d+)\s*г/) || [0, 0])[1])) * 12 + Number(((s.match(/(\d+)\s*м/) || [0, 0])[1]));
  const assert = (name, ok, info) => { out.push((ok ? 'OK   ' : 'FAIL ') + name + (info ? ' — ' + info : '')); if (!ok) fails++; };
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));

  /* --- юнит-проверка аннуитета: независимая формула + брутфорс-амортизация --- */
  const S0 = 2000000, r0 = 12, n0 = 180, i0 = r0 / 100 / 12;
  const ann = (s, i, nn) => s * i * Math.pow(1 + i, nn) / (Math.pow(1 + i, nn) - 1);
  const P0 = ann(S0, i0, n0);
  let b = S0;
  for (let k = 0; k < n0; k++) b = b * (1 + i0) - P0;
  const inv = (p, i, nn) => p * (1 - Math.pow(1 + i, -nn)) / i;
  out.push('ЮНИТ аннуитета: формула=' + Math.round(P0) + ' ₽; брутфорс: остаток через ' + n0 + ' мес = ' + b.toFixed(2) + ' ₽; обратная: 24 000 ₽ ⇔ долг ' + Math.round(inv(24000, i0, n0)) + ' ₽');

  /* --- контрольный кейс владельца --- */
  radio('sumMode', 'pay');
  set('pay', 24000); set('rate', 12); set('years', 15);
  set('early', 6000); set('earlyType', 'monthly');
  if ($('startAt') && $('startAt').options.length) $('startAt').selectedIndex = 0;
  if ($('startAt')) $('startAt').dispatchEvent(new Event('change', { bubbles: true }));
  radio('strategy', 'oldpay');
  await wait(300);
  out.push('КЕЙС: платёж 24 000 ₽ / 12% / 15 лет, досрочка 6 000 ₽ КАЖДЫЙ МЕСЯЦ, с ближайшего платежа');
  out.push('  подсказка остатка: ' + t('balHint'));
  out.push('  А «сократить срок»:   срок=' + t('tShortenTerm') + '; последний=' + t('tShortenLast') + '; платёж=' + t('tShortenPay') + '; трата=' + t('tShortenFact') + '; переплата=' + t('tShortenInt') + '; экономия=' + t('tShortenSave'));
  out.push('  В «плати по-старому»: срок=' + t('tOldTerm') + '; последний=' + t('tOldLast') + '; платёж=' + t('tOldPay') + '; трата=' + t('tOldFact') + '; переплата=' + t('tOldInt') + '; экономия=' + t('tOldSave'));
  out.push('  Б «уменьшить платёж»: срок=' + t('tRedTerm') + '; последний=' + t('tRedLast') + '; платёж=' + t('tRedPay') + '; трата=' + t('tRedFact') + '; переплата=' + t('tRedInt') + '; экономия=' + t('tRedSave'));
  out.push('  авто-досрочка В: ' + t('oldExtra').slice(0, 260));
  out.push('  вывод страницы: ' + t('verdict').slice(0, 260));

  click('schedToggle');
  const rows = Array.from(document.querySelectorAll('#schedBody tr'));
  const dop = rows.map((tr) => Number((tr.children[2].textContent.replace(/[^\d]/g, '')) || 0));
  let mono = true;
  for (let k = 1; k < dop.length - 1; k++) if (dop[k] + 1 < dop[k - 1]) mono = false;
  out.push('  график В: строк=' + rows.length + '; ' + (rows[0] ? rows[0].children[0].textContent : '—') + ' → ' + (rows.length ? rows[rows.length - 1].children[0].textContent : '—'));
  out.push('  доплаты: первые 6 = ' + dop.slice(0, 6).join(', ') + '; последние 3 = ' + dop.slice(-3).join(', ') + '; сумма = ' + dop.reduce((a, c) => a + c, 0) + ' ₽');
  out.push('  бары: без досрочки=' + ($('bar0') ? $('bar0').style.width : '—') + '; А=' + ($('bar1') ? $('bar1').style.width : '—') + '; В=' + ($('bar2') ? $('bar2').style.width : '—') + '; Б=' + ($('bar3') ? $('bar3').style.width : '—'));
  const pay0 = num('tShortenPay', 0), redPay = num('tRedPay', 0);
  const mA = toM(t('tShortenTerm')), mB = toM(t('tRedTerm')), mV = toM(t('tOldTerm'));
  const edA = num('tShortenSave', 0), edV = num('tOldSave', 0);
  assert('А: базовый платёж 24 001 ₽', Math.abs(pay0 - 24001) <= 2, 'получено ' + pay0);
  assert('Б: обязательный платёж ниже базового', redPay > 0 && redPay < pay0, redPay + ' < ' + pay0);
  assert('Б: срок короче 180 мес (досрочка сокращает и его)', mB > 0 && mB < 180, t('tRedTerm'));
  assert('В: срок и экономия совпадают с А (вариант В1)', mA === mV && edA === edV, t('tShortenTerm') + ' / ' + t('tShortenSave') + ' vs ' + t('tOldTerm') + ' / ' + t('tOldSave'));
  assert('В: срок не больше Б', mV <= mB, t('tOldTerm') + ' ≤ ' + t('tRedTerm'));
  assert('даты последнего платежа заполнены (дд.мм.гггг)', ['tShortenLast', 'tOldLast', 'tRedLast'].every((id) => /^\d\d\.\d\d\.\d{4}$/.test(t(id))), [t('tShortenLast'), t('tOldLast'), t('tRedLast')].join(' | '));
  const auto = (t('oldExtra').match(/[\d\s\u00a0]+₽/g) || []).map((s) => Number(s.replace(/[^\d]/g, '')));
  assert('авто-досрочка В: первая < последняя (снежный ком)', auto.length >= 3 && auto[0] < auto[auto.length - 2], 'ряд: ' + auto.slice(0, 4).join(', '));
  assert('снежный ком: доплаты в графике не убывают', mono && dop.length > 0 && dop[dop.length - 1] > dop[0], 'первая=' + dop[0] + ', последняя=' + dop[dop.length - 1]);
  assert('юнит: брутфорс закрывает долг за 180 мес', Math.abs(b) < 1, b.toFixed(2));

  /* --- полировка 30.09.2026: число и «₽» не разрываются; название стратегии с заглавной --- */
  const rawHint = ($('balHint') && $('balHint').textContent) || '';
  assert('подсказка остатка: между числом и ₽ неразрывный пробел', /\d\u00a0\u20bd/.test(rawHint), JSON.stringify(rawHint));
  assert('тумблер графика: название стратегии с заглавной буквы', /«[А-ЯЁ]/.test(t('schedToggle')), t('schedToggle'));

  /* --- сверка с числами статей кластера (прежнее ядро) --- */
  radio('sumMode', 'sum');
  set('sum', 3000000); set('rate', 18); set('years', 20);
  set('early', 500000); set('earlyType', 'once');
  const sel = $('startAt');
  if (sel && sel.options.length > 2) { sel.selectedIndex = 2; sel.dispatchEvent(new Event('change', { bubbles: true })); } else bad.push('в списке дат нет 2-й даты');
  await wait(300);
  out.push('СВЕРКА со статьями: 3 000 000 ₽ / 18% / 20 лет / 500 000 ₽ в дату 2-го платежа');
  out.push('  А: срок=' + t('tShortenTerm') + '; платёж=' + t('tShortenPay') + '; переплата=' + t('tShortenInt') + '; экономия=' + t('tShortenSave'));
  out.push('  Б: срок=' + t('tRedTerm') + '; платёж=' + t('tRedPay') + '; трата=' + t('tRedFact') + '; экономия=' + t('tRedSave'));
  out.push('  статья ждёт: А 113 мес (=9 г 5 м) и 5 408 815 ₽; Б 240 мес (=20 г 0 м), платёж ≈38 579 ₽, экономия 1 345 056 ₽');
  assert('сверка А со статьёй: 113 мес и 5 408 815 ₽', t('tShortenTerm') === '9 г 5 м' && Math.abs(num('tShortenSave', 0) - 5408815) <= 10, t('tShortenTerm') + ' / ' + t('tShortenSave'));
  assert('сверка Б со статьёй: 240 мес и платёж ≈38 579 ₽', t('tRedTerm') === '20 г 0 м' && Math.abs(num('tRedPay', 0) - 38579) <= 50, t('tRedTerm') + ' / ' + t('tRedPay'));

  /* --- регресс: HTTP, CSS, восстановление из ссылки --- */
  const err = performance.getEntriesByType('resource').filter((e) => e.responseStatus && e.responseStatus >= 400);
  const foot = document.querySelectorAll('footer');
  const bundle = Array.from(document.querySelectorAll('link[rel="stylesheet"]')).filter((l) => (l.getAttribute('href') || '').indexOf('bundle.css') >= 0);
  assert('нет ответов HTTP ≥ 400', err.length === 0, err.length ? err.map((e) => e.name.split('/').pop() + '=' + e.responseStatus).join(', ') : '0');
  assert('один bundle.css и один подвал (нет двойных)', bundle.length === 1 && foot.length === 1, 'bundle.css=' + bundle.length + ', footer=' + foot.length);
  assert('все поля и кнопки найдены', bad.length === 0, bad.join('; '));
  out.push(fails === 0 ? 'ИТОГ: PASS (провалов 0)' : 'ИТОГ: FAIL (провалов ' + fails + ')');
  return out.join('\n');
})()
