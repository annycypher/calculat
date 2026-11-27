(async () => {
  const out = [];
  const log = (s) => out.push(String(s));
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const TA = () => document.getElementById('ocrText');
  const OUT = () => document.getElementById('output');
  const WRAP = () => document.getElementById('previewWrap');
  const HINT = () => document.getElementById('dlHint');

  function makeCanvas(lines, w, h, fs) {
    const c = document.createElement('canvas');
    c.width = w || 1000; c.height = h || 260;
    const x = c.getContext('2d');
    x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
    x.fillStyle = '#000'; x.font = (fs || 28) + 'px Arial';
    lines.forEach((t, i) => x.fillText(t, 20, 52 + i * 44));
    return c;
  }
  function toFile(canvas, name, type) {
    return new Promise((res) => canvas.toBlob((b) => res(new File([b], name, { type: type })), 'image/png'));
  }
  function setFiles(files) {
    const input = document.getElementById('files');
    const dt = new DataTransfer();
    files.forEach((f) => dt.items.add(f));
    window.__dt = dt;               // держим ссылку: собранный GC DataTransfer делает FileList невалидным
    input.files = dt.files;
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function setRadio(name, value) {
    const el = document.querySelector('input[name="' + name + '"][value="' + value + '"]');
    if (el) { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); }
  }
  function norm(s) { return String(s).toLowerCase().replace(/[^a-zа-яё0-9]+/gi, ' ').trim(); }
  function lev(a, b) {
    const m = a.length, n = b.length;
    let prev = [], cur = [];
    for (let j = 0; j <= n; j++) prev[j] = j;
    for (let i = 1; i <= m; i++) {
      cur[0] = i;
      for (let j = 1; j <= n; j++) {
        cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
      }
      const t = prev; prev = cur; cur = t;
    }
    return prev[n];
  }
  function acc(a, b) {
    const A = norm(a), B = norm(b);
    if (!A && !B) return 100;
    return Math.max(0, 100 * (1 - lev(A, B) / Math.max(A.length, B.length, 1)));
  }
  async function runOcr(maxMs) {
    const t0 = performance.now();
    document.getElementById('runBtn').click();
    const ta = TA(), wrap = WRAP();
    const steps = Math.ceil((maxMs || 180000) / 250);
    for (let i = 0; i < steps; i++) {
      if (!wrap.hidden && ta.value.trim()) break;
      if (/Ошибка/.test(OUT().textContent)) break;
      await sleep(250);
    }
    return Math.round(performance.now() - t0);
  }
  function netForOcr() {
    let bytes = 0; const names = [];
    performance.getEntriesByType('resource').forEach((e) => {
      if (/tesseract|traineddata/i.test(e.name)) { bytes += (e.transferSize || 0); names.push(e.name.replace(location.origin, '')); }
    });
    return { bytes: bytes, names: names };
  }
  function extRequests() {
    return performance.getEntriesByType('resource').map((e) => e.name)
      .filter((n) => n.indexOf(location.origin) !== 0 && n.indexOf('data:') !== 0 && n.indexOf('blob:') !== 0);
  }

  try {
    // критический путь: что загружено ДО первого клика (движка быть не должно)
    const atLoad = performance.getEntriesByType('resource').map((e) => e.name.replace(location.origin, ''))
      .filter((n) => n.indexOf('/js/') === 0 || n.indexOf('/libs/') === 0 || n.indexOf('.css') > -1);
    log('КРИТПУТЬ_до_клика=' + atLoad.join(' | '));
    log('КРИТПУТЬ_движок=' + (window.Tesseract ? 'ЗАГРУЖЕН(плохо)' : 'не загружен(ок)'));

    const SRC = [
      'Калькулятор НДС онлайн: 12 345,67 рублей',
      'Calculate VAT online — сумма 2000 USD',
      'Оплата по договору № 42 от 12.10.2026'
    ];

    setRadio('mode', 'image');
    setRadio('out', 'txt');
    document.getElementById('lang').value = 'rus+eng';
    setFiles([await toFile(makeCanvas(SRC), 'probe.png', 'image/png')]);

    const tA = await runOcr(240000);
    const gotA = TA().value.trim();
    log('A_изображение: время_мс=' + tA + ' точность_%=' + acc(SRC.join(' '), gotA).toFixed(1));
    log('A_итог_результата=' + OUT().textContent.trim().slice(0, 150));
    const n1 = netForOcr();
    log('A_трафик_OCR_МБ=' + (n1.bytes / 1048576).toFixed(2) + ' ресурсов=' + n1.names.length);
    log('A_ресурсы=' + n1.names.slice(0, 8).join(' | '));
    log('A_внешние_запросы=' + (extRequests().length ? extRequests().join(' | ') : 'нет'));
    log('A_текст=' + JSON.stringify(gotA.slice(0, 300)));

    const tB = await runOcr(240000);
    const gotB = TA().value.trim();
    log('B_повтор: время_мс=' + tB + ' точность_%=' + acc(SRC.join(' '), gotB).toFixed(1));

    // сценарий C — PDF с текстовым слоем: должен пройти без OCR, быстро
    const cjk = await import('/js/chunkload.js?v=8');
    await cjk.loadChunkedScript('/libs/jspdf.umd.min.js');
    const { jsPDF } = window.jspdf;
    const pdf1 = new jsPDF({ unit: 'pt', format: 'a4' });
    pdf1.setFontSize(14);
    pdf1.text('Invoice total 1234.56 USD date 2026-10-12', 48, 72);
    const textPdfFile = new File([pdf1.output('blob')], 'text-layer.pdf', { type: 'application/pdf' });
    setRadio('mode', 'pdf');
    setFiles([textPdfFile]);
    const tC = await runOcr(120000);
    log('C_PDF_текстовый_слой: время_мс=' + tC + ' текст=' + JSON.stringify(TA().value.trim().slice(0, 120)));
    log('C_итог_результата=' + OUT().textContent.trim().slice(0, 150));

    // сценарий D — PDF-скан (только картинка, без текстового слоя) → OCR
    const pdf2 = new jsPDF({ unit: 'pt', format: 'a4' });
    pdf2.addImage(makeCanvas(['Скан договора № 77', 'Итого к оплате 5000 рублей'], 900, 200, 30).toDataURL('image/png'), 'PNG', 48, 72, 500, 111);
    const scanPdfFile = new File([pdf2.output('blob')], 'scan.pdf', { type: 'application/pdf' });
    setFiles([scanPdfFile]);
    const tD = await runOcr(240000);
    log('D_PDF_скан_OCR: время_мс=' + tD + ' текст=' + JSON.stringify(TA().value.trim().slice(0, 160)));
    log('D_итог_результата=' + OUT().textContent.trim().slice(0, 150));

    // сценарий E — сборка файлов на скачивание: docx / pdf / txt
    async function clickDownload() {
      document.getElementById('downloadBtn').click();
      for (let i = 0; i < 160; i++) { if (/Сохранено|Ошибка|пуст/.test(HINT().textContent)) break; await sleep(250); }
      return HINT().textContent.trim();
    }
    setRadio('out', 'docx');
    log('E_docx=' + await clickDownload());
    setRadio('out', 'pdf');
    log('E_pdf=' + await clickDownload());
    setRadio('out', 'txt');
    log('E_txt=' + await clickDownload());


  } catch (e) {
    log('ИСКЛЮЧЕНИЕ=' + (e && e.message));
  }
  return out.join('\n');
})()
