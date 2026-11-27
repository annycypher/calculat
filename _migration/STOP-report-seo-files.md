# STOP — Фаза 3: sitemap и RSS при публикации (29.10.2026)

## 1. Итог

`sitemap.xml`, `sitemap-units.xml` и `rss.xml` остаются статическими файлами в корне,
но теперь их пересобирает плагин `calcdoc-core` **1.2.0** при публикации, снятии,
удалении записи и изменении категории. Формат карт и ленты сохранён; исторические
`lastmod` и готовые RSS-элементы не перезаписываются «датой импорта».

Прод не тронут. Схема БД 6, тема `calcdoc` 0.4.0 не менялись.

## 2. Что сделано

Новый файл `wp-content\plugins\calcdoc-core\inc\sitemap.php`:

- `calcdoc_sitemap_current_entries()` собирает адреса из опубликованных `post`,
  `page`, `tool`, `unit_pair`, `game`, `glossary`, терминов `tool_cat` и архивов;
- `calcdoc_sitemap_build()` пересобирает обе карты, сохраняя порядок, исторические
  `lastmod`, `changefreq` и `priority`; новые адреса получают сегодняшнюю дату;
- `calcdoc_rss_build()` сохраняет старые элементы ленты и добавляет первым новый
  элемент; лимит — 20 записей, `lastBuildDate` меняется только при изменении состава;
- состояние хранится в опциях `calcdoc_sitemap_state`, `calcdoc_rss_state`,
  `calcdoc_seo_files_build`;
- хуки: `save_post`, `deleted_post`, `trashed_post`, `untrashed_post`,
  `edited_term`, `created_term`, `delete_term`; пересборка — один раз на `shutdown`.

Важные решения:

- **10 адресов пар исторически есть и в `sitemap.xml`, и в `sitemap-units.xml`.**
  Состояние хранит две группы раздельно, иначе дубли схлопываются;
- у перенесённых записей `post_modified` — дата импорта, поэтому `lastmod` берётся
  из существующих карт, а не из WordPress;
- черновик не получает путь `/?p=ID` и не трогает главную;
- в RSS у части старых статей заголовок отличается от заголовка записи, поэтому
  готовые элементы сохраняются, а не генерируются заново; правка старой статьи
  не переписывает её RSS-элемент — лента меняется при публикации/снятии;
- `sitemap.xml` нормализован: в исходнике были строки `<url>` без отступов и с
  лишними пробелами. Состав не изменился — 106 записей, 0 семантических отличий;
- на проде PHP должен иметь право записи в корень сайта. При ошибке записи
  старый файл не затирается, результат и текст ошибки сохраняются в
  `calcdoc_seo_files_build`.

## 3. Проверки

| Проверка | Результат |
|---|---|
| `php -l` плагина и тестов | 0 ошибок |
| Первичная пересборка | `main=106`, `units=20`, `added=0` |
| `sitemap-units.xml` | **IDENTICAL** с исходным, 2 487 Б |
| `rss.xml` | **IDENTICAL** с исходным, 11 395 Б, 20 элементов |
| `sitemap.xml` по смыслу | 106/106, `loc`/`lastmod`/`changefreq`/`priority` — 0 отличий |
| HTTP `/sitemap.xml` | **200**, 106 адресов |
| HTTP `/sitemap-units.xml` | **200**, 20 адресов |
| HTTP `/rss.xml` | **200**, 20 элементов |
| Тест публикации | **12/12 OK** |
| Черновик | не появляется в карте и ленте, RSS не меняется |
| Публикация | адрес в карте, `lastmod` = сегодня; элемент первым в RSS |
| Снятие в черновик | адрес и элемент удаляются |
| Удаление | следов нет |
| Parity `crawl-parity.php` | **116/116**, `main_diff 0`, 0 расхождений |
| Тестовые данные | временная статья удалена, опции состояния удалены |

## 4. Файлы

- плагин: `C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-content\plugins\calcdoc-core\inc\sitemap.php`;
- подключение: `...\calcdoc-core\calcdoc-core.php` (1.2.0);
- тест публикации: `_migration\_tools\test-seo-publish.php`,
  `_migration\_tools\run-test-seo-publish.php`;
- сверка карт: `_migration\_tools\compare-sitemap.php`;
- проверка чистоты: `_migration\_tools\check-seo-clean.php`;
- лог паритета: `_migration\_tools\parity-seo.log`;
- снимки исходников: `_migration\backup\sitemap.xml.before-20261029`,
  `sitemap-units.xml.before-20261029`, `rss.xml.before-20261029`.

## 5. Куда смотреть глазами

- карта сайта: **http://calcdocwp.local/sitemap.xml**
- карта пар: **http://calcdocwp.local/sitemap-units.xml**
- лента: **http://calcdocwp.local/rss.xml**
- админка статей: **http://calcdocwp.local/wp-admin/edit.php**

## 6. Что осталось по Фазе 3

1. решение по рендеру баннеров/РСЯ в слоты;
2. системный cron;
3. cutover.

Токены: чтений файлов — 15, правок — 30.
