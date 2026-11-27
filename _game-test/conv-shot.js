/* Скриншот-стенд: наполняет список пятью файлами и возвращает «готово».
   Запуск: powershell -File _game-test\cdp-geom.ps1 -Url <адрес> -JsFile _game-test\conv-shot.js -Widths 1100 -Shot <png> */
(async () => {
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  for (let i = 0; i < 240 && !window.__icReady; i++) await wait(50);
  if (!window.__icReady) return 'FAIL нет __icReady';
  const fileEl = document.getElementById('file');
  const listEl = document.getElementById('list');
  if (!fileEl || !listEl) return 'FAIL нет file/list';

  const make = (w, h, mime, q) => new Promise((resolve) => {
    const cv = document.createElement('canvas');
    cv.width = w; cv.height = h;
    const cx = cv.getContext('2d');
    const g = cx.createLinearGradient(0, 0, w, h);
    g.addColorStop(0, '#2563eb'); g.addColorStop(1, '#f4a340');
    cx.fillStyle = g; cx.fillRect(0, 0, w, h);
    cx.fillStyle = 'rgba(255,255,255,.6)';
    for (let i = 0; i < 4; i++) {
      cx.beginPath(); cx.arc(60 + i * 90, 90 + (i % 2) * 70, 36, 0, Math.PI * 2); cx.fill();
    }
    cv.toBlob((b) => resolve(b), mime, q);
  });

  const files = [
    new File([await make(1200, 800, 'image/jpeg', 0.95)], 'fotografiya-s-morya.jpg', { type: 'image/jpeg' }),
    new File([await make(900, 900, 'image/png')], 'logotip-kompanii.png', { type: 'image/png' }),
    new File([await make(1400, 700, 'image/webp', 0.95)], 'banner-dlya-sajta.webp', { type: 'image/webp' }),
    new File([await make(1000, 750, 'image/jpeg', 0.95)], 'semejnoe-foto-2026.jpg', { type: 'image/jpeg' }),
    new File([new Uint8Array([1, 2, 3, 4, 5])], 'bityj-fajl.png', { type: 'image/png' }),
  ];
  const dt = new DataTransfer();
  for (const f of files) dt.items.add(f);
  fileEl.files = dt.files;
  fileEl.dispatchEvent(new Event('change'));

  for (let i = 0; i < 400; i++) {
    const rows = Array.from(listEl.children);
    if (rows.length === files.length &&
      rows.every((c) => c.classList.contains('is-done') || c.classList.contains('is-error'))) break;
    await wait(50);
  }
  const list = document.getElementById('list');
  if (list && list.scrollIntoView) list.scrollIntoView({ block: 'start' });
  await wait(300);
  return 'OK строк: ' + listEl.children.length;
})()
