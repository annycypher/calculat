# STOP-отчёт: этап Э3 — экраны админки и поисковый индекс

Дата: 28.10.2026. Плагин `calcdoc-core` 1.0.0 → **1.1.0**, схема БД 5 → **6**.
Прод и статический сайт не тронуты: работа только на локальном `calcdocwp.local`.

## 1. Что сделано

Добавлены `inc/e3.php` (данные и проверки) и `inc/admin-e3.php` (экраны, формы, мета-боксы).
В меню «CalcDoc» появились 10 пунктов:

| Экран | Slug | Что умеет |
|---|---|---|
| Массовая мета | `calcdoc-meta-bulk` | шаблон title/description, подстановки `[Название]`, `[H1]`, `[Адрес]`, `{type}`, `{category}`, `{site}`; предпросмотр «было → станет»; применение, в том числе AJAX без перезагрузки |
| Каталог | `calcdoc-catalog` | рубрики `tool_cat`, поле `menu_order`; фронт `/calculators/` и архивы рубрик сортируются по порядку |
| Новый инструмент | `calcdoc-add-tool` | черновик `tool` с рубрикой, слагом, шаблоном и мета; чек-лист 14 шагов с автопроверками (страница, мета, SEO-текст, sitemap, каталог, входящие ссылки, поиск, реклама, техпроверка) |
| Глоссарий | `calcdoc-glossary` | список 10 терминов, ссылки на редактор; мета-бокс `_cd_short`, `_cd_tool_url`, `_cd_tool_title`, дата |
| Баннеры | `calcdoc-banners` | 2 записи, слот, картинка, alt, ссылка, вес, период, адреса показа, ротация |
| Рекламные блоки | `calcdoc-ads` | CPT `ad_slot`, 11 имён слотов, код/тип/высота/адреса/риск; коды не вставляются, контейнеры пустые как на проде |
| Отзывы | `calcdoc-reviews` | 7 записей; одобрить, снять, удалить; оценка, страница, текст; подсветка слов из чёрного списка |
| Перелинковка | `calcdoc-links` | снимок `links.json`: сводка, сироты, слабые, топ, битые; загрузка нового снимка |
| Спрос (Вордстат) | `calcdoc-wordstat` | кластеры, топ фраз, поиск, история загрузок, покрытие топ-100, загрузка CSV |
| Настройки | `calcdoc-settings-e3` | бренд, почта, соцсети, чёрный список, реклама, тема, глоссарий, автопубликация, техобслуживание, часы входа; кнопка пересборки индекса |

Плюс генератор `js/search-index.js`: 106 записей, 89 864 Б; главная и все публичные типы
(`post`, `page`, `tool`, `unit_pair`, `glossary`, `game`). Пересобирается после сохранения записи
(один раз в конце запроса) и вручную из «Настроек».

Схема: `wp_cd_wordstat_loads`, `wp_cd_wordstat_phrases` (уникальный ключ `phrase_cluster`),
CPT `ad_slot`; `CALCDOC_CORE_DB_VERSION = '6'`.

## 2. Импорт данных

| Источник | Результат |
|---|---|
| `content\links.json` | 121 страница, 5 132 ребра в `wp_cd_links`; сводка 26 сирот / 16 слабых / 79 в топе / 3 битых |
| `content\wordstat.sqlite` | 144 913 уникальных фраз в 184 кластерах, суммарная частота 507 557 852; исходные 149 234 строки свернулись по паре «фраза + кластер» |
| `content\settings.json` | email `info@calc-doc.ru`, 6 слов чёрного списка, maintenance/login hours, socials; `auto_publish_off` сохранён |
| `js/search-index.js` | 106 записей, 89 864 Б |

Ограничения миграции:
- 217 старых загрузок Вордстата свёрнуты в одну запись миграции; фразы и кластеры сохранены;
- вывод одобренных отзывов на `/reviews/` — задача темы (Фаза 3), экран только меняет статус;
- рендер баннеров/РСЯ в слоты не включался: контейнеры пустые, как на проде.

## 3. Чем проверено

| Проверка | Результат |
|---|---|
| `php -l` всех PHP плагина | **29 файлов, 0 ошибок** |
| `block-e3-test.php` | **98 OK / 0 FAIL** |
| HTTP-обход 10 экранов под администратором | **0 FAIL**, все HTTP 200, PHP-замечаний нет, меню содержит 10 пунктов |
| Регрессии F2 / F1 | **189/0** / **118/0** |
| Регрессии A/B, C, D, E | B **35/0**, C **68/0**, D **83/0**, E **100/0** |
| Повторный `block-e3-import.php` | links 5 132, wordstat — пропуск (уже загружено), индекс 106 |
| Живые адреса | `/calculators/`, `/glossary/`, `/popular.json`, `/reviews/`, `/js/search-index.js` — HTTP 200 |
| Счётчик | `/api/stats.php?peek=1` — HTTP 200, `tools:43`, `users_all_time:306`, totals 284/1440 |

Логи: `_migration\_tools\block-e3-test.php.log`, `e3-http.log`, `e3-import-rerun.log`,
`block-f2-test.php.log`, `block-f1-test.php.log`, `block-c-test.php.log`, `block-d-test.php.log`,
`block-e-test.php.log`, `block-b-test.php.log`.

## 4. Что проверить глазами

Локально:

- меню: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc`;
- массовая мета: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-meta-bulk`;
- каталог: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-catalog`;
- новый инструмент: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-add-tool`;
- глоссарий: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-glossary`;
- баннеры: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-banners`;
- рекламные блоки: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-ads`;
- отзывы: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-reviews`;
- перелинковка: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-links`;
- Вордстат: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-wordstat`;
- настройки: `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-settings-e3`.

## 5. Осталось

1. Фаза 3: parity 116/116 — **закрыто 29.10.2026** (см. `STOP-report-parity.md`).
2. Вывести одобренные отзывы на `/reviews/` средствами темы — **закрыто 29.10.2026**:
   тема `calcdoc` 0.4.0, отчёт `_migration\STOP-report-reviews.md`.
3. Обновлять `sitemap.xml`, `sitemap-units.xml` и `rss.xml` при публикации —
   **закрыто 29.10.2026**: плагин `calcdoc-core` 1.2.0, отчёт
   `_migration\STOP-report-seo-files.md`.
4. Решить, включать ли рендер баннеров/РСЯ в слоты — **решено 29.10.2026:
   не включаем** в Фазе 3, контейнеры остаются пустыми; данные сохранены,
   отчёт `_migration\STOP-report-ads.md`.
5. При необходимости — восстановить 217 записей истории загрузок Вордстата и привязать фразы к ним.
6. Прод: залить новые файлы плагина и обновить версию/схему после синхронизации.

Токены: чтений файлов — 20, правок — 90 (включая документацию).
