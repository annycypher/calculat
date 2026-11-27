/* Проверка конвертера изображений (компактный список результатов) на стенде или живой странице.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url <адрес> -JsFile _game-test\check-image-convert.js
   Возвращает текстовый отчёт; слово FAIL в строке = проверка не прошла. */
(async () => {
  const lines = [];
  const fails = [];
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));

  function bmpBytes(w, h) {
    const row = Math.ceil(w * 3 / 4) * 4;
    const size = 54 + row * h;
    const b = new Uint8Array(size);
    const dv = new DataView(b.buffer);
    b[0] = 0x42; b[1] = 0x4d;
    dv.setUint32(2, size, true); dv.setUint32(10, 54, true);
    dv.setUint32(14, 40, true); dv.setInt32(18, w, true); dv.setInt32(22, h, true);
    dv.setUint16(26, 1, true); dv.setUint16(28, 24, true); dv.setUint32(34, row * h, true);
    for (let y = 0; y < h; y++) {
      for (let x = 0; x < w; x++) {
        const o = 54 + y * row + x * 3;
        b[o] = 40; b[o + 1] = 110; b[o + 2] = 210;
      }
    }
    return b;
  }

  for (let i = 0; i < 200 && !window.__icReady; i++) await wait(50);
  if (!window.__icReady) return 'FAIL стенд не инициализировался (window.__icReady)';

  const fileEl = document.getElementById('file');
  const listEl = document.getElementById('list');
  const chips = document.getElementById('fmtChips');
  const panel = document.getElementById('panel');
  const clearBtn = document.getElementById('clearBtn');
  const saveAll = document.getElementById('saveAll');
  const range = document.getElementById('cmpRange');
  if (!fileEl || !listEl || !chips || !panel) return 'FAIL нет основных элементов (file/list/fmtChips/panel)';

  const cv = document.createElement('canvas');
  cv.width = cv.height = 96;
  const cx = cv.getContext('2d');
  const gr = cx.createLinearGradient(0, 0, 96, 96);
  gr.addColorStop(0, '#6d5dfc'); gr.addColorStop(1, '#f4a340');
  cx.fillStyle = gr; cx.fillRect(0, 0, 96, 96);
  cx.fillStyle = 'rgba(255,255,255,.55)';
  cx.beginPath(); cx.arc(48, 48, 24, 0, Math.PI * 2); cx.fill();
  const toBlob = (mime, q) => new Promise((r) => cv.toBlob(r, mime, q));

  const gifB64 = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  const gifBlob = new Blob([Uint8Array.from(atob(gifB64), (c) => c.charCodeAt(0))], { type: 'image/gif' });
  const bmpBlob = new Blob([bmpBytes(8, 8)], { type: 'image/bmp' });

  const samples = [
    new File([await toBlob('image/jpeg', 0.95)], 'sample.jpg', { type: 'image/jpeg' }),
    new File([await toBlob('image/png')], 'sample.png', { type: 'image/png' }),
    new File([await toBlob('image/webp', 0.95)], 'sample.webp', { type: 'image/webp' }),
    new File([gifBlob], 'sample.gif', { type: 'image/gif' }),
    new File([bmpBlob], 'sample.bmp', { type: 'image/bmp' }),
  ];
  const inputSize = {};
  for (const f of samples) inputSize[f.name] = f.size;

  function push(files) {
    const dt = new DataTransfer();
    for (const f of files) dt.items.add(f);
    fileEl.files = dt.files;
    fileEl.dispatchEvent(new Event('change'));
  }

  function cardsReady(count) {
    const cards = Array.from(listEl.children);
    if (cards.length !== count) return false;
    return cards.every((c) => c.classList.contains('is-done') || c.classList.contains('is-error'));
  }

  async function waitCards(count) {
    for (let i = 0; i < 400; i++) {
      if (cardsReady(count)) return true;
      await wait(50);
    }
    return false;
  }

  function txt(el) {
    return el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
  }

  async function readCards() {
    const out = [];
    for (const c of Array.from(listEl.children)) {
      const a = c.querySelector('a[download]');
      const dl = c.querySelector('.ic-dl');
      const thumbBox = c.querySelector('.ic-card-thumb');
      const thumb = c.querySelector('.ic-card-thumb img');
      const fmt = c.querySelector('.ic-fmt');
      const rect = c.getBoundingClientRect();
      const tRect = thumbBox ? thumbBox.getBoundingClientRect() : { width: 0, height: 0 };
      const info = {
        name: txt(c.querySelector('.ic-name')),
        fmt: txt(fmt),
        fmtClass: fmt ? fmt.className : '',
        size: txt(c.querySelector('.ic-size')),
        save: txt(c.querySelector('.ic-save')),
        final: txt(c.querySelector('.ic-final')),
        dlLabel: dl ? dl.textContent.replace(/[^A-Za-z]/g, '') : '',
        dlClass: dl ? dl.className : '',
        download: a ? a.getAttribute('download') : '',
        thumbFit: thumbBox ? thumbBox.querySelector('img') ? getComputedStyle(thumbBox.querySelector('img')).objectFit : '' : '',
        hasThumb: !!thumb,
        height: Math.round(rect.height),
        thumbW: Math.round(tRect.width),
        thumbH: Math.round(tRect.height),
        nameNowrap: c.querySelector('.ic-name') ? getComputedStyle(c.querySelector('.ic-name')).whiteSpace : '',
        mime: '',
        bytes: 0,
        error: c.classList.contains('is-error'),
      };
      if (a) {
        const rb = await (await fetch(a.getAttribute('href'))).blob();
        info.mime = rb.type;
        info.bytes = rb.size;
      }
      out.push(info);
    }
    return out;
  }

  function check(ok, text) {
    if (!ok) fails.push(text);
    lines.push((ok ? 'OK   ' : 'FAIL ') + text);
  }

  const modeNow = () => {
    const on = chips.querySelector('.ic-chip.is-on');
    return on ? on.dataset.fmt : '';
  };
  const pickChip = (fmt) => {
    const btn = chips.querySelector('.ic-chip[data-fmt="' + fmt + '"]');
    if (btn) btn.click();
    return !!btn;
  };

  /* 1. Чипы: по умолчанию «не менять» */
  check(modeNow() === 'keep', 'чип по умолчанию = keep (сейчас "' + modeNow() + '")');
  check(chips.querySelectorAll('.ic-chip').length === 4, 'чипов формата 4');
  check(chips.querySelector('.ic-chip.is-on').getAttribute('aria-checked') === 'true', 'aria-checked у выбранного чипа');

  /* 2. Батч из 5 файлов: компактные строки вместо больших карточек */
  check(panel.hidden, 'до первого файла шапки итога нет');
  push(samples);
  check(await waitCards(5), '5 строк обработаны');
  let cards = await readCards();
  const byName = {};
  for (const c of cards) byName[c.name] = c;

  const expectKeep = [
    ['sample.jpg', 'image/jpeg', '.jpg', 'is-jpg'],
    ['sample.png', 'image/png', '.png', 'is-png'],
    ['sample.webp', 'image/webp', '.webp', 'is-webp'],
    ['sample.gif', 'image/gif', '.gif', 'is-other'],
    ['sample.bmp', 'image/bmp', '.bmp', 'is-other'],
  ];
  for (const t of expectKeep) {
    const name = t[0], mime = t[1], ext = t[2], cls = t[3];
    const c = byName[name];
    check(!!c, name + ': строка есть');
    if (!c) continue;
    check(c.mime === mime, name + ': формат сохранён (' + c.mime + ')');
    check(c.download.toLowerCase().indexOf(ext) === c.download.length - ext.length, name + ': имя оканчивается на ' + ext);
    check(c.fmt.toUpperCase().indexOf(ext.slice(1).toUpperCase()) === 0, name + ': плашка исходника «' + c.fmt + '»');
    check(c.fmtClass.indexOf(cls) >= 0, name + ': цвет плашки ' + cls);
    check(c.bytes <= inputSize[name], name + ': результат не тяжелее (' + c.bytes + ' ≤ ' + inputSize[name] + ')');
    check(/−?\d+%/.test(c.save), name + ': экономия в строке («' + c.save + '»)');
    check(!!c.final, name + ': размер после в строке («' + c.final + '»)');
    check(/\S/.test(c.size), name + ': размер до в строке («' + c.size + '»)');
  }
  const g = byName['sample.gif'];
  const b = byName['sample.bmp'];
  check(!!g && g.bytes === inputSize['sample.gif'], 'GIF: выдан байт-в-байт');
  check(!!b && b.bytes === inputSize['sample.bmp'], 'BMP: выдан байт-в-байт');

  /* 3. Геометрия строки: не больше 72 px, миниатюра 48, имя в одну строку */
  check(cards.every((c) => c.height >= 56 && c.height <= 72), 'высота строки 56–72 px (' + cards.map((c) => c.height).join(', ') + ')');
  check(cards.every((c) => c.thumbW === 48 && c.thumbH === 48), 'миниатюра 48×48 (' + cards.map((c) => c.thumbW).join(', ') + ')');
  check(cards.every((c) => c.hasThumb && c.thumbFit === 'cover'), 'миниатюра — картинка с object-fit: cover');
  check(cards.every((c) => c.nameNowrap === 'nowrap'), 'имя файла в одну строку с …');
  check(cards.every((c) => c.dlLabel.length > 0), 'у каждой строки кнопка с подписью формата (' + cards.map((c) => c.dlLabel).join(', ') + ')');
  check(!document.body.classList.contains('ic-panel-on'), 'класс ic-panel-on больше не вешается на body');

  /* 4. Шапка блока: не липкая, стоит над списком, итог растёт */
  check(!panel.hidden, 'шапка итога показана');
  check(getComputedStyle(panel).position !== 'fixed', 'шапка не липкая (position = ' + getComputedStyle(panel).position + ')');
  const barRect = panel.getBoundingClientRect();
  const listRect = listEl.getBoundingClientRect();
  check(barRect.bottom <= listRect.top + 1, 'шапка стоит над списком');
  check(txt(panel).indexOf('Готово: 5') === 0, 'в шапке «Готово: 5 файлов» («' + txt(panel) + '»)');
  check(txt(panel).indexOf('сэкономлено') > 0 && txt(panel).indexOf('%') > 0, 'в шапке есть «сэкономлено … (−%)»');
  check(saveAll.getAttribute('aria-label') === 'Скачать все файлы', 'aria-label у кнопки «Скачать все»');
  check(getComputedStyle(saveAll).backgroundColor === 'rgb(255, 255, 255)', 'кнопка «Скачать все» на белой подложке');
  check(getComputedStyle(panel).backgroundColor === 'rgb(124, 58, 237)', 'подложка шапки — #7c3aed');
  check(document.documentElement.scrollWidth <= window.innerWidth + 1, 'страница не растягивается по горизонтали');

  /* 5. Конвертация PNG → JPG: плашка исходника и подпись кнопки различаются */
  check(pickChip('jpg'), 'чип JPG нажимается');
  check(await waitCards(5), 'после чипа JPG очередь пересобрана');
  cards = await readCards();
  const png = cards.filter((c) => c.name === 'sample.png')[0];
  check(cards.every((c) => c.mime === 'image/jpeg' && /\.jpg$/i.test(c.download)),
    'JPG: все 5 файлов стали jpg (' + cards.map((c) => c.mime).join(', ') + ')');
  check(!!png && png.fmt === 'PNG' && png.fmtClass.indexOf('is-png') >= 0, 'плашка исходника осталась PNG');
  check(!!png && png.dlLabel === 'JPG' && png.dlClass.indexOf('is-jpg') >= 0, 'кнопка подписана JPG и перекрашена (is-jpg)');

  /* 6. WEBP */
  check(pickChip('webp'), 'чип WEBP нажимается');
  check(await waitCards(5), 'после чипа WEBP очередь пересобрана');
  cards = await readCards();
  check(cards.every((c) => c.mime === 'image/webp' && /\.webp$/i.test(c.download)),
    'WEBP: все 5 файлов стали webp');
  check(pickChip('keep'), 'возврат к чипу «Не менять»');
  check(await waitCards(5), 'после возврата очередь пересобрана');

  /* 7. Вставка из буфера */
  const before = listEl.children.length;
  const pasteDt = new DataTransfer();
  pasteDt.items.add(new File([await toBlob('image/png')], 'paste.png', { type: 'image/png' }));
  const ev = new ClipboardEvent('paste', { clipboardData: pasteDt, bubbles: true, cancelable: true });
  if (!ev.clipboardData || !ev.clipboardData.files.length) {
    Object.defineProperty(ev, 'clipboardData', { value: pasteDt });
  }
  document.dispatchEvent(ev);
  check(listEl.children.length === before + 1, 'Ctrl+V: строка добавилась (' + listEl.children.length + ')');
  check(await waitCards(before + 1), 'вставленный файл обработан');

  /* 8. Битый файл — ошибка в своей строке, остальные живут */
  const badCount = listEl.children.length + 1;
  push([new File([new Uint8Array([1, 2, 3, 4, 5])], 'broken.png', { type: 'image/png' })]);
  check(await waitCards(badCount), 'битый файл довёл очередь до конца');
  const last = listEl.children[listEl.children.length - 1];
  check(last.classList.contains('is-error'), 'битый файл помечен ошибкой в своей строке');
  check(!!last.querySelector('.ic-err'), 'в строке ошибки видна красная плашка');
  check(last.getBoundingClientRect().height <= 72, 'строка с ошибкой тоже не выше 72 px');
  check(listEl.querySelectorAll('.ic-card.is-done').length >= 6, 'остальные строки при этом готовы');

  /* 9. «Скачать все»: блокировка на время прогона */
  let clicks = 0;
  const origClick = HTMLAnchorElement.prototype.click;
  HTMLAnchorElement.prototype.click = function () { clicks++; };
  saveAll.click();
  check(saveAll.disabled === true, '«Скачать все» блокируется на время прогона');
  check(saveAll.getAttribute('aria-busy') === 'true', 'на время прогона aria-busy="true"');
  saveAll.click();
  await wait(1200);
  check(saveAll.disabled === true, 'повторное нажатие не разблокирует кнопку');
  await wait(2400);
  HTMLAnchorElement.prototype.click = origClick;
  check(saveAll.disabled === false, 'после прогона кнопка снова активна');
  check(saveAll.getAttribute('aria-busy') === null, 'aria-busy снят после прогона');
  check(clicks >= 6, '«Скачать все» инициировал скачивания (' + clicks + ')');

  /* 10. Очистка: дважды подряд */
  clearBtn.click();
  await wait(150);
  check(listEl.children.length === 0, '«Очистить» убрала строки');
  check(panel.hidden, 'шапка скрыта после очистки');
  push(samples);
  check(await waitCards(5), 'повторный батч после очистки обработан');
  clearBtn.click();
  await wait(150);
  check(listEl.children.length === 0 && panel.hidden, 'вторая очистка подряд тоже чистая');

  /* 11. Hero-слайдер */
  const bBadge = document.getElementById('cmpBadgeBefore');
  const aBadge = document.getElementById('cmpBadgeAfter');
  await wait(1200);
  const bText = bBadge ? bBadge.textContent : '';
  const aText = aBadge ? aBadge.textContent : '';
  check(/\d/.test(bText), 'слайдер: «ДО» с числом (' + bText + ')');
  check(/\d/.test(aText) && aText.indexOf('%') > 0, 'слайдер: «ПОСЛЕ» с числом и процентом (' + aText + ')');
  if (range) {
    range.value = 80;
    range.dispatchEvent(new Event('input'));
    const p = document.getElementById('icCompare').style.getPropertyValue('--p');
    check(p === '80%', 'ползунок меняет положение разделителя (--p = ' + p + ')');
  } else {
    check(false, 'слайдер: input[type=range] не найден');
  }

  /* 12. Батч из 30 файлов: компактно, с внутренней прокруткой */
  const many = [];
  for (let i = 0; i < 30; i++) {
    const src = samples[i % samples.length];
    many.push(new File([src], 'batch-' + (i + 1) + '.' + src.name.split('.').pop(), { type: src.type }));
  }
  push(many);
  check(await waitCards(30), 'батч из 30 файлов обработан');
  check(document.getElementById('panCount').textContent.trim() === '30', 'в шапке «Готово: 30»');
  check(document.getElementById('saveAll').disabled === false, '«Скачать все» активна при 30 файлах');
  cards = await readCards();
  check(cards.every((c) => c.height <= 72), '30 строк — все не выше 72 px');
  check(listEl.scrollHeight > listEl.clientHeight + 10, 'при 30 строках список прокручивается внутри');
  const listH = listEl.getBoundingClientRect().height;
  check(listH <= Math.min(window.innerHeight * 0.6, 576) + 2, 'высота списка ≤ min(60vh, 576) (' + Math.round(listH) + ')');
  check(document.documentElement.scrollWidth <= window.innerWidth + 1, '30 файлов не растянули страницу по горизонтали');
  clearBtn.click();
  await wait(200);
  check(listEl.children.length === 0, 'после 30 файлов «Очистить» всё убрала');

  lines.push('');
  lines.push(fails.length ? 'ИТОГ: провалов ' + fails.length : 'ИТОГ: все проверки пройдены');
  return lines.join('\n');
})()

