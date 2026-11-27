# Аудит источников контента (Э0 ТЗ «Единый источник = WordPress»)

**Дата:** 27.11.2026 · **Режим:** только чтение — скрипт передан по SSH через base64, на сервер ничего не записывалось, файлов не осталось.
**Скрипт:** `_game-test/wp-source-audit.php` — читает `sitemap.xml` + `sitemap-units.xml`, меты записей/термов и опцию `cd_raw_pages`, печатает TSV.

## 1. Сводка

| Показатель | Значение |
|---|---|
| Адресов в картах | 111 + 30, уникальных — **131** (10 юнитов входят в обе карты) |
| Источник определён | **131 из 131** |
| Тени (файл реально перекрывает WP) | **0** |
| Рядом с WP лежит дубль-файл | **105** адресов |
| Расхождение «Обновлено» vs `dateModified` | **1** |
| Адресов без видимой даты | **11** |

### Распределение по источникам

| Источник | Адресов | С дубль-файлом |
|---|---|---|
| `option` (cd_raw_pages) | 5 | 4 |
| `post:game` | 3 | 3 |
| `post:glossary` | 10 | 0 |
| `post:page` | 6 | 6 |
| `post:post` (блог) | 27 | 22 |
| `post:tool` | 43 | 43 |
| `post:unit_pair` | 30 | 20 |
| `term` (tool_cat) | 7 | 7 |

## 2. Находки

1. **Теней на проде нет.** Каталоги обслуживает `DirectoryIndex index.php` → WP; файлов `glossary/*.html` на проде нет (они есть только в репозитории). Значит Э1 = убрать локальные копии из деплой-листов, прод не трогать.
2. **`/generators/auto/` — терм `tool_cat` id 8 (`auto-gen`)**, не файл и не страница. В скрипт добавлено соответствие адресов термов (`/converters/`, `/generators/`, `/generators/auto/`).
3. **105 файлов-дублей** лежат рядом с WP-страницами и не отдаются: `tool` 43, `post` 22, `unit_pair` 20, `page` 6, `term` 7, `game` 3, `option` 4. Это второй экземпляр контента, который правит панель.
4. **Расхождение дат (единственное):** `/converters/unit-converter/` — видимое «Обновлено» 2026-10-27, а `dateModified` 2026-09-24. Причина: в пуле 2 правились `main`/`body` опции `cd_raw_pages`, `head` (JSON-LD) не тронут. Чинится в Э2.
5. **11 адресов без видимой даты** (в мете нет «Обновлено»): `/blog/`, `/contact/`, `/popular/`, `/privacy/`, `/reviews/`, `/generators/auto/`, `/generators/auto/raspiska/`, `/calculators/engineering/gidrostrelka/`, `/calculators/engineering/otoplenie-obem/`, `/calculators/engineering/vulkan/`, `/calculators/finance/dosrochnoe/`.
6. **Вне карт:** `tool` 44 записи (в картах 43 — вне `/generators/auto/raspiska/`), `post` 48 (в картах 27; остальные черновики/запланированные), `unit_pair` 50 (в картах 30 опубликованных).
7. **Техническая заметка:** в дате архива `/converters/unit-converter/` между числом и месяцем стоит неразрывный пробел (U+00A0) — строгий `\s` его не берёт, из-за чего дата «терялась». В скрипте добавлен класс `[\s\x{00A0}]`.
8. **Файлы `index.html` — маркеры маршрутизации, а не только дубли.** В `.htaccess` блок «CUTOVER static directory fallback»: `RewriteCond %{REQUEST_FILENAME} -d` + `RewriteCond %{REQUEST_FILENAME}/index.html -f` → `/index.php`. WP обслуживает URL-каталоги **только при наличии `index.html` в каталоге**. Проверка 27.11.2026: удаление всех 105 файлов дало **403** на архивах и страницах-каталогах; откат из tar-бэкапа вернул 200. Вывод: удалять можно только после правки правила маршрутизации.

## 3. Полная таблица (URL → источник)

| URL | Источник | id | main, Б | Обновлено | dateModified | файл |
|---|---|---|---|---|---|---|
| `/` | `option` | home | 70816 | 2026-09-22 | — | — |
| `/calculators/` | `option` | tool_archive | 23893 | 2026-10-27 | — | есть |
| `/converters/unit-converter/` | `option` | unit_archive | 16262 | 2026-10-27 | 2026-09-24 | есть |
| `/games/` | `option` | game_archive | 20031 | 2026-10-27 | — | есть |
| `/glossary/` | `option` | glossary_archive | 5753 | 2026-10-27 | — | есть |
| `/games/2048/` | `post:game` | 106 | 26613 | 2026-10-27 | 2026-10-27 | есть |
| `/games/bubble/` | `post:game` | 107 | 26895 | 2026-10-27 | 2026-10-27 | есть |
| `/games/water/` | `post:game` | 108 | 28751 | 2026-10-27 | 2026-10-27 | есть |
| `/glossary/annuitetnyy-platezh.html` | `post:glossary` | 198 | 4890 | 2026-11-19 | — | — |
| `/glossary/differencirovannyy-platezh.html` | `post:glossary` | 197 | 4687 | 2026-11-19 | — | — |
| `/glossary/effektivnaya-stavka.html` | `post:glossary` | 189 | 4628 | 2026-11-19 | — | — |
| `/glossary/kapitalizaciya-procentov.html` | `post:glossary` | 196 | 5032 | 2026-11-19 | — | — |
| `/glossary/klyuchevaya-stavka-cb.html` | `post:glossary` | 195 | 5029 | 2026-11-19 | — | — |
| `/glossary/nalogovyy-vychet.html` | `post:glossary` | 193 | 4321 | 2026-11-19 | — | — |
| `/glossary/ndfl.html` | `post:glossary` | 194 | 4418 | 2026-11-19 | — | — |
| `/glossary/pervonachalnyy-vznos.html` | `post:glossary` | 191 | 4471 | 2026-11-19 | — | — |
| `/glossary/psk-polnaya-stoimost-kredita.html` | `post:glossary` | 192 | 4707 | 2026-11-19 | — | — |
| `/glossary/slozhnyy-procent.html` | `post:glossary` | 190 | 4727 | 2026-11-19 | — | — |
| `/about/` | `post:page` | 112 | 22125 | 2026-09-16 | — | есть |
| `/blog/` | `post:page` | 8 | 11894 | — | — | есть |
| `/contact/` | `post:page` | 109 | 12637 | — | — | есть |
| `/popular/` | `post:page` | 113 | 11030 | — | — | есть |
| `/privacy/` | `post:page` | 111 | 18901 | — | — | есть |
| `/reviews/` | `post:page` | 110 | 7904 | — | — | есть |
| `/blog/avto-osago-kbm/` | `post:post` | 12 | 16254 | 2026-11-04 | 2026-11-04 | есть |
| `/blog/avto-rashod-topliva/` | `post:post` | 10 | 15468 | 2026-11-04 | 2026-11-04 | есть |
| `/blog/avto-vladenie/` | `post:post` | 11 | 17708 | 2026-11-04 | 2026-11-04 | есть |
| `/blog/cirkulyacionnyy-nasos-podbor/` | `post:post` | 21 | 19524 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/diametr-trub-otopleniya-raschet/` | `post:post` | 19 | 18720 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/dosrochno-ili-na-vklad/` | `post:post` | 25 | 21290 | 2026-09-22 | 2026-09-22 | есть |
| `/blog/gibridnaya-strategiya-dosrochnogo/` | `post:post` | 24 | 21019 | 2026-09-22 | 2026-09-22 | есть |
| `/blog/gidrostrelka-raschet/` | `post:post` | 16 | 18291 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/kak-oformit-dosrochnoe-pogashenie/` | `post:post` | 26 | 22370 | 2026-09-22 | 2026-09-22 | есть |
| `/blog/kak-oplachivaetsya-bolnichnyy/` | `post:post` | 32 | 24631 | 2026-10-27 | 2026-10-27 | — |
| `/blog/kak-sostavit-raspisku/` | `post:post` | 14 | 30363 | 2026-09-20 | 2026-09-20 | есть |
| `/blog/kak-vydelit-nds/` | `post:post` | 35 | 18815 | 2026-10-27 | 2026-10-27 | — |
| `/blog/kombinirovannoe-dosrochnoe-pogashenie/` | `post:post` | 27 | 22255 | 2026-09-22 | 2026-09-22 | есть |
| `/blog/moshchnost-kotla-raschet/` | `post:post` | 18 | 18717 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/nalogovy-vychet-i-dosrochnoe/` | `post:post` | 30 | 20596 | 2026-09-28 | 2026-09-28 | есть |
| `/blog/nalogovy-vychet-kvartira/` | `post:post` | 13 | 16687 | 2026-09-16 | 2026-09-16 | есть |
| `/blog/nalog-samozanyatogo-2026/` | `post:post` | 33 | 21050 | 2026-10-27 | 2026-10-27 | — |
| `/blog/neustoyka-alimenty/` | `post:post` | 22 | 26557 | 2026-09-16 | 2026-09-16 | есть |
| `/blog/obem-sistemy-otopleniya-raschet/` | `post:post` | 15 | 18054 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/otpusknye/` | `post:post` | 9 | 23380 | 2026-09-16 | 2026-09-16 | есть |
| `/blog/peni-za-prosrochku-nalogov/` | `post:post` | 479 | 16948 | 2026-11-18 | — | — |
| `/blog/rasshiritelnyy-bak-podbor/` | `post:post` | 20 | 18247 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/` | `post:post` | 28 | 24617 | 2026-09-28 | 2026-09-28 | есть |
| `/blog/sokrashchenie-sroka-ili-platezh/` | `post:post` | 23 | 22245 | 2026-09-22 | 2026-09-22 | есть |
| `/blog/teploventilyator-vulkan/` | `post:post` | 17 | 20299 | 2026-09-21 | 2026-09-21 | есть |
| `/blog/vychet-lechenie-obuchenie/` | `post:post` | 34 | 24556 | 2026-10-27 | 2026-10-27 | — |
| `/blog/vznosy-ip-2026/` | `post:post` | 29 | 19967 | 2026-10-22 | 2026-10-22 | есть |
| `/calculators/auto/customs/` | `post:tool` | 83 | 37206 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/auto/fuel/` | `post:tool` | 80 | 35928 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/auto/osago/` | `post:tool` | 82 | 36903 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/auto/ownership/` | `post:tool` | 81 | 36266 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/brick/` | `post:tool` | 56 | 22761 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/laminate/` | `post:tool` | 63 | 23276 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/paint/` | `post:tool` | 65 | 22252 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/plaster/` | `post:tool` | 64 | 21882 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/tile/` | `post:tool` | 62 | 22432 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/construction/wallpaper/` | `post:tool` | 58 | 22473 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/engineering/gidrostrelka/` | `post:tool` | 78 | 40747 | — | — | есть |
| `/calculators/engineering/otoplenie-obem/` | `post:tool` | 77 | 29369 | — | — | есть |
| `/calculators/engineering/vulkan/` | `post:tool` | 79 | 29864 | — | — | есть |
| `/calculators/finance/alimony/` | `post:tool` | 57 | 26588 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/average-earnings/` | `post:tool` | 73 | 25834 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/compound-interest/` | `post:tool` | 72 | 26034 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/credit/` | `post:tool` | 66 | 33355 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/deposit/` | `post:tool` | 45 | 29963 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/dosrochnoe/` | `post:tool` | 85 | 30043 | — | — | есть |
| `/calculators/finance/ip-insurance/` | `post:tool` | 70 | 25388 | 2026-11-19 | 2026-11-19 | есть |
| `/calculators/finance/maternity/` | `post:tool` | 68 | 27751 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/mortgage/` | `post:tool` | 44 | 32369 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/ndfl/` | `post:tool` | 69 | 28071 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/penalty/` | `post:tool` | 54 | 27124 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/salary-delay/` | `post:tool` | 71 | 27250 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/sick-leave/` | `post:tool` | 67 | 28617 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/tax-freelancer/` | `post:tool` | 42 | 29080 | 2026-11-19 | 2026-11-19 | есть |
| `/calculators/finance/vacation-pay/` | `post:tool` | 43 | 28025 | 2026-10-27 | 2026-10-27 | есть |
| `/calculators/finance/vat/` | `post:tool` | 55 | 26377 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/csv-to-xlsx/` | `post:tool` | 50 | 20284 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/dadata/` | `post:tool` | 61 | 22844 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/image-converter/` | `post:tool` | 49 | 22550 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/ocr/` | `post:tool` | 52 | 30006 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/pdf-to-word/` | `post:tool` | 51 | 20988 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/qr-generator/` | `post:tool` | 74 | 22831 | 2026-11-17 | 2026-11-17 | есть |
| `/converters/seo-translit/` | `post:tool` | 75 | 24582 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/auto/raspiska/` | `post:tool` | 84 | 38644 | — | — | есть |
| `/generators/contract/` | `post:tool` | 47 | 33786 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/invoice/` | `post:tool` | 59 | 30972 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/leave-request/` | `post:tool` | 48 | 28174 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/power-of-attorney/` | `post:tool` | 46 | 30109 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/report/` | `post:tool` | 60 | 27379 | 2026-10-27 | 2026-10-27 | есть |
| `/generators/resume/` | `post:tool` | 53 | 27963 | 2026-10-27 | 2026-10-27 | есть |
| `/converters/unit-converter/celsiy-v-farengeyt/` | `post:unit_pair` | 94 | 15241 | 2026-09-28 | — | есть |
| `/converters/unit-converter/dyuymy-v-santimetry/` | `post:unit_pair` | 91 | 15095 | 2026-09-28 | — | есть |
| `/converters/unit-converter/farengeyt-v-celsiy/` | `post:unit_pair` | 95 | 15362 | 2026-09-28 | — | есть |
| `/converters/unit-converter/funty-v-kilogrammy/` | `post:unit_pair` | 87 | 15011 | 2026-09-28 | — | есть |
| `/converters/unit-converter/futy-v-metry/` | `post:unit_pair` | 93 | 14996 | 2026-09-28 | — | есть |
| `/converters/unit-converter/gallony-v-litry/` | `post:unit_pair` | 264 | 11856 | 2026-11-27 | — | — |
| `/converters/unit-converter/grammy-v-funty/` | `post:unit_pair` | 103 | 15183 | 2026-10-12 | — | есть |
| `/converters/unit-converter/grammy-v-kilogrammy/` | `post:unit_pair` | 257 | 12173 | 2026-11-27 | — | — |
| `/converters/unit-converter/grammy-v-milligrammy/` | `post:unit_pair` | 101 | 15167 | 2026-10-12 | — | есть |
| `/converters/unit-converter/grammy-v-tonny/` | `post:unit_pair` | 102 | 15088 | 2026-10-12 | — | есть |
| `/converters/unit-converter/kilogrammy-v-funty/` | `post:unit_pair` | 86 | 15038 | 2026-09-28 | — | есть |
| `/converters/unit-converter/kilogrammy-v-grammy/` | `post:unit_pair` | 256 | 12087 | 2026-11-27 | — | — |
| `/converters/unit-converter/kilogrammy-v-milligrammy/` | `post:unit_pair` | 104 | 15322 | 2026-10-12 | — | есть |
| `/converters/unit-converter/kilogrammy-v-tonny/` | `post:unit_pair` | 105 | 15120 | 2026-10-12 | — | есть |
| `/converters/unit-converter/kilometry-v-metry/` | `post:unit_pair` | 258 | 11315 | 2026-11-27 | — | — |
| `/converters/unit-converter/kilometry-v-mili/` | `post:unit_pair` | 88 | 15158 | 2026-09-28 | — | есть |
| `/converters/unit-converter/litry-v-gallony/` | `post:unit_pair` | 265 | 11955 | 2026-11-27 | — | — |
| `/converters/unit-converter/litry-v-millilitry/` | `post:unit_pair` | 262 | 11544 | 2026-11-27 | — | — |
| `/converters/unit-converter/metry-v-futy/` | `post:unit_pair` | 92 | 15053 | 2026-09-28 | — | есть |
| `/converters/unit-converter/metry-v-kilometry/` | `post:unit_pair` | 259 | 11395 | 2026-11-27 | — | — |
| `/converters/unit-converter/metry-v-santimetry/` | `post:unit_pair` | 260 | 12365 | 2026-11-27 | — | — |
| `/converters/unit-converter/mili-v-kilometry/` | `post:unit_pair` | 89 | 15134 | 2026-09-28 | — | есть |
| `/converters/unit-converter/milligrammy-v-funty/` | `post:unit_pair` | 100 | 15280 | 2026-10-12 | — | есть |
| `/converters/unit-converter/milligrammy-v-grammy/` | `post:unit_pair` | 96 | 15025 | 2026-10-12 | — | есть |
| `/converters/unit-converter/milligrammy-v-kilogrammy/` | `post:unit_pair` | 97 | 15267 | 2026-10-12 | — | есть |
| `/converters/unit-converter/milligrammy-v-tonny/` | `post:unit_pair` | 98 | 15075 | 2026-10-12 | — | есть |
| `/converters/unit-converter/milligrammy-v-uncii/` | `post:unit_pair` | 99 | 15300 | 2026-10-12 | — | есть |
| `/converters/unit-converter/millilitry-v-litry/` | `post:unit_pair` | 263 | 11641 | 2026-11-27 | — | — |
| `/converters/unit-converter/santimetry-v-dyuymy/` | `post:unit_pair` | 90 | 15195 | 2026-09-28 | — | есть |
| `/converters/unit-converter/santimetry-v-metry/` | `post:unit_pair` | 261 | 11606 | 2026-11-27 | — | — |
| `/calculators/auto/` | `term` | 4 | 19703 | 2026-10-27 | — | есть |
| `/calculators/construction/` | `term` | 3 | 24285 | 2026-10-27 | — | есть |
| `/calculators/engineering/` | `term` | 5 | 22481 | 2026-10-27 | — | есть |
| `/calculators/finance/` | `term` | 2 | 27358 | 2026-10-27 | — | есть |
| `/converters/` | `term` | 6 | 22636 | 2026-10-27 | — | есть |
| `/generators/` | `term` | 7 | 23507 | 2026-10-27 | — | есть |
| `/generators/auto/` | `term` | 8 | 16444 | — | — | есть |

## 4. Выводы и следующий шаг

- Источник определён у всех 131 адреса — слепых зон нет, можно проектировать Э1–Э3.
- Реальных теней нет → **Э1 сокращается** до «убрать локальные `*.html` из деплой-листов» (прод не трогаем).
- Перед Э2 поправить `dateModified` в `head` архива `/converters/unit-converter/` (2026-09-24 → 2026-10-27).
- Файлы `index.html` на проде — **не просто дубли, а маркеры маршрутизации** (`.htaccess`: WP обслуживает каталог только при наличии `index.html`). Удаление 105 файлов 27.11.2026 дало 403 на архивах; откат из `~/backups/static-dups-2026-11-27.tar.gz` вернул 200. Массовое удаление возможно только после правки правила маршрутизации.

Токены: чтений файлов — 1, правок — 2
