/* _diag-dosrochnoe-link.js — служебная диагностика (не тест): донеслась ли шар-ссылка до страницы
   и успел ли выполниться модуль расчёта. Печатает адрес, поля, состояние радио и признак работы модуля
   (тумблер графика до запуска содержит заготовку «(выбранная стратегия)»).
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url "<ссылка>" -JsFile _game-test\_diag-dosrochnoe-link.js */
(async () => {
  const v = (id) => { const e = document.getElementById(id); return e ? e.value : '—'; };
  const t = (id) => { const e = document.getElementById(id); return e ? (e.textContent || '').trim() : '—'; };
  const mode = document.querySelector('input[name=sumMode]:checked');
  const st = document.querySelector('input[name=strategy]:checked');
  return [
    'location.href=' + location.href,
    'location.search=' + JSON.stringify(location.search),
    'поля: pay=' + v('pay') + '; rate=' + v('rate') + '; years=' + v('years') + '; early=' + v('early') + '; et=' + v('earlyType') + '; sum=' + v('sum'),
    'радио: mode=' + (mode ? mode.value : '—') + '; strategy=' + (st ? st.value : '—'),
    'модуль запущен? тумблер=' + t('schedToggle'),
    'подсказка=' + t('balHint'),
    'А срок=' + t('tShortenTerm') + ' (для юнит-контроля: при 24 000 ₽ ждём 9 г 2 м, при дефолте 16 г 8 м)',
    'опций в списке дат=' + (document.getElementById('startAt') ? document.getElementById('startAt').options.length : '—'),
    'строк в графике=' + document.querySelectorAll('#schedBody tr').length
  ].join('\n');
})()
