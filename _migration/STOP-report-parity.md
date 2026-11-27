# STOP — Фаза 3, приёмка parity (29.10.2026)

## 1. Итог

Приёмка **parity 116/116 закрыта** на локальном WordPress `http://calcdocwp.local`.
Прод не трогался, WP-БД (кроме двух локальных опций названия/описания сайта), плагин
`calcdoc-core` 1.1.0, схема БД 6 и тема `calcdoc` 0.3.0 не менялись.

Сверка больше не ограничивается непустотой полей: `crawl-parity.php` сравнивает
с зеркалом прода **значения** title, description, canonical, og:image и **число `<h1>`**,
а также набор слотов `<!--SLOT:*-->` и нормализованный `<main>`.

## 2. Фактический прогон

Команда: `php -c <php.ini> _migration\_tools\crawl-parity.php`
(лог — `_migration\_tools\parity-phase3.log`).

| Показатель | Значение |
|---|---|
| URL из `sitemap.xml` + `sitemap-units.xml` | 116 |
| `<main>` совпал | **116** |
| `<main>` расхождений | **0** |
| Не-200 ответов | **0** |
| title: расхождений | **0** |
| description: расхождений / пустых | **0 / 0** |
| canonical: расхождений / пустых | **0 / 0** |
| h1: расхождений | **0** |
| og:image: расхождений / пустых | **0 / 3** |
| слоты: расхождений | **0** |
| `field_diff_paths` | пусто |
| `main_diff_paths` | пусто |

CSV: 116 строк, 19 колонок в каждой (проверено построчно), заголовок и массив `$rows[]`
совпадают по индексам 0–18.

Повторный прогон после правки `blogname`/`blogdescription` дал те же цифры: 116/116,
0 расхождений. То есть исправление динамических страниц не задело сохранённые головы.

Два «некрасивых» числа — **свойства прода, а не расхождения** (live = prod):

- `h1_not_one = 1`: `/blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/` —
  по 2 `<h1>` и на проде, и локально;
- `og_empty = 3`: `/contact/`, `/popular/`, `/reviews/` — og:image нет ни на проде, ни локально.

## 3. Служебные страницы и динамика

| Адрес | Ответ | Что это |
|---|---|---|
| `http://calcdocwp.local/search.html` | 200, 28 355 Б | статическая страница поиска, форма в поле `#searchBox`, данные — `js/search-index.js` |
| `http://calcdocwp.local/js/search-index.js` | 200, 89 864 Б | индекс, собранный из WP |
| `http://calcdocwp.local/reviews/` | 200, 37 405 Б | импортированная страница отзывов |
| `http://calcdocwp.local/popular/` | 200, 38 289 Б | импортированная страница «Популярное» |
| `http://calcdocwp.local/wp-json/calcdoc/v1/stats?peek=1` | 200, 197 Б | REST счётчика |
| `http://calcdocwp.local/net-takoy-stranicy-f3/` | 404, 26 933 Б | шаблон 404 темы |

Отдельно исправлена локальная опция `blogname`: было заводское `calcdoc_wp`, стало `CalcDoc`;
`blogdescription` заполнено описанием главной прода. После правки 404 отдаёт
`<title>Страница не найдена — CalcDoc</title>` и описание прода, REST `name=CalcDoc`.
Сохранённые `<head>` 116 страниц не затронуты — их значения по-прежнему совпадают с зеркалом.

`/search/?q=...` возвращает 404 и это **не регрессия**: такого маршрута нет в карте,
поиск на сайте — статический `/search.html` (проверено: в нём нет `<form>`, запрос читает JS).

## 4. Что осталось вне parity

Это не блокирует 116/116, но относится к Фазе 3 и должно закрываться отдельно:

1. вывод одобренных отзывов на `/reviews/` средствами темы — **закрыто 29.10.2026**:
   тема `calcdoc` 0.4.0 выводит 7 опубликованных отзывов, черновики скрыты,
   разметка и JSON-LD совпали с импортированными байт-в-байт; отчёт —
   `_migration\STOP-report-reviews.md`;
2. генерация/обновление `sitemap.xml` и `sitemap-units.xml` при публикации —
   **закрыто 29.10.2026**: плагин `calcdoc-core` 1.2.0 пересобирает карты и RSS
   на `save_post`/удаление/снятие, исторические `lastmod` сохранены; отчёт —
   `_migration\STOP-report-seo-files.md`;
3. решение по рендеру баннеров/РСЯ в слоты — **решено 29.10.2026: не включаем**
   в Фазе 3, слоты остаются пустыми, как на проде; данные баннеров/слотов
   сохраняются, отчёт — `_migration\STOP-report-ads.md`;
4. остальные пункты `STOP-report-e3.md` §5.

## 5. Файлы и ссылки для проверки

- отчёт: `_migration\STOP-report-parity.md`;
- инструмент: `_migration\_tools\crawl-parity.php`;
- лог: `_migration\_tools\parity-phase3.log`;
- CSV: `_migration\backup\import-report-2026-10-27\parity.csv` и снимок `parity-phase3.csv`;
- сводка: `...\parity-summary.txt` и снимок `parity-summary-phase3.txt`;
- глазами: `http://calcdocwp.local/`, `http://calcdocwp.local/reviews/`,
  `http://calcdocwp.local/search.html`, `http://calcdocwp.local/net-takoy-stranicy-f3/`.

Токены: чтений файлов — 7, правок — 9.
