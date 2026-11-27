# Карта рекламных слотов (РСЯ) — calc-doc.ru

Источник: зеркало `_migration\backup\prod-2026-10-27\` (снято 27.10.2026, 584 файла) + архивы `sweb-backup-*.tar.gz`.
Слово «RSY» в HTML не встречается; в коде панели (`_sysudh2xsye\ads.php`, `inc\ads.php`) есть тип рекламы **`rsya` = РСЯ (Яндекс.Реклама)** — отсюда и название файла.

## 1. Три независимых слоя

| Слой | Где живёт | Состояние на проде (проверено по зеркалу) |
|---|---|---|
| **Слоты в HTML** | комментарии `<!--SLOT:имя-->` внутри страниц | **874 вставки, 11 имён**, есть на всех 122 HTML-страницах (без `backups/`) |
| HTML-контейнеры | `<div class="ad-slot-box" data-ad-slot="…">` | **11 вхождений**: главная (2) + 9 калькуляторов (по 1–2) |
| Коды рекламы | панель `ads.php` → `content/ads.json` | **файла нет** → ни один слот не заполнен |
| Баннеры (не РСЯ) | `content/banners.json` | 2 записи (`banner-top`, `banner-footer`), показ только на `/calculators/auto/` |

Проверка по HTML: `yandex_rtb` — 0, `adsbygoogle` — 0, `ca-pub-` — 0, `yaContextCb` — 0. **Сейчас на сайте нет ни одного рекламного кода**: слоты стоят пустыми комментариями, и это состояние надо сохранить при переносе.

## 2. Слоты `<!--SLOT:имя-->` — 874 вставки, 11 имён

| Имя слота | Вставок | Смысл |
|---|---|---|
| `banner-top` | 114 | баннер под шапкой (из `banners.json`) |
| `banner-footer` | 114 | баннер над подвалом |
| `ads-before-footer` | 114 | рекламный блок перед подвалом |
| `reviews` | 104 | блок отзывов (не реклама, тот же механизм вставки) |
| `ads-top` | 83 | реклама под шапкой |
| `ads-after-tool` | 82 | реклама после калькулятора |
| `banner-after-tool` | 82 | баннер после калькулятора |
| `banner-mid` | 81 | баннер в середине |
| `ads-mid` | 81 | реклама в середине, перед «Частыми вопросами» |
| `ads-ad-bottom` | 10 | реклама внизу (10 страниц) |
| `ads-ad-top` | 9 | реклама вверху (9 страниц) |

Итого 874; в `inventory.md` §8 записано «872 слота 11 типов» — цифра подтвердилась с точностью до двух вставок (разница — правки страниц 22.10).

## 3. Контейнеры `data-ad-slot` (второй механизм, 11 вхождений)

Главная `index.html`: `<div class="ad-slot" id="adTop">` + `.ad-slot-box.ad-top` с `data-ad-slot="ad-top"` и `.ad-slot-box.ad-bottom` с `data-ad-slot="ad-bottom"`.

Калькуляторы — только `ad-top` / `ad-bottom`:

```
calculators\auto\customs\      ad-top, ad-bottom
calculators\auto\fuel\         ad-top, ad-bottom
calculators\auto\osago\        ad-top, ad-bottom
calculators\auto\ownership\    ad-top, ad-bottom
calculators\finance\credit\    ad-top, ad-bottom
calculators\finance\deposit\   ad-top, ad-bottom
calculators\finance\dosrochnoe\      ad-bottom (без ad-top)
calculators\finance\mortgage\  ad-top, ad-bottom
calculators\finance\vat\       ad-top, ad-bottom
```

В блоге, конвертерах, глоссарии, генераторах, играх, `about`, `contact`, `popular`, `reviews` контейнеров нет — там работают только комментарии-слоты.

CSS: `ads.css` (основной), правила также в `bundle.css`, `home.css`, `styles.css`, в печати слоты скрывает `print.css`.

## 4. Что умеет панель (`ads.php`, `banners.php`)

`ads.php`: 4 слота (`ads-top`, `ads-after-tool`, `ads-mid`, `ads-before-footer`), типы кода `rsya` / `adsense` / `html`, правила показа `pages[]` (`*`, `/blog/*`, точный адрес), поля записи `id, slot, type, name, code, pages[], active, risk_ok, created, modified`, лимит **2 блока на страницу** (`ADS_PAGE_LIMIT = 2`).

`banners.php`: слоты `banner-top`, `banner-footer`, `banner-mid`, `banner-after-tool`; поля `slot, image, alt, url, title, pages[], date_from, date_to, active, weight, id`; в `banners.json` есть `rotate: 7` и `last_render: 2026-10-22 05:45:58`.

Сопоставление «панель → HTML»:

| Слот панели | Слот в HTML | Вставок |
|---|---|---|
| `ads-top` | `<!--SLOT:ads-top-->` + контейнер `data-ad-slot="ad-top"` | 83 + 10 |
| `ads-after-tool` | `<!--SLOT:ads-after-tool-->` | 82 |
| `ads-mid` | `<!--SLOT:ads-mid-->` | 81 |
| `ads-before-footer` | `<!--SLOT:ads-before-footer-->` + контейнер `data-ad-slot="ad-bottom"` | 114 + 10 |
| `banner-top` | `<!--SLOT:banner-top-->` | 114 |
| `banner-mid` | `<!--SLOT:banner-mid-->` | 81 |
| `banner-after-tool` | `<!--SLOT:banner-after-tool-->` | 82 |
| `banner-footer` | `<!--SLOT:banner-footer-->` | 114 |
| — | `ads-ad-top`, `ads-ad-bottom` (только в HTML, панель их не знает) | 9 + 10 |
| — | `<!--SLOT:reviews-->` (блок отзывов, не реклама) | 104 |

## 5. Что это значит для WordPress (тема `calcdoc` + `calcdoc-core`)

1. В шаблонах ставим **те же 11 имён** тем же синтаксисом (`<!--SLOT:имя-->`), чтобы разметка и CSS совпали 1:1, а `ads.css`/`bundle.css` легли без правок.
2. `calcdoc-core` печатает содержимое слота из настроек/CPT: `ads-top`, `ads-after-tool`, `ads-mid`, `ads-before-footer` (РСЯ/AdSense/HTML), `banner-top`, `banner-mid`, `banner-after-tool`, `banner-footer` (баннеры), `reviews` (список отзывов), `ads-ad-top`/`ads-ad-bottom` — оставляем как есть (пустые), раз панель их не использует.
3. Правила показа `pages[]`, `active`, `weight`, `date_from/date_to`, лимит 2 блока на страницу — переносим один в один.
4. Коды РСЯ/AdSense при миграции **не вставляем**: контейнеры остаются пустыми, как на проде сейчас.
   **Решение 29.10.2026:** рендер баннеров и рекламных кодов в Фазе 3 не включаем;
   слоты остаются комментариями, данные баннеров/слотов хранятся в WordPress.
   Подробно — `_migration\STOP-report-ads.md`.
5. `banners.json` (2 записи, 1 362 Б) переносим как данные; картинки баннеров лежат в `images/` — проверить наличие обеих (`avto2-calc-doc-7106.jpg`, `avto1-calc-doc-a358.jpg`) при импорте.

## 6. Как проверять (QA)

- Краулер по 122 страницам: число и имена `<!--SLOT:…-->` совпадают с таблицей §2; `data-ad-slot` — 11 вхождений на тех же страницах.
- `yandex_rtb`, `adsbygoogle`, `ca-pub-`, `yaContextCb` в HTML — 0 вхождений.
- В печати слоты не видны (`@media print` из `print.css` перенесён).
- Панель: блок с `pages[] = ["/blog/*"]` показывается только в блоге; третий блок на странице не выводится (лимит 2).
