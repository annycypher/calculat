// js/convert-ocr.js
// OCR — распознавание текста с изображений и PDF. Всё выполняется в браузере:
// pdf.js читает PDF (страницы с текстовым слоем — напрямую, сканы ренderятся и уходят в OCR),
// Tesseract.js распознаёт картинки, docx.mjs и jsPDF собирают файл для скачивания.
// Движок и языковые модели лежат локально (/libs/tesseract) и грузятся ТОЛЬКО по кнопке —
// тяжёлые библиотеки не участвуют в загрузке страницы.
import { loadChunkedScript, importChunked, chunkedBlobUrl } from '/js/chunkload.js?v=8';

const $ = (id) => document.getElementById(id);
const form        = $('ocrForm');
const fileEl      = $('files');
const langEl      = $('lang');
const runBtn      = $('runBtn');
const output      = $('output');
const previewWrap = $('previewWrap');
const textArea    = $('ocrText');
const dlBtn       = $('downloadBtn');
const dlHint      = $('dlHint');
const filesHint   = $('filesHint');

const TESS = '/libs/tesseract';
const OCR_THRESHOLD = 30;   // символов без пробелов, после которых страницу PDF считаем «текстовой»

let ocrPool = [];
let ocrPoolLang = null;

function setOut(html) { if (output) output.innerHTML = html; }
function step(html) { setOut('<p class="hint" style="margin:0">' + html + '</p>'); }
function esc(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
function radio(name) {
  const el = form && form.querySelector('input[name="' + name + '"]:checked');
  return el ? el.value : '';
}

/* ---------- ленивая загрузка движка OCR (локально, /libs/tesseract) ---------- */
async function ensureTesseract() {
  if (window.Tesseract) return;
  await loadChunkedScript(TESS + '/tesseract.min.js');
}

function createOcrWorker(lang, onLog) {
  return window.Tesseract.createWorker(lang, 1, {
    workerPath: TESS + '/worker.min.js',
    corePath: TESS + '/core',
    langPath: TESS + '/lang',
    gzip: true,
    workerBlobURL: false,
    logger: onLog,
    errorHandler: (e) => { console.warn('OCR worker:', e); }
  });
}

async function destroyPool() {
  for (const w of ocrPool) { try { await w.terminate(); } catch (e) { /* уже закрыт */ } }
  ocrPool = [];
  ocrPoolLang = null;
}

async function getPool(lang, size, onLog) {
  if (ocrPoolLang !== lang || ocrPool.length !== size) {
    await destroyPool();
    for (let i = 0; i < size; i++) ocrPool.push(await createOcrWorker(lang, onLog));
    ocrPoolLang = lang;
  }
}

// Предобработка: уменьшение до 2000 px по длинной стороне и оттенки серого —
// так OCR быстрее и точнее на шумных снимках (тот же приём, что в PDF→Word).
function prepForOcr(canvas) {
  const long = Math.max(canvas.width, canvas.height);
  const TARGET = 2000;
  const scale = long > TARGET ? TARGET / long : 1;
  const w = Math.max(1, Math.round(canvas.width * scale));
  const h = Math.max(1, Math.round(canvas.height * scale));
  const c = document.createElement('canvas');
  c.width = w; c.height = h;
  const ctx = c.getContext('2d');
  ctx.drawImage(canvas, 0, 0, w, h);
  const img = ctx.getImageData(0, 0, w, h);
  const d = img.data;
  for (let i = 0; i < d.length; i += 4) {
    const g = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
    d[i] = d[i + 1] = d[i + 2] = g;
  }
  ctx.putImageData(img, 0, 0);
  return c;
}

// Пул воркеров: распознаём несколько страниц параллельно (по числу ядер, максимум 4).
async function ocrCanvases(canvases, lang, onProgress, onLog) {
  if (!canvases.length) return [];
  await ensureTesseract();
  const size = Math.min(canvases.length, 4, (navigator.hardwareConcurrency || 2));
  await getPool(lang, size, onLog);
  const results = new Array(canvases.length);
  let cursor = 0, done = 0;
  const total = canvases.length;
  const loop = async (worker) => {
    for (;;) {
      const i = cursor++;
      if (i >= total) break;
      const ret = await worker.recognize(prepForOcr(canvases[i]));
      results[i] = String((ret && ret.data && ret.data.text) || '').trim();
      done++;
      if (onProgress) onProgress(done, total);
    }
  };
  await Promise.all(ocrPool.map(loop));
  return results;
}

/* ---------- PDF (pdf.js): текстовый слой напрямую, сканы — рендер в canvas ---------- */
async function ensurePdfjs() {
  if (typeof window.pdfjsLib === 'undefined') {
    await loadChunkedScript('/libs/pdf.min.js');
  }
  if (!window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
    window.pdfjsLib.GlobalWorkerOptions.workerSrc = await chunkedBlobUrl('/libs/pdf.worker.min.js');
  }
}

// Текст из текстового слоя: склеиваем элементы, не теряя пробелы и переносы строк.
function textFromContent(content) {
  let out = '';
  for (const it of content.items) {
    if (!it || typeof it.str !== 'string') continue;
    const s = it.str;
    if (!s) continue;
    if (out && !/\s$/.test(out) && !/^\s/.test(s)) out += ' ';
    out += s;
    if (it.hasEOL) out += '\n';
  }
  return out.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim();
}

async function renderPage(page) {
  const viewport = page.getViewport({ scale: 2 });
  const canvas = document.createElement('canvas');
  canvas.width = Math.floor(viewport.width);
  canvas.height = Math.floor(viewport.height);
  await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
  return canvas;
}

function fileToCanvas(file) {
  return new Promise((resolve, reject) => {
    const img = new Image();
    const url = URL.createObjectURL(file);
    img.onload = () => {
      const c = document.createElement('canvas');
      c.width = img.naturalWidth;
      c.height = img.naturalHeight;
      c.getContext('2d').drawImage(img, 0, 0);
      URL.revokeObjectURL(url);
      resolve(c);
    };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('не удалось прочитать изображение')); };
    img.src = url;
  });
}

/* ---------- основной сценарий ---------- */
function outName(fmt) {
  const d = new Date();
  const stamp = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  return 'ocr-' + stamp + '.' + (fmt === 'docx' ? 'docx' : (fmt === 'pdf' ? 'pdf' : 'txt'));
}

function syncMode() {
  if (!fileEl) return;
  const mode = radio('mode') || 'image';
  if (mode === 'pdf') {
    fileEl.setAttribute('accept', 'application/pdf,.pdf');
    if (filesHint) filesHint.textContent = 'Можно выбрать несколько PDF — страницы обрабатываются по порядку.';
  } else {
    fileEl.setAttribute('accept', 'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp');
    if (filesHint) filesHint.textContent = 'Можно выбрать несколько картинок сразу — текст распознаётся по порядку.';
  }
}

async function run() {
  const lang = (langEl && langEl.value) || 'rus+eng';
  const mode = radio('mode') || 'image';
  const files = Array.from((fileEl && fileEl.files) || []);
  if (!files.length) { step('Сначала выберите файл: изображение или PDF.'); return; }

  const firstIsPdf = /\.pdf$/i.test(files[0].name) || files[0].type === 'application/pdf';
  if (mode === 'pdf' && !firstIsPdf) { step('Выбран режим PDF, но файл не PDF. Смените тип входа или выберите PDF-файл.'); return; }
  if (mode === 'image' && firstIsPdf) { step('Выбран PDF — переключите тип входа на «PDF».'); return; }

  runBtn.disabled = true;
  previewWrap.hidden = true;
  try {
    const parts = [];
    const canvases = [];
    if (mode === 'pdf') {
      step('Загружаю библиотеку для разбора PDF… (первый раз дольше)');
      await ensurePdfjs();
    }
    for (let fi = 0; fi < files.length; fi++) {
      const f = files[fi];
      if (mode === 'pdf') {
        step('Читаю PDF «' + esc(f.name) + '»…');
        const buf = await f.arrayBuffer();
        const pdf = await window.pdfjsLib.getDocument({ data: buf }).promise;
        for (let p = 1; p <= pdf.numPages; p++) {
          const page = await pdf.getPage(p);
          const content = await page.getTextContent();
          const txt = textFromContent(content);
          const label = f.name + ' — стр. ' + p;
          if (txt.replace(/\s/g, '').length >= OCR_THRESHOLD) {
            parts.push({ label: label, text: txt, ocr: false });
          } else {
            const cvs = await renderPage(page);
            parts.push({ label: label, canvas: cvs, ocr: true });
            canvases.push(cvs);
          }
          step('«' + esc(f.name) + '»: страница ' + p + ' из ' + pdf.numPages + '…');
        }
      } else {
        step('Готовлю изображения: ' + (fi + 1) + ' из ' + files.length + '…');
        const cvs = await fileToCanvas(f);
        parts.push({ label: f.name, canvas: cvs, ocr: true });
        canvases.push(cvs);
      }
    }

    if (canvases.length) {
      step('Загружаю движок распознавания… (первый раз ~5–8 МБ, дальше из кэша)');
      const results = await ocrCanvases(canvases, lang, (done, total) => {
        step('Распознаю: ' + done + ' из ' + total + '…');
      }, (m) => {
        const s = (m && m.status) || '';
        if (/loading language|initializing/i.test(s)) step('Загружаю языковую модель…');
        else if (/loading tesseract core/i.test(s)) step('Загружаю движок распознавания…');
      });
      let k = 0;
      for (const part of parts) { if (part.ocr) { part.text = results[k++] || ''; delete part.canvas; } }
    }

    const multi = parts.length > 1;
    const text = parts.map((p) => (multi ? ('=== ' + p.label + ' ===\n' + (p.text || '')) : (p.text || '')))
      .join('\n\n').replace(/\n{3,}/g, '\n\n').trim();

    if (!text) { step('Текст не распознан. Проверьте, что на изображении есть печатный текст и выбран верный язык.'); return; }

    const ocrCount = parts.filter((p) => p.ocr).length;
    const textCount = parts.length - ocrCount;
    textArea.value = text;
    previewWrap.hidden = false;
    const note = [];
    if (textCount) note.push('страниц с текстовым слоем: ' + textCount);
    if (ocrCount) note.push('распознано движком: ' + ocrCount);
    setOut('✅ Готово. ' + note.join(', ') + '. Проверьте текст ниже — его можно исправить перед скачиванием.');
    textArea.focus();
  } catch (err) {
    setOut('<p class="hint" style="color:#c0392b;margin:0">Ошибка: ' + esc(err.message) + '</p>');
  } finally {
    runBtn.disabled = false;
  }
}

/* ---------- сборка и скачивание файла ---------- */
let pdfFontReady = false;

function bytesToBase64(bytes) {
  let bin = '';
  const chunk = 0x8000;
  for (let i = 0; i < bytes.length; i += chunk) {
    bin += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
  }
  return btoa(bin);
}

async function buildBlob(text, fmt) {
  if (fmt === 'txt') {
    return new Blob(['\ufeff' + text], { type: 'text/plain;charset=utf-8' });
  }
  if (fmt === 'docx') {
    const docx = await importChunked('/libs/docx.mjs');
    const { Document, Paragraph, TextRun, Packer } = docx;
    const children = text.split(/\r?\n/).map((line) => new Paragraph({ children: [new TextRun(line)] }));
    const doc = new Document({ sections: [{ children: children }] });
    return await Packer.toBlob(doc);
  }
  // PDF: jsPDF + встроенный PT Sans — без своего Unicode-шрифта кириллица не рисуется
  if (typeof window.jspdf === 'undefined') await loadChunkedScript('/libs/jspdf.umd.min.js');
  const { jsPDF } = window.jspdf;
  const pdf = new jsPDF({ unit: 'pt', format: 'a4' });
  if (!pdfFontReady) {
    const res = await fetch('/libs/fonts/pt-sans-regular.ttf');
    if (!res.ok) throw new Error('не загрузился шрифт для PDF');
    pdf.addFileToVFS('PTSans.ttf', bytesToBase64(new Uint8Array(await res.arrayBuffer())));
    pdf.addFont('PTSans.ttf', 'PTSans', 'normal');
    pdfFontReady = true;
  }
  pdf.setFont('PTSans');
  pdf.setFontSize(11);
  const margin = 48;
  const lineH = 15;
  const maxW = pdf.internal.pageSize.getWidth() - margin * 2;
  const maxY = pdf.internal.pageSize.getHeight() - margin;
  const lines = pdf.splitTextToSize(text, maxW);
  let y = margin + 12;
  for (let i = 0; i < lines.length; i++) {
    if (y > maxY) { pdf.addPage(); y = margin + 12; }
    pdf.text(lines[i], margin, y);
    y += lineH;
  }
  return pdf.output('blob');
}

async function download() {
  const text = ((textArea && textArea.value) || '').trim();
  if (!text) { if (dlHint) dlHint.textContent = 'Текст пуст — нечего скачивать.'; return; }
  const fmt = radio('out') || 'txt';
  dlBtn.disabled = true;
  if (dlHint) dlHint.textContent = 'Готовлю файл…';
  try {
    const blob = await buildBlob(text, fmt);
    const name = outName(fmt);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => { URL.revokeObjectURL(url); }, 60000);
    if (dlHint) dlHint.textContent = 'Сохранено: ' + name;
  } catch (err) {
    if (dlHint) dlHint.textContent = 'Ошибка: ' + err.message;
  } finally {
    dlBtn.disabled = false;
  }
}

/* ---------- привязка событий ---------- */
if (form) {
  form.addEventListener('submit', (e) => { e.preventDefault(); run(); });
  const modeInputs = form.querySelectorAll('input[name="mode"]');
  for (const el of modeInputs) el.addEventListener('change', syncMode);
  syncMode();
}
if (dlBtn) dlBtn.addEventListener('click', download);
['dragover', 'drop'].forEach((ev) => window.addEventListener(ev, (e) => e.preventDefault()));