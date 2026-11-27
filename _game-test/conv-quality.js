/* Эталон качества сжатия: три детерминированные картинки прогоняются через конвертер
   в режиме «Не менять». Размеры на выходе должны совпадать до и после правок вёрстки.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url <адрес> -JsFile _game-test\conv-quality.js */
(async () => {
  const lines = [];
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  for (let i = 0; i < 240 && !window.__icReady; i++) await wait(50);
  if (!window.__icReady) return 'FAIL страница не инициализировалась (window.__icReady)';

  const fileEl = document.getElementById('file');
  const listEl = document.getElementById('list');
  const chips = document.getElementById('fmtChips');
  if (!fileEl || !listEl || !chips) return 'FAIL нет file/list/fmtChips';

  const keep = chips.querySelector('.ic-chip[data-fmt="keep"]');
  if (keep && !keep.classList.contains('is-on')) keep.click();

  function draw(w, h, kind) {
    const cv = document.createElement('canvas');
    cv.width = w; cv.height = h;
    const cx = cv.getContext('2d');
    const g = cx.createLinearGradient(0, 0, w, h);
    g.addColorStop(0, kind === 'png' ? '#2563eb' : '#0d9488');
    g.addColorStop(1, kind === 'png' ? '#f4a340' : '#7c3aed');
    cx.fillStyle = g; cx.fillRect(0, 0, w, h);
    cx.fillStyle = 'rgba(255,255,255,.55)';
    for (let i = 0; i < 6; i++) {
      cx.beginPath();
      cx.arc(80 + i * 120, 120 + (i % 3) * 140, 60, 0, Math.PI * 2);
      cx.fill();
    }
    cx.fillStyle = 'rgba(12,16,32,.72)';
    cx.fillRect(40, h - 120, w - 80, 70);
    return cv;
  }

  const toBlob = (cv, mime, q) => new Promise((r) => cv.toBlob(r, mime, q));

  const jpg = await toBlob(draw(800, 600, 'jpg'), 'image/jpeg', 0.95);
  const png = await toBlob(draw(640, 480, 'png'), 'image/png');
  const webp = await toBlob(draw(900, 500, 'webp'), 'image/webp', 0.95);

  const files = [
    new File([jpg], 'q-800x600.jpg', { type: 'image/jpeg' }),
    new File([png], 'q-640x480.png', { type: 'image/png' }),
    new File([webp], 'q-900x500.webp', { type: 'image/webp' }),
  ];

  const dt = new DataTransfer();
  for (const f of files) dt.items.add(f);
  fileEl.files = dt.files;
  fileEl.dispatchEvent(new Event('change'));

  const rows = () => Array.from(listEl.children);
  const allDone = (n) => rows().length === n &&
    rows().every((c) => c.classList.contains('is-done') || c.classList.contains('is-error'));
  for (let i = 0; i < 400; i++) {
    if (allDone(3)) break;
    await wait(50);
  }
  if (!allDone(3)) return 'FAIL очередь не завершилась (' + rows().length + ' строк)';

  lines.push('строк: ' + rows().length);
  for (let i = 0; i < files.length; i++) {
    const row = rows()[i];
    const a = row.querySelector('a[download]');
    if (!a) {
      lines.push('FAIL ' + files[i].name + ': нет ссылки скачивания');
      continue;
    }
    const blob = await (await fetch(a.getAttribute('href'))).blob();
    lines.push([
      files[i].name,
      'вход ' + files[i].size + ' Б',
      'выход ' + blob.size + ' Б',
      blob.type,
      'download=' + a.getAttribute('download'),
    ].join(' | '));
  }
  return lines.join('\n');
})()
