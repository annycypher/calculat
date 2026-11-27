# STOP-report E — данные соцсетей и виджет на WordPress

Дата: 28.10.2026. Блок **E** фазы 2 (`calcdoc-core` 0.8.0, схема БД без изменений).
Прод не тронут: всё проверено на локальном сайте `http://calcdocwp.local`.

## Что сделано

### 1. Виджет «Соцсети» получает каналы из опции WP

- Новый файл `wp-content/plugins/calcdoc-core/inc/widget.php`:
  - `calcdoc_social_widget_channels()` — публичный список: только `enabled`, только
    `http(s)`-ссылка, максимум 12, порядок как в реестре; поля ровно
    `platform`, `name`, `title`, `url`;
  - `calcdoc_social_widget_payload()` — тот же ответ, что отдавал файловый API:
    `{ok, updated, channels}`; `updated` — самая поздняя правка реестра;
  - REST `GET /wp-json/calcdoc/v1/social` (`permission_callback => __return_true`,
    `Cache-Control: public, max-age=300`, `X-Content-Type-Options: nosniff`);
  - разметка подключения и вставка в `<head>`.

- У темы нет `wp_head()`: она печатает сохранённый `<head>` через
  `calcdoc_head_html()` / `calcdoc_bare_head_html()`. Виджет подключён фильтрами
  этих функций. Важная находка: сохранённая голова перенесённых страниц **не
  содержит `</head>`** — его печатает шаблон темы уже после фильтра. Поэтому
  разметка либо вставляется перед `</head>` (если он есть в строке), либо
  дописывается в конец головы. Повторный вызов и страницы с ручным подключением
  не дублируют теги (проверка по `social-widget.css`).

- Файлы виджета лежат в плагине: `assets/social-widget.css`, `assets/social-widget.js`
  (побайтово те же, что `calc_docs\social-widget.css` и `calc_docs\js\social-widget.js`;
  тест сверяет md5). В `js/social-widget.js` добавлено чтение адреса API из
  `window.CALCDOC_SOCIAL_API`; старые варианты (`data-api`, `/api/social.php`)
  сохранены — статичный сайт продолжает работать как раньше.

### 2. Старый адрес `/api/social.php` на WordPress

Файл в корне сайта больше не читает `content/social/channels.json`: он грузит
`wp-load.php` и отдаёт `calcdoc_social_widget_payload()` с теми же заголовками.
Исходник для заливки: `_migration\wp-root\api\social.php`; локальная копия уже
заменена, старая версия сохранена в `_migration\backup\wp-root-before-e\api\social.php`.

### 3. Перенос данных

Новый импортёр `_migration\_tools\block-e-import.php` (запуск
`_migration\_tools\wp.cmd eval-file _migration\_tools\block-e-import.php`):

| Файл старой панели | Куда | Поведение |
|---|---|---|
| `channels.json` | опция `calcdoc_social_channels` | через `calcdoc_social_import()`, поиск по `id` |
| `stats-history.json` | `wp_cd_social_snapshots` | пара «канал + дата», без дублей |
| `posts-log.json` | `wp_cd_social_marks` | статья + канал + дата; понимает и `channel_id`, и старое `channel` |
| `tg-allowlist.json` | опция `calcdoc_tg_users` | по Telegram ID, `added` из файла |
| `tg-state.json` | опция `calcdoc_tg_state` | offset и счётчики только вперёд |
| `telegram.json` | опция `calcdoc_social_bot` | только если токена ещё нет; в отчёт — маска |

Новый `calcdoc_tg_import()` в `inc/bot.php` идемпотентен: повторный прогон
обновляет людей, не размножает их и не откатывает offset (иначе бот перечитал бы
старые сообщения).

Фактический прогон на локальном сайте (зеркало прода `prod-2026-10-27`):
`channels_updated 8`, снимков 0 и отметок 0 (на проде этих файлов нет),
доступов +1 (`@AnnyCypher`), offset 0 (в файле прода offset 0), токен перенесён
маской `8905573604:…bCHM`. Второй прогон: `channels_created 0, channels_updated 8`,
людей +0 — дублей нет.

## Чем проверено

| Проверка | Результат |
|---|---|
| `php -l` — `widget.php`, `bot.php`, `calcdoc-core.php`, `block-e-import.php`, `block-e-test.php`, мостик | 6/6 без ошибок |
| `node --check js/social-widget.js` | OK |
| `_migration\_tools\wp.cmd eval-file _migration\_tools\block-e-test.php` | **100 OK / 0 FAIL** |
| Регрессия `block-c-test.php` | 68 OK / 0 FAIL |
| Регрессия `block-d-test.php` | 83 OK / 0 FAIL |
| `GET /wp-json/calcdoc/v1/social` | 200, `public, max-age=300`, 2 канала, служебных полей нет |
| `GET /api/social.php` (мостик) | 200, тот же JSON с кириллицей без `\u` |
| Главная и статья `/blog/vznosy-ip-2026/` | по одному подключению `social-widget.css` и `.js`, адрес API в `window.CALCDOC_SOCIAL_API` |
| Браузер (CDP, десктоп 1280×900) | панель открыта, строк 2: «ВКонтакте», «WhatsApp», ссылки из опции |
| Браузер (CDP, мобильный 360×800) | нижний лист 360×800, строк 2, горизонтальной прокрутки нет |
| Ассеты плагина | `social-widget.css` 6 566 Б, `social-widget.js` 11 062 Б — 200 |

Что именно проверяет `block-e-test.php`: лимит 12, отсев выключенных, пустых и
`javascript:`-ссылок, подписи площадок и `other`, состав полей (нет `mode`,
`note`, `token`), REST без авторизации, пустой реестр, заголовки кэша, вставка
в `<head>` с `</head>` и без него, отсутствие дублей, совпадение файлов плагина
и сайта, `calcdoc_tg_import()` (создание, повтор, offset вперёд, пустой payload),
помощники импортёра, мостик (`wp-load.php`, вызов плагина, никакого `json_decode`
реестра).

## Снимки и адреса для проверки глазами

- Главная с открытой панелью (десктоп):
  `http://calcdocwp.local/#social` → снимок
  `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots\wp-social-widget-desktop.png`
- То же на телефоне 360×800:
  `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots\wp-social-widget-mobile.png`
- Экран админки «CalcDoc → Соцсети» (белый список, напоминания, приём сообщений):
  `http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-social`
- REST-ответ: `http://calcdocwp.local/wp-json/calcdoc/v1/social`
- Старый адрес (мостик): `http://calcdocwp.local/api/social.php`

## Что сделать владельцу

1. Посмотреть панель виджета на главной: `http://calcdocwp.local/#social` —
   должны быть «ВКонтакте» и «WhatsApp» (только каналы с ссылкой).
2. Посмотреть экран `CalcDoc → Соцсети`: «Приём сообщений» выключен, в белом
   списке `@AnnyCypher`, в напоминаниях — сегодняшняя сводка.
3. На проде при переезде: залить плагин 0.8.0, затем один раз выполнить
   `wp eval-file _migration/_tools/block-e-import.php` (перенесёт реестр, белый
   список, состояние и токен). Токен на проде уже в базе — импорт его не тронет.
4. **После** любой полной синхронизации статики залить `api/social.php` из
   `_migration\wp-root\api\social.php`: иначе общий sync вернёт файловую версию.
5. Добавить системный cron на проде: `wp cron event run --due-now` каждые 5 минут
   (нужен и суточному сбору соцсетей 08:20, и опросу бота, когда его включат).
6. Приём сообщений бота по-прежнему выключен. Порядок включения: токен →
   написать боту `/start` → вписать ID в белый список → включить приём.

## Что осталось

- **Блок F1** (SEO-центр, GSC-дашборд, скорость) — следующий; затем F2-аналитика.
- `calcdoc_stats_cache` пуста до F2: `/stats` в боте честно отвечает «данных нет».
- На проде нет `stats-history.json` и `posts-log.json` — история цифр и отметки
  начнутся с нуля, задним числом не восстанавливаются.
- В статичном репозитории `api/social.php` остался файловым (для старого сайта);
  WordPress использует мостик из `_migration\wp-root`. После переезда статичную
  версию можно удалить вместе со старым сайтом.

Токены: чтений файлов — 26, правок — 27
