# STOP — Фаза 3: динамический вывод отзывов (29.10.2026)

## 1. Итог

Страница `/reviews/` больше не зависит от статического списка в `_cd_body_html`:
тема выводит **7 опубликованных** записей типа `review` из WordPress. Черновики
и снятые отзывы на страницу не попадают. Для текущих семи записей разметка
совпала с импортированной **байт-в-байт** — и тело страницы, и JSON-LD.

Прод не тронут. Плагин `calcdoc-core` 1.1.0 и схема БД 6 не менялись.
Тема `calcdoc` поднята до **0.4.0**.

## 2. Что сделано

Файл `wp-content\themes\calcdoc\functions.php`:

- `calcdoc_raw_body()` перед выводом сохранённого тела вызывает
  `calcdoc_reviews_body_html()`, если текущая страница — `/reviews/`;
- `calcdoc_is_reviews_page()` определяет страницу по мете `_cd_legacy_path`,
  а не по жёстко зашитому ID;
- `calcdoc_reviews_published()` выбирает только `post_status = publish`,
  сортировка — от новых к старым;
- `calcdoc_reviews_body_html()` пересчитывает среднее (только оценки 1–5),
  число отзывов и заменяет статический список карточек;
- `calcdoc_review_article_html()` повторяет разметку статической страницы:
  `article.review`, `data-rating`, звёзды, дата, текст, ссылка на страницу-источник;
- `calcdoc_review_rating()` — оценка 0–5, ноль означает «без оценки»;
- `calcdoc_review_date()` — формат `j F Y` через `date_i18n()`;
- `calcdoc_review_text()` — снимает внешний `<p>` и прогоняет текст через
  `wp_kses_post()`;
- `calcdoc_reviews_jsonld()` собирает `SoftwareApplication` + массив `review`;
- `calcdoc_reviews_head_html()` подключён к фильтру `calcdoc_head_html`
  с приоритетом 30 и подменяет только JSON-LD отзывов;
- пустое состояние: «Пока нет отзывов, прошедших проверку».

`style.css`: версия темы 0.4.0.

## 3. Проверки

| Проверка | Результат |
|---|---|
| `php -l` темы и тестовых скриптов | 0 ошибок |
| Тело `/reviews/`: динамика vs сохранённое | **IDENTICAL** |
| JSON-LD: динамика vs сохранённое | **IDENTICAL** |
| `/reviews/` HTTP | **200**, 37 405 Б |
| Карточек отзывов | **7** |
| Записей `reviewBody` в JSON-LD | **7** |
| JSON-LD разбирается | да, `@type = SoftwareApplication`, 7 авторов |
| PHP-ошибки в HTML | 0 |
| Черновик отзыва | на странице **не виден** (7 карточек) |
| Публикация тестового отзыва | **8 карточек**, 8 `reviewBody`, среднее **4,7** |
| Удаление тестового отзыва | снова **7 карточек**, среднее **4,8** |
| Parity `crawl-parity.php` | **116/116**, `main_diff 0` |
| title / description / canonical / h1 / og / slots | 0 расхождений |
| `field_diff_paths`, `main_diff_paths` | пусты |

`h1_not_one = 1` и `og_empty = 3` — свойства продакшн-зеркала, не расхождения.

## 4. Файлы

- тема: `C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-content\themes\calcdoc\functions.php`;
- версия темы: `...\themes\calcdoc\style.css`;
- сравнение рендера: `_migration\_tools\test-reviews-render.php`;
- проверка динамики: `_migration\_tools\test-reviews-dynamic.php`;
- запуск без WP-CLI: `_migration\_tools\run-test-reviews.php`,
  `_migration\_tools\run-test-reviews-dynamic.php`;
- лог паритета: `_migration\_tools\parity-reviews-final.log`;
- сводка паритета: `_migration\backup\import-report-2026-10-27\parity-summary.txt`.

## 5. Куда смотреть глазами

- страница отзывов: **http://calcdocwp.local/reviews/**
- управление отзывами: **http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-reviews**
- живая страница (прод не менялся): **https://calc-doc.ru/reviews/**

## 6. Что осталось по Фазе 3

1. генерация/обновление `sitemap.xml` и `sitemap-units.xml` при публикации;
2. решение по рендеру баннеров/РСЯ в слоты;
3. системный cron;
4. cutover.

Токены: чтений файлов — 14, правок — 15.
