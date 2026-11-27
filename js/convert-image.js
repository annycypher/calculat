// Сжатие изображений (до 30 шт) в браузере. Формат по умолчанию не меняется:
// JPG остаётся JPG, PNG — PNG, WEBP — WEBP. GIF и BMP браузер перекодировать не умеет,
// поэтому по умолчанию они выдаются без изменений (GIF сохраняет анимацию).
// Всё считается локально: ни один байт файлов не уходит по сети.
const $ = (id) => document.getElementById(id);
const drop = $('drop');
const fileEl = $('file');
const pickBtn = $('pickBtn');
const listEl = $('list');
const panel = $('panel');
const panCount = $('panCount');
const panSaved = $('panSaved');
const panPct = $('panPct');
const saveAllBtn = $('saveAll');
const clearBtn = $('clearBtn');
const chipsWrap = $('fmtChips');

const MAX = 30;
const QUALITY = 0.82;
const TARGETS = { jpg: 'image/jpeg', png: 'image/png', webp: 'image/webp' };
const EXT_MIME = {
  jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp',
  gif: 'image/gif', bmp: 'image/bmp', avif: 'image/avif', heic: 'image/heic',
};
const MIME_EXT = {
  'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp',
  'image/gif': 'gif', 'image/bmp': 'bmp', 'image/avif': 'avif',
};
const SUPPORT = {};
const items = [];
let dragDepth = 0;

function fmtSize(b) {
  if (b >= 1048576) return (b / 1048576).toFixed(1).replace('.', ',') + ' МБ';
  if (b >= 1024) return Math.round(b / 1024) + ' КБ';
  return b + ' Б';
}
function baseName(n) { const i = n.lastIndexOf('.'); return i > 0 ? n.slice(0, i) : n; }
function extOf(n) { const i = n.lastIndexOf('.'); return i > 0 ? n.slice(i + 1).toLowerCase() : ''; }
function esc(s) {
  return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
function mimeOf(file) {
  const t = (file.type || '').toLowerCase();
  if (t && t.indexOf('image/') === 0) return t;
  return EXT_MIME[extOf(file.name)] || '';
}
/* Браузер молча подменяет тип, который не умеет записывать (например, image/webp
   в старом Safari превращается в image/png). Проверяем один раз на canvas. */
function canEncode(mime) {
  if (!mime) return false;
  if (mime in SUPPORT) return SUPPORT[mime];
  let ok = false;
  try {
    const c = document.createElement('canvas');
    c.width = 1; c.height = 1;
    ok = c.toDataURL(mime).indexOf('data:' + mime) === 0;
  } catch (e) { ok = false; }
  SUPPORT[mime] = ok;
  return ok;
}
function labelFor(mime, fallbackExt) {
  return (MIME_EXT[mime] || fallbackExt || 'файл').toUpperCase();
}

/* Единый движок перекодирования: им пользуются и очередь, и hero-слайдер. */
function encodeImage(blob, mime) {
  return new Promise((resolve) => {
    const img = new Image();
    const url = URL.createObjectURL(blob);
    img.onload = () => {
      const w = img.naturalWidth, h = img.naturalHeight;
      const canvas = document.createElement('canvas');
      canvas.width = w; canvas.height = h;
      const ctx = canvas.getContext('2d');
      /* Альфа-канала нет только у JPEG — под него и заливаем белым. */
      if (mime === 'image/jpeg') {
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, w, h);
      }
      ctx.drawImage(img, 0, 0, w, h);
      canvas.toBlob((out) => { URL.revokeObjectURL(url); resolve(out); }, mime, QUALITY);
    };
    img.onerror = () => { URL.revokeObjectURL(url); resolve(null); };
    img.src = url;
  });
}

/* Выбранный формат: чипы вместо select. */
function currentMode() {
  const on = chipsWrap ? chipsWrap.querySelector('.ic-chip.is-on') : null;
  return on && on.dataset.fmt ? on.dataset.fmt : 'keep';
}

/* Что получится из файла: { mime, ext, passthrough, note } */
function targetFor(file) {
  const mode = currentMode();
  if (TARGETS[mode]) {
    const mime = TARGETS[mode];
    if (canEncode(mime)) return { mime: mime, ext: MIME_EXT[mime], passthrough: false, note: '' };
    return {
      mime: 'image/png', ext: 'png', passthrough: false,
      note: 'браузер не умеет сохранять ' + mode.toUpperCase() + ' — результат будет PNG',
    };
  }
  const src = mimeOf(file);
  if (!src || !canEncode(src)) {
    return { mime: src, ext: extOf(file.name) || MIME_EXT[src] || 'bin', passthrough: true, note: '' };
  }
  return { mime: src, ext: MIME_EXT[src], passthrough: false, note: '' };
}

/* Формат исходника → цвет плашки (и такой же цвет у кнопки скачивания результата). */
function fmtClass(ext) {
  const e = String(ext || '').toLowerCase();
  if (e === 'png') return 'is-png';
  if (e === 'jpg' || e === 'jpeg') return 'is-jpg';
  if (e === 'webp') return 'is-webp';
  return 'is-other';
}

/* Строка результата: миниатюра, имя с плашкой исходника, экономия, кнопка формата. */
function makeCard(item) {
  const card = document.createElement('article');
  card.className = 'ic-card is-wait';
  const srcExt = (extOf(item.file.name) || 'IMG').toUpperCase();
  card.innerHTML = `
    <div class="ic-card-thumb"><span class="ic-thumb-ph" aria-hidden="true">🖼️</span></div>
    <div class="ic-card-body">
      <div class="ic-name" title="${esc(item.file.name)}">${esc(item.file.name)}</div>
      <div class="ic-card-meta"><span class="ic-fmt ${fmtClass(srcExt)}">${esc(srcExt)}</span><span class="ic-size">${fmtSize(item.file.size)}</span></div>
    </div>
    <div class="ic-card-res"><span class="ic-save"></span><span class="ic-final"></span></div>
    <div class="ic-card-act"><span class="ic-spin" aria-hidden="true"></span><span class="ic-status">в очереди</span></div>`;
  return card;
}

function setBusy(card, text) {
  card.classList.remove('is-error', 'is-done');
  card.classList.add('is-busy');
  card.querySelector('.ic-card-res').innerHTML = '';
  card.querySelector('.ic-card-act').innerHTML =
    '<span class="ic-spin" aria-hidden="true"></span><span class="ic-status">' + esc(text) + '</span>';
}

function setError(card, text) {
  card.classList.remove('is-busy', 'is-done');
  card.classList.add('is-error');
  card.querySelector('.ic-card-res').innerHTML = '';
  card.querySelector('.ic-card-act').innerHTML = '<span class="ic-err">' + esc(text) + '</span>';
}

/* Кнопка скачивания: подложка цвета формата РЕЗУЛЬТАТА — при конвертации он отличается от исходника. */
function downloadBtn(item, url, ext, label) {
  const a = document.createElement('a');
  a.className = 'ic-dl ' + fmtClass(ext);
  a.href = url;
  a.download = baseName(item.file.name) + '_calc_doc.' + ext;
  a.setAttribute('aria-label', 'Скачать ' + label);
  a.innerHTML = '<span class="ic-dl-ic" aria-hidden="true">↓</span>' +
    '<span class="ic-dl-fmt">' + esc(label) + '</span>';
  return a;
}

function addFiles(fileList) {
  const arr = Array.from(fileList);
  for (const f of arr) {
    if (items.length >= MAX) break;
    if (!/^image\//i.test(f.type) && !EXT_MIME[extOf(f.name)]) continue;
    const item = { file: f, done: false, processing: false, outSize: 0, card: null, urls: [], failed: false };
    item.card = makeCard(item);
    listEl.appendChild(item.card);
    items.push(item);
  }
  if (items.length) updatePanel();
  processPending();
}

function processPending() {
  const pending = items.filter((x) => !x.done && !x.processing);
  if (!pending.length) return;
  let idx = 0;
  const worker = async () => {
    while (idx < pending.length) {
      const item = pending[idx++];
      item.processing = true;
      await processItem(item);
    }
  };
  const n = Math.min(3, pending.length);
  for (let k = 0; k < n; k++) worker();
}

function keepUrl(item, blob) {
  const url = URL.createObjectURL(blob);
  item.urls.push(url);
  return url;
}
function revokeAll(item) {
  for (const u of item.urls) URL.revokeObjectURL(u);
  item.urls.length = 0;
}

function processItem(item) {
  return new Promise((resolve) => {
    const file = item.file;
    const card = item.card;
    const thumb = card.querySelector('.ic-card-thumb');
    const srcExt = (extOf(file.name) || '').toUpperCase();
    const target = targetFor(file);
    setBusy(card, target.passthrough ? 'без изменений…' : 'Сжимаю…');
    /* Пояснения движка (passthrough, подмена формата) — в подсказку строки, чтобы список оставался компактным. */
    if (target.note) { card.dataset.note = target.note; card.title = target.note; }

    const deliver = (blob, ext, statusText) => {
      const url = keepUrl(item, blob);
      item.outSize = blob.size;
      item.done = true;
      item.processing = false;
      card.classList.remove('is-busy', 'is-wait');
      card.classList.add('is-done');
      const resLabel = String(ext || '').toUpperCase() || 'ФАЙЛ';
      thumb.innerHTML = '<img src="' + url + '" alt="" width="48" height="48" />';
      const p = savings(file.size, blob.size);
      card.querySelector('.ic-card-res').innerHTML =
        '<span class="ic-save">' + (p || '0%') + '</span>' +
        '<span class="ic-final">' + fmtSize(blob.size) + '</span>';
      const act = card.querySelector('.ic-card-act');
      act.innerHTML = '';
      act.appendChild(downloadBtn(item, url, ext, resLabel));
      card.dataset.note = statusText || '';
      if (statusText) card.title = statusText; else card.removeAttribute('title');
      updatePanel();
      resolve();
    };

    /* Формат, который браузер не пишет (GIF, BMP, AVIF): отдаём исходник байт-в-байт. */
    if (target.passthrough) {
      const hint = srcExt === 'GIF' ? 'без изменений, анимация цела' : 'браузер не перекодирует ' + srcExt;
      deliver(file, target.ext, hint);
      return;
    }

    encodeImage(file, target.mime).then((blob) => {
      if (!blob) {
        item.done = true;
        item.processing = false;
        item.failed = true;
        setError(card, 'Не изображение');
        updatePanel();
        resolve();
        return;
      }
      const actual = (blob.type || '').toLowerCase();
      const mismatch = actual && actual !== target.mime;
      let ext = MIME_EXT[actual] || target.ext;
      let status = mismatch
        ? 'браузер не умеет ' + labelFor(target.mime, target.ext) + ' — сохранено как ' + labelFor(actual, ext)
        : '';
      let out = blob;
      /* Перекодирование иногда делает файл тяжелее (типично для PNG без потерь).
         Тогда честнее отдать исходник — но только если формат НЕ меняли вручную. */
      if (actual === mimeOf(file) && blob.size >= file.size) {
        out = file;
        ext = extOf(file.name) || ext;
        status = 'уже оптимально — отдаём оригинал';
      }
      deliver(out, ext, status);
    });
  });
}

/* Пересжать очередь заново — например, после смены формата. */
function reprocessAll() {
  if (!items.length) return;
  for (const item of items) {
    revokeAll(item);
    item.done = false;
    item.processing = false;
    item.outSize = 0;
    item.failed = false;
    const card = item.card;
    card.classList.remove('is-busy', 'is-done', 'is-error');
    card.classList.add('is-wait');
    card.dataset.note = '';
    card.removeAttribute('title');
    card.querySelector('.ic-card-thumb').innerHTML = '<span class="ic-thumb-ph" aria-hidden="true">🖼️</span>';
    card.querySelector('.ic-card-res').innerHTML = '';
    card.querySelector('.ic-card-act').innerHTML =
      '<span class="ic-spin" aria-hidden="true"></span><span class="ic-status">в очереди</span>';
  }
  panel.hidden = true;
  document.body.classList.remove('ic-panel-on');
  processPending();
}

function savings(o, n) {
  if (o <= 0) return '';
  const p = Math.round((1 - n / o) * 100);
  return p > 0 ? '−' + p + '%' : '';
}

/* Шапка блока результатов: итог слева, кнопки справа. Не липкая — список живёт под ней. */
function updatePanel() {
  const done = items.filter((x) => x.done);
  const failed = items.filter((x) => x.failed).length;
  const totalIn = done.reduce((a, x) => a + x.file.size, 0);
  const totalOut = done.reduce((a, x) => a + x.outSize, 0);
  const saved = Math.max(0, totalIn - totalOut);
  if (!done.length && !failed) {
    panel.hidden = true;
    document.body.classList.remove('ic-panel-on');
    return;
  }
  panel.hidden = false;
  panCount.textContent = done.length;
  panSaved.textContent = fmtSize(saved);
  const pct = totalIn > 0 ? Math.round((saved / totalIn) * 100) : 0;
  panPct.textContent = pct > 0 ? '(−' + pct + '%)' : '';
  /* Во время прогона «Скачать все» кнопка заблокирована — обновление итога её не разблокирует. */
  saveAllBtn.disabled = downloading || !done.length;
}

/* «Скачать все»: последовательные скачивания, без библиотек и ZIP. Повторное нажатие
   во время прогона игнорируется, кнопка на это время заблокирована. */
let downloading = false;
function downloadAll() {
  if (downloading) return;
  const ready = items.filter((x) => x.done && x.urls.length);
  if (!ready.length) return;
  downloading = true;
  saveAllBtn.disabled = true;
  saveAllBtn.setAttribute('aria-busy', 'true');
  let i = 0;
  const finish = () => {
    downloading = false;
    saveAllBtn.removeAttribute('aria-busy');
    saveAllBtn.disabled = !items.some((x) => x.done && x.urls.length);
  };
  const next = () => {
    if (!downloading || i >= ready.length) { finish(); return; }
    const item = ready[i++];
    const a = item.card.querySelector('a[download]');
    if (a) a.click();
    setTimeout(next, 300);
  };
  next();
}

/* Чипы формата — одиночный выбор, radiogroup с клавиатурой. */
function selectChip(btn) {
  if (!chipsWrap || !btn) return;
  for (const c of chipsWrap.querySelectorAll('.ic-chip')) {
    const on = c === btn;
    c.classList.toggle('is-on', on);
    c.setAttribute('aria-checked', on ? 'true' : 'false');
    c.tabIndex = on ? 0 : -1;
  }
  reprocessAll();
}

if (chipsWrap) {
  chipsWrap.addEventListener('click', (e) => {
    const btn = e.target.closest('.ic-chip');
    if (btn) selectChip(btn);
  });
  chipsWrap.addEventListener('keydown', (e) => {
    const list = Array.from(chipsWrap.querySelectorAll('.ic-chip'));
    const cur = list.indexOf(document.activeElement);
    if (cur < 0) return;
    let next = cur;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = (cur + 1) % list.length;
    else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = (cur - 1 + list.length) % list.length;
    else if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); selectChip(list[cur]); return; }
    else return;
    e.preventDefault();
    list[next].focus();
    selectChip(list[next]);
  });
}

/* Зона загрузки: клик, клавиатура, перетаскивание со счётчиком вложенных событий. */
if (drop) {
  drop.addEventListener('click', () => fileEl.click());
  drop.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileEl.click(); }
  });
  drop.addEventListener('dragenter', (e) => { e.preventDefault(); dragDepth++; drop.classList.add('is-drag'); });
  drop.addEventListener('dragover', (e) => { e.preventDefault(); });
  drop.addEventListener('dragleave', () => {
    dragDepth = Math.max(0, dragDepth - 1);
    if (!dragDepth) drop.classList.remove('is-drag');
  });
  drop.addEventListener('drop', (e) => {
    e.preventDefault();
    dragDepth = 0;
    drop.classList.remove('is-drag');
    addFiles(e.dataTransfer.files);
  });
}
if (pickBtn) pickBtn.addEventListener('click', (e) => { e.stopPropagation(); fileEl.click(); });
if (fileEl) fileEl.addEventListener('change', () => { addFiles(fileEl.files); fileEl.value = ''; });
if (saveAllBtn) saveAllBtn.addEventListener('click', downloadAll);
if (clearBtn) clearBtn.addEventListener('click', () => {
  for (const item of items) revokeAll(item);
  items.length = 0;
  listEl.innerHTML = '';
  panel.hidden = true;
  document.body.classList.remove('ic-panel-on');
  /* Очистка во время прогона останавливает «Скачать все» и снимает блокировку. */
  downloading = false;
  saveAllBtn.removeAttribute('aria-busy');
  saveAllBtn.disabled = true;
});

/* Вставка из буфера: Ctrl+V с картинкой добавляет её в очередь. */
document.addEventListener('paste', (e) => {
  const dt = e.clipboardData;
  if (!dt) return;
  const files = Array.from(dt.files || []).filter((f) => /^image\//i.test(f.type));
  if (!files.length) return;
  e.preventDefault();
  addFiles(files);
});
['dragover', 'drop'].forEach((ev) => window.addEventListener(ev, (e) => e.preventDefault()));

/* Hero-слайдер «до/после»: «после» считается тем же движком, что и файлы пользователя.
   Сэмпл — тематическое изображение владельца (2:1, пересохранено в высоком качестве). */
const SAMPLES = [
  '/media/uploads/sample-compress-banner.jpg',
];
async function initCompare() {
  const wrap = $('icCompare');
  if (!wrap) return;
  const range = $('cmpRange');
  const beforeImg = $('cmpBefore');
  const afterImg = $('cmpAfter');
  const bBadge = $('cmpBadgeBefore');
  const aBadge = $('cmpBadgeAfter');
  const apply = (v) => { wrap.style.setProperty('--p', v + '%'); };
  apply(range && range.value ? range.value : 50);
  if (range) range.addEventListener('input', () => apply(range.value));

  const src = SAMPLES[Math.floor(Math.random() * SAMPLES.length)];
  beforeImg.src = src;
  afterImg.src = src;
  try {
    const res = await fetch(src, { cache: 'force-cache' });
    if (!res.ok) throw new Error('нет ответа');
    const blob = await res.blob();
    bBadge.textContent = 'ДО · ' + fmtSize(blob.size);
    const out = await encodeImage(blob, 'image/jpeg');
    if (!out) throw new Error('движок не отработал');
    aBadge.textContent = 'ПОСЛЕ · ' + fmtSize(out.size) + ' (' + (savings(blob.size, out.size) || '≈0%') + ')';
    afterImg.src = URL.createObjectURL(out);
  } catch (e) {
    /* Плашки остаются «…» — страница работает дальше. */
  }
}
initCompare();

window.__icReady = true;
