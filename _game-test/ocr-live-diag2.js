(async () => {
  const out = [];
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  window.__ocrLogs = [];
  try {
    const t0 = performance.now();
    const cjk = await import('/js/chunkload.js?v=8');
    await cjk.loadChunkedScript('/libs/tesseract/tesseract.min.js');
    out.push('движок_загружен_мс=' + Math.round(performance.now() - t0));

    window.__done = 'нет'; window.__err = ''; window.__w = null;
    (async () => {
      try {
        window.__w = await window.Tesseract.createWorker('rus+eng', 1, {
          workerPath: '/libs/tesseract/worker.min.js',
          corePath: '/libs/tesseract/core',
          langPath: '/libs/tesseract/lang',
          gzip: true,
          workerBlobURL: false,
          logger: (m) => window.__ocrLogs.push((m.status || '?') + ' ' + Math.round((m.progress || 0) * 100) + '%@' + Math.round(performance.now() - t0)),
          errorHandler: (e) => { window.__err = String(e); }
        });
        window.__done = 'ДА';
      } catch (e) { window.__done = 'ошибка'; window.__err = e && e.message; }
    })();

    for (let i = 0; i < 200; i++) { if (window.__done !== 'нет') break; await sleep(250); }
    out.push('createWorker=' + window.__done + ' | ошибка=' + window.__err);
    out.push('логи=' + window.__ocrLogs.join(' | ').slice(0, 1400));

    if (window.__w) {
      const c = document.createElement('canvas');
      c.width = 800; c.height = 120;
      const x = c.getContext('2d');
      x.fillStyle = '#fff'; x.fillRect(0, 0, 800, 120);
      x.fillStyle = '#000'; x.font = '28px Arial';
      x.fillText('Проверка 12345 rub', 20, 70);
      const t1 = performance.now();
      try {
        const r = await window.__w.recognize(c);
        out.push('recognize_мс=' + Math.round(performance.now() - t1));
        out.push('текст=' + JSON.stringify(((r.data && r.data.text) || '').trim().slice(0, 80)));
      } catch (e) { out.push('recognize ошибка=' + (e && e.message)); }
      try { await window.__w.terminate(); } catch (e) { /* уже закрыт */ }
    }
  } catch (e) {
    out.push('ИСКЛЮЧЕНИЕ=' + (e && e.message));
  }
  return out.join('\n');
})()
