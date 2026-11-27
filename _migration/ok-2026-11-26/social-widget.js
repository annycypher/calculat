/* js/social-widget.js — виджет «Соцсети» на страницах сайта.

   Что делает: добавляет к странице язычок справа (на телефоне — круглую кнопку),
   панель «Соцсети» с переходами в каналы и две кнопки: «Поделиться» (системное
   меню шаринга) и «Скопировать ссылку». Макет согласован по демо
   widget-demo-desktop-tab\CalcDoc_виджет_соцсети_демо.html, стили — social-widget.css.

   Откуда каналы: на статичном сайте — /api/social.php (реестр
   content/social/channels.json), на WordPress — REST-маршрут
   /wp-json/calcdoc/v1/social (плагин calcdoc-core, опция calcdoc_social_channels).
   Запрос идёт только при первом открытии панели: обычный показ страницы сеть
   не трогает. Список не пришёл — секция «Наши каналы» скрывается, кнопки
   «Поделиться» и «Скопировать ссылку» работают как обычно.

   Подключение на странице (одна строка CSS + один скрипт):
     <link rel="stylesheet" href="/social-widget.css?v=1" />
     <script src="/js/social-widget.js?v=1" defer></script>
   Необязательный атрибут data-api="/api/social.php" — другой адрес реестра.
   На WordPress адрес приходит глобальной переменной window.CALCDOC_SOCIAL_API
   (её печатает плагин) — она важнее атрибута и значения по умолчанию.
   Открыть панель сразу (для проверок и снимков): адрес страницы + #social.

   Без библиотек и внешних шрифтов: инлайновые SVG и монограммы.
*/
(function () {
  'use strict';

  /* Вторая копия на странице не нужна: разметка уже есть — выходим. */
  if (document.getElementById('smPanel')) { return; }

  var SHARE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">'
    + '<circle cx="18" cy="5" r="2.6" fill="currentColor" stroke="none"></circle>'
    + '<circle cx="6" cy="12" r="2.6" fill="currentColor" stroke="none"></circle>'
    + '<circle cx="18" cy="19" r="2.6" fill="currentColor" stroke="none"></circle>'
    + '<path d="M8.3 10.7l7.4-4.4M8.3 13.3l7.4 4.4"></path></svg>';

  /* Иконки там, где узнаваемый знак простой формы; остальным — монограмма. */
  var ICONS = {
    telegram: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M2 21l21-9L2 3v7l15 2-15 2v7z"/></svg>',
    instagram: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">'
      + '<rect x="3.2" y="3.2" width="17.6" height="17.6" rx="5"/><circle cx="12" cy="12" r="3.8"/>'
      + '<circle cx="17.2" cy="6.8" r="1.2" fill="currentColor" stroke="none"/></svg>',
    whatsapp: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59'
      + 'l2.2-2.21c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1'
      + '-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02'
      + 'l-2.2 2.2z"/></svg>'
  };
  var LETTERS = { vk: 'VK', ok: 'ОК', max: 'M', dzen: 'Д', vc: 'VC', youtube: 'YT', other: '•' };

  var script = document.currentScript;
  if (!script) {
    var all = document.getElementsByTagName('script');
    script = all.length ? all[all.length - 1] : null;
  }
  var api = window.CALCDOC_SOCIAL_API
    || (script && script.getAttribute('data-api'))
    || '/api/social.php';

  var MARKUP = '<button class="sm-tab" id="smTab" type="button" aria-label="Соцсети и поделиться" aria-expanded="false">' + SHARE_ICON + '</button>'
    + '<button class="sm-fab" id="smFab" type="button" aria-label="Соцсети и поделиться" aria-expanded="false">' + SHARE_ICON + '</button>'
    + '<div class="sm-back" id="smBack"></div>'
    + '<div class="sm-panel" id="smPanel" role="dialog" aria-label="Соцсети">'
    + '  <div class="sm-head"><span class="sm-title">Соцсети</span>'
    + '    <button class="sm-close" id="smClose" type="button" aria-label="Закрыть">✕</button></div>'
    + '  <div id="smChannelsBox">'
    + '    <div class="sm-sec">Наши каналы</div>'
    + '    <div id="smChannels"></div>'
    + '  </div>'
    + '  <div class="sm-sec">Поделиться страницей</div>'
    + '  <div class="sm-actions">'
    + '    <button class="sm-btn sm-btn-primary" id="smShare" type="button">Поделиться</button>'
    + '    <button class="sm-btn sm-btn-ghost" id="smCopy" type="button">Скопировать ссылку</button>'
    + '  </div>'
    + '</div>'
    + '<div class="sm-toast" id="smToast" role="status" aria-live="polite">Ссылка скопирована</div>';

  function start() {
    var holder = document.createElement('div');
    holder.innerHTML = MARKUP;
    var frag = document.createDocumentFragment();
    while (holder.firstChild) { frag.appendChild(holder.firstChild); }
    document.body.appendChild(frag);
    init();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }

  function init() {
    var panel   = document.getElementById('smPanel'),
        tab     = document.getElementById('smTab'),
        fab     = document.getElementById('smFab'),
        back    = document.getElementById('smBack'),
        closeEl = document.getElementById('smClose'),
        toast   = document.getElementById('smToast'),
        box     = document.getElementById('smChannelsBox'),
        list    = document.getElementById('smChannels'),
        loaded  = false;

    /* Секция каналов нужна, только если есть что показать. */
    function hideChannels() {
      if (box && box.parentNode) { box.parentNode.removeChild(box); }
    }

    function renderChannels(channels) {
      if (!list || !channels || !channels.length) { hideChannels(); return; }
      var i, c, a, tile;
      for (i = 0; i < channels.length; i++) {
        c = channels[i];
        if (!c || !c.url) { continue; }
        a = document.createElement('a');
        a.className = 'sm-row';
        a.href = c.url;
        a.target = '_blank';
        a.rel = 'noopener';
        a.setAttribute('aria-label', (c.name || 'Канал') + (c.title ? ': ' + c.title : ''));
        tile = ICONS[c.platform]
          ? '<span class="tile">' + ICONS[c.platform] + '</span>'
          : '<span class="tile"><span class="lt">' + (LETTERS[c.platform] || LETTERS.other) + '</span></span>';
        a.innerHTML = tile + '<span>' + (c.name || 'Канал') + '</span><span class="arr">↗</span>';
        list.appendChild(a);
      }
      if (!list.childNodes.length) { hideChannels(); }
    }

    /* Сеть — один раз и только когда панель впервые открыли. */
    function loadChannels() {
      if (loaded) { return; }
      loaded = true;
      if (!window.fetch || !window.JSON) { hideChannels(); return; }
      fetch(api, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!d || !d.ok || !d.channels || !d.channels.length) { hideChannels(); return; }
          renderChannels(d.channels);
        })
        .catch(function () { hideChannels(); });
    }

    /* Адрес и заголовок — всегда текущей страницы: og:url, иначе canonical. */
    var og = document.querySelector('meta[property="og:url"]'),
        canon = document.querySelector('link[rel="canonical"]'),
        pageUrl = (og && og.content) || (canon && canon.href) || location.href.split('#')[0];
    var pageTitle = document.title.split('—')[0].trim();

    function flashToast() {
      toast.classList.add('show');
      setTimeout(function () { toast.classList.remove('show'); }, 1800);
    }

    function copyLink() {
      function fallback() {
        var ta = document.createElement('textarea');
        ta.value = pageUrl;
        ta.setAttribute('readonly', 'readonly');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); flashToast(); } catch (e) { /* браузер не разрешил */ }
        document.body.removeChild(ta);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(pageUrl).then(flashToast, fallback);
      } else {
        fallback();
      }
    }

    document.getElementById('smShare').addEventListener('click', function () {
      if (navigator.share) {
        navigator.share({ title: pageTitle, url: pageUrl }).catch(function () {});
      } else {
        copyLink();   /* системного меню нет — копируем с подтверждением */
      }
    });
    document.getElementById('smCopy').addEventListener('click', copyLink);

    function isOpen() { return panel.classList.contains('open'); }

    function setOpen(v) {
      panel.classList.toggle('open', v);
      back.classList.toggle('show', !!v && window.innerWidth <= 1000);
      tab.setAttribute('aria-expanded', v ? 'true' : 'false');
      fab.setAttribute('aria-expanded', v ? 'true' : 'false');
      if (v) { loadChannels(); }
    }

    tab.addEventListener('click', function () { setOpen(!isOpen()); });
    fab.addEventListener('click', function () { setOpen(!isOpen()); });
    closeEl.addEventListener('click', function () { setOpen(false); });
    back.addEventListener('click', function () { setOpen(false); });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.keyCode === 27) { setOpen(false); }
    });
    document.addEventListener('click', function (e) {
      if (!isOpen()) { return; }
      if (panel.contains(e.target) || tab.contains(e.target) || fab.contains(e.target)) { return; }
      setOpen(false);
    });
    window.addEventListener('resize', function () { if (isOpen()) { setOpen(true); } });

    /* Прямая ссылка на панель: /blog/.../#social — удобно для проверок и снимков. */
    if (location.hash === '#social') { setOpen(true); }
  }
})();
