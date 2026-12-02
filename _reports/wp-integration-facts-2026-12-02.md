# WP-интеграция CalcDoc: разведка фактов (2026-12-02)

Режим: **read-only**. Код не менялся, на превью/прод ничего не удалялось.
Источники: прод `novidesiru@77.222.61.245:~/public_html` (ssh, только чтение),
HTTP-заголовки через `curl.exe`, локальные `content/*.json`, `sweb-migration/deploy.ps1`.

---

## 1. Рендер инструмента: `/calculators/finance/vat/` — статика или WP?

**Ответ: роут WordPress** (запись CPT `tool`), не `index.html`.

Улики:
- `curl -I https://calc-doc.ru/calculators/finance/vat/` →
  `HTTP/1.1 200 | Server: nginx/1.31.9 | Content-Type: text/html; charset=UTF-8`
- Тело 59 962 байт, **4** вхождения `wp-content`, **2** `<script src="js/…">`
- `<link rel="canonical" href="https://calc-doc.ru/calculators/finance/vat/" />` — вычисляет WP
- `<meta name="generator">` отсутствует (вырезан в теме `calcdoc`) — это не признак статики
- Локальная копия `calculators/finance/vat/index.html` **есть на диске, но не в git**:
  `git cat-file` → `fatal: path 'calculators/finance/vat/index.html' exists on disk, but not in 'HEAD'`
  (выведена из индекса коммитом `f226c6f`, «контентные копии убраны из git»).
- Вывод: байты после миграции сменились — источник истины уехал в БД WP,
  локальная папка `calculators/` осталась только как заготовка статического пайплайна.

## 2. Плагин `calcdoc-core`

Жив, версия **1.5.4**.

- Заголовок (`wp-content/plugins/calcdoc-core/calcdoc-core.php`):
  `Plugin Name: CalcDoc Core`, `Version: 1.5.4`, `Requires at least: 6.0`, `Requires PHP: 7.4`.
  Комментарий в шапке: «Всё, что переживает смену темы, живёт здесь. **Вёрстки в плагине нет.**»
- Файлы: `inc/*.php` — **43 файла** (без `.bak`), плюс `assets/` = `social-widget.js`,
  `social-widget.css`, `fonts/`. Папки `tpl/` нет.
- Регистрирует:
  - CPT: `tool` (инструменты), `unit_pair` (пары конвертера), статьи — стандартный `post`;
    `wp_count_posts('unit_pair')` в `inc/pgen.php:409`.
  - Таксономию `tool_cat` с мета `_cd_base` (база URL категории) — `inc/tax.php:49-72`.
  - Rewrite-правила — `inc/tax.php:139-175` (`add_filter('rewrite_rules_array', …)`).
  - Rewrite словаря — `inc/glossary-url.php:26,32,39`.
  - Меню админки `calcdoc`: Статьи, Мета-теги, Programmatic, Соцсети, Статья, Сводка,
    Аналитика, Проверка сайта, Популярное, SEO-центр, GSC-дашборд, Скорость, Настройка GSC
    (`add_menu_page` + 12 × `add_submenu_page` в `inc/`).
  - Соц-виджет через `inc/widget.php` (echo в `<head>`, не `wp_enqueue`).

## 3. Рецепт новой страницы инструмента

Цикл фактически такой (WP-версия Э0–Э7):

1. Термин `tool_cat` (или его наличие): группа/подгруппа = путь URL, база в мета `_cd_base`.
2. Запись `tool` со slug = последний сегмент URL, термин = категория.
3. Мета-поля (`inc/meta-keys.php`): title, description, canonical, JSON-LD, og.
4. Разметка калькулятора — шаблон темы `calcdoc`, JS калькулятора — статикой
   `/js/calc-<slug>.min.js`, подключается тегом `<script>`.
5. Sitemap: карта собирается плагином; `content/*.json` — локальное зеркало.
6. Деплой: правка через WP-админку `calcdoc`, git — для JSON-зеркал и инструментов.

**Эталон, живущий в WP целиком:** `https://calc-doc.ru/calculators/finance/vat/`
(роут CPT + тема + `/js/calc-vat.min.js?v=43` + `/js/ui-bundle.min.js?v=56`).
Главная — тоже WP-страница (п. 7).

## 4. Assets: где JS, чем подключаются, нужен ли SW

- JS калькуляторов: **статические файлы `/js/*.min.js`** на проде, **47** файлов
  (`ls js/*.min.js | wc -l` = 47).
- Подключение: обычный `<script src="/js/calc-vat.min.js?v=43">`, **не** `wp_enqueue_script`.
  В `inc/widget.php:15` записано: «`wp_enqueue_scripts` тут не сработал бы», поэтому
  вывод идёт echo'ом в `<head>` (стр. 150–151).
- Скрипты страницы vat:
  - `/wp-content/plugins/calcdoc-core/assets/social-widget.js?ver=1795073029`
  - `/js/reviews.js?v=42`
  - `/js/ui-bundle.min.js?v=56`
  - `/js/calc-vat.min.js?v=43`
  - `/wp-content/themes/calcdoc/js/cookie-consent.js?v=1.0.0`
- `service-worker.js` **жив** (7 041 б, 26.11 19:59) — нужен, VERSION актуален.
- build-*.ps1: локальный статический пайплайн (`_build/site`) ещё работоспособен,
  но прод от него не зависит.

## 5. Панель `admin-panel-x7k2`

**Мертва.** `ls -d admin-panel-x7k2` на проде → `No such file or directory`;
`ls -d *panel*` → пусто. Осталась только `wp-admin`.

Что актуально теперь:
- Каталог / Мета-теги / Programmatic / Популярное / Публикация → подменю WP `calcdoc`
  (см. п. 2). Отдельных панельных модулей нет.
- `inc/publish.php` (сборка `rss.xml`) — серверный код, вызывается из WP.

## 6. `content/*.json`

- `content/tools-map.json`: верхний уровень = `version`, `counts`, `items`;
  **`items` = 67** (проверено `ConvertFrom-Json`). Ожидание «67» подтверждено.
- Читают: `_game-test/build-tools-map.php`, `sync-counts.php`, `pgen`, сборка `_build/site`.
- `content/catalog.json` (36,2 КБ) — зеркало каталога; страницы читают WP, JSON — панель/сборка.
- `counts.php` с текущей структурой работает (`items` = 67), расхождений не выявлено.

## 7. Главная

**WP-страница** (140 791 б, 4× `wp-content`). Блок каталога — разметка темы `calcdoc`:
`class="cat-title"` и H2 «Категория: калькуляторы / генераторы / конвертеры»,
источник — термины `tool_cat` + записи `tool` из БД.

## 8. URL сохранены

`inc/tax.php:146-175` (прод):

```
calculators/?$                        → index.php?post_type=tool
converters/unit-converter/?$          → index.php?post_type=unit_pair
converters/unit-converter/([^/]+)/?$  → index.php?post_type=unit_pair&name=$matches[1]
<base>/?$                             → index.php?tool_cat=<slug>   (для каждого термина)
```

`base` берётся из мета `_cd_base` термина (`calcdoc_tool_cat_base()`), иначе строится
от родителя; глубокие базы сортируются первыми (`/generators/auto/` раньше `/generators/`).
Живая проверка: `/calculators/finance/vat/` → 200.

## 9. Точки вставки ad-слотов и партнёрки

- `inc/ads.php` **отсутствует**; живы `/ads.css` (2 319 б) и `/js/ads.js` (4 170 б).
- `/js/partners.js` **нет** на проде.
- Слоты сейчас вставляются через `inc/widget.php` (echo в `<head>`, рядом с соц-виджетом);
  меню баннеров — `inc/banners.php` + `inc/banners-admin.php`.
- Для новых слотов под WP: точка вставки — фильтр/функция в `inc/widget.php` либо
  `the_content` темы `calcdoc`, скрипт подключать через `plugins_url(...)`, как
  в `widget.php:151`.

## 10. `api/*.php` вне WP

Работают как прежде (отдельные скрипты в `public_html/api/`, WP их не трогает):

- `stats.php` → `200`, `Content-Type: application/json; charset=utf-8`,
  `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, тело
  `{"ok":true,"date":"2026-12-02","visits":6,"users":6,"hits":11,"tools":44,…}`.
- `api/data/2026-09-19.json` → **403** (закрыт `.htaccess` внутри `api/data/`).
- Состав `api/`: `contact.php`, `health.php`, `reviews.php`, `social.php`, `stats.php`, `data/`.

## 11. PGEN: как опубликованы последние 20 юнитов

- Механика — плагин `inc/pgen.php`: `wp_count_posts('unit_pair')`, запросы
  `post_type => 'unit_pair'`, правка записей (строки 409, 435, 585, 655, 852–886).
- Публикация идёт **через WP** (меню `calcdoc → Programmatic`), не через старую панель.
- Рабочий процесс для следующих юнитов: JSON в `content/` → импорт/обновление через
  Programmatic (CPT `unit_pair`) → перегенерация `/sitemap-units.xml` → git для JSON-зеркал.

## 12. Деплой

- Исторический канал: **FTP-заливка** `sweb-migration/deploy.ps1` (белый список `$dirs/$files`,
  флаг `-DryRun`, настройки в `sweb-migration/deploy.env`). Локально `deploy.env`
  **отсутствует** (только `.example`) — сейчас этот путь не настроен.
- Фактический канал на сегодня: WP-админка (контент, CPT, мета) + `git push` для репозитория.
- `sweb-migration/id_sweb` (ssh-ключ) — жив, используется для read-only проверок и
  точечных серверных команд.
- `_migration/` (1 977 файлов) — архив миграции, не деплой.

---

## Микрозадача: `api/stats.php.bak`

- Файла **нет**: `find api -name "*.bak*" -o -name "*.old"` → пусто;
  в `api/` только `contact.php`, `health.php`, `reviews.php`, `social.php`, `stats.php`, `data/`.
- GET `https://calc-doc.ru/api/stats.php.bak` →
  `HTTP/1.1 415 Unsupported Media Type`, `Server: nginx/1.31.9`,
  `Content-Type: text/html`, `Content-Length: 312011`;
  тело (311 912 б) — **HTML-страница сайта** (`<!DOCTYPE html>…`), не PHP-исходник.
- Вывод: файл удалён, сырого кода не отдаётся, утечки нет. Риск закрыт.

---

## Расхождения с `CalcDoc_ТЗ_внедрение_плана_v2.md`

1. Правило 9 ТЗ («WordPress не изменять вовсе») **недействительно**: сайт обслуживается
   WP, содержимое живёт в БД. Пулы 4–15 надо переписать под CPT/тему, а не под `index.html`.
2. ТЗ описывает панель `admin-panel-x7k2` — её нет; все модули заменены подменю `calcdoc`.
3. ТЗ рассчитывает на `inc/ads.php` и `js/partners.js` — обоих на проде нет.
4. `assets` в ТЗ = локальная сборка `_build/site`; прод грузит `/js/*.min.js` напрямую
   тегом `<script>` (47 файлов), `wp_enqueue` не используется.

---

*Проверка выполнена 2026-12-02. Только чтение; изменения не вносились.*

