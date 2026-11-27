# Единый источник = WordPress: Э2 и Э3 (27.11.2026)

ТЗ: `CalcDoc_ТЗ_единый_источник_WP.md`. Аудит-основа: `_reports/wp-source-audit-2026-11-27.md`.
Прод: `https://calc-doc.ru`. Ниже — только факты, проверенные на живом сайте.

## 1. Итог

| Этап | Что сделано | Проверено |
|---|---|---|
| **Э2** | 5 архивов перенесены из опции `cd_raw_pages` в WP-страницы (id 565–569) + флаг `calcdoc_raw_from_pages` | 5 URL — 200, контент байт-в-байт; `sitemap.xml` 111, `sitemap-units.xml` 30 — без изменений |
| **Э3** | Партия 2 (10) + «сироты» (10) → одна партия WP-pgen `p-2026-11-27-1`, публикация штатным `calcdoc_pgen_publish_party()` | 20/20 publish; `unit_pair` = 50 published / 0 draft; `sitemap-units.xml` 50; `sitemap.xml` 111 |
| — | Удаление 105 файлов `index.html` | **не выполнено**: даёт 403, откат из tar. Отложено решением владельца |

## 2. Э2 — архивы в WP-страницы

**Код (прод, плагин `calcdoc-core`):** `inc/main-html.php` — добавлена `calcdoc_raw_page_from_wp()`; при включённой опции `calcdoc_raw_from_pages` контент архива берётся из `page` с метой `_cd_legacy_path`, иначе — из `cd_raw_pages` (fallback сохранён). Бэкап файла: `main-html.php.bak-20261127-pages`, `php -l` чистый.

**Страницы:** 565 `/`, 566 `/calculators/`, 567 `/converters/unit-converter/`, 568 `/games/`, 569 `/glossary/` — draft, вне карт, меты `_cd_head/_cd_main_html/_cd_body_html/_cd_body_attrs/_cd_html_attrs/_cd_hash` из опции.

**Скрипт миграции:** `_migration/raw-pages-to-pages.php` (dry-run по умолчанию, `--apply`, `--flag=on|off`, идемпотентный).

**Контроль:** размеры мет совпали с опцией (70 816 / 23 893 / 16 262 / 20 031 / 5 753); все 5 URL — 200, содержимое совпало с прежним до байта; карты не изменились. Откат — `--flag=off` (и/или удалить страницы).

## 3. Э3 — один pgen, одна история публикаций

**Состояние до:** таблица `wp_cd_pgen_parties` — 3 записи: `p-2026-09-28-1` (published), `p-2026-10-09-2` (published 12.10), `p-2026-10-19-1` (**ready**, 10 «сирот» 276–285). Свободных черновиков — 10 (партия 2, 266–275). Таймер WP-pgen: `can_publish=true`, 46 дней с прошлой публикации (следующая дата 26.10.2026), кластер не заморожен.

**Важный нюанс:** у всех 20 черновиков мета была пустой (`_cd_main_html=0`) — «голый» `publish` дал бы пустые страницы. Поэтому сначала рендер и заливка мет.

**Шаги:**
1. `_game-test/pool3b-prepare.php` — рендер 20 страниц через `pgen_render()` (только локально, без записи на прод), payload: head/body/main/attrs/hash/unit_data/pair; все 20 пар найдены в датасете панели (коэффициенты сверены).
2. `_game-test/pool3-wp-import.php --meta-only --apply` — меты залиты в черновики 266–285 по `wp_id`, статусы не менялись (проверено: 20/20 с метой, все draft).
3. `_game-test/pool3b-publish.php`: бэкап таблицы партий → партия `p-2026-11-27-1` (20 items, ready) → `calcdoc_pgen_publish_party()` → **20/20 publish**; удалена устаревшая готовая партия `p-2026-10-19-1` (её элементы вошли в новую).

**Результат:** `last_published_at=2026-11-27 05:38:29`; `unit_pair` 50 published / 0 draft; `sitemap-units.xml` 30 → **50** (lastmod: 2026-09-28, 2026-10-12, 2026-11-27); `sitemap.xml` остался 111; `debug.log` отсутствует.

**Проверка 20 URL** (все 200, H1 корректный, 40,7–42,6 КБ): `dyuymy-v-futy`, `futy-v-dyuymy`, `metry-v-yardy`, `yardy-v-metry`, `uncii-v-grammy`, `grammy-v-uncii`, `celsiy-v-kelviny`, `kelviny-v-celsiy`, `kvadratnye-metry-v-kvadratnye-futy`, `kvadratnye-futy-v-kvadratnye-metry`, `kilogrammy-v-uncii`, `tonny-v-milligrammy`, `tonny-v-grammy`, `tonny-v-kilogrammy`, `tonny-v-uncii`, `tonny-v-funty`, `uncii-v-milligrammy`, `uncii-v-kilogrammy`, `uncii-v-tonny`, `uncii-v-funty`.

Не задето: `/`, `/calculators/`, `/converters/unit-converter/`, `/games/`, `/glossary/`, `/blog/`, `/glossary/ndfl.html`, страницы партии 1 (`kilogrammy-v-funty`, `milligrammy-v-grammy`) — 200.

## 4. Инцидент: удаление 105 файлов и откат

- Бэкап: `~/backups/static-dups-2026-11-27.tar.gz` (105 файлов, 1,26 МБ).
- После `rm` архивы и страницы-каталоги отдали **403**: в `.htaccess` блок «CUTOVER static directory fallback» пускает каталог в WP только при наличии `index.html`; без файла запрос уходит в Apache (листинг запрещён, `index.php` в подпапке нет).
- Откат: `tar -xzf` → все 105 файлов на месте, 16 контрольных URL — 200, контент тот же. **Сайт в исходном состоянии.**
- Решение владельца: файлы оставить, к вопросу вернуться позже (варианты — правка правила `.htaccess` либо замена файлов на минимальные заглушки).

## 5. Что осталось

1. **Э1** — убрать контентные `index.html` из деплой-листов панели (локальные копии в `_build/`), прод не трогая.
2. **Э4** — один писатель карт: зафиксировать, что `sitemap*.xml`/`rss.xml` пишет только плагин; поправить правило 12 в `.clinerules`.
3. **Э5–Э6** — по решению владельца (статическая сборка, судьба панели).
4. **Э7** — финальная приёмка.
5. Дата `dateModified` в head архива `/converters/unit-converter/` (2026-09-24 → 2026-10-27) — правка страницы 567.
6. Удаление 105 файлов-«маркеров» — после решения по `.htaccess`.
7. **Внутренние ссылки на 50 конвертеров.** Найдено при проверке: архив `/converters/unit-converter/` — лендинг с виджетом, **списка страниц не содержит** (упоминаний слагов — 0); карточка конвертера ссылается только на обратную пару, `/converters/` — на архив. Итог: 50 страниц доступны из карты сайта и по ссылкам обратных пар, но **хаба-списка нет** (это было и до Э3, для 30 страниц). Рекомендация: собрать на странице 567 блок-список всех 50 конвертеров (генерация из `unit_pair` по алфавиту/категориям) — отдельным шагом, с проверкой вёрстки.

## 6. Артефакты

- Код/скрипты: `_migration/raw-pages-to-pages.php`, `_game-test/pool3b-prepare.php`, `_game-test/pool3b-publish.php`, `_game-test/pool3-wp-import.php` (+флаг `--meta-only`).
- Бэкапы на проде: `main-html.php.bak-20261127-pages`, `~/backups/static-dups-2026-11-27.tar.gz`, `~/backups/pgen-parties-2026-11-27.json`.
- Временные файлы на проде (`/tmp/pool3b-*`) удалены.
