# ОТЧЁТ-105 — Пул 3, партия 1: 10 pgen-юнитов (локально + записи WP)

**Дата:** 27.11.2026 · **Основание:** решение владельца — вариант A: локальная публикация партии через pgen и отдельным разовым шагом создание/публикация записей `unit_pair` в WP.
**Итог:** партия 1 из 10 юнитов опубликована локально и на проде (страницы открываются, 200).

## 1. QA черновиков

`php _game-test\pool3-cli.php --qa` (панельная `pgen_qa_drafts()`): проверено **20**, все **ready**, score 85–100, текст 514–610 слов. Замечания (не блокирующие): у 2 страниц description 164 знака (норма 140–160), у 6 — только 1 внутренняя ссылка в тексте.

## 2. Партия 1 локально

- Партия **`p-2026-11-27-1`**, 10 элементов: `kilogrammy-v-grammy`, `grammy-v-kilogrammy`, `kilometry-v-metry`, `metry-v-kilometry`, `metry-v-santimetry`, `santimetry-v-metry`, `litry-v-millilitry`, `millilitry-v-litry`, `gallony-v-litry`, `litry-v-gallony`.
- `pgen_publish_party()`: **опубликовано 10, ошибок 0**; создано 10 файлов `converters/unit-converter/<slug>/index.html`; `sitemap-units.xml` 20 → **30**; строка `Sitemap:` в robots уже была; в очередь заливки (`content/changes.json`) добавлена 1 запись.
- Статусы: **published 30, ready 10**.
- **Таймер панели:** следующая публикация разрешена не раньше **2026-12-11** (cooldown 14 дней) — партия 2 штатным путём до этой даты не публикуется.

## 3. WP: 10 записей `unit_pair`

- В WP уже были черновики `unit_pair` (id **256–265**) с **пустой** метой.
- Payload собран правилами миграции (`_migration/_tools/import/lib-split.php`: head/main/body, attrs, hash = sha1 нормализованного `<main>`), данные пары — из `pgen-items.json`.
- Импорт (временный скрипт вне веб-корня): dry-run показал 10 существующих черновиков → `--apply`: **обновлено 10, ошибок 0**.
- Записано: `post_status=publish`, `post_date/post_modified=2026-11-27 04:35` (дата публикации партии) и мета — `_cd_legacy_path`, `_cd_head_html`, `_cd_body_html`, `_cd_body_attrs`, `_cd_html_attrs`, `_cd_main_html`, `_cd_import_hash`, `_cd_seo_title`, `_cd_seo_description`, `_cd_og_image`, `_cd_unit_data`, `_cd_pair_key/from/to/category/coefficient/qa_score/qa_words/batch/party`.
- Временные файлы на сервере (`pool3-payload.json`, `pool3-wp-import.php`) удалены — следов нет.

## 4. Проверки

- Все 10 URL `https://calc-doc.ru/converters/unit-converter/<slug>/` → **200**, H1 совпадает с заголовком пары, «Обновлено: 27 ноября 2026», canonical верный, на странице есть форма, таблица перевода и FAQ.
- JSON-LD: тот же набор типов, что у ранее опубликованных юнитов (BreadcrumbList, FAQPage, Question/Answer, WebPage), `dateModified` нет — **паритет** со старыми (проверено на `kilogrammy-v-funty`).
- WP: `unit_pair` — **publish 30**, draft 20.

## 5. Что требует вашего решения

1. **Прод-карта `sitemap-units.xml` пока 20 адресов** — новые 10 в неё не попали: правило 12 запрещает ручную заливку карты (единственный писатель — генератор pgen). Варианты: (а) разовое разрешение залить обновлённый `sitemap-units.xml` (30 адресов) — это ровно то, что пишет генератор; (б) дождаться публикации партии 2 на проде (но таймер — до 11.12.2026).
2. **Партия 2 (10 `ready`)** — по ТЗ публикуется после вашей приёмки партии 1; сейчас дополнительно упирается в таймер панели до 11.12.2026 (менять `PGEN_COOLDOWN_DAYS` — правка панели, нужно разрешение).
3. Оставшиеся 20 WP-черновиков `unit_pair` — не наши: 10 из партии 2 и 10 из других кластеров (`uncii-*`, `tonny-*`, `kvadratnye-*`) — не трогал.
4. Мелочи пула 2 (дата на главной, карточки блога) — без изменений.

## 6. Файлы

**Созданы:** `_game-test/pool3-cli.php`, `_game-test/pool3-wp-payload.php`, `_game-test/pool3-wp-import.php`, 10 страниц `converters/unit-converter/<slug>/index.html`, этот отчёт.
**Изменены:** `content/pgen-items.json` (20 draft → ready; 10 → published), `content/pgen-parties.json` (+партия), `sitemap-units.xml` (20 → 30), `content/changes.json` (очередь заливки).
**Бэкап до работы:** `_backup/2026-11-27-pool3/` (pgen-items, pgen-parties, pgen-clusters, sitemap-units, robots).

**Куда смотреть (правило 11):** локальный предпросмотр — http://127.0.0.1:8099/converters/unit-converter/kilogrammy-v-grammy/ ; живая страница — https://calc-doc.ru/converters/unit-converter/kilogrammy-v-grammy/ ; карта — `sitemap-units.xml` в корне (30 адресов).

Токены: чтений файлов — 4, правок — 5
