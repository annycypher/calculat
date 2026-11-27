# Отчёт 74: hardening 2а — бесспорные закрытия аудита безопасности

Дата: 16.11.2026. Заход **2а** из плана по `security-audit-calc-doc-2026-11-04.md`
(модифицированный вариант D: два захода, 2б — защита логина + `DISALLOW_FILE_MODS` — отдельно).
Инструмент: `_migration\hardening-2026-11-16\deploy-2a.py` (бэкапы, идемпотентность,
автоматический откат шага, если сайт перестаёт отвечать 200). Лог прогона:
`_migration\hardening-2026-11-16\2a-run.log`. Отпечаток SSH-хоста сверялся при каждом коннекте.

## 1. Что сделано на проде

| № | Шаг | Факт |
|---|---|---|
| 1 | Бэкапы | `~/backups/hardening-2026-11-16/` (700): `wp-config-pre-hardening-20261116.php`, `htaccess-pre-hardening-20261116.bak` (600) + локальные копии в `_migration\hardening-2026-11-16\backup\` |
| 2 | mu-plugin | создан `wp-content/mu-plugins/` (755), залит `calcdoc-hardening.php` (933 Б, 644), `php8.2 -l` — чисто. Код — из аудита без изменений: гостям маршрут `/wp/v2/users` отрезается фильтром `rest_endpoints`, залогиненный админ его видит |
| 3 | `.htaccess` | блок `# --- hardening 2026-11-16 ---` вставлен **перед** `# BEGIN WordPress` (12 053 → 12 581 Б). Внутри `<IfModule mod_authz_core.c>`: `readme.html`, `license.txt`, `wp-cron.php` → `Require all denied`; в `<IfModule mod_headers.c>`: `Header unset` + `Header always unset X-Powered-By`. `RewriteRule`/`RewriteCond`, кэш-`FilesMatch`, `Options`, `DirectoryIndex` не тронуты |
| 4 | `DISALLOW_FILE_EDIT` | `wp config set` не смог («Unable to locate placement anchor» — в этом `wp-config.php` нет блока «stop editing»), поэтому константа вставлена вручную перед `if ( ! defined( 'ABSPATH' ) )`: `define( 'DISALLOW_FILE_EDIT', true );`. `wp config get` → `1`, `wp db check` → 27/27 OK, `php -l` — чисто, сайт 200 |
| 5 | Контроль | см. §2; `crawl-parity`-эквивалент: все 130 URL из `wp-sitemap.xml` — 200 |

## 2. Контроль (16.11.2026, после правок)

| Проверка | Ожидалось | Факт |
|---|---|---|
| `/` | 200 | 200 |
| `/blog/`, `/blog/otpusknye/` | 200 | 200 |
| `/calculators/` | 200 | 200 |
| `/api/health.php` | 200 | 200 |
| `/media/uploads/otpusknye-calc-doc-e295.jpg` | 200 | 200 |
| `/google4975606b16bf6ff1.html` (маркер G4) | 200 | 200 |
| `/wp-login.php` | 200 (до 2б) | 200 |
| `/wp-json/wp/v2/posts` | 200 (REST не сломан) | 200 |
| `/readme.html` | 403 | **403** |
| `/license.txt` | 403 | **403** |
| `/wp-cron.php` | 403 | **403** |
| `/wp-json/wp/v2/users` (гость) | 401/403/404 | **404** |
| `X-Powered-By` | отсутствует | **отсутствует на всех ответах** |
| `cd_last_cron_run` | моложе 1800 с | возраст 44 с |
| users-route у админа | есть | `admin_users_route=yes` |
| `wp-content/debug.log` | нет | нет |
| sitemap-краулер | все 200 | 130 URL, не-200 **0** |
| Админ-экраны (`admin-smoke-remote.php`) | без ошибок | Статьи 36 692 Б / 34 `<tr>`, Мета-теги 56 763 Б / 61 `<tr>`, ошибок нет |

## 3. Отпечатки (базовые для будущих аудитов)

| Файл | До | После |
|---|---|---|
| `.htaccess` | `9e72fc0bda8d4b45e004b54ea54b3117904ea6c6fed0285a2f9d0d238014ab61` | `1a092033d6fd7e12ba03a8f5cf708b71878d0f82a87a02ddc39850a2c5dd25a2` |
| `wp-config.php` | `92ec955672a023fc1edb52f5338c8bce78aac17432d9b30bf61ad80a1424e360` | `83f8cd997b3e9cc0774c5054986674a8937e5a1c13f317417747a2c8e91ea0f5` |
| `mu-plugins/calcdoc-hardening.php` | — | `fb7ce74f51622d110225fcaa7cbd244c1dc3cc97ff0b2b9c72d853f8cf36adde` (933 Б) |

## 4. Откат (по шагам, независимо)

```bash
# 1) mu-plugin
rm ~/public_html/wp-content/mu-plugins/calcdoc-hardening.php && rmdir ~/public_html/wp-content/mu-plugins
# 2) .htaccess
cp -p ~/backups/hardening-2026-11-16/htaccess-pre-hardening-20261116.bak ~/public_html/.htaccess
# 3) wp-config
cp -p ~/backups/hardening-2026-11-16/wp-config-pre-hardening-20261116.php ~/public_html/wp-config.php
```
После любого отката: `/` и `/blog/` 200, `/wp-json/wp/v2/users` снова 200 (гость) — это признак, что откат сработал.

## 5. Приложение А — B5: верификационный пакет (запрошен владельцем)

Снято **живьём** 16.11.2026.

```
sha256sum ~/calcdoc-cron-driver.sh
0ae2ac8d8fbd1ca706c3af728bc48d945961285e5d365ddd769af414baf289ad  /home/n/novidesiru/calcdoc-cron-driver.sh
stat: size=1705 mode=700 mtime=2026-11-03 21:17:10.558038394 +0300

sha256sum ~/calcdoc-cron-driver.sh.bak-20261104-hyg
94d83de4f3db3b8ae9a20eab6f79926c6744641da67ab4090a4a9e716a0ef042  (1 039 Б, mode 700)  # не удалять

sha256sum ~/calcdoc-cron-watch.php
897dde0eac407823e8950cb671e3b2166ef90d53cec620aaf07d80067e3b9087  (6 234 Б, mode 600)
```

- Локальная копия `_migration\cron\calcdoc-cron-driver.sh`: `0AE2AC8D8FBD1CA706C3AF728BC48D945961285E5D365DDD769AF414BAF289AD`,
  1 705 Б — **совпадает с продом байт-в-байт**, значит тело файла = тело репозитория
  (в отчёт целиком не дублирую по правилу экономии токенов: `_migration\cron\calcdoc-cron-driver.sh`).
- Эталон `0ae2ac8d…` подтверждён, цепочка: `564c8a1c…` → `94d83de4…` (фикс §3.3) → **`0ae2ac8d…`** (сторож G4, 04.11).

**Выдержки `REPORT-hygiene-20261104.md` §3.1–3.2 (как просили):**

> §3.1 · `~/calcdoc-cron-watch.php` (новый) — 6 234 Б / 600 — `897dde0eac407823…07e3b9087`;
> `~/calcdoc-cron-driver.sh` (патч) — 1 705 Б / 700 — `0ae2ac8d8fbd1ca7…af289ad`;
> `~/calcdoc-cron-driver.sh.bak-20261104-hyg` — 1 039 Б / 700 — исходный.
> Логика сторожа: читает `cd_last_cron_run`; маркера нет или старше 1800 с — алерт;
> троттлинг 6 ч (`cd_cron_alert_sent`); код выхода всегда 0.
> §3.2 · каналы: лог `~/calcdoc-alerts.log` — работает всегда; почта через `/usr/sbin/sendmail` —
> тестовое письмо принято (`ok=1`) на `info@calc-doc.ru`, нужно подтверждение получения;
> Telegram с прода недоступен (`curl` → `000`, `cURL error 28`) — оставлен best-effort.

**Выдержки `GO-LOG.md` (04.11.2026):** строки 484–485 — локальная копия в `_migration/cron/`
совпадает по sha256, `.bak-20261104-hyg` не удалять (единственный откат G4); строка 616 —
`→ 0ae2ac8d…` (не тронут), бэкап на месте; строки 636–637 — драйвер `0ae2ac8d…` (не менялся
с 03.11 21:17), сторож `897dde0e…`.

**`REPORT-cleanup-20261104.md`** (его вы не получали) лежит в репозитории:
`_migration\cutover-2026-11-03\REPORT-cleanup-20261104.md`, 9 604 Б. Ключевое:
§3 «B5 — пере-эталонирование драйвера (правок нет)» — эталон `0ae2ac8d…`, доказательство
«изменён только сторож» (`diff` с `.bak-20261104-hyg` → один хунк `13a14,26`); §7 — заход закрыт
04.11: A2, B1, B3, B6 выполнены, B4 закрыт документированно; открыты C1 (UptimeRobot) —
владелец, ротация `DB_PASSWORD` — отдельный день, косметика `post_author`/`guid` — опционально.

## 6. Приложение Б — что осталось

| Пункт | Статус |
|---|---|
| P1 №1 users-route | **закрыт** (2а) |
| P1 №2 readme/license | **закрыт** (2а) |
| P2 №4 `X-Powered-By` | **закрыт** (2а) — заголовка нет, «недостижимо на хостинге» не потребовалось |
| P2 №6 `DISALLOW_FILE_EDIT` | **закрыт** (2а) |
| P1 №3 защита логина | **2б**: Basic-auth на `wp-login.php`, LLA — запасной |
| P2 №5 `wp-cron.php` | **закрыт** (2а), `DISABLE_WP_CRON=1` подтверждён |
| P2 №6 `DISALLOW_FILE_MODS` | **2б**, после входа по Б |
| P2 №7 соли + пароль БД | «спокойный день» — предложено 17.11.2026, 21:30–22:30 MSK |
| P3 №8 CSP | **не сужаем**: `cdn.jsdelivr.net` и `tessdata.projectnaptha.com` реально нужны OCR (`js/convert-pdf-docx.js`, `libs/tesseract/*`) |
| P3 №9–12 | без изменений (наблюдение) |

## 7. Смотреть глазами

- `https://calc-doc.ru/` — главная открывается, `X-Powered-By` в ответе отсутствует;
- `https://calc-doc.ru/blog/` — сетка карточек цела (22 карточки);
- `https://calc-doc.ru/blog/otpusknye/` — статья с обложкой на месте;
- `https://calc-doc.ru/wp-json/wp/v2/users` — теперь **404** (было 200);
- `https://calc-doc.ru/readme.html` и `https://calc-doc.ru/license.txt` — **403** (были 200);
- `https://calc-doc.ru/wp-cron.php` — **403** (был 200);
- локальные артефакты: `_migration\hardening-2026-11-16\2a-run.log`, отчёт — этот файл,
  бэкапы — `_migration\hardening-2026-11-16\backup\`;
- админка (под своим логином): `/wp-admin/admin.php?page=calcdoc-articles` — экраны «Статьи»
  и «Мета-теги» открываются, редактор файлов темы/плагинов теперь недоступен (`file_edit=off`).

Токены: чтений файлов — 6, правок — 17

