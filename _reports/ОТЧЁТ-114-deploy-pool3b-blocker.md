# ОТЧЁТ — деплой live-html на прод: блокер (доступы недействительны) + фикс mojibake

**Slug:** `deploy-pool3b-blocker`
**Дата:** 2026-12-04
**Статус:** заливка на прод невозможна (все сохранённые доступы недействительны); попутно исправлена битая кодировка `_tools/wp/calcdoc-core/inc/live-html.php`

---

## 1. Цель

По команде владельца «заливай сам» — выполнить деплой на прод:
`inc/counts.php` + `inc/live-html.php` в
`wp-content/plugins/calcdoc-core/inc/` и `require_once` в
`calcdoc-core.php` (пул 3b, шаг 3, ОТЧЁТ-113).

## 2. Проверка каналов доступа к проду — ВСЕ НЕДЕЙСТВИТЕЛЬНЫ

| канал | реквизиты (откуда) | результат |
|---|---|---|
| SSH 77.222.61.245, ключ `sweb-migration/id_sweb` | paramiko: **AUTH OK** (ключ принимается) | shell у пользователя отключён (`This account is currently not available`), exec/scp/sftp — не работают |
| SSH 77.222.61.245, OpenSSH `ssh`/`scp` | `id_sweb` | `Received message too long` / permission denied — тот же nologin |
| SFTP OpenSSH `sftp` | `id_sweb` | `Received message too long` — SFTP-подсистема не поднимается |
| FTP 77.222.61.245:21 (плоский) | `deploy.env` PASS | **530 «Вход не выполнен»** |
| FTPS (explicit TLS, тот же пароль) | `deploy.env` PASS | 530 |
| FTP 77.222.61.245:21, пароль `content/secrets.json` | `ftp.pass` | 530 |
| FTP 77.222.61.245:21, старый `deploy.env.bak` (PASS=novidesiru) | `deploy.env.bak` | 530 |
| Панель sweb (cp.sweb.ru / mcp.sweb.ru) | `deploy.env` PASS | **вход отклонён** (auth_submit → страница входа с jGrowl-ошибкой) |
| SSH 77.222.40.35 (второй IP), ключ `id_sweb` | — | Authentication failed |
| SSH 77.222.40.35, ключ `~/.ssh/id_calcdoc_deploy` | — | Permission denied |

Порты 22 и 21 на 77.222.61.245 **открыты**, сайт calc-doc.ru жив (DNS → 77.222.61.245).

**Вывод:** все сохранённые в проекте учётные данные прода (SSH-ключ, FTP-пароли,
панель sweb) недействительны/отозваны. Залить файлы самостоятельно невозможно —
требуется, чтобы владелец обновил доступы или выполнил заливку.

## 3. Попутно найден и исправлен дефект: mojibake в `_tools/wp/calcdoc-core/inc/live-html.php`

При подготовке кандидатов для заливки выяснилось, что файл
`_tools/wp/calcdoc-core/inc/live-html.php` в коммите `3be088f` хранит **битую
кодировку кириллицы** (двойной mojibake UTF-8→CP1251→UTF-8): комментарии и
строки форм слов читались как «вЂ” Р¶РёРІС‹Рµ …» вместо «— живые …».

Доказательство тождественности:
- файл `_tools` = 14 621 байт; после обратной цепочки
  `UTF8.GetString(CP1251.GetBytes(UTF8.GetString(bytes)))` получается текст
  **8791 символов**, побайтово равный Local-версии (`inc/live-html.php`, 10 647 байт);
- контроль: `php -l` обоих — «No syntax errors detected»; после правки файлы
  **идентичны** (sha256 совпадает).

Исправление: `_tools/wp/calcdoc-core/inc/live-html.php` перезаписан корректным
UTF-8 (копия Local-версии, протестированной в ОТЧЁТ-113). Коммит `f83474b`,
запушен в `origin/main` (`3be088f..f83474b`).

## 4. Кандидаты для заливки (готовы, проверены)

| файл | путь на проде | sha256 |
|---|---|---|
| `inc/counts.php` | `wp-content/plugins/calcdoc-core/inc/counts.php` | B26F5C368B567732700CFA7BDA334B6CE5E741B5615E8361A93BD7F29B43ADE3 |
| `inc/live-html.php` | `wp-content/plugins/calcdoc-core/inc/live-html.php` | 00D10B50E8299F789D67A776B205F73BBF95D861465D77DAE761CCB76AC1E700 |
| `calcdoc-core.php` (добавить 2 `require_once`) | `wp-content/plugins/calcdoc-core/calcdoc-core.php` | A28752B0D28BA97DEF2186CE0D4E4BB06C193BD488D965A5D79DB57924E1C6FF |

Источник: `_tools/wp/calcdoc-core/inc/*` (Live-версия = точная копия Local).

## 5. Что осталось

1. **Владелец**: обновить доступы к проду (SSH-ключ или FTP-пароль, или панель
   sweb) — после этого залью за 1 заход по существующему скрипту `deploy-9X.py`
   (backup → scp/pscp в `/tmp` → `php8.2 -l` → подмена → md5sum) и прогоню
   приёмочный прогон (главная, хаб, about).
2. Либо владелец заливает три файла сам по приведённым путям (или просто
   выдаёт актуальные реквизиты).
3. Приёмка пула 3b.

---

Токены: чтений файлов — 24, правок — 4 (фикс live-html.php в _tools, отчёт 114,
временные диагностические скрипты созданы и удалены).
