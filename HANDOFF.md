# HANDOFF — CalcDoc (сводка состояния)

## Проект
- Сайт calc-doc.ru (sweb, nginx, PHP 7.1). Локальный воркспейс: `C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs`
- Админ-панель: локально `admin-panel-x7k2`, на проде `/_sysudh2xsye/` (маппинг делает `sweb-migration\upload-panel.ps1`)
- Правила: `clinerules` (файл без расширения). Журнал: `PROGRESS.md` — актуален: 29.09.2026 дописаны эпизод индекс-чека pgen и блок «Cron-строка для планировщика sweb» (залит на прод 29.09.2026), запись о Google-видимости и плане до 12.10, добавлен раздел «Активный план»

## Инструменты / пути
- PHP: `C:\Users\krs3d\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe`
- Локально sqlite включать флагами: `php -d extension=pdo_sqlite -d extension=sqlite3`
- Локальный сервер: `127.0.0.1:8099` (поднят с sqlite). Локально у curl нет CA-бандла → для тестов `dev_ssl_noverify=1` в seo_settings (по умолчанию 0)
- Заливка: `sweb-migration\upload-panel.ps1` (файлы панели), `upload-file.ps1`, `ftp-mkdir.ps1`, `ftp-get-file.ps1`, `ftp-remove.ps1`. Креды: `sweb-migration\deploy.env` (MODE=ftp)
- Бэкапы: `_backup\2026-09-26-seo-phase1|phase2a|phase2b\`

## БД / хранение
- Одна SQLite: `content/seo/gsc.sqlite` (PDO, WAL; читать ТОЛЬКО через PDO, не как текст)
- Таблицы: `seo_daily_stats`, `seo_queries` (колонка `engine` = gsc/yandex), `seo_settings`, `seo_api_log`, `seo_yandex_issues`, `psi_pages`, `psi_results`
- Секреты (GSC-ключ, Яндекс client/токены, PSI-ключ) — в `content/seo/` (закрыт от веба, 403)

## Сделано (SEO-модули панели — всё ЗАЛИТО на прод)
1. Фаза 1 (GSC): `inc/seo-gsc.php`, `seo/index.php`, `seo/setup.php`, `seo/cron-gsc.php`, `assets/chart.umd.js`. Тренды/алерты/ретеншн (Фаза 2).
2. Фаза 2а (Яндекс): `inc/seo-yandex.php`, `seo/setup-yandex.php`, `seo/yandex-callback.php`, `seo/cron-yandex.php`. OAuth подключён, indexed_yandex=24, метрики запросов (`query_indicator=TOTAL_SHOWS/TOTAL_CLICKS/AVG_SHOW_POSITION`).
3. Фаза 2б (Скорость): `inc/seo-psi.php`, `seo/speed.php`, `seo/speed-setup.php`, `seo/cron-psi.php`. 13 страниц, дашборд. Замер: ни одной ≥95 (разброс 79–92).
4. Фаза 2 pSEO (Programmatic SEO, pgen) — генератор в панели (`pgen.php`, `inc/pgen.php`, `seo/cron-pgen.php`), партия units (10 страниц) залита 28.09.2026, cron-pgen отвечает 200 + JSON. 29.09.2026 залит индекс-чек: результат cron-проверки сохраняется в состояние кластера (`content/pgen-clusters.json` → `index_check`) и показывается в панели; `content/pgen-items.json` расширен с 10 до 30 позиций (10 published + 20 черновиков units-2).
- Меню панели (группа «Продвижение»): GSC-дашборд, Скорость, **Настройка GSC** (`seo/setup.php` — пункт добавлен 29.09.2026). Яндекс без отдельного пункта (по дизайну).
- **Cron-строка для планировщика sweb — ЗАЛИТО НА ПРОД (29.09.2026).** Блок с readonly-строкой `curl -s 'https://calc-doc.ru/_sysudh2xsye/seo/cron-gsc.php?token=<cron_token>' >/dev/null 2>&1` и кнопкой «Скопировать строку» стоит на `seo/setup.php` (первым, выше «Как подключить») и такой же карточкой на GSC-дашборде `seo/index.php`; токен при открытии страниц не перевыпускается. Залито 29.09.2026 по команде владельца: `seo/setup.php`, `seo/index.php`, `inc/ui.php` — SHA-256 3/3 совпал с локальными, живые страницы отдают 302 на вход (не 500), отчёт `_backup\\2026-09-29-seo-setup-cron\\step-upload-log.txt`. Крон проверен 29.09.2026: `/seo/cron-gsc.php` с токеном из панели — **200 и `ok:true`**, без токена и с неверным — 404; прогоны видны в прод-`seo_api_log` (`gsc-query ok code=200`), последний до проверки — 16:08:28 MSK. Тест: `_game-test/check-seo-cron-line.ps1` — 26/26 OK, отчёт `shots/seo-cron-line.txt`. Проверка глазами (снимки сняты до заливки, разметка блоков та же): скриншоты `C:\Users\krs3d\.cline\data\workspaces\chat\shots\seo-cron-dashboard.png` и `seo-cron-setup.png` (снимает `_game-test\shot-panel-cron.ps1`; в снимках живой токен, поэтому лежат вне репозитория — в .gitignore правила `shots/seo-cron-*`).
- **Подтверждение домена в Google Search Console — ЗАПИСЬ В DNS ДОБАВЛЕНА (проверено 29.09.2026 20:49).** Владелец добавила в панели SpaceWeb (`cp.sweb.ru` → Домены → DNS-записи) вторую TXT-запись на апехе `calc-doc.ru`: `google-site-verification=XB0Qw_xODGDxPxr81wXWKzdfJUQqQGCg0ioEISvphmU`. Проверка (`powershell -ExecutionPolicy Bypass -File sweb-migration\check-google-txt.ps1`): запись отдают **ns1.spaceweb.ru и ns3.spaceweb.pro**, а также публичные резолверы **8.8.8.8 (Google DNS) и 1.1.1.1**; ns2/ns4 ещё не подтянули (кэш, догонят сами), 9.9.9.9 в кэше. SPF `v=spf1 include:_spf.spaceweb.ru ~all` цел у всех 4 NS — почта не затронута. **Осталось: владелец жмёт «Подтвердить» в Search Console** (https://search.google.com/search-console). Удалять TXT-запись и файл `google4975606b16bf6ff1.html` нельзя — Google перепроверяет подтверждение. **Проверка 29.09.2026 21:05 (`check-google-txt.ps1`):** запись отдают 4/4 авторитетных NS и 3/3 резолвера (1.1.1.1, 8.8.8.8, 9.9.9.9), SPF цел — можно жать «Подтвердить»; **результат подтверждения — за владельцем** (в журнал пойдёт с её слов). **Сервисный аккаунт** `calc-doc-gsc@calc-doc-seo.iam.gserviceaccount.com` видит только ресурс-префикс `https://calc-doc.ru/` (siteOwner): `sitemap.xml` там уже отправлен (скачан Google 27.09.2026 21:47 UTC, ошибок 0, предупреждений 0), а доменного ресурса `sc-domain:calc-doc.ru` у аккаунта нет — привязку карты к доменному ресурсу делает владелец в интерфейсе GSC (GSC → доменный ресурс → «Карты сайта» → добавить `sitemap.xml`) либо выдаёт аккаунту права «Полный» (GSC → Настройки → Пользователи и права).


## Фикс 1 (LCP) — ВЫПОЛНЕН И НА ПРОДЕ (сверено по живому HTML 29.09.2026)
- Цель: elementRenderDelay на QR/Главная/CSV с 1.3–2.5 с → <500 мс.
- Диагноз: синхронных скриптов НЕТ (convert-*.js = type=module, бандлы = defer). Тяжёлый в критическом пути — Metrika tag.js (423 мс scripting, audit bootup-time).
- Правка (1 diff × 3 страницы): обернуть инлайн Metrika в `window.addEventListener('load', function(){ ... })`.
- Файлы: `index.html`, `converters/qr-generator/index.html`, `converters/csv-to-xlsx/index.html`.
- Процесс (завершён): бэкап `_backup/2026-09-27-lcp-fix/` → `.Replace` (2 вставки на файл) → локальная проверка (8099, консоль headless-Chrome, H1/формы в DOM) → залито по команде владельца.
- Факт на 29.09.2026: в живом HTML главной (`https://calc-doc.ru/`) инлайн-Метрика обёрнута в `window.addEventListener('load', function(){ … })`, локальная версия и прод совпадают. Прежняя пометка «УТВЕРЖДЁН, НЕ ВЫПОЛНЕН» была устаревшей — снята.
- Ожидаемый эффект: −400–500 мс (уход Metrika из пути отрисовки); гарантии <500 мс нет — если не хватит, след. шаг = оптимизация бандлов/CSS (отдельная задача).

## Следующие задачи (строго по команде владельца)
- **План до 12.10:** QA-гейт units-2 — панельный SEO-скан по 20 черновикам (`content/pgen-items.json`, 10 published + 20 draft) — до **12.10**; индексация units-1 в трекере + вердикт кластера — **12.10**; датасет кластера «Ставка ЦБ» (Промпт 3 у владельца) — неделя 3.
- **Напоминание:** после следующего обновления `sitemap-units.xml` (при публикации units-2) — отправить его в доменном ресурсе GSC.
- Фикс 2 (CLS): резерв высоты под поздние блоки (tool-of-day, отзывы, реклама) — НЕ начинать без команды.
- 2.5 indexed_google (выбрать источник); cron-строки GSC/Яндекс/PSI/pgen в планировщик sweb (владелец); «Подтвердить» домен в GSC и привязать `sitemap.xml` к доменному ресурсу (владелец). Фаза 3 — не начинать без команды. **Google-видимость: здоровая, старт нормальный, ожидание 1-3 недели.**