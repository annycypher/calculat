// js/home.js — интерактив главной страницы (тёмный дизайн из design-reference.html).
// Содержит: мобильное меню, свет за курсором, reveal-анимации, tilt-наклон,
// toast, демо-инструменты (ипотека, QR на локальной библиотеке, сжатие) и подсказки в tooltip.
// Счётчики статистики — настоящие: визит учитывает js/ui.js, числа приходят
// с /api/stats.php, анимация запускается при появлении блока в вьюпорте.
  // Загрузчик подключается ДИНАМИЧЕСКИ: даже если /js/chunkload.js недоступен,
  // модуль выполнится и остальная логика страницы (показ контента и т.д.) не сломается.
  window.__qrLibReady = (function () {
    var p = null;
    return function () {
      if (typeof window.qrcode === 'function') return Promise.resolve(true);
      if (!p) p = import('/js/chunkload.js?v=8')
        .then(function (m) { return m.loadChunkedScript('/libs/qrcode-generator.js'); })
        .then(function () { return typeof window.qrcode === 'function'; })
        .catch(function () { return false; });
      return p;
    };
  })();

(function(){
  'use strict';
  const $ = id => document.getElementById(id);

  /* Появление при скролле */
  const io = new IntersectionObserver(es => es.forEach(e => {
    if(e.isIntersecting){ e.target.classList.add('vis'); io.unobserve(e.target); }
  }), {threshold:.12});
  document.querySelectorAll('.reveal').forEach(el => io.observe(el));
  window.__homeReady = true;

  /* Хедер + кнопка наверх */
  const header = $('header'), toTop = $('toTop');
  addEventListener('scroll', () => {
    if (header) header.classList.toggle('scrolled', scrollY > 30);
    if (toTop) toTop.classList.toggle('show', scrollY > 600);
  }, {passive:true});
  if (toTop) toTop.addEventListener('click', () => scrollTo({top:0, behavior:'smooth'}));

  /* Мобильное меню — теперь общее для всех страниц: js/ui.js → initNav() */

  /* Свет за курсором */
  const light = document.querySelector('.cursor-light');
  let lx=0, ly=0, tick=false;
  addEventListener('mousemove', e => {
    lx=e.clientX; ly=e.clientY;
    if(!tick){ tick=true; requestAnimationFrame(() => {
      light.style.setProperty('--mx', lx+'px');
      light.style.setProperty('--my', ly+'px');
      tick=false;
    });}
  }, {passive:true});


  /* Toast */
  const toast = $('toast'); let tTimer;
  function showToast(msg){
    $('toastMsg').textContent = msg;
    toast.classList.add('show');
    clearTimeout(tTimer);
    tTimer = setTimeout(() => toast.classList.remove('show'), 2200);
  }

  /* Tilt-наклон стекла за курсором */
  function bindTilt(el, max){
    /* Раньше прямоугольник элемента читался на каждое движение мыши — браузер пересчитывал вёрстку
       (Lighthouse: «принудительная компоновка»). Теперь читаем один раз при наведении,
       а наклон применяем раз в кадр через requestAnimationFrame. */
    let r = null, queued = false, last = null;
    const apply = () => {
      queued = false;
      if (!r || !last) { return; }
      const x = (last.x - r.left) / r.width - .5;
      const y = (last.y - r.top) / r.height - .5;
      el.style.transform = `translateY(-4px) rotateY(${x*max}deg) rotateX(${-y*max}deg)`;
    };
    el.addEventListener('mouseenter', () => { r = el.getBoundingClientRect(); });
    el.addEventListener('mousemove', e => {
      if (!r) { r = el.getBoundingClientRect(); }
      last = { x: e.clientX, y: e.clientY };
      if (!queued) { queued = true; requestAnimationFrame(apply); }
    });
    el.addEventListener('mouseleave', () => {
      r = null;
      el.style.transition = 'transform .5s cubic-bezier(.2,.7,.3,1)';
      el.style.transform = '';
      setTimeout(() => el.style.transition = '', 500);
    });
  }
  document.querySelectorAll('.tilt').forEach(c => bindTilt(c, 5));

  const fmt = n => n.toLocaleString('ru-RU') + ' ₽';

  /* ---------- 1. Ипотека (аннуитет) ---------- */
  const mSum=$('mSum'), mRate=$('mRate'), mTerm=$('mTerm'), mPay=$('mPay'), mInt=$('mInt');

  function calcMortgage(){
    const S = +mSum.value.replace(/\D/g,'') || 0;
    const rate = parseFloat(mRate.value.replace(',','.')) || 0;
    const years = +mTerm.value.replace(/\D/g,'') || 0;
    if(!S || !rate || !years){ mPay.textContent='—'; mInt.textContent='—'; return null; }
    const i = rate/100/12, n = Math.round(years*12);
    const pay = S * i * Math.pow(1+i,n) / (Math.pow(1+i,n)-1);
    const interest = pay*n - S;
    mPay.textContent = fmt(Math.round(pay));
    mInt.textContent = fmt(Math.round(interest));
    return {S, rate, years, pay:Math.round(pay), interest:Math.round(interest)};
  }
  [mSum, mRate, mTerm].forEach(el => el.addEventListener('input', calcMortgage));
  mSum.addEventListener('input', () => {
    const d = mSum.value.replace(/\D/g,'').slice(0,12);
    mSum.value = d ? (+d).toLocaleString('ru-RU') : '';
  });
  $('mReset').addEventListener('click', () => {
    mSum.value = mRate.value = mTerm.value = '';
    mPay.textContent = mInt.textContent = '—';
    mSum.focus();
  });
  $('mCopy').addEventListener('click', () => {
    const r = calcMortgage();
    if(!r){ showToast('Заполните сумму, ставку и срок'); return; }
    const text = `Ипотека: ${fmt(r.S)}, ${r.rate}% на ${r.years} лет → платёж ${fmt(r.pay)}/мес, переплата ${fmt(r.interest)}`;
    navigator.clipboard.writeText(text)
      .then(() => showToast('Результат скопирован'))
      .catch(() => showToast('Не удалось скопировать'));
  });

  /* ---------- 2. QR-код: локальная библиотека (без внешних сервисов) ---------- */
  const qrInp = $('qrInp'), qrView = $('qrView'), qrImg = $('qrImg');
  let qrSvgCur = '';
  function qrDataUrl(svg){ return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg); }
  function qrSvgFromMatrix(qr, moduleSize, margin){
    const n = qr.getModuleCount(), total = n + 2 * margin, dim = total * moduleSize;
    let rects = '';
    for (let r = 0; r < n; r++) {
      for (let c = 0; c < n; c++) {
        if (qr.isDark(r, c)) {
          rects += '<rect x="' + ((c + margin) * moduleSize) + '" y="' + ((r + margin) * moduleSize) +
                   '" width="' + moduleSize + '" height="' + moduleSize + '"/>';
        }
      }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' + dim + '" height="' + dim +
           '" viewBox="0 0 ' + dim + ' ' + dim + '" shape-rendering="crispEdges">' +
           '<rect width="100%" height="100%" fill="#ffffff"/><g fill="#000000">' + rects + '</g></svg>';
  }
  function saveQrFile(blob, name, msg){
    const url = URL.createObjectURL(blob);
    const a2 = document.createElement('a');
    a2.href = url; a2.download = name; a2.click();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
    showToast(msg);
  }
  function saveQrSvg(){ saveQrFile(new Blob([qrSvgCur], { type: 'image/svg+xml' }), 'qr-code.svg', 'QR-код сохранён (SVG)'); }
  async function makeQr(){
    const d = qrInp.value.trim();
    if(!d){ showToast('Введите текст или ссылку'); return; }
    if(d.length > 1000){ showToast('Максимум 1000 символов'); return; }
    const ready = window.__qrLibReady ? await window.__qrLibReady() : false;
    if(!ready){ showToast('Генератор QR не загрузился'); return; }
    const qr = window.qrcode(0, 'L');
    qr.addData(d);
    qr.make();
    qrSvgCur = qrSvgFromMatrix(qr, 4, 4);
    qrImg.src = qrDataUrl(qrSvgCur);
    qrView.classList.add('on');
  }
  $('qrBtn').addEventListener('click', makeQr);
  qrInp.addEventListener('keydown', e => { if(e.key === 'Enter') makeQr(); });
  $('qrDl').addEventListener('click', () => {
    if(!qrSvgCur){ showToast('Сначала создайте QR-код'); return; }
    const img = new Image();
    img.onload = () => {
      try {
        const c = document.createElement('canvas');
        c.width = 440; c.height = 440;
        const ctx = c.getContext('2d');
        ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, 440, 440);
        ctx.drawImage(img, 0, 0, 440, 440);
        c.toBlob(b => { if(!b){ saveQrSvg(); return; } saveQrFile(b, 'qr-code.png', 'QR-код сохранён (PNG)'); }, 'image/png');
      } catch(err){ saveQrSvg(); }
    };
    img.onerror = saveQrSvg;
    img.src = qrDataUrl(qrSvgCur);
  });

  /* ---------- 3. Сжатие изображения (Canvas, локально) ---------- */
  const cmpFile=$('cmpFile'), cmpRes=$('cmpRes');
  let cmpBlob = null, cmpUrl = null, cmpExt = 'jpg';
  const fmtSize = b => b < 1024 ? b+' Б' : b < 1048576 ? (b/1024).toFixed(1)+' КБ' : (b/1048576).toFixed(2)+' МБ';

  cmpFile.addEventListener('change', () => {
    const f = cmpFile.files[0];
    if(!f) return;
    if(!f.type.startsWith('image/')){ showToast('Выберите файл изображения'); return; }
    const img = new Image();
    img.onload = () => {
      const MAX = 1600;
      let w = img.width, h = img.height;
      if(Math.max(w,h) > MAX){ const k = MAX/Math.max(w,h); w = Math.round(w*k); h = Math.round(h*k); }
      /* Формат вывода выбираем по исходнику: JPEG прозрачности не хранит, поэтому для
         PNG, GIF, BMP и остальных отдаём WebP — он альфа-канал поддерживает. Белая
         заливка нужна только под JPEG: на прозрачном PNG она давала белый прямоугольник,
         а без заливки JPEG отдавал бы чёрный фон, поэтому для JPEG она обязательна. */
      const srcExt = (String(f.name).match(/\.([a-z0-9]+)$/i) || ['', ''])[1].toLowerCase();
      const isJpeg = srcExt === 'jpg' || srcExt === 'jpeg' || f.type === 'image/jpeg';
      cmpExt = isJpeg ? 'jpg' : 'webp';
      /* Кнопка сохранения называет формат: раньше на ней всегда было «Скачать JPG»,
         а прозрачные картинки теперь сохраняются в WebP. */
      const dlBtn = $('cmpDl');
      if (dlBtn) dlBtn.textContent = 'Скачать ' + (cmpExt === 'jpg' ? 'JPG' : 'WebP');
      const c = document.createElement('canvas');
      c.width = w; c.height = h;
      const ctx = c.getContext('2d');
      if (isJpeg) { ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, w, h); }
      ctx.drawImage(img, 0, 0, w, h);
      c.toBlob(b => {
        if(!b){ showToast('Не удалось обработать файл'); return; }
        if(cmpUrl) URL.revokeObjectURL(cmpUrl);
        cmpBlob = b; cmpUrl = URL.createObjectURL(b);
        $('cmpName').textContent = f.name;
        $('cmpSizes').textContent = fmtSize(f.size) + ' → ' + fmtSize(b.size);
        const pct = Math.round((1 - b.size/f.size) * 100);
        $('cmpPct').textContent = pct > 0 ? '−' + pct + '%' : 'оптимизирован';
        cmpRes.classList.add('on');
        showToast(pct > 0 ? 'Сжато на ' + pct + '%' : 'Файл готов');
      }, cmpExt === 'jpg' ? 'image/jpeg' : 'image/webp', 0.72);
    };
    img.onerror = () => showToast('Формат не поддерживается браузером');
    img.src = URL.createObjectURL(f);
  });
  $('cmpDl').addEventListener('click', () => {
    if(!cmpBlob){ showToast('Сначала выберите изображение'); return; }
    const a = document.createElement('a');
    a.href = cmpUrl; a.download = 'compressed.' + cmpExt; a.click();
    showToast('Файл сохранён');
  });

  /* ---------- Статистика: настоящие числа из /api/stats.php ----------
     Визит учитывает js/ui.js и шлёт числа событием 'cdstats'; здесь только показ.
     Цифры «доезжают» до значения, когда блок попал в вьюпорт, дальше раз в минуту
     подтягиваются свежие данные. Если счётчик недоступен (нет PHP, офлайн, открыт
     локальный файл), остаётся последнее известное значение из localStorage. */
  const stVisits = $('stVisitsTotal'), stTools = $('stTools'), stVisitsLabel = $('stVisitsLabel');
  const STATS_CACHE = 'calcdoc-stats-v2';

  if (stVisits || stTools){
    let pending = null, visible = false, shown = false;

    const todayKey = () => new Date().toLocaleDateString('sv-SE'); // локальные сутки YYYY-MM-DD
    const cacheRead = () => { try { return JSON.parse(localStorage.getItem(STATS_CACHE) || 'null'); } catch(e){ return null; } };
    const cacheWrite = o => { try { localStorage.setItem(STATS_CACHE, JSON.stringify(o)); } catch(e){} };
    const valueOf = el => { const n = parseInt(String(el.textContent).replace(/\D/g, ''), 10); return isNaN(n) ? 0 : n; };
    /* Число на главной — это посетители сайта за текущие сутки (уникальные, без cookie),
       то есть «пользователи за день». Подпись склоняем под число. */
    const VISIT_WORDS = ['посетитель сегодня', 'посетителя сегодня', 'посетителей сегодня'];

    /* Правильное склонение под число: 1 посещение, 2 посещения, 5 посещений. */
    function plural(n, words){
      const a = Math.abs(n) % 100, b = a % 10;
      if(a > 10 && a < 20) return words[2];
      if(b === 1) return words[0];
      if(b > 1 && b < 5) return words[1];
      return words[2];
    }
    function setVisitsWord(n){
      if(!stVisitsLabel) return;
      const w = plural(n, VISIT_WORDS);
      if(stVisitsLabel.textContent !== w) stVisitsLabel.textContent = w;
    }

    function bump(el){
      const b = el.closest('b'); if(!b) return;
      /* Раньше тут стояло «void b.offsetWidth» — чтение размера заставляло браузер пересчитать всю вёрстку
         ради перезапуска анимации (Lighthouse: «принудительная компоновка»). Теперь перезапускаем через
         кадр: эффект тот же, пересчёта вёрстки нет. */
      b.classList.remove('bump');
      requestAnimationFrame(() => b.classList.add('bump'));
    }
    /* Счёт «доезжает» до нужного числа; на каждом шаге отдаём показанное значение,
       чтобы подпись («посещение/посещения/посещений») всегда совпадала с цифрой. */
    function countUp(el, from, to, dur, onStep){
      const t0 = performance.now();
      (function frame(t){
        // p держим в [0;1]: метку кадра даёт браузер, и в редких режимах (фоновая
        // вкладка, виртуальное время в headless) она приходит раньше t0 — без нижней
        // границы счёт выдавал отрицательные числа вида «-2 373 630».
        const p = Math.max(0, Math.min((t - t0) / dur, 1));
        const v = Math.max(0, Math.round(from + (to - from) * (1 - Math.pow(1 - p, 3))));
        el.textContent = v.toLocaleString('ru-RU');
        if(onStep) onStep(v);
        if(p < 1) requestAnimationFrame(frame);
      })(t0);
    }
    /* mode: 'silent' — просто показать число, 'first' — проиграть счёт с нуля,
       'update' — плавно догнать изменившееся число и слегка «подпрыгнуть». */
    function applyValue(el, to, mode, onStep){
      to = Math.max(0, Math.round(to));
      if(mode === 'silent'){ el.textContent = to.toLocaleString('ru-RU'); if(onStep) onStep(to); return; }
      let from = valueOf(el);
      if(from === to){
        if(mode === 'update') return;      // нечего показывать — не мигаем
        from = 0;                          // в разметке уже стоит это число — считаем с нуля
      }
      countUp(el, from, to, mode === 'first' ? 1400 : 450, onStep);
      if(mode === 'update') bump(el);
    }
    function apply(data, mode){
      if(!data) return;
      /* Число на главной — пользователи за всё время (Метрика, поле users_all_time).
         Если значения нет (кэш пуст/API не ответил) — прячем секцию целиком. */
      const total = (typeof data.users_all_time === 'number' && data.users_all_time > 0) ? data.users_all_time : null;
      if(stVisits){
        const box = stVisits.closest('.stat');
        if(total === null){ if(box && !box.hidden) box.hidden = true; }
        else { if(box && box.hidden) box.hidden = false; applyValue(stVisits, total, mode); }
      }
      if(stTools && typeof data.tools === 'number' && data.tools > 0) applyValue(stTools, data.tools, mode);
      cacheWrite({ users_all_time: total, tools: data.tools, date: data.date });
    }
    function flush(){
      if(!pending || !visible) return;
      const d = pending; pending = null; shown = true;
      apply(d, 'first');
    }
    function refresh(){
      fetch('/api/stats.php?peek=1', { cache:'no-store', credentials:'omit' })
        .then(r => (r.ok ? r.json() : Promise.reject(new Error('HTTP ' + r.status))))
        .then(d => {
          if(!d || d.ok !== true) throw new Error('no data');
          if(!shown){ pending = d; return; }
          apply(d, 'update');
        })
        .catch(() => {});
    }

    // Последнее известное значение — сразу, пока идёт запрос (без анимации).
    const cachedStats = cacheRead();
    if(cachedStats){
      if(stTools && typeof cachedStats.tools === 'number') applyValue(stTools, cachedStats.tools, 'silent');
      const cTotal = (typeof cachedStats.users_all_time === 'number' && cachedStats.users_all_time > 0) ? cachedStats.users_all_time : null;
      if(stVisits){
        const box = stVisits.closest('.stat');
        if(cTotal === null){ if(box && !box.hidden) box.hidden = true; }
        else { if(box && box.hidden) box.hidden = false; applyValue(stVisits, cTotal, 'silent'); }
      }
    }

    // Свежие числа присылает js/ui.js (он же учитывает текущий визит).
    document.addEventListener('cdstats', e => { pending = e.detail; flush(); });
    if(window.__cdStats){ pending = window.__cdStats; flush(); }

    // Анимацию запускаем, когда блок статистики попал в вьюпорт — как в макете.
    const statsBlock = $('statsBlock');
    if(statsBlock && 'IntersectionObserver' in window){
      const cio = new IntersectionObserver(es => es.forEach(e => {
        if(e.isIntersecting){ visible = true; flush(); cio.disconnect(); }
      }), { threshold:.4 });
      cio.observe(statsBlock);
    } else {
      visible = true; flush();
    }

    // Обновление раз в минуту и при возврате на вкладку (без учёта визита).
    setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', () => { if(!document.hidden) refresh(); });
  }
})();