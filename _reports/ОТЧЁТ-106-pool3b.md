# ОТЧЁТ-106 — Пул 3b: реестр и счётчики под WP

**Дата:** 02.12.2026 · **ТЗ:** `CalcDoc_ТЗ_внедрение_плана_v2.1_WP.md` (§0, §1 с правилом 1.12, §2 с 2.9–2.10, §3, пул 3b)
**Границы:** только пул 3b. Прод — **только чтение** (все скрипты подавались в `/usr/bin/php8.2` через stdin, файлы на прод не заливались, БД не писалась).

---

## 1. Сделано

### Шаг 0 — экспорт pgen-items из WP

Факт-чек локали: Local WP (`127.0.0.1:10017`, БД `local`)
`unit_pair: publish=20 / draft=30` — **50 published нет**, значит по ТЗ дамп с прода.

Прод подтвердил: `sitemap-units.xml` = 50 URL.

Экспортёр `_tools/wp/dump-pgen-items.php` (бутстрап `wp-load.php`, `WP_Query` `unit_pair`/`publish`,
`orderby=ID`) прогнан на проде в режиме чтения; JSON скачан в `content/pgen-items.json`.

Схема сверена 1:1 с существующими записями (эталон `kilogrammy-v-funty`), 15 полей, порядок ключей совпал:

| pgen-items.json | Источник в WP (`unit_pair`) |
|---|---|
| `id` | `'units-' . _cd_pair_key` |
| `cluster` | константа `units` |
| `key` | `_cd_pair_key` |
| `slug` | `post_name` |
| `title` | `post_title` |
| `url` | `_cd_legacy_path` |
| `data_json` | `_cd_unit_data` |
| `status` | `published` |
| `qa_score` / `qa_words` | `_cd_pair_qa_score` / `_cd_pair_qa_words` |
| `qa_problems` | `[]` |
| `created_at` | `post_date` (Y-m-d) |
| `published_at` | `post_date` (Y-m-d H:i) |
| `party_id` | `_cd_pair_party` |

Результат: **50 записей, все published**. Пересечение со старым файлом — 40 слагов; расхождений
по `key`/`url`/`id` — **0**; отличается только `party_id` (в старом файле пусто, WP знает партию —
p-2026-11-27-1 и т. п.). 10 новых слагов (tonny-*, uncii-*, kilogrammy-v-uncii).

sha256: было `D1CD82BB…F3EB` → стало `4DBFE3E3…00CB`.

### Шаг 1 — пересборка реестра

Две правки в `_game-test/build-tools-map.php`:

1. **pgen-ветка стала data-driven.** Было: `if (!is_file(...)) { continue; }` — юнит без локального
   статического файла выпадал из карты. Факт: на диске только **30** каталогов
   `converters/unit-converter/*/index.html`, у 20 живых slug файлов нет (`dyuymy-v-futy`,
   `metry-v-yardy`, …). Без правки пересборка дала бы 47 + 30 = **77**, а не 97.
   Стало: если файл есть — прежний `tm_item()`; если нет — запись собирается из JSON
   (`url`, `title`, `published_at`), поле `file` пустое.
2. **Пути библиотеки панели.** Панель в архиве (Э6А), `admin-panel-x7k2/inc/config.php` больше нет —
   добавлена подстановка `_archive/panel-x7k2/inc` (иначе скрипт падал на require).

Результат: `content/tools-map.json` = **97** записей
(`calculators 29, converters 8, generators 7, games 3, tools 44, total 47, pgen_published 50, static_pages 47, map_items 97`).
Идемпотентность: повторный прогон — sha256 `B06AE2DC…5F94` не изменился.

### Шаг 2 — шорткод `[cd_counts]`

Новый модуль `_tools/wp/calcdoc-core/inc/counts.php` (целевой путь на проде —
`wp-content/plugins/calcdoc-core/inc/counts.php`): 10 ключей, источник — корневой `counts.php`
(та же depth-логика), фолбэк — CPT `tool` + таксономия `tool_cat`; транзиент 6 часов,
memo на цикл, сброс на `save_post_tool` / `save_post_unit_pair` / термины.

Проверка на проде в режиме чтения (вызван только расчёт, без записи транзиента):

```
calculators 29 | finance 16 | construction 6 | auto 4 | engineering 3
generators 7 | converters 8 | games 3 | tools 44 | total 47
```

Совпадает с `counts.php` и с картой. **На прод не активирован** — ждёт «го» (§1.11б).

### Шаг 3 — массовая замена (dry-run)

Скрипт `_tools/wp/replace-counts.php` (правило 1.12): правила перенесены из `sync-counts.php`
(те же якоря `<td>…`, `Доступно N инструментов`, «в разделе …», паттерн `(?<!\d)`, русская
плюрализация); по умолчанию работает только с `post_content`, `--apply` пишет бэкап в
`_backup/wp/`, есть переключатель `--field=` для решения владельца.

**Фактический результат dry-run на проде:**

```
/ (#565): пусто — заменять нечего
/calculators/ (#566): пусто — заменять нечего
/about/ (#112): пусто — заменять нечего
проверено страниц: 3, изменено: 0, замен: 0
```

**Почему ноль — это факт, а не ошибка:** `post_content` пуст не только у этих трёх страниц,
а **у всех** записей/страниц/инструментов (`с непустым post_content: 0`). Контент живёт в мете
`_cd_main_html` + `_cd_body_html`; числа найдены в трёх местах: `#565 cd-archive-home` (главная,
draft), `#566 cd-archive-tool-archive` (`/calculators/`, draft), `#112 about` (publish).
Мета `description`/`og` не тронута (согласно §2.10 и заданию).


### Шаг 4 — архивация старого скрипта

`_game-test/sync-counts.php` → `_game-test/_archive/sync-counts.php` (`git mv`, история сохранена,
файл не удалён). Замена — модуль счётчиков (шаг 2).

### Шаг 5 — catalog.json: LEGACY и аудит покрытия

`content/catalog.json` помечен LEGACY в существующей шапке `_note` (JSON остаётся валидным, merge
читает только `groups`). Аудит покрытия: карточек 48, статических URL (без игр) 44,
**не покрыто 0** → 44/44; 4 «лишних» = хабы разделов (по §0.3 не удаляются). Записи в файл не
производились, режим `--rebuild-catalog` не запускался.

---

## 2. Файлы

| Файл | Что |
|---|---|
| `content/pgen-items.json` | перезаписан экспортом из WP: 50 published, схема без изменений. Файл в `.gitignore` (стр. 53, как и прочие контентные копии) — в git не попадает, воспроизводится экспортёром |
| `content/tools-map.json` | пересобран: 97 записей, `pgen_published` 50 |
| `_tools/wp/dump-pgen-items.php` | **новый** — экспорт published `unit_pair` → JSON (PHP 7.4+, только чтение) |
| `_tools/wp/replace-counts.php` | **новый** — замена чисел на шорткод, dry-run по умолчанию, бэкап при `--apply` |
| `_tools/wp/calcdoc-core/inc/counts.php` | **новый** — модуль `[cd_counts]` для плагина (целевой путь в шапке файла) |
| `_game-test/build-tools-map.php` | pgen-ветка data-driven; путь библиотеки панели → `_archive/` |
| `_game-test/_archive/sync-counts.php` | перемещён из `_game-test/` |
| `content/catalog.json` | шапка `_note` помечена LEGACY |
| `_backup/2026-12-02-pool3b/pgen-items.local-before.json` | бэкап прежнего pgen-items |
| `_reports/ОТЧЁТ-106-pool3b.md` | этот отчёт |

---

## 3. Проверки

- `php -l` (PHP 8.2 из Local, как на проде): `build-tools-map.php`, `dump-pgen-items.php`,
  `replace-counts.php`, `inc/counts.php` — **без ошибок**. Синтаксис 8.3+ не использован.
- Прод: `php` по умолчанию — **5.2.17**; рабочий CLI — **`/usr/bin/php8.2` (8.2.36)**.
  Все прогоны — только через `php8.2`. Это стоит зафиксировать в ТЗ: правило 1.12 говорит
  «`php script.php`», а на проде это уводит в 5.2.
- `tools-map.json`: 97 записей, `pgen_published` 50, `static_pages` 47, `map_items` 97;
  повторный прогон — sha256 не изменился (идемпотентность).
- `pgen-items.json`: 50 published; `key`/`url`/`id` совпали со старыми 40 записями (расхождений 0).
- Шорткод: расчёт на проде дал 29/16/6/4/3/7/8/3/44/47 — совпадает с `counts.php`.
- `replace-counts.php`: dry-run, 3 страницы, 0 замен (контент не в `post_content`).
- `catalog.json`: JSON валиден после правки шапки, 6 групп; покрытие 44/44.
- Прод не изменялся: ни одной записи в БД и ни одного файла на сервере (скрипты — через stdin,
  вызовы — только чтение; `set_transient`/`update_post_meta`/`wp_update_post` не выполнялись).

---

## 4. SKIP

| № | Что | Почему | Решение по умолчанию |
|---|---|---|---|
| 1 | Активация `inc/counts.php` на проде (копирование файла + `require_once` в `calcdoc-core.php`) | §1.11б: активация кода — по «го» владельца | модуль в репозитории, прод не тронут |
| 2 | Замена чисел в контенте | `post_content` пуст у всех записей; числа — в мете `_cd_main_html` | dry-run = 0 замен, ничего не менялось |
| 3 | Как обновлять числа в мете (развилка §2.10) | `do_shortcode` в плагине и теме **не вызывается** → шорткод в `_cd_main_html` не сработает | A: фильтр вывода при рендере `main-html` (без правок БД); B: `replace-counts.php --field=main_html --apply` (правит мету, бэкап есть). Нужно решение владельца |
| 4 | Числа в `description`/`og` | живут в мете `_cd_head_html`, фильтра нет | оставлены как есть; сверка — в чек-лист пула 17 |

---

## 5. Следующий шаг

1. Владелец: «го» на активацию модуля счётчиков → залить `inc/counts.php`, добавить строку include
   в `calcdoc-core.php`, проверить рендер `[cd_counts key="calculators"]` на тестовой странице.
2. Владелец: выбрать вариант A или B для чисел в мете (SKIP №3) — тогда шаг 3 закрывается полностью.
3. После приёмки пула 3b — пул 4 («Доходность облигаций», `/calculators/finance/bonds/`).
4. Перезапускать `_tools/wp/dump-pgen-items.php` после публикации новых юнитов и перед сверкой
   чисел в пуле 17 (§2.3 ТЗ).
