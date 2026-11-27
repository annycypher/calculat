# Отчёт 75: hardening 2б — Basic-auth на wp-login.php + DISALLOW_FILE_MODS

Дата: 16.11.2026. Заход **2б** по плану аудита `security-audit-calc-doc-2026-11-04.md`
(вариант Б — HTTP Basic перед формой логина; LLA остаётся официальным запасным).
Инструмент: `_migration\hardening-2026-11-16\deploy-2b.py` (бэкапы, идемпотентность,
авто-откат при 500 / отсутствии 401 / неверном пароле). Лог: `2b-run.log`.

## 1. Что сделано

| № | Шаг | Факт |
|---|---|---|
| 1 | Бэкапы 2б | `~/backups/hardening-2026-11-16/`: `htaccess-pre-2b-20261116.bak` (sha `1a092033…`), `wp-config-pre-2b-20261116.php` (sha `83f8cd99…`), оба 600 + локальные копии в `_migration\hardening-2026-11-16\backup\` |
| 2 | Пароль | 24 символа, оба регистра + цифры, сгенерирован локально (`secrets`), **в чат и отчёты не попадает** |
| 3 | `htpasswd` | `~/.htpasswd-wplogin` — **вне** `public_html`, mode **600**, owner `novidesiru`, одна строка, bcrypt `$2y$`. `htpasswd -iB` на этом хостинге не сработал → штатный fallback на PHP `password_hash(..., PASSWORD_BCRYPT)`. sha256 файла `ccd35763da73f10d39bde22bf6d89d5588146652d9c92683b3870f7b3d8e1c09` |
| 4 | `.htaccess` | блок `# --- wp-login basic-auth 2026-11-16 ---` перед `# BEGIN WordPress` (12 581 → 13 139 Б): `<IfModule mod_auth_basic.c><IfModule mod_authn_file.c>` → `<FilesMatch "^wp-login\.php$">` + `AuthType Basic` + `AuthUserFile /home/n/novidesiru/.htpasswd-wplogin` + `Require valid-user` |
| 5 | `DISALLOW_FILE_MODS` | `true`, вставлено перед `if ( ! defined( 'ABSPATH' ) )` (строки 36–37 рядом с `DISALLOW_FILE_EDIT`); `wp config get` → 1, `php -l` чисто, `wp db check` → 27/27 OK |
| 6 | Локальный секрет | `_migration\secrets\wplogin-basic-auth.txt` (создан один раз; каталог добавлен в `.gitignore` строкой 107). **Владельцу: перенести в менеджер паролей и удалить файл** |

## 2. Контроль

| Проверка | Ожидалось | Факт |
|---|---|---|
| `/wp-login.php` без учётки | 401 + промпт | **401**, `WWW-Authenticate: Basic realm="calc-doc.ru admin"` |
| `/wp-login.php` с basic-учёткой | 200 + форма | **200**, форма логина на месте (11 174 Б) |
| `/`, `/blog/`, `/blog/otpusknye/`, `/calculators/`, `/api/health.php` | 200 | 200 |
| media-JPG `/media/uploads/otpusknye-calc-doc-e295.jpg` | 200 | 200 |
| маркер G4 `/google4975606b16bf6ff1.html` | 200 | 200 |
| `/wp-json/wp/v2/posts` | 200 (REST жив) | 200 |
| `/readme.html`, `/license.txt`, `/wp-cron.php` | 403 (из 2а) | 403 |
| `/wp-json/wp/v2/users` (гость) | 401/403/404 | 404 |
| `X-Powered-By` | нет | нет на всех ответах |
| `cd_last_cron_run` | моложе 1800 с | 201 с |
| константы | `file_edit=1 file_mods=1` | да |
| `wp-content/debug.log` | нет | нет |
| sitemap-краулер | все 200 | **130 URL, не-200 0** |
| админ-экраны после 2б | без ошибок | «Статьи» 36 692 Б / 34 `<tr>`, «Мета-теги» 56 763 Б / 61 `<tr>`, `file_edit=off`, `file_mods=on` |

`admin-smoke` на проде ходит **не по HTTP** (PHP CLI + `WP_ADMIN`), поэтому basic-учётка ему не нужна —
блокировка wp-login его не касается. Если понадобится HTTP-прогон админки, запрос идёт с `curl -u admin:<пароль>`.
Дополнительно проверен **POST** формы логина сквозь basic-auth: с верной basic-учёткой и заведомо неверным
паролем WP ответ **200** и сообщение об ошибке входа — значит Apache пропускает POST, а не режет его на
промпте; сам вход в админку остаётся за вами (пароля WP у меня нет и не должно быть).


## 3. Отпечатки (новые базы)

| Файл | До 2б | После 2б |
|---|---|---|
| `.htaccess` | `1a092033d6fd7e12ba03a8f5cf708b71878d0f82a87a02ddc39850a2c5dd25a2` | **`6f77d05d932192c5c5954cd24af1a1d8ba91e9af5e7a13677edf51cd5acc2174`** |
| `wp-config.php` | `83f8cd997b3e9cc0774c5054986674a8937e5a1c13f317417747a2c8e91ea0f5` | **`dc7a5a67e68cbda56a4b1950ea4a53aae3b6f751058fb596985dc6e05504a69e`** |
| `~/.htpasswd-wplogin` | — | `ccd35763da73f10d39bde22bf6d89d5588146652d9c92683b3870f7b3d8e1c09` (600) |

## 4. Откат

```bash
# только basic-auth
cp -p ~/backups/hardening-2026-11-16/htaccess-pre-2b-20261116.bak ~/public_html/.htaccess
# basic-auth + FILE_MODS
cp -p ~/backups/hardening-2026-11-16/wp-config-pre-2b-20261116.php ~/public_html/wp-config.php
# убрать пароль (если возвращаемся на вариант А / LLA)
rm -f ~/.htpasswd-wplogin
```
После отката: `/wp-login.php` снова 200 без промпта, `/` и `/blog/` — 200.
Если бы на шаге 3 был 500 или не появился 401, скрипт сам откатил бы `.htaccess` и остановился бы
с сообщением «переходим на вариант А (LLA)»; этого не потребовалось.

## 5. Что меняется в быту

- вход в админку теперь в два шага: браузерный промпт (логин `admin` + пароль из менеджера) → форма WP
  (логин WP + пароль WP). Пароль basic и пароль WP — **разные**, не смешивать;
- ссылки «сброс пароля» из письма ведут на `wp-login.php` — промпт появится и там;
- любые HTTP-проверки `wp-login` в дальнейших отчётах — только с `-u`;
- `DISALLOW_FILE_MODS=on` отключает установку/обновление плагинов из UI. Штатный путь — `wp-cli`
  (`wp plugin install/update`), он работает; для UI пришлось бы временно снять константу и вернуть обратно.

## 6. Смотреть глазами

- `https://calc-doc.ru/wp-login.php` — браузер спрашивает логин/пароль (basic), после ввода — форма WP;
- `https://calc-doc.ru/wp-admin/` — то же, затем обычный вход в админку;
- `https://calc-doc.ru/` и `https://calc-doc.ru/blog/` — как раньше, 200;
- `https://calc-doc.ru/wp-json/wp/v2/users` — 404; `https://calc-doc.ru/readme.html` — 403;
- локальные артефакты: `_migration\hardening-2026-11-16\2b-run.log`, `deploy-2b.py`,
  `backup\` (бэкапы), `_migration\secrets\wplogin-basic-auth.txt` (удалить после переноса в менеджер).

## 7. Фоновые пункты этого шага

- **UptimeRobot:** доступа к вашему дашборду у меня нет — открыть не могу. Что проверить:
  монитор `https://calc-doc.ru/api/health.php` (интервал 5 мин, алерт на `info@calc-doc.ru`),
  «last check» и «response time»; если монитор Down при живом сайте — его probe-IP заблокирован
  так же, как ваш канал, и это первый пункт тикета хостеру.
- **Тикет в Spaceweb:** готовый текст — `_migration\hardening-2026-11-16\spaceweb-ticket.md`
  (фильтрация + исключение для мониторинга/аудита, метки времени, TLS 1.3).
- **Медиа-чек и заголовки:** закрыты нашим `--verify` (media-JPG 200, `X-Powered-By` отсутствует).
  Ваш `scripts/sec-verify-2a.sh` в этом воркспейсе отсутствует — пришлите, положу рядом.
- **LLA:** не устанавливался (вариант Б сработал). Остаётся запасным — ставится `wp-cli` за минуту,
  несмотря на `DISALLOW_FILE_MODS`.

Токены: чтений файлов — 1, правок — 15

## 8. Повторный прогон и идемпотентность

После удаления локального файла с паролем `deploy-2b.py --apply` прогнан повторно (16.11.2026):
бэкапы-точки отката **не перезаписаны**, `htpasswd` не перегенерирован, блок `.htaccess` и константы
пропущены, проверка «с учёткой» корректно пропущена (plaintext по гигиене удалён), `401` без учётки
на месте, все остальные проверки — `OK`, отпечатки не изменились (`.htaccess` `6f77d05d…`,
`wp-config` `dc7a5a67…`).

Инструмент доработан по итогам повтора: `step_backup2b` не перезаписывает существующие файлы бэкапов
(иначе точка отката «до 2б» превратилась бы в копию текущего состояния), а `deploy-2a.py` принимает
`wp-login.php` как `200|401`. Подробности — в `2b-run.log`, раздел «Повторный прогон».


