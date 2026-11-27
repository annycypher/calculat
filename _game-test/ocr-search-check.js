(async () => {
  const out = [];
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  out.push('href=' + location.href);
  out.push('indexUrl=' + (Array.from(performance.getEntriesByType('resource')).map((e) => e.name).filter((n) => /search-index/.test(n))[0] || 'нет'));

  const res = document.getElementById('searchResults');
  const box = document.getElementById('searchBox');
  if (box) {
    box.value = 'ocr';
    box.dispatchEvent(new Event('input', { bubbles: true }));
  }
  for (let i = 0; i < 40; i++) { if (res && /<a /.test(res.innerHTML)) break; await sleep(150); }

  const links = res ? Array.from(res.querySelectorAll('a')).map((a) => a.getAttribute('href') + ' :: ' + a.textContent.trim().slice(0, 50)) : [];
  out.push('найдено=' + links.length);
  out.push('OCR_в_выдаче=' + (links.some((l) => l.indexOf('/converters/ocr/') === 0) ? 'ДА' : 'нет'));
  out.push('выдача=' + links.slice(0, 5).join(' | '));
  return out.join('\n');
})()

