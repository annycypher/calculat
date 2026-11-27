(async () => {
  const out = [];
  const log = (s) => out.push(String(s));
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const el = (id) => document.getElementById(id);

  function makeCanvas(lines) {
    const c = document.createElement('canvas');
    c.width = 1000; c.height = 200;
    const x = c.getContext('2d');
    x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
    x.fillStyle = '#000'; x.font = '28px Arial';
    lines.forEach((t, i) => x.fillText(t, 20, 52 + i * 44));
    return c;
  }
  function toFile(canvas, name, type) {
    return new Promise((res) => canvas.toBlob((b) => res(new File([b], name, { type: type })), 'image/png'));
  }
  function setFiles(files) {
    const input = el('files');
    const dt = new DataTransfer();
    files.forEach((f) => dt.items.add(f));
    window.__dt = dt;
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function setRadio(name, value) {
    const r = document.querySelector('input[name="' + name + '"][value="' + value + '"]');
    if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
  }
  function norm(s) { return String(s).toLowerCase().replace(/[^a-zа-яё0-9]+/gi, ' ').trim(); }
  function lev(a, b) {
    const m = a.length, n = b.length;
    let prev = [], cur = [];
    for (let j = 0; j <= n; j++) prev[j] = j;
    for (let i = 1; i <= m; i++) {
      cur[0] = i;
      for (let j = 1; j <= n; j++) cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
      const t = prev; prev = cur; cur = t;
    }
    return prev[n];
  }
  function acc(a, b) { const A = norm(a), B = norm(b); if (!A && !B) return 100; return Math.max(0, 100 * (1 - lev(A, B) / Math.max(A.length, B.length, 1))); }

  try {
    const atLoad = performance.getEntriesByType('resource').map((e) => e.name.replace(location.origin, ''))
      .filter((n) => n.indexOf('/js/') === 0 || n.indexOf('/libs/') === 0);
    log('критпуть=' + atLoad.join(' | '));
    log('движок_до_клика=' + (window.Tesseract ? 'ЗАГРУЖЕН(плохо)' : 'нет(ок)'));

    const SRC = ['Калькулятор НДС онлайн: 12 345,67 рублей', 'Calculate VAT online — сумма 2000 USD'];
    setRadio('mode', 'image');
    setRadio('out', 'txt');
    el('lang').value = 'rus+eng';
    setFiles([await toFile(makeCanvas(SRC), 'probe.png', 'image/png')]);

    const t0 = performance.now();
    el('runBtn').click();
    const ta = el('ocrText'), wrap = el('previewWrap');
    for (let i = 0; i < 240; i++) {
      if (!wrap.hidden && ta.value.trim()) break;
      if (/Ошибка/.test(el('output').textContent)) break;
      await sleep(250);
    }
    log('промежуточный_статус=' + el('output').textContent.trim().slice(0, 220));
    log('превью_открыто=' + (!wrap.hidden));
    log('текста_в_поле=' + ta.value.trim().length);
    log('OCR_мс=' + Math.round(performance.now() - t0));
    log('итог=' + el('output').textContent.trim().slice(0, 130));
    log('точность_%=' + acc(SRC.join(' '), ta.value.trim()).toFixed(1));
    log('текст=' + JSON.stringify(ta.value.trim().slice(0, 200)));

    const t1 = performance.now();
    el('downloadBtn').click();
    const hint = el('dlHint');
    for (let i = 0; i < 240; i++) { if (/Сохранено|Ошибка/.test(hint.textContent)) break; await sleep(250); }
    log('скачивание_txt_мс=' + Math.round(performance.now() - t1) + ' → ' + hint.textContent.trim());

    const ext = performance.getEntriesByType('resource').map((e) => e.name)
      .filter((n) => n.indexOf(location.origin) !== 0 && n.indexOf('data:') !== 0 && n.indexOf('blob:') !== 0);
    log('внешние_запросы=' + (ext.length ? ext.map((n) => n.split('/')[2]).join(' | ') : 'нет'));
  } catch (e) {
    log('ИСКЛЮЧЕНИЕ=' + (e && e.message));
  }
  return out.join('\n');
})()
