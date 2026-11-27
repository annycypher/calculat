# STOP — системный cron (29.10.2026)

## 1. Статус

Скрипт и инструкция **подготовлены**, локальное расписание проверено через
WP-CLI. На проде cron **не установлен**: в этой сессии нет доступа к панели
хостинга/`crontab`. Установка — одна команда на сервере (см. §3).

## 2. Что в расписании

Проверка: `_migration\_tools\wp.cmd cron event list --fields=hook,next_run_relative,recurrence`
(вывод — `_migration\_tools\cron-events.txt`).

| Хук | Расписание | Время сайта |
|---|---|---|
| `calcdoc_gsc_cron` | 1 day | 03:30 |
| `calcdoc_yandex_cron` | 1 day | 04:10 |
| `calcdoc_psi_cron` | 1 week | понедельник 04:30 |
| `calcdoc_social_daily` | 1 day | 08:20 |
| `calcdoc_pgen_daily` | 1 day | 08:40 |
| `calcdoc_queue_daily` | 1 day | 09:00 |
| `calcdoc_tg_cron` | 5 минут | только если включён приём бота |

`calcdoc_tg_cron` в локальном списке отсутствует — приём бота выключен,
плагин осознанно не ставит событие. Остальные шесть задач в списке есть.

## 3. Установка на проде

1. Скопировать `_migration\cron\calcdoc-cron.sh` на сервер, например
   `/home/USER/calcdoc-cron.sh`, и выдать `chmod +x`.
2. Проверить вручную:
   ```sh
   CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html \
   CALCDOC_PHP_BIN=/usr/local/bin/php \
   /bin/sh /home/USER/calcdoc-cron.sh
   ```
3. Добавить в cron:
   ```cron
   */5 * * * * CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html CALCDOC_PHP_BIN=/usr/local/bin/php /bin/sh /home/USER/calcdoc-cron.sh >/dev/null 2>&1
   ```
4. В `wp-config.php` добавить `define( 'DISABLE_WP_CRON', true );` — тогда
   cron запускает только система, а не посетители.

Скрипт сам выбирает WP-CLI (`CALCDOC_WP_CLI`), `wp` из PATH или прямой
`php wp-cron.php`. Lock-каталог в `/tmp` не даёт двум запускам пересечься.

## 4. Проверки

| Проверка | Результат |
|---|---|
| WP-CLI доступен | да, `wp.cmd` |
| Шесть хуков плагина в расписании | да |
| `next_run_relative` у хуков | заполнен |
| Синтаксис shell | локально не проверен: `sh`/WSL нет; на Linux выполнить `sh -n calcdoc-cron.sh` |
| Установка на проде | **не выполнена** — нет доступа к хостингу |

## 5. Файлы и ссылки

- скрипт: `_migration\cron\calcdoc-cron.sh`;
- инструкция: `_migration\cron\README.md`;
- вывод расписания: `_migration\_tools\cron-events.txt`;
- локальная сводка: **http://calcdocwp.local/wp-admin/admin.php?page=calcdoc-dashboard**
- проверка на сервере: `wp --path=<сайт> cron event list`.

## 6. Что осталось

1. Установить cron и `DISABLE_WP_CRON` на проде (действие владельца/хостинга).
2. Проверить первый запуск по `next_run_relative` и логам задач.
3. Cutover.

Токены: чтений файлов — 8, правок — 6.
