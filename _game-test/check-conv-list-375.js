/* Проверка компактного списка на мобильном 375px.
   Запуск: powershell -File _game-test\cdp-geom.ps1 -Url <адрес> -JsFile _game-test\check-conv-list-375.js -Widths 375 -Height 812 -Mobile */
(async () => {
  const lines = [];
  const fails = [];
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  const check = (ok, text) => {
    if (!ok) fails.push(text);
    lines.push((ok ? 'OK   ' : 'FAIL ') + text);
  };

  for (let i = 0; i < 240 && !window.__icReady; i++) await wait(50);
  if (!window.__icReady) return 'FAIL страница не инициализировалась (window.__icReady)';

  const fileEl = document.getElementById('file');
  const listEl = document.getElementById('list');
  const panel = document.getElementById('panel');
  if (!fileEl || !listEl || !panel) return 'FAIL нет file/list/panel';

  const cv = document.createElement('canvas');
  cv.width = 1600; cv.height = 900;
  const cx = cv.getContext('2d');
  const g = cx.createLinearGradient(0, 0, 1600, 900);
  g.addColorStop(0, '#2563eb'); g.addColorStop(1, '#f4a340');
  cx.fillStyle = g; cx.fillRect(0, 0, 1600, 900);
  cx.fillStyle = 'rgba(255,255,255,.6)';
  for (let i = 0; i < 5; i++) {
    cx.beginPath(); cx.arc(200 + i * 300, 450, 120, 0, Math.PI * 2); cx.fill();
  }
  const blob = await new Promise((r) => cv.toBlob(r, 'image/jpeg', 0.95));
  const longName = 'очень-длинное-имя-файла-которое-точно-не-поместится-в-строку-на-телефоне.jpg';

  const files = [];
  for (let i = 0; i < 9; i++) {
    files.push(new File([blob], i === 0 ? longName : 'photo-' + (i + 1) + '.jpg', { type: 'image/jpeg' }));
  }
  const dt = new DataTransfer();
  for (const f of files) dt.items.add(f);
  fileEl.files = dt.files;
  fileEl.dispatchEvent(new Event('change'));

  const done = () => listEl.children.length === files.length &&
    Array.from(listEl.children).every((c) => c.classList.contains('is-done') || c.classList.contains('is-error'));
  for (let i = 0; i < 500; i++) {
    if (done()) break;
    await wait(50);
  }
  check(done(), '9 строк обработаны');

  const rows = Array.from(listEl.children);
  const first = rows[0];
  const thumb = first.querySelector('.ic-card-thumb').getBoundingClientRect();
  const dl = first.querySelector('.ic-dl').getBoundingClientRect();
  const nameEl = first.querySelector('.ic-name');
  const vw = window.innerWidth;

  check(vw === 375, 'вьюпорт 375 px (сейчас ' + vw + ')');
  check(document.documentElement.scrollWidth <= vw + 1,
    'нет горизонтального скролла (scrollWidth ' + document.documentElement.scrollWidth + ')');
  check(rows.every((r) => r.getBoundingClientRect().height <= 72),
    'строки не выше 72 px (' + rows.slice(0, 3).map((r) => Math.round(r.getBoundingClientRect().height)).join(', ') + ')');
  check(Math.round(thumb.width) === 40 && Math.round(thumb.height) === 40,
    'миниатюра на мобильном 40×40 (' + Math.round(thumb.width) + '×' + Math.round(thumb.height) + ')');
  check(dl.right <= vw + 1, 'кнопка скачивания внутри экрана (right ' + Math.round(dl.right) + ')');
  check(dl.width <= 96, 'кнопка компактная (ширина ' + Math.round(dl.width) + ' px)');
  check(getComputedStyle(nameEl).whiteSpace === 'nowrap', 'имя в одну строку (nowrap)');
  check(nameEl.scrollWidth > nameEl.clientWidth || nameEl.getBoundingClientRect().width < vw / 2,
    'длинное имя обрезается, а не ломает строку');
  check(rows.every((r) => r.getBoundingClientRect().width <= vw), 'строки не шире экрана');
  check(listEl.scrollHeight > listEl.clientHeight + 5, '9 строк прокручиваются внутри списка');
  check(!panel.hidden && panel.getBoundingClientRect().width <= vw + 1, 'шапка итога вписалась в экран');
  const bar = panel.getBoundingClientRect();
  check(bar.bottom <= listEl.getBoundingClientRect().top + 1, 'шапка над списком и на мобильном');

  lines.push('');
  lines.push(fails.length ? 'ИТОГ: провалов ' + fails.length : 'ИТОГ: все проверки пройдены');
  return lines.join('\n');
})()
