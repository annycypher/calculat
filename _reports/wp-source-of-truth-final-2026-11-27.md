# Хаб-список конвертеров, Э1, Э4, Э5 и приёмка Э7 (27.11.2026)

Продолжение: `_reports/wp-source-of-truth-report-2026-11-27.md` (Э0/Э2/Э3). ТЗ: `CalcDoc_ТЗ_единый_источник_WP.md`.

## 1. Блок-список 50 конвертеров на `/converters/unit-converter/` (стр. 567)

**Как сделано:** `_game-test/hub-units-inject.php` (WP-CLI-less, через `wp-load` на проде).
Источник — опубликованные `unit_pair` (меты `_cd_pair_category`, permalink, title), т.е. WP.
Блок обёрнут маркерами `<!-- cd-hub-units:start/end -->` — повторный запуск заменяет его (идемпотентно).

**Важная деталь:** страница собирается из `_cd_head_html` + `_cd_body_html`; `_cd_main_html` — отдельная копия.
Первая попытка обновила только main — на сайте ничего не изменилось. Исправлено: скрипт вставляет блок
и в main, и в body.

**Итог на проде:** 5 групп (`Длина — 14`, `Масса — 26`, `Температура — 4`, `Площадь — 2`, `Объём — 4`),
50 ссылок `.chip`, все 50 → 200. Разметка — только существующие классы темы
(`prose`, `eyebrow`, `chips`, `chip`; `.chips{display:flex;flex-wrap:wrap;gap:10px}` → переносов/переполнения нет).
Страница 42 538 → 48 584 Б.

**Дата в head:** `dateModified` 2026-09-24 → **2026-10-27** (в `_cd_head_html`, замен: 1). На живой странице подтверждено.

## 2. Э1 — локальные копии в деплое

Файлы не переносил (нужны предпросмотру), но закрыл заливку централизованно в `admin-panel-x7k2/inc/deploy.php`:

| Точка | Поведение |
|---|---|
| `deploy_reserved_reason($rel)` | блокирует любые `.html/.htm` («контентные страницы пишет WordPress») |
| `deploy_changes_add()` | такие пути в реестр не добавляет (вернул `false`) |
| `deploy_changes_list()` | не показывает их в панели |
| `ftpDeploy()` | пропускает с сообщением `[=] … пропущен`, в `summary.skipped` (не ошибка) |
| `deploy_changes_purge_reserved()` | вычищает старые записи; на проекте удалено **21** |

Проверено тестом: `blog/…/index.html`, `calculators/…/index.html`, `glossary/ndfl.html` → блок;
`bundle.css`, `js/…`, `img/…`, `robots.txt` → можно. Прод не менялся.

## 3. Э4 — один писатель карт

- `file_write_safe()` (`inc/publish.php`) для `sitemap.xml`, `sitemap-units.xml`, `rss.xml` возвращает
  `ok=true, skipped=true` — локальные копии не пишутся (иначе деплой откатил бы прод).
- Деплой блокирует эти три файла (`deploy_reserved_reason()`), в т.ч. `sitemap*.xml`.
- `.clinerules`: правило 12 переписано (писатель — плагин `calcdoc-core`), добавлено правило 9
  «Границы правок WordPress» (контент — только в WP; правки плагина — по команде, с бэкапом и `php -l`;
  архивы — head+main+body; партии — движком WP).
- `MASTER-FINAL.md`: добавлено актуальное дополнение со ссылкой на это ТЗ и отчёты.
- Проверка: 6/6 запрещённых путей блокируются, 4/4 разрешённых проходят; `sitemap.xml` после попытки записи
  не изменился (sha1 совпал).

## 4. Э5 — статическая сборка `_build/`

`_game-test/wp-static-build.php` (только чтение прода):

    php _game-test/wp-static-build.php --out=_build/site

- список адресов — из `sitemap.xml` + `sitemap-units.xml` (уникальных **151**);
- страницы сохраняются по тем же путям (`/calculators/` → `calculators/index.html`, `/glossary/ndfl.html` как есть);
- копируются ассеты (`bundle.css`, `js`, `css`, `img`, `icons`, `fonts`, фавиконы, `robots.txt`);
- пишется `_build/site/_build-meta.json` (дата, число страниц, ошибки, ассеты).

**Результат:** 151/151 страниц, 0 ошибок, 7,8 МБ, 135 ассетов. Предпросмотр
`php -S 127.0.0.1:8100 -t _build/site` → `/`, `/calculators/`, `/converters/unit-converter/`
(хаб-блок на месте, 86 чипов), `/glossary/ndfl.html`, `/blog/`, `bundle.css`, `js/`, `icons/` — все 200.
Локальному PHP добавлен CA-бандл `_tools/cacert.pem` (без него curl падал: «unable to get local issuer certificate»).

## 5. Э7 — приёмка

| Проверка | Результат |
|---|---|
| Все адреса из карт | **151/151 → 200**, ошибок 0 |
| sitemap.xml / sitemap-units.xml | 111 / 50 (соответствует опубликованным) |
| Даты «Обновлено» ↔ `dateModified` | 68 страниц с обеими датами, **расхождений 0**; 72 — только видимая дата; только JSON-LD — 0 |
| Архивы из WP | флаг `calcdoc_raw_from_pages` включён, страницы 565–569 |
| Один pgen | WP (`calcdoc_pgen_*`), 50 published / 0 draft, партия `p-2026-11-27-1` |
| Один писатель карт | плагин; панель и деплой блокируют (Э4) |
| Правила | `.clinerules` 9 и 12 обновлены; `MASTER-FINAL.md` ссылается на ТЗ |

## 6. Э6А — панель выведена из работы

| Шаг | Результат |
|---|---|
| Бэкап прод-панели | `~/backups/panel-x7k2-2026-11-27.tar.gz` — 105 записей, 576 КБ |
| Перенос на проде | `public_html/_sysudh2xsye` → `~/archive/panel-x7k2-2026-11-27` |
| Проверка | `https://calc-doc.ru/_sysudh2xsye/` → **404**; `/`, `/converters/unit-converter/`, `/blog/`, карты — 200 |
| Локально | `admin-panel-x7k2` → `_archive/panel-x7k2` (102 файла) + `README-ARCHIVE.md` |
| Код панели | остаётся локальной библиотекой рендера; в `inc/config.php` поправлен `SITE_ROOT` (папка глубже) |
| Пути в активных скриптах | `pool3b-prepare.php`, `pool3-cli.php`, `articles-wp-sync.php`, `verify-render-vs-prod.php`, `pgen-cli.php` → `_archive/panel-x7k2/…`; рендер 20 страниц снова проходит |
| Cron / robots / .htaccess | cron-задач нет; в `.htaccess` панель не упоминается; в `robots.txt` остался `Disallow` на старый путь (безвредно) |

Правки сайта теперь — только WP-админка <https://calc-doc.ru/wp-admin/>.

## 7. Удаление 105 файлов-«маркеров» и чистка корня прода (27.11.2026, вечер)

**Правило маршрутизации.** Блок `.htaccess` «CUTOVER static directory fallback» (пускал каталог в WP только
при наличии `index.html`) заменён на:

    RewriteCond %{REQUEST_FILENAME} -d
    RewriteCond %{REQUEST_URI} !^/(icons|img|fonts|libs|js|css|media|api|backups|_backup|_migration|_archive|
        _game-test|_tools|sweb-migration|wp-admin|wp-content|wp-includes|wp-json|\.well-known)(/|$) [NC]
    RewriteRule ^(.*)$ /index.php [L]

Бэкап: `.htaccess.bak-2026-11-27-markers` (18 082 Б → 18 321 Б). Сначала правило применено при живых файлах —
5 архивов остались байт-в-байт (sha1 совпал со снимком).

**Удаление партиями** (бэкап `~/backups/static-dups-2026-11-27.tar.gz`, 105 файлов, 1,26 МБ):

| Партия | Файлов | Проверка после |
|---|---|---|
| 1 | 10 (`about/`, первые статьи блога) | `/about/`, `/blog/`, статьи, 5 архивов — 200, хеши совпали |
| 2 | 45 (блог + `calculators/finance/*`) | выборка 8 URL — 200 |
| 3 | 50 (остаток) | 151/151 адрес из карт — 200; архив `index.html` — **0** |

**Итог:** снаружи `index.html` нет ни одного, 5 архивов **идентичны** доснимаочным (0 расхождений),
`sitemap.xml` 111 / `sitemap-units.xml` 50, `/rss.xml` 200.

**Чистка корня прода:** `set-notice.php` и `check-notice.php` (оба отдавали 500) убраны в `~/archive/legacy-root-php/`
(бэкап `~/backups/root-php-2026-11-27.tar.gz`); в `counts.php` добавлен 404-гард для прямого захода
(бэкап `counts.php.bak-2026-11-27`), `/api/stats.php` работает (200, `tools: 43`). Проверено: оба хелпера и
`counts.php` → 404, сайт и карты — 200.

## 8. Что осталось

1. Легаси-скрипты в корне проекта — **готово 27.11.2026**: 9 мёртвых дампов (`cx-*`, `uw-articles`, `ux2*`)
   перенесены в `_archive/legacy-root/` с README. `counts.php` оставлен (его требует `/api/stats.php`).
2. Исторические проверки в `_game-test/`, ссылающиеся на `admin-panel-x7k2/…`, не переписывались (170 файлов);
   актуальные 5 скриптов переключены на `_archive/panel-x7k2/…`.
3. Легаси-PHP в корне прода — **готово 27.11.2026**: `set-notice.php`/`check-notice.php` → `~/archive/legacy-root-php/`,
   `counts.php` закрыт 404-гардом, `/api/stats.php` работает.
4. Открытых пунктов по ТЗ «единый источник = WP» нет: Э0–Э7 закрыты, все прод-изменения с бэкапами.

## 9. Репозиторий и секреты (27.11.2026, вечер)

**Коммиты:**

| Коммит | Что вошло |
|---|---|
| `786b049` | Э0–Э7: плагин/скрипты/отчёты/правила; панель убрана из репо (90 удалений) |
| `aa35fe3` | `.gitignore`: копии прода, `secrets.json`, `.htpasswd`, GSC-ключи |
| `10e637b` | локальные копии страниц (21 конвертер + 6 статей), OCR-ассеты `libs/tesseract/*`, `js/convert-ocr*`, `js/social-widget.js`, `api/social.php`, `counts.php` |
| `7673557` | catch-up прошлых сессий: журналы, `_game-test` (331), `_migration` (313), `_pipeline` (83), локальные копии страниц — 12,4 МБ, 907 файлов |

Рабочее дерево после коммитов — **чистое** (0 изменённых файлов).

**Найдено и закрыто игнором (в git не попало):**

1. 🔴 `content/social/telegram.json`, строка 4 — **токен Telegram-бота** (живой формат). В git не попал, из веба недоступен (`/content/social/telegram.json` → 403), но файл лежит на диске. **Рекомендация владельцу: перевыпустить токен через @BotFather** (`/revoke`) и прописать новый в панели/WP.
2. Пароли БД в локальных копиях: `_migration/hardening-2026-11-16/backup/wp-config-pre-*.php`, `_migration/CUTOVER.md`, `sweb-migration/panel-db-create.ps1`, `panel-db-rotate.ps1` — добавлены в `.gitignore`.
3. Копии прода с секретами: `_migration/backup/**` (в т.ч. `content/secrets.json`, `.htpasswd`, GSC-ключ) — игнор.
4. Тяжёлые локальные артефакты выведены из-под git: `_migration/{backup,cutover*,deploy,covers-*,links-*,party-*,repair-*,cookie-consent-*,editor-*,ux-converter-*}/`, `shots/`, `tools/semantics/`, `7. Семантика/`, `widget-demo-desktop-tab/`, `_build/site/`.

**Проверки:** в индексе всех коммитов 0 файлов с `secrets.json`/`id_sweb`/токенами/`wp-config`; `git check-ignore` подтверждает правила; `/content/secrets.json` и `/content/social/` на проде → 403; OCR-страница и `libs/tesseract` → 200.
