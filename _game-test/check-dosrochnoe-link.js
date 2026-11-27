/* check-dosrochnoe-link.js — восстановление расчёта из шар-ссылки (задача B).
   Открывать страницу с параметрами:
   /calculators/finance/dosrochnoe/?m=pay&pay=24000&rate=12&years=15&early=6000&et=monthly&st=oldpay&d=2026-09-30&s=auto&gr=1
   Проверяем: поля подставлены, стратегия «плати по-старому» выбрана, график раскрыт.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url "<ссылка>" -JsFile _game-test\check-dosrochnoe-link.js */
(async () => {
  const out = [];
  const v = (id) => { const e = document.getElementById(id); return e ? e.value : '—'; };
  const t = (id) => { const e = document.getElementById(id); return e ? (e.textContent || '').trim().replace(/\s+/g, ' ') : '—'; };
  const st = document.querySelector('input[name=strategy]:checked');
  const mode = document.querySelector('input[name=sumMode]:checked');
  const rows = document.querySelectorAll('#schedBody tr').length;
  const open = document.getElementById('schedule');
  let fails = 0;
  const assert = (n, ok, i) => { out.push((ok ? 'OK   ' : 'FAIL ') + n + (i ? ' — ' + i : '')); if (!ok) fails++; };
  out.push('подставлено: pay=' + v('pay') + '; rate=' + v('rate') + '; years=' + v('years') + '; early=' + v('early') + '; et=' + v('earlyType') + '; mode=' + (mode ? mode.value : '—') + '; st=' + (st ? st.value : '—') + '; дата=' + v('issueDate'));
  out.push('остаток: ' + t('balHint'));
  out.push('А: срок=' + t('tShortenTerm') + '; экономия=' + t('tShortenSave') + ' | В: срок=' + t('tOldTerm') + '; платёж=' + t('tOldPay') + ' | Б: срок=' + t('tRedTerm'));
  assert('поля из ссылки подставлены', v('pay') === '24000' && v('rate') === '12' && v('years') === '15' && v('early') === '6000', v('pay') + '/' + v('rate') + '/' + v('years') + '/' + v('early'));
  assert('режим «знаю платёж» и тип досрочки «каждый месяц»', !!mode && mode.value === 'pay' && v('earlyType') === 'monthly', (mode ? mode.value : '—') + '/' + v('earlyType'));
  assert('стратегия «плати по-старому» выбрана', !!st && st.value === 'oldpay', st ? st.value : '—');
  assert('график раскрыт по gr=1', !!open && open.classList.contains('on') && rows > 0, 'строк=' + rows);
  assert('расчёт выполнен (сроки заполнены)', t('tShortenTerm') !== '—' && t('tOldTerm') !== '—' && t('tRedTerm') !== '—', t('tShortenTerm') + ' / ' + t('tOldTerm') + ' / ' + t('tRedTerm'));
  out.push(fails === 0 ? 'ИТОГ: PASS (провалов 0)' : 'ИТОГ: FAIL (провалов ' + fails + ')');
  return out.join('\n');
})()
