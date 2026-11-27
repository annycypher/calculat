# Инвентаризация calc-doc.ru перед переносом в WordPress — Фаза 0

Дата снятия: **27.10.2026, 02:03** (локальная копия `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs`).
Режим: **только чтение**. Ни один файл сайта не изменён и не удалён; новых папок, кроме `_migration\`, нет.

Как считалось (всё воспроизводимо, скрипты лежат в `_migration\_tools\`):

| Скрипт | Что делает | Результат |
|---|---|---|
| `scan-public.php` | обходит все URL из `sitemap.xml` + `sitemap-units.xml`, читает файлы, собирает title/h1/description/canonical/og, JS, CSS, слоты, Метрику | `out\public-inventory.json`, `out\summary-public.txt` |
| `scan-panel.php` | разбирает меню `admin-panel-x7k2\inc\ui.php` и каждый файл раздела: строки, JSON, op-обработчики, права | `out\panel-inventory.json`, `out\summary-panel.txt`, `out\sections.tsv` |
| `groups.php` | точная классификация URL + построчный диф локального и прод-sitemap | `out\groups.txt` |
| `facts.php` | страницы без Метрики, дубли title/description, слоты | `out\facts.txt` |
| `facts-data.php` | структура и объёмы JSON в `content\` | `out\facts-data.txt` |
| `facts-articles.php` | статьи/мета против диска | `out\facts-articles.txt` |
| `facts-refs.php` | какие CSS/JS/блоки реально подключены на 116 страницах | `out\facts-refs.txt` |
| `facts-css.php` | переменные темы из `bundle.css` | `out\facts-css.txt` |
| `facts-misc.php` | JS без прямого подключения, отсутствующие JSON, robots.txt | `out\facts-misc.txt` |

Сырьё прода скачано одиночными GET-запросами (`out\prod-sitemap.xml`, `out\prod-sitemap-units.xml`, `out\prod-robots.txt`). Записей на прод не было.

---

## 0. Сводка цифрами

| Показатель | Значение |
|---|---|
| URL в картах (sitemap.xml / sitemap-units.xml) | **106 / 20**, уникальных — **116** (10 адресов входят в обе карты) |
| Публичных HTML-страниц на диске | 116 (все из sitemap найдены, отсутствующих — 0) |
| Блог | 22 статьи + список |
| Калькуляторы | 29 инструментов в 4 категориях (finance 16, construction 6, auto 4, engineering 3) |
| Конвертеры | 8 (в т.ч. «единицы» + 20 pSEO-пар) |
| Генераторы | 7 |
| Игры | 3 |
| Глоссарий | 10 терминов (плоские `.html`) |
| Инфо-страницы | 6 (главная, about, contact, privacy, reviews, popular) |
| Служебные страницы вне sitemap | `404.html`, `offline.html`, `search.html` (все `noindex`) |
| Слотов РСЯ | **872** на 116 страницах, 11 разных имён |
| Счётчик Метрики | 112558731 — на **96** страницах, **20** — без счётчика |
| JS | 110 файлов, 47 пар `.js/.min.js`, 831 КБ |
| CSS | 11 файлов, реально подключены 6 |
| Библиотеки (`libs\`) | 14,9 МБ (pdf.js, xlsx, docx, jsPDF, QR, tesseract) |
| Данные панели | 17 JSON + 5 подпапок (`logs`, `security`, `seo`, `social`, `bak-20260928`); из 43,7 МБ веса `content\` — **41,5 МБ это `logs\php-errors.log`** |
| Админка | **36** пунктов меню в 6 группах, готово 35; `inc\` 49 файлов, `seo\` 14 файлов, `api\` 4 эндпоинта, **7 cron-скриптов** |
| WordPress локально | 7.1.3, 0 плагинов, 3 дефолтные темы, БД `local` (префикс `wp_`) |


---

## 1. Публичная часть

### 1.1 Состав сайта (116 URL, все файлы на месте)

| Группа | URL | Примеры |
|---|---|---|
| Главная | 1 | `/` |
| Список блога | 1 | `/blog/` |
| Статья блога | 22 | `/blog/otpusknye/`, `/blog/gibridnaya-strategiya-dosrochnogo/` |
| Каталог калькуляторов | 1 | `/calculators/` |
| Категория калькуляторов | 4 | `/calculators/finance/`, `construction`, `auto`, `engineering` |
| Калькулятор | 29 | `/calculators/finance/mortgage/`, `/calculators/construction/tile/` |
| Каталог конвертеров | 1 | `/converters/` |
| Конвертер единиц | 1 | `/converters/unit-converter/` |
| pSEO-пара единиц | 20 | `/converters/unit-converter/kilogrammy-v-funty/` |
| Конвертер | 7 | `/converters/image/`, `/converters/ocr/` |
| Каталог генераторов | 1 | `/generators/` |
| Генератор | 7 | `/generators/contract/`, `/generators/auto/raspiska/` |
| Каталог игр | 1 | `/games/` |
| Игра | 3 | `/games/2048/`, `/games/bubble/`, `/games/water/` |
| Каталог глоссария | 1 | `/glossary/` |
| Термин глоссария | 10 | `/glossary/ndfl.html` — плоский файл, не папка |
| Инфо-страницы | 6 | `/about/`, `/contact/`, `/privacy/`, `/reviews/`, `/popular/` |

Полный список — `_migration\_tools\out\groups.txt`.

### 1.2 Служебные страницы вне sitemap

| Файл | Размер | `noindex` | title |
|---|---|---|---|
| `404.html` | 26 805 Б | да | 404 — страница не найдена — CalcDoc |
| `offline.html` | 17 345 Б | да | Вы офлайн — CalcDoc |
| `search.html` | 28 355 Б | да | Поиск по сайту — CalcDoc |
| `widget-demo-desktop-tab\CalcDoc_виджет_соцсети_демо.html` | 16 194 Б | **нет** | демо виджета соцсетей |

### 1.3 Инфраструктура сайта

- `sitemap.xml` — 106 URL, `sitemap-units.xml` — 20 URL, обе карты указаны в `robots.txt`.
- `robots.txt` (1 585 Б): `Allow: /`; закрыты `/search.html`, `/offline.html`, `/generators/_*`, `/_backup/`, `/api/`, `/_sysudh2xsye/` (адрес панели, т.е. он уже публичен); `Clean-param` для utm/yclid/gclid/fbclid.
- `rss.xml` — 11 395 Б; ссылка на него есть только на главной.
- `manifest.webmanifest` (988 Б) подключён на **всех 116** страницах; **service worker нигде не регистрируется** (0 совпадений) — «PWA» сейчас = манифест + `offline.html`, без кеша.
- Иконки: `favicon.ico`, `favicon-16x16.png`, `favicon-32x32.png`, `apple-touch-icon.png`, `og-cover.png` (387 КБ), `og-glossary.png`, `og-glossary_calc_doc.webp`.
- Верификации в корне: `google4975606b16bf6ff1.html`, `626c0e04e4d89be55103d4e4cd3d19f0.txt` (Яндекс), `cacert.pem` (229 КБ, на проде отдаёт 404).
- Заголовки прода (`HEAD /`): `Server: nginx/1.31.3`, HSTS `max-age=31536000; includeSubDomains`, CSP (self + mc.yandex, yastatic, an.yandex, cdn.jsdelivr.net, tessdata.projectnaptha.com), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (geo/camera/mic/payment выключены). Версия PHP снаружи не видна (`X-Powered-By` скрыт).

### 1.4 Расхождение с записью в `PROGRESS.md` (проверено фактом)

В `PROGRESS.md` от 29.09.2026 записано «sitemap основного ресурса обрабатывается Google — **93** страницы». На 27.10.2026:

- локальный `sitemap.xml` — 106 URL, прод-копия — тоже 106; **состав URL совпадает полностью** (0 адресов только локально, 0 только на проде);
- построчный диф: 640 строк в обеих копиях, расходится **ровно 1 строка** — `lastmod` у `/reviews/` (локально `2026-10-21`, на проде `2026-10-22`);
- `sitemap-units.xml` совпадает байт-в-байт (SHA-256 `CB398333…9B4CBA`).

Значит 93 — состояние на 28–29.09, а не текущее. Прирост дали новые статьи и 20 pSEO-страниц конвертера единиц.

---

## 2. Что стоит на страницах (шаблонные блоки)

| Блок | Страниц из 116 | Замечание |
|---|---|---|
| `bundle.css` | 116 (465 подключений) | ~4 подключения на страницу (основной + print-вариант) |
| `manifest.webmanifest` | 116 | `rel="manifest"` |
| `data-theme` | 116 | 1 088 упоминаний light + 8 dark — переключатели темы в разметке |
| Слот РСЯ | 116 (872 слота) | имена: `banner-top` 114, `banner-footer` 114, `ads-before-footer` 113, `reviews` 103, `ads-top` 83, `banner-after-tool` 82, `ads-after-tool` 82, `banner-mid` 81, `ads-mid` 81, `ads-ad-bottom` 10, `ads-ad-top` 9 |
| `print.css` | 36 | где есть результат расчёта или документ |
| Блок «поделиться» (`data-share`, `share.js`) | 3 | только игры (2048, bubble, water) |
| Метрика 112558731 | 96 | 20 страниц без счётчика (см. 4.3) |
| `home.css` + `styles.css` | 1 | только главная (плюс `bundle.css`) |
| `css/home-inline.css` | 2 | главная + одна служебная |
| `games.css` | 3 | игры |
| `dosrochnoe.css` | 1 | страница досрочного погашения |
| Ссылка на `search.html` | 1 | остальные — поиск в шапке (JS) |

Дублей `title` и `description` между страницами **нет** (0 и 0), страниц без `description` — **нет** (0).

---

## 3. JavaScript

Всего в `js\` 110 файлов (831 КБ), из них 47 пар `X.js` + `X.min.js`. Страницы подключают **минифицированные** сборки; исходники лежат рядом.

| Группа | Файлы | Страниц | Что делает |
|---|---|---|---|
| Ядро | `ui-bundle.min.js` v=55 | 115 | шапка, мобильное меню, тема (light/dark), поиск, тосты, ленивая подгрузка модулей (`ads.js`, `share.js`, `share-png.js`, `search-index.js`, `print-result.js`, `tool-of-day.js`, `metrica-goals.js`) |
| Главная | `home-bundle.min.js` v=58 | 1 | hero, подборки, виджеты главной |
| Отзывы | `reviews.js` v=39/42 | 103 | блок отзывов + форма (`api/reviews.php`) |
| Калькуляторы | 26 файлов `calc-*.min.js` v=43–47 | по 1 | расчёт каждого инструмента |
| Генераторы | 6 файлов `gen-*.min.js` v=43/44 | по 1 | сборка документа и печать |
| Конвертеры | 6 файлов `convert-*.min.js` v=43 (у `convert-ocr` — v=1) | по 1 | файлы/pdf/ocr/qr/транслит |
| Единицы | `unit-converter.min.js` v=2 | 1 | 20 pSEO-пар |
| Игры | `game-water.min.js`, `game-extras.min.js` v=43 | 1 / 3 | логика игр |
| Прочее | `dadata.min.js` (подсказки адресов), `contact.min.js` (форма), `popular-page.min.js` | по 1 | |

Файлы, которые **не подключены напрямую** ни на одной странице sitemap (16), проверены поиском по коду — это не мусор, а исходники и ленивые модули:

- исходники сборок: `ui.js` → `ui-bundle`, `home.js` → `home-bundle`;
- ленивые модули (подгружает `ui-bundle`): `search-index.js`, `search-results.js`, `ads.js`, `share.js`, `share-params.js`, `share-png.js`, `print-result.js`, `tool-of-day.js`, `metrica-goals.js`, `social-widget.js`;
- утилита `chunkload.js` — её требуют `convert-*` и `gen-invoice`;
- **реально осиротевшие**: `gen-raspiska.js` (нигде не упоминается), `generator-engine.js`, `generator-norms.js` (движок генераторов не подключён ни к одной странице).

---

## 4. CSS, шрифты, тема

| Файл | Размер | Страниц | Статус |
|---|---|---|---|
| `bundle.css` | 61 036 Б | 116 | **основной** |
| `home.css` | 35 916 Б | 1 | только главная |
| `styles.css` | 30 006 Б | 1 | только главная |
| `css\home-inline.css` | 23 633 Б | 2 | главная + служебная |
| `print.css` | 7 495 Б | 36 | печать результата |
| `games.css` | 4 889 Б | 3 | игры |
| `dosrochnoe.css` | ~ | 1 | страница досрочного погашения |
| `header.css` | 22 040 Б | **0** | не подключён — наследие |
| `social-widget.css` | 6 566 Б | **0** | только демо-виджет вне sitemap |
| `seo-article.css` | 4 440 Б | **0** | наследие |
| `ads.css` | 2 319 Б | **0** | наследие |

Шрифты (`fonts\`, 10 файлов): **Manrope 400/600** и **Unbounded 600**, каждый в трёх сабсетах (cyr/lat/rub), подключаются через `fonts\fonts.css`; `@font-face` внутри `bundle.css` нет — только ссылки на файлы.

### 4.1 Палитра (из `bundle.css`, блок `:root`)

| Токен | Светлая | Тёмная |
|---|---|---|
| `--bg` | `#ffffff` | `#0f1020` |
| `--bg-soft` | `#f5f6fb` | `#171830` |
| `--text` | `#1b1c2e` | `#eef0ff` |
| `--text-muted` | `#5a5c72` | `#a6a9c8` |
| `--border` | `#e4e6f0` | `#2a2c4d` |
| `--primary` | `#6d5dfc` | `#7d6dff` |
| `--primary-dark` | `#5646e0` | `#624fff` |
| `--primary-soft` | `#eeebff` | `#23254a` |
| `--accent` | `#f4a340` | `#ffb95c` |
| `--card-bg` | `#ffffff` | `#161831` |
| `--shadow` | `0 8px 30px rgba(28,25,60,.08)` | `0 8px 30px rgba(0,0,0,.45)` |
| `--icon-cyan` | `#2f9fc4` | `#6fd3f2` |
| `--radius` / `--radius-sm` / `--maxw` | `16px` / `10px` / `1120px` | те же |

Тема переключается тремя способами: `:root` (по умолчанию светлая), `@media (prefers-color-scheme: dark)` и `:root[data-theme="light"|"dark"]` (выбор пользователя в localStorage). Цвета шапки заданы отдельно: `--htxt`, `--hmut`, `--hvio`, `--hline`, `--hline-2`, `--hglass`, `--hglass-2` (тёмная — белые полупрозрачные, светлая — фиолетовые).

Брейкпоинты: 340, 480, 520, 560, 600, 640, 720, 760, 900, 1024, 1100, 1168 (max-width) и парные min-width 721, 860, 1025, 1101; отдельно `@media print`.

---

## 5. Сторонние библиотеки (`libs\`, 14,9 МБ)

`pdf.min.js` + `pdf.worker.min.js` (1 375 КБ вместе), `xlsx.full.min.js` (930 КБ), `docx.mjs` (679 КБ), `jspdf.umd.min.js` (410 КБ), `qrcode-generator.js` (56 КБ), `tesseract\` (распознавание, данные тянутся с `tessdata.projectnaptha.com` — этот домен разрешён в CSP), `fonts\`. Всё работает в браузере, серверных библиотек нет.

---

## 6. Данные: `content\` (17 JSON + 5 подпапок, из 43,7 МБ веса 41,5 МБ — лог ошибок)

| Файл | Размер | Структура | Содержимое |
|---|---|---|---|
| `articles.json` | 588 619 Б | `{version, articles[]}` | **30** записей: published **19**, scheduled **9** (даты 03.11–29.12.2026), draft-hold **2**. Поля: id, status, created, modified, url, published_at, article_no, publish_at, keys, links, cover, fields |
| `catalog.json` | 26 721 Б | `{version, imported_at, groups[]}` | 5 групп каталога, карточки инструментов (импорт 24.09.2026) |
| `changes.json` | 986 Б | `{files{}}` | очередь «К заливке»: 10 страниц + `sitemap-units.xml` |
| `glossary.json` | 34 449 Б | `{version, terms[]}` | 10 терминов: slug, term, letter, short, text, example, tool_url, updated |
| `links.json` | 125 576 Б | `{version, scan{}}` | скан перелинковки: summary, pages, edges, broken, ext |
| `media.json` | 1 514 Б | карта файлов | сжатие/webp: orig_bytes, bytes, w, h, copies |
| `messages.json` | 608 Б | список | 2 сообщения формы (id, name, email, text, page, mailed, ip_hash) |
| `meta.json` | 53 540 Б | 119 ключей | title/description по URL; **1 страница sitemap без записи** — `/blog/vznosy-ip-2026/` |
| `metrika-cache.json` | 10 081 Б | `{items, at, all_time}` | кеш API Метрики (p7/p1/p30/p90, all-time), снят 21.10.2026 |
| `pgen-clusters.json` | 1 371 Б | `{units{}}` | кластер `units`: last_published_at, index_check, index_history |
| `pgen-items.json` | 36 109 Б | список | **40** записей (published 20 / draft 20): id, cluster, key, slug, title, url, data_json, status, qa_score, qa_words, qa_problems, party_id |
| `pgen-parties.json` | 1 029 Б | список | 2 партии публикации |
| `reminders.json` | 22 228 Б | `{version, items[], seeded}` | 26 напоминаний (title, period, month, last_done, postponed_to) |
| `reviews.json` | 1 150 Б | `{version, items[]}` | 3 отзыва, **все `pending`** |
| `secrets.json` | 317 Б | — | **не читал** (доступы/токены); зафиксирован только факт и размер |
| `seo.json` | 1 185 564 Б | `{version, keywords, scan}` | семантика + скан страниц (самый большой файл) |
| `settings.json` | 392 Б | объект | brand CalcDoc, email info@calc-doc.ru, `metrika` — **пусто**, tg, ads_enabled, socials, blacklist (1), maintenance, login_hours |

### 6.1 Данные, которых локально нет

Код панели упоминает **46** имён JSON. Реально на диске: 17 в `content\` + `content\logs\` (actions.json 53 825 Б), `content\security\` (attempts.json, logins.json 34 998 Б), `content\social\` (channels 4 328 Б, posts-log, stats-history, telegram, tg-allowlist, tg-state), `content\seo\` (gsc.sqlite 140 КБ + ключ сервисного аккаунта). В каждой подпапке лежит свой `.htaccess`.

**Нет локально, но нужно от владельца/прода** (данные владельца, а не рантайм):
`users.json`, `ads.json`, `banners.json`, `backlinks.json`, `outreach.json`, `popular.json`, `media-kit.json`, `tools.json`, `vk.json`, `tg-reminders.json`.

**Нет и создаются кодом по мере работы** (их отсутствие нормально): `add-tool.json`, `attempts.json` (есть), `imap-cache.json`, `mail-unread.json`, `meta-bulk-log.json`, `pgen-queue.json`, `known.json`, `rename-plan.json`, `r.json`, `manifest.json`.

⚠️ **Главный вес `content\` — не данные:** `content\logs\php-errors.log` весит **41,5 МБ** (43 481 847 Б) при всех остальных данных меньше 2 МБ. Это лог ошибок PHP, он попал в бэкапы и в размер «43,7 МБ» из сводки. Разбирается отдельно в `cleanup-list.md`.


### 6.2 Статьи: JSON против диска

- 22 папки в `blog\` = 22 URL в sitemap — совпадает.
- В `articles.json` published 19, но **3 опубликованные страницы не имеют записи в JSON**: `/blog/avto-osago-kbm/`, `/blog/avto-rashod-topliva/`, `/blog/avto-vladenie/` (написаны раньше, чем появился реестр статей).
- 9 scheduled (03.11–29.12.2026) и 2 draft-hold — файлов на диске нет, как и ожидалось.
- У 3 «старых» статей в JSON нет `article_no`, `publish_at`, `cover` — при переносе это надо восстанавливать по датам файлов.

### 6.3 pSEO-страницы конвертера единиц

40 записей в `pgen-items.json`: 20 опубликованы (файлы есть, все 20 в `sitemap-units.xml`), 20 в draft (файлов нет, в карту не попали). Кластер один — `units`, QA-поля (`qa_score`, `qa_words`, `qa_problems`) заполнены.

### 6.4 Глоссарий

10 терминов в JSON, 10 плоских файлов `glossary\<slug>.html`, 10 URL в sitemap. Папок внутри `glossary\` нет — это важно для карты URL в WordPress: структура «папка/slug» сломает существующие адреса.

---

## 7. Админка `admin-panel-x7k2` — 36 пунктов меню, 6 групп

Готовы 35, не готова одна (`contact.php` — пункт есть, файла нет). «op» — число обработчиков действий (`$op === '...'`).

| Группа | Раздел | Файл | Строк | Данные | op | Права |
|---|---|---|---|---|---|---|
| Обзор | Дашборд | `dashboard.php` | 502 | actions, ads, articles, banners | 0 | admin |
| Обзор | Аналитика | `analytics.php` | 459 | — | 0 | |
| Обзор | Проверка сайта | `health.php` | 282 | — | 2 | |
| Контент | Статьи | `articles.php` | 1760 | articles | 22 | |
| Контент | Медиа-файлы | `media.php` | 252 | media | 0 | |
| Контент | Мета-теги | `meta.php` | 227 | seo | 1 | |
| Контент | Массовая мета | `meta-bulk.php` | 198 | — | 3 | |
| Контент | Текст страниц | `content.php` | 246 | — | 2 | |
| Контент | Каталог | `catalog.php` | 173 | catalog | 0 | |
| Контент | Новый инструмент | `add-tool.php` | 123 | — | 0 | |
| Контент | Корзина | `trash.php` | 100 | — | 0 | |
| Контент | Глоссарий | `glossary.php` | 227 | — | 4 | |
| Реклама | Баннеры | `banners.php` | 574 | — | 5 | |
| Реклама | Рекламные блоки | `ads.php` | 619 | — | 6 | |
| Реклама | Медиакит | `media-kit.php` | 206 | — | 0 | |
| Реклама | Отзывы | `reviews.php` | 452 | reviews | 9 | |
| Продвижение | SEO-центр | `seo-center.php` | 587 | seo | 5 | |
| Продвижение | Programmatic Center | `pgen.php` | 607 | pgen-items | 13 | admin |
| Продвижение | GSC-дашборд | `seo/index.php` | 378 | r.json | 3 | admin |
| Продвижение | Скорость | `seo/speed.php` | 129 | r.json | 0 | |
| Продвижение | Настройка GSC | `seo/setup.php` | 183 | — | 5 | |
| Продвижение | Спрос (Вордстат) | `seo/wordstat.php` | 323 | — | 4 | admin |
| Продвижение | Перелинковка | `links.php` | 448 | links | 1 | |
| Продвижение | Бэклинки | `backlinks.php` | 402 | backlinks | 4 | |
| Продвижение | Аутрич | `outreach.php` | 383 | outreach | 4 | |
| Продвижение | Соцсети | `social.php` | 696 | stats-history, telegram, tg-allowlist | 10 | admin |
| Продвижение | Популярное | `popular.php` | 78 | popular | 0 | |
| Сервис | Бэкапы | `backup.php` | 247 | — | 0 | |
| Сервис | Публикация | `publish.php` | 262 | changes, secrets | 0 | |
| Сервис | Пользователи | `users.php` | 386 | actions, users | 0 | admin |
| Сервис | Журнал | `log.php` | 111 | — | 0 | |
| Сервис | Настройки | `settings.php` | 471 | secrets | 8 | admin |
| Сервис | Безопасность | `security.php` | 432 | — | 0 | |
| Сервис | Напоминания | `reminders.php` | 282 | — | 0 | |
| Сервис | Почта | `mail.php` | 161 | secrets | 1 | |
| Сервис | Связаться | `contact.php` | — | — | — | **файла нет** |

Итого 3 + 9 + 4 + 11 + 9 = 36; у 35 есть файл, у одного нет.

### 7.1 `inc\` — 49 библиотек (строк)

`security-lib.php` 899, `seo.php` 881, `tg-bot.php` 768, `ads.php` 767, `article-template.php` 745, `wordstat.php` 727, `social.php` 662, `glossary-lib.php` 624, `banners.php` 574, `publish.php` 557, `seo-gsc.php` 544, `links.php` 534, `articles.php` 499, `media.php` 499, `settings.php` 491, `reminders-lib.php` 442, `imap.php` 440, `auth.php` 430, `seo-batches.php` 416, `content.php` 414, `deploy.php` 395, `reviews-site.php` 385, `outreach.php` 345, `metrika.php` 330, `reviews.php` 321, `backup.php` 318, `catalog-lib.php` 314, `backlinks.php` 310, `article-import.php` 307, `meta.php` 301, `ui.php` 276, `seo-yandex.php` 255, `stats.php` 250, `articles-queue.php` 245, `add-tool-lib.php` 225, `config.php` 214, `seo-quickwins.php` 205, `contact.php` 196, `cache-lib.php` 188, `seo-psi.php` 172, `article-text.php` 161, `social-telegram.php` 147, `media-kit-lib.php` 136, `health.php` 129, `popular.php` 125, `pages.php` 110, `log-lib.php` 90, `social-vk.php` 43.

### 7.2 `seo\` — 14 файлов, из них 7 задач по расписанию

| Файл | Размер | Назначение |
|---|---|---|
| `cron-gsc.php` | 1 044 Б | сбор данных Google Search Console |
| `cron-pgen.php` | 1 484 Б | публикация pSEO-партий + очередь статей (`articles_queue_tick`) |
| `cron-psi.php` | 711 Б | PageSpeed Insights |
| `cron-social-stats.php` | 1 842 Б | цифры соцсетей (Telegram getChatMemberCount) |
| `cron-tg-bot.php` | 2 486 Б | обработка сообщений Telegram-бота |
| `cron-yandex.php` | 1 336 Б | Яндекс.Вебмастер / Wordstat |
| `auto-publish.php` | 5 939 Б | автопубликация статей (режим B, выключен, whitelist 1..12) |

Остальное: `index.php` (GSC-дашборд), `setup.php`, `setup-yandex.php`, `speed.php`, `speed-setup.php`, `wordstat.php`, `yandex-callback.php`. Cron-скрипты без токена отдают 404 — это заявленная защита.

### 7.3 `api\` — 4 публичных эндпоинта

`stats.php` (25 152 Б, числа «инструментов» на главной, использует `counts.php`), `contact.php` (4 119 Б), `reviews.php` (4 049 Б), `social.php` (4 521 Б). Все закрыты в `robots.txt` (`Disallow: /api/`).

---

## 8. Аналитика, реклама, приватность, безопасность

- **Метрика:** счётчик 112558731 на 96 страницах; **20 без счётчика** — `/reviews/`, `/blog/vznosy-ip-2026/` и 18 из 20 pSEO-пар (все `milligrammy-*`, `grammy-*`, часть `kilogrammy-*`). В `settings.json` поле `metrika` пустое → ID зашит в шаблоны страниц, а не берётся из настроек. Код целей — `js\metrica-goals.js`, подгружается лениво.
- **РСЯ:** 872 слота 11 типов; на `/reviews/` и `/privacy/` слотов нет вовсе.
- **Реклама через панель:** переключатель `settings.ads_enabled` + разделы «Реклама», но `ads.json` / `banners.json` / `tools.json` локально отсутствуют — фактическое состояние рекламы видно только на проде.
- **Приватность:** `privacy/` есть; форма контактов и отзывы хранят `ip_hash`, не IP. Персональные данные — `messages.json` (2 записи) и `reviews.json` (3 записи, все pending).
- **Защита панели:** `login.php` + `auth.php` (430 строк) + `security-lib.php` (899 строк: попытки входа, журнал заходов, переименование панели через `rename-plan.json`), окно входа `login_hours`, `.htaccess` в каталогах данных, CSP/HSTS на проде. Панель на проде доступна по адресу из `robots.txt` (`/_sysudh2xsye/`), а `admin-panel-x7k2/login.php` снаружи отдаёт 404.

---

## 9. Окружение

### 9.1 Прод (calc-doc.ru)

nginx 1.31.3, статика + PHP только для `api\`, `counts.php` и панели. Карты и `rss.xml` — статические файлы. Хостинг — SpaceWeb (по PROGRESS: NS ns1/ns2.spaceweb.ru, SPF через `_spf.spaceweb.ru`). Версия PHP снаружи не определяется (`X-Powered-By` скрыт); по правилам проекта панель рассчитана на **PHP 7.1** — это ограничение из ТЗ, измерением не подтверждено.

### 9.2 Локально

| Что | Факт |
|---|---|
| WordPress | файлы ядра **7.1.3** в `C:\Users\krs3d\Local Sites\calcdocwp\app\public` (не в корне сайта — WordPress лежит внутри `app\public`) |
| Плагины | **0** |
| Темы | `twentytwentyfive`, `twentytwentyfour`, `twentytwentythree` (все дефолтные) |
| Контент WP | `uploads\2026` есть, записей/страниц нет |
| БД | `local`, пользователь `root`, хост `localhost`, префикс `wp_` |
| MySQL | Local 8.4.0 (в `lightning-services` также 8.0.35 и mariadb 10.11.18) |
| PHP Local | 8.2.29 (есть и 8.3.29); расширения mysqli/pdo_mysql лежат в `bin\win32\ext` |
| PHP в PATH | 8.4 — **без mysqli**, поэтому `wp` из PATH падает |
| WP-CLI | 2.12.0, `C:\Users\krs3d\.cline\data\workspaces\chat\_sys\wp-cli.phar` |
| Состояние сайта | **остановлен** (процессов `mysqld` / `nginx` нет) — из-за этого `wp option get home` не подключается к БД. Перед Фазой 1 нужно нажать Start в Local |

---

## 10. Что это значит для переноса (вход в `map-wp.md`)

1. **URL менять нельзя ни на одном из 116 адресов** — все они в индексе и в двух картах. Особый случай: глоссарий — плоские `*.html`, а не папки.
2. **Статика уже работает и быстра** (nginx, статические HTML). Любой перенос, который превратит страницы в динамические запросы к PHP+MySQL, ухудшит TTFB — это главный технический риск WP-варианта.
3. **Интерактив полностью клиентский** (110 JS-файлов, 831 КБ + 14,9 МБ библиотек в `libs\`). WordPress не должен его переписывать — те же файлы можно подключить как есть.
4. **Тексты статей и мета живут в двух местах**: HTML-файл (то, что видят поисковики) и `articles.json`/`meta.json` (то, чем управляет панель). При переносе надо решить, что становится источником правды, иначе расхождения.
5. **Часть данных есть только на проде** (`users.json`, реклама, бэклинки, аутрич, популярное) — без бэкапа перенос неполный.
6. **Открытые вопросы владельцу:** (а) какой из вариантов A/B/C (см. `variants-abc.md`); (б) какой хостинг будет под WP (PHP 8.2+, MySQL 8, SSH/cron, ftp-доступ); (в) кто переносит данные с прода — бэкап панели нужен от неё; (г) остаётся ли старая панель работать параллельно на время переноса.





---

## 11. Дополнение ред. 2 (27.10.2026) — по данным зеркала прода и SSH

Появилось: полное зеркало `_migration\backup\prod-2026-10-27\` (584 файла, 73,2 МБ) и два архива — `sweb-backup-full-2026-10-27.tar.gz` (255 152 687 Б) и `sweb-backup-code-2026-10-27.tar.gz` (20 523 213 Б); local = server по sha256 (см. `backup\mirror-report.md`). SSH работает по ключу `sweb-migration\id_sweb`, пароль не нужен. Поправки к разделам выше:

1. **§6 «43,7 МБ, из них 41,5 МБ — лог»** — это про локальную копию. На проде `content/logs/php-errors.log` = **0,3 МБ** (лог чистится). Локальные 41,5 МБ — устаревший слепок, его можно архивировать (см. `cleanup-list.md` §1).
2. **§6.1 «10 JSON, которых нет локально»** — уточнено. На проде в `content\` **21 JSON** верхнего уровня. Локально отсутствуют **4**: `users.json` (426 Б), `banners.json` (1 362 Б), `media-kit.json` (3 574 Б), `pgen-queue.json` (87 Б), плюс `wordstat.sqlite` и 2 файла в `content\seo\`. Ещё **7 имён** (`ads.json`, `backlinks.json`, `outreach.json`, `popular.json`, `tools.json`, `vk.json`, `tg-reminders.json`) **нет и на проде** — их создаёт панель при первом использовании. Обратно — только локально: `pgen-items.json.bak-20260928`, `logs/articles-queue.log`, `social/posts-log.json`, `social/stats-history.json`.
3. **§6 размеры устарели.** Свежие с прода: `links.json` **1 411 557 Б** (было 125 576 — новый скан перелинковки), `seo.json` 1 181 683, `articles.json` 588 621, `meta.json` 53 540, `pgen-items.json` 45 153, `glossary.json` 34 333, `catalog.json` 25 706, `reminders.json` 22 905, `pgen-clusters.json` 12 246, `media.json` 3 800, `reviews.json` 2 895, `messages.json` 1 648, `pgen-parties.json` 1 568, `settings.json` 595, `changes.json` **19 Б — очередь «К заливке» пуста**.
4. **§7 админка.** Каталог на проде — **`_sysudh2xsye`** (101 файл); локальный `admin-panel-x7k2` — устаревшее имя. Состав тот же, 36 пунктов; `contact.php` отсутствует **и на проде** — пункт «Связаться» мёртв в обоих местах. Флаг `AUTO_PUBLISH_OFF` (542 Б) на проде есть.
5. **§8 слоты — уточнено.** В HTML **874 вставки `<!--SLOT:имя-->`, 11 имён** (детали — в `map-rsy.md`), плюс 11 контейнеров `data-ad-slot` (главная + 9 калькуляторов). Рекламных кодов нет: `content\ads.json` отсутствует, `yandex_rtb` / `adsbygoogle` / `ca-pub-` — 0 вхождений.
6. **§9.1 PHP — теперь измерено, а не «по ТЗ».** CLI `php` по умолчанию — **5.2.17**, но установлены `php5.3…php8.5` и `php-cgi5.3…php-cgi8.5`. На **8.3.36** есть mysqli, pdo_mysql, mbstring, gd, curl, zip, intl, imagick, opcache, redis, memcached, sodium. Лимиты: `memory_limit 256M`, `post_max_size` / `upload_max_filesize` 64M, OPcache On. MySQL 5.7, ОС Gentoo / glibc 2.21. Вывод: WordPress на этом хостинге работать сможет, если в панели SpaceWeb переключить PHP сайта на 8.2/8.3 (в `.htaccess` упоминается 7.1, а WP требует ≥ 7.4).
7. **§10 п.6** — вопросы (б) и (в) закрыты: остаёмся на SpaceWeb (нужен PHP 8.2/8.3), бэкап снят и проверен. Открыты (а) выбор варианта и (г) судьба старой панели на время переноса.

---

## 12. Предпроверки Фазы 1 (27.10.2026) — измерено на запущенном Local

Локальный сайт: `C:\Users\krs3d\Local Sites\calcdocwp\app\public` (WordPress внутри `app\public`). Сайт запущен, всё ниже снято `wp-cli` и SQL-запросом, а не «по памяти».

| Что | Факт | Откуда |
|---|---|---|
| WordPress | **7.1.3**, `$wp_db_version` 61833, локаль `ru_RU` | `wp-includes/version.php`, `wp core version` |
| Требования ядра | **PHP ≥ 7.4**, **MySQL ≥ 5.5.5** | `$required_php_version`, `$required_mysql_version` |
| PHP сайта | **8.2.29** (`php-cgi` из `lightning-services\php-8.2.29+0`) | процессы, `.envrc` |
| MySQL сайта | **8.4.0**, порт **10017** | процессы, `run\U2PivWm-r\conf\mysql\my.cnf` |
| Веб-сервер | nginx 1.26.1 | процессы |
| БД | `local`, пользователь `root`, префикс `wp_`, 12 таблиц | `wp-config.php`, `information_schema` |
| Коллация | БД `utf8mb3_general_ci`, **все таблицы `wp_*` — `utf8mb4_unicode_520_ci`** | `information_schema` |
| Контент | демо: пост «Привет, мир!», страница «Пример страницы», черновик политики, 1 auto-draft | `wp_posts` |
| Плагины / темы | **0** плагинов; темы `twentytwentyfive` (активна), `twentytwentyfour`, `twentytwentythree` | `wp plugin list`, `wp theme list` |
| siteurl / home | `http://calcdocwp.local`, `blogname` = `calcdoc_wp`, `blog_public` = 1 | `wp_options` |
| Расширения FPM | mysqli, pdo_mysql, mbstring, zip, intl, gd, curl, openssl, exif, fileinfo, sqlite3, pdo_sqlite | `run\U2PivWm-r\conf\php\php.ini` |

**Поправка к §9.2:** версия **7.1.3 — это WordPress**, подтверждено двумя независимыми источниками (`version.php` и `wp core version`). Это не версия PHP и не опечатка.

**Рабочая обвязка wp-cli** (без неё CLI падает «нет расширения mysqli»):
`$env:PHPRC='C:\Users\krs3d\AppData\Roaming\Local\run\U2PivWm-r\conf\php'`, в `PATH` добавить `…\mysql-8.4.0+2\bin\win64\bin`, запуск — `php …\wp-cli.phar --path='C:\Users\krs3d\Local Sites\calcdocwp\app\public'`. Причина: CLI-PHP Local грузится с минимальным ini (нет mysqli/zip/mbstring), а `wp db` дополнительно вызывает внешний `mysql`.

**Вывод по MySQL для прода (решение владельца от 27.10):** требование ядра 5.5.5, поэтому SpaceWeb с MySQL 5.7 проходит; 8.0 берём, если панель хостинга даёт выбор. Коллации: таблицы WP созданы в `utf8mb4_unicode_520_ci`, а не в `utf8mb4_0900_ai_ci`, поэтому экспорт Local(8.4) → SpaceWeb(5.7) не требует правки коллаций. Правило на будущее: свои таблицы создавать только через `$wpdb->get_charset_collate()`, не хардкодить `0900`.

