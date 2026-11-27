# Матрица cutover calc-doc.ru → WordPress

**Статус:** `READY_FOR_OWNER_REVIEW`. Матрица построена только на чтении; прод не изменялся.
**Дата:** 2026-11-01 16:56:46 UTC.
**Источники:** `_migration/cutover-fs.tsv` (FTP-снимок `public_html`), `_migration/cutover-urls.txt` (116 URL parity), локальный WP `http://calcdocwp.local`.

## 1. Итог

| Показатель | Значение |
|---|---:|
| Путей в снимке | 5016 |
| Каталогов / файлов | 610 / 4406 |
| URL parity | 116 |
| URL с отсутствующим static-target | 0 |
| Неизвестных вердиктов | 0 |
| Отсутствующих static-ресурсов в WP-выводе | 0 |
| Перемещаемых файлов / объём | 116 / 6 032.9 KiB |

**Главная поправка:** 105 URL — это каталоги с `index.html`, а не плоские файлы.
WordPress-блок использует `RewriteCond %{REQUEST_FILENAME} !-d`, поэтому оставшийся каталог перекрывает WP.
При `Options -Indexes` и без `index.html` это даёт **403**. Поэтому перемещаются целые деревья, а не отдельные `index.html`.

## 2. Блокирующие коллизии

### 2.1. Три каталога, которые нельзя удалить

`calculators/finance/dosrochnoe/dosrochnoe.css` реально referenced дважды страницей `/calculators/finance/dosrochnoe/`.
Каталог `calculators/finance/dosrochnoe/` остаётся, вместе с ним остаются родители `calculators/` и `calculators/finance/`.
Их `index.html` удаляются, а URL закрываются точными правилами **до** блока WordPress:

```apache
# --- CalcDoc: retained dirs (must be before # BEGIN WordPress) ---
RewriteRule ^calculators/?$ /index.php [L]
RewriteRule ^calculators/finance/?$ /index.php [L]
RewriteRule ^calculators/finance/dosrochnoe/?$ /index.php [L]
```

### 2.2. `DirectoryIndex` и `ErrorDocument`

Сейчас в `.htaccess`: `DirectoryIndex index.html` и `ErrorDocument 404 /404.html`. После cutover оба должны вести в WordPress.
Перед WP-блоком заменить ровно на:

```apache
DirectoryIndex index.php
ErrorDocument 404 /index.php?error=404
```

Все строки `DirectoryIndex` с `index.html` и все `ErrorDocument 404` на `404.html` удалить; `404.html` можно оставить файлом, но он больше не должен быть обработчиком.

### 2.3. Порядок

`edit .htaccess` → grep-проверки → `wp rewrite flush --hard` → убедиться, что WP-блок ровно один → переместить статику → **последним** переименовать `index.html` в `index.static.html`.

## 3. Перемещаемые деревья

| Каталог | Файлов | Объём | Куда |
|---|---:|---:|---|
| `about/` | 1 | 53.1 KiB | `backups/static-2026-11-01/about/` |
| `blog/` | 23 | 1 168.4 KiB | `backups/static-2026-11-01/blog/` |
| `contact/` | 1 | 39.0 KiB | `backups/static-2026-11-01/contact/` |
| `converters/` | 29 | 1 349.3 KiB | `backups/static-2026-11-01/converters/` |
| `games/` | 4 | 262.8 KiB | `backups/static-2026-11-01/games/` |
| `generators/` | 10 | 563.5 KiB | `backups/static-2026-11-01/generators/` |
| `glossary/` | 11 | 358.4 KiB | `backups/static-2026-11-01/glossary/` |
| `popular/` | 1 | 37.1 KiB | `backups/static-2026-11-01/popular/` |
| `privacy/` | 1 | 36.7 KiB | `backups/static-2026-11-01/privacy/` |
| `reviews/` | 1 | 36.2 KiB | `backups/static-2026-11-01/reviews/` |

## 4. Калькуляторы

| Каталог/файл | Файлов | Объём | Куда |
|---|---:|---:|---|
| `calculators/auto/` | 5 | 331.3 KiB | `backups/static-2026-11-01/calculators/auto/` |
| `calculators/construction/` | 7 | 386.1 KiB | `backups/static-2026-11-01/calculators/construction/` |
| `calculators/engineering/` | 4 | 296.3 KiB | `backups/static-2026-11-01/calculators/engineering/` |
| `calculators/finance/alimony/` | 1 | 60.1 KiB | `backups/static-2026-11-01/calculators/finance/alimony/` |
| `calculators/finance/average-earnings/` | 1 | 59.6 KiB | `backups/static-2026-11-01/calculators/finance/average-earnings/` |
| `calculators/finance/compound-interest/` | 1 | 59.5 KiB | `backups/static-2026-11-01/calculators/finance/compound-interest/` |
| `calculators/finance/credit/` | 1 | 70.3 KiB | `backups/static-2026-11-01/calculators/finance/credit/` |
| `calculators/finance/deposit/` | 1 | 63.8 KiB | `backups/static-2026-11-01/calculators/finance/deposit/` |
| `calculators/finance/ip-insurance/` | 1 | 60.1 KiB | `backups/static-2026-11-01/calculators/finance/ip-insurance/` |
| `calculators/finance/maternity/` | 1 | 61.9 KiB | `backups/static-2026-11-01/calculators/finance/maternity/` |
| `calculators/finance/mortgage/` | 1 | 68.3 KiB | `backups/static-2026-11-01/calculators/finance/mortgage/` |
| `calculators/finance/ndfl/` | 1 | 64.2 KiB | `backups/static-2026-11-01/calculators/finance/ndfl/` |
| `calculators/finance/penalty/` | 1 | 61.1 KiB | `backups/static-2026-11-01/calculators/finance/penalty/` |
| `calculators/finance/salary-delay/` | 1 | 61.0 KiB | `backups/static-2026-11-01/calculators/finance/salary-delay/` |
| `calculators/finance/sick-leave/` | 1 | 64.2 KiB | `backups/static-2026-11-01/calculators/finance/sick-leave/` |
| `calculators/finance/tax-freelancer/` | 1 | 64.6 KiB | `backups/static-2026-11-01/calculators/finance/tax-freelancer/` |
| `calculators/finance/vacation-pay/` | 1 | 63.3 KiB | `backups/static-2026-11-01/calculators/finance/vacation-pay/` |
| `calculators/finance/vat/` | 1 | 60.5 KiB | `backups/static-2026-11-01/calculators/finance/vat/` |
| `calculators/index.html` | 1 | 55.4 KiB | `backups/static-2026-11-01/calculators/index.html` |
| `calculators/finance/index.html` | 1 | 59.2 KiB | `backups/static-2026-11-01/calculators/finance/index.html` |
| `calculators/finance/dosrochnoe/index.html` | 1 | 57.5 KiB | `backups/static-2026-11-01/calculators/finance/dosrochnoe/index.html` |

Сохраняются: `calculators/finance/dosrochnoe/dosrochnoe.css`; каталоги `calculators`, `calculators/finance`, `calculators/finance/dosrochnoe`; три правила из §2.1.

## 5. Корневой файл

| Было | Стало | Когда |
|---|---|---|
| `index.html` (144 811 Б, `03ef87c9…`) | `index.static.html` | последним, после перемещения статики |

## 6. Остаётся на месте (сводка)

| Что | Почему |
|---|---|
| `api/`, `images/`, `img/`, `css/`, `js/`, `libs/`, `fonts/`, `icons/`, `media/` | статические ресурсы, на них ссылается WP-вывод |
| `styles.css`, `bundle.css`, `home.css`, `header.css`, `ads.css`, `games.css`, `print.css`, `seo-article.css` | CSS, который подключают сохранённые `<head>` WP |
| `search.html`, `404.html`, `offline.html`, `manifest.webmanifest`, `service-worker.js` | сервисные страницы/файлы; `404.html` остаётся файлом, но обработчиком 404 становится `/index.php?error=404` |
| `robots.txt`, `sitemap.xml`, `sitemap-units.xml`, `rss.xml` | генерируются `calcdoc-core` как статические файлы; не перемещать |
| `popular.json`, `counts.php` | служебные файлы старого контура/панели |
| favicons, `og-*`, verification-файлы | статические ресурсы/подтверждения |
| `content/`, `_sysudh2xsye/`, `backups/`, `cgi-bin/` | legacy; не участвуют в WP-выводе, сохраняются |
| `.htpasswd` | защита панели; сохраняется |
| `wp-admin/`, `wp-includes/`, `wp-content/`, корневые `wp-*.php`, `index.php`, `wp-config.php` | WordPress; не трогать |

> `backups/static-2026-11-01/` — временная зона на FTP-корне. `backups/.htaccess` уже содержит `Require all denied` / `Deny from all` и наследуется подкаталогами; скрипт проверяет его наличие. В идеале бэкап должен лежать вне `public_html` по SSH.

## 7. Матрица 116 URL

| # | URL | Static target | Есть | Вердикт | Действие |
|---:|---|---|:---:|---|---|
| 1 | `/` | `index.html` | да | `MOVE_ROOT` | rename to index.static.html last |
| 2 | `/about/` | `about/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 3 | `/blog/` | `blog/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 4 | `/blog/avto-osago-kbm/` | `blog/avto-osago-kbm/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 5 | `/blog/avto-rashod-topliva/` | `blog/avto-rashod-topliva/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 6 | `/blog/avto-vladenie/` | `blog/avto-vladenie/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 7 | `/blog/cirkulyacionnyy-nasos-podbor/` | `blog/cirkulyacionnyy-nasos-podbor/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 8 | `/blog/diametr-trub-otopleniya-raschet/` | `blog/diametr-trub-otopleniya-raschet/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 9 | `/blog/dosrochno-ili-na-vklad/` | `blog/dosrochno-ili-na-vklad/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 10 | `/blog/gibridnaya-strategiya-dosrochnogo/` | `blog/gibridnaya-strategiya-dosrochnogo/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 11 | `/blog/gidrostrelka-raschet/` | `blog/gidrostrelka-raschet/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 12 | `/blog/kak-oformit-dosrochnoe-pogashenie/` | `blog/kak-oformit-dosrochnoe-pogashenie/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 13 | `/blog/kak-sostavit-raspisku/` | `blog/kak-sostavit-raspisku/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 14 | `/blog/kombinirovannoe-dosrochnoe-pogashenie/` | `blog/kombinirovannoe-dosrochnoe-pogashenie/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 15 | `/blog/moshchnost-kotla-raschet/` | `blog/moshchnost-kotla-raschet/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 16 | `/blog/nalogovy-vychet-i-dosrochnoe/` | `blog/nalogovy-vychet-i-dosrochnoe/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 17 | `/blog/nalogovy-vychet-kvartira/` | `blog/nalogovy-vychet-kvartira/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 18 | `/blog/neustoyka-alimenty/` | `blog/neustoyka-alimenty/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 19 | `/blog/obem-sistemy-otopleniya-raschet/` | `blog/obem-sistemy-otopleniya-raschet/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 20 | `/blog/otpusknye/` | `blog/otpusknye/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 21 | `/blog/rasshiritelnyy-bak-podbor/` | `blog/rasshiritelnyy-bak-podbor/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 22 | `/blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/` | `blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 23 | `/blog/sokrashchenie-sroka-ili-platezh/` | `blog/sokrashchenie-sroka-ili-platezh/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 24 | `/blog/teploventilyator-vulkan/` | `blog/teploventilyator-vulkan/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 25 | `/blog/vznosy-ip-2026/` | `blog/vznosy-ip-2026/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 26 | `/calculators/` | `calculators/index.html` | да | `MOVE_FILE` | directory remains (dosrochnoe.css); exact pre-WP RewriteRule required |
| 27 | `/calculators/auto/` | `calculators/auto/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 28 | `/calculators/auto/customs/` | `calculators/auto/customs/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 29 | `/calculators/auto/fuel/` | `calculators/auto/fuel/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 30 | `/calculators/auto/osago/` | `calculators/auto/osago/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 31 | `/calculators/auto/ownership/` | `calculators/auto/ownership/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 32 | `/calculators/construction/` | `calculators/construction/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 33 | `/calculators/construction/brick/` | `calculators/construction/brick/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 34 | `/calculators/construction/laminate/` | `calculators/construction/laminate/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 35 | `/calculators/construction/paint/` | `calculators/construction/paint/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 36 | `/calculators/construction/plaster/` | `calculators/construction/plaster/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 37 | `/calculators/construction/tile/` | `calculators/construction/tile/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 38 | `/calculators/construction/wallpaper/` | `calculators/construction/wallpaper/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 39 | `/calculators/engineering/` | `calculators/engineering/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 40 | `/calculators/engineering/gidrostrelka/` | `calculators/engineering/gidrostrelka/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 41 | `/calculators/engineering/otoplenie-obem/` | `calculators/engineering/otoplenie-obem/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 42 | `/calculators/engineering/vulkan/` | `calculators/engineering/vulkan/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 43 | `/calculators/finance/` | `calculators/finance/index.html` | да | `MOVE_FILE` | directory remains (dosrochnoe.css); exact pre-WP RewriteRule required |
| 44 | `/calculators/finance/alimony/` | `calculators/finance/alimony/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 45 | `/calculators/finance/average-earnings/` | `calculators/finance/average-earnings/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 46 | `/calculators/finance/compound-interest/` | `calculators/finance/compound-interest/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 47 | `/calculators/finance/credit/` | `calculators/finance/credit/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 48 | `/calculators/finance/deposit/` | `calculators/finance/deposit/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 49 | `/calculators/finance/dosrochnoe/` | `calculators/finance/dosrochnoe/index.html` | да | `MOVE_FILE` | directory remains (dosrochnoe.css); exact pre-WP RewriteRule required |
| 50 | `/calculators/finance/ip-insurance/` | `calculators/finance/ip-insurance/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 51 | `/calculators/finance/maternity/` | `calculators/finance/maternity/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 52 | `/calculators/finance/mortgage/` | `calculators/finance/mortgage/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 53 | `/calculators/finance/ndfl/` | `calculators/finance/ndfl/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 54 | `/calculators/finance/penalty/` | `calculators/finance/penalty/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 55 | `/calculators/finance/salary-delay/` | `calculators/finance/salary-delay/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 56 | `/calculators/finance/sick-leave/` | `calculators/finance/sick-leave/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 57 | `/calculators/finance/tax-freelancer/` | `calculators/finance/tax-freelancer/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 58 | `/calculators/finance/vacation-pay/` | `calculators/finance/vacation-pay/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 59 | `/calculators/finance/vat/` | `calculators/finance/vat/index.html` | да | `MOVE_CALC` | whole calculator sub-tree |
| 60 | `/contact/` | `contact/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 61 | `/converters/` | `converters/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 62 | `/converters/csv-to-xlsx/` | `converters/csv-to-xlsx/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 63 | `/converters/dadata/` | `converters/dadata/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 64 | `/converters/image-converter/` | `converters/image-converter/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 65 | `/converters/ocr/` | `converters/ocr/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 66 | `/converters/pdf-to-word/` | `converters/pdf-to-word/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 67 | `/converters/qr-generator/` | `converters/qr-generator/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 68 | `/converters/seo-translit/` | `converters/seo-translit/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 69 | `/converters/unit-converter/` | `converters/unit-converter/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 70 | `/converters/unit-converter/celsiy-v-farengeyt/` | `converters/unit-converter/celsiy-v-farengeyt/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 71 | `/converters/unit-converter/dyuymy-v-santimetry/` | `converters/unit-converter/dyuymy-v-santimetry/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 72 | `/converters/unit-converter/farengeyt-v-celsiy/` | `converters/unit-converter/farengeyt-v-celsiy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 73 | `/converters/unit-converter/funty-v-kilogrammy/` | `converters/unit-converter/funty-v-kilogrammy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 74 | `/converters/unit-converter/futy-v-metry/` | `converters/unit-converter/futy-v-metry/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 75 | `/converters/unit-converter/grammy-v-funty/` | `converters/unit-converter/grammy-v-funty/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 76 | `/converters/unit-converter/grammy-v-milligrammy/` | `converters/unit-converter/grammy-v-milligrammy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 77 | `/converters/unit-converter/grammy-v-tonny/` | `converters/unit-converter/grammy-v-tonny/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 78 | `/converters/unit-converter/kilogrammy-v-funty/` | `converters/unit-converter/kilogrammy-v-funty/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 79 | `/converters/unit-converter/kilogrammy-v-milligrammy/` | `converters/unit-converter/kilogrammy-v-milligrammy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 80 | `/converters/unit-converter/kilogrammy-v-tonny/` | `converters/unit-converter/kilogrammy-v-tonny/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 81 | `/converters/unit-converter/kilometry-v-mili/` | `converters/unit-converter/kilometry-v-mili/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 82 | `/converters/unit-converter/metry-v-futy/` | `converters/unit-converter/metry-v-futy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 83 | `/converters/unit-converter/mili-v-kilometry/` | `converters/unit-converter/mili-v-kilometry/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 84 | `/converters/unit-converter/milligrammy-v-funty/` | `converters/unit-converter/milligrammy-v-funty/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 85 | `/converters/unit-converter/milligrammy-v-grammy/` | `converters/unit-converter/milligrammy-v-grammy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 86 | `/converters/unit-converter/milligrammy-v-kilogrammy/` | `converters/unit-converter/milligrammy-v-kilogrammy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 87 | `/converters/unit-converter/milligrammy-v-tonny/` | `converters/unit-converter/milligrammy-v-tonny/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 88 | `/converters/unit-converter/milligrammy-v-uncii/` | `converters/unit-converter/milligrammy-v-uncii/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 89 | `/converters/unit-converter/santimetry-v-dyuymy/` | `converters/unit-converter/santimetry-v-dyuymy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 90 | `/games/` | `games/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 91 | `/games/2048/` | `games/2048/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 92 | `/games/bubble/` | `games/bubble/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 93 | `/games/water/` | `games/water/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 94 | `/generators/` | `generators/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 95 | `/generators/auto/` | `generators/auto/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 96 | `/generators/auto/raspiska/` | `generators/auto/raspiska/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 97 | `/generators/contract/` | `generators/contract/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 98 | `/generators/invoice/` | `generators/invoice/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 99 | `/generators/leave-request/` | `generators/leave-request/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 100 | `/generators/power-of-attorney/` | `generators/power-of-attorney/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 101 | `/generators/report/` | `generators/report/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 102 | `/generators/resume/` | `generators/resume/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 103 | `/glossary/` | `glossary/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 104 | `/glossary/annuitetnyy-platezh.html` | `glossary/annuitetnyy-platezh.html` | да | `MOVE_TREE` | whole top-level static tree |
| 105 | `/glossary/differencirovannyy-platezh.html` | `glossary/differencirovannyy-platezh.html` | да | `MOVE_TREE` | whole top-level static tree |
| 106 | `/glossary/effektivnaya-stavka.html` | `glossary/effektivnaya-stavka.html` | да | `MOVE_TREE` | whole top-level static tree |
| 107 | `/glossary/kapitalizaciya-procentov.html` | `glossary/kapitalizaciya-procentov.html` | да | `MOVE_TREE` | whole top-level static tree |
| 108 | `/glossary/klyuchevaya-stavka-cb.html` | `glossary/klyuchevaya-stavka-cb.html` | да | `MOVE_TREE` | whole top-level static tree |
| 109 | `/glossary/nalogovyy-vychet.html` | `glossary/nalogovyy-vychet.html` | да | `MOVE_TREE` | whole top-level static tree |
| 110 | `/glossary/ndfl.html` | `glossary/ndfl.html` | да | `MOVE_TREE` | whole top-level static tree |
| 111 | `/glossary/pervonachalnyy-vznos.html` | `glossary/pervonachalnyy-vznos.html` | да | `MOVE_TREE` | whole top-level static tree |
| 112 | `/glossary/psk-polnaya-stoimost-kredita.html` | `glossary/psk-polnaya-stoimost-kredita.html` | да | `MOVE_TREE` | whole top-level static tree |
| 113 | `/glossary/slozhnyy-procent.html` | `glossary/slozhnyy-procent.html` | да | `MOVE_TREE` | whole top-level static tree |
| 114 | `/popular/` | `popular/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 115 | `/privacy/` | `privacy/index.html` | да | `MOVE_TREE` | whole top-level static tree |
| 116 | `/reviews/` | `reviews/index.html` | да | `MOVE_TREE` | whole top-level static tree |

## 8. WP-вывод → статические ресурсы

Проверено на локальном WP. Показаны только root-relative ассеты; `wp-content`/`wp-includes` помечены как WP.

| Тип страницы | URL | Статические ресурсы |
|---|---|---|
| home | `/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/manrope-400-lat.woff2`<br>`/fonts/manrope-600-cyr.woff2`<br>`/fonts/unbounded-600-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/home-bundle.min.js`<br>`/js/reviews.js`<br>`/manifest.webmanifest` |
| blog archive | `/blog/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest`<br>`/media/uploads/compressed-e7ae-480.webp`<br>`/media/uploads/compressed-e7ae-768.webp`<br>`/media/uploads/compressed-e7ae.jpg`<br>`/media/uploads/vznosy-ip-9973-480.webp`<br>`/media/uploads/vznosy-ip-9973-768.webp`<br>`/media/uploads/vznosy-ip-9973.jpg`<br>`/rss.xml` |
| blog article | `/blog/avto-osago-kbm/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| calculators archive | `/calculators/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| calculator page | `/calculators/finance/mortgage/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/calc-mortgage.min.js`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest`<br>`/print.css` |
| converters archive | `/converters/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| converter page | `/converters/pdf-to-word/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/convert-pdf-docx.min.js`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| games archive | `/games/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| generator page | `/generators/contract/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/gen-contract.min.js`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest`<br>`/print.css` |
| glossary archive | `/glossary/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest`<br>`/og-glossary_calc_doc.webp` |
| glossary term | `/glossary/ndfl.html` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| static page | `/about/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/reviews.js`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| reviews page | `/reviews/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |
| 404 page | `/this-page-does-not-exist-xyz/` | `/apple-touch-icon.png`<br>`/bundle.css`<br>`/favicon-16x16.png`<br>`/favicon-32x32.png`<br>`/favicon.ico`<br>`/fonts/manrope-400-cyr.woff2`<br>`/fonts/unbounded-600-lat.woff2`<br>`/icons/icon.svg`<br>`/js/ui-bundle.min.js`<br>`/manifest.webmanifest` |

Полный список (включая WP core assets): `cutover-wp-static-refs.json`.

## 9. Проверки

| Проверка | Результат |
|---|---|
| 116 URL имеют static-target в снимке | OK |
| Нет неизвестных вердиктов | OK |
| Нет отсутствующих static-ресурсов в WP-выводе | OK |
| `dosrochnoe.css` сохранён и закрыт правилами | OK (3 правила) |
| `DirectoryIndex index.php` + `ErrorDocument 404 /index.php?error=404` | требуется правка `.htaccess` |
| Шаг 0 WP-CLI (read-only) | выполнен; см. `STOP-report-step0-1.md` §3 |
| `core verify-checksums` | **FAIL**: 25 missing + 21 unexpected в `wp-includes/php-ai-client`; блокер до cutover |
| Прод не изменялся | OK (только FTP LIST/GET и read-only WP-CLI) |

### Неизвестные пути
Нет.

### Отсутствующие WP static refs
Нет.

## 10. Что дальше

1. Починить core checksums в окне (`wp core download --version=7.1.4 --skip-content --force`, удалить 21 лишний файл) и добиться чистого `wp core verify-checksums`; см. `STOP-report-step0-1.md` §3.
2. Подтвердить окно и вариант `dosrochnoe.css` (оставить файл + 3 правила).
3. Прогнать `cutover-move.ps1` без `-Apply` и сверить план с этим файлом.
4. Только после подтверждения — окно, бэкапы, `.htaccess`, flush, перемещение, `index.html` последним.

