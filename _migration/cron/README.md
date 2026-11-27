# Системный cron для WordPress

## 1. Зачем

В WordPress 6+ WP-Cron запускается при заходах посетителей и может
подтормаживать. В плагине `calcdoc-core` 1.2.0 запланированы задачи:

| Хук | Когда | Что делает |
|---|---|---|
| `calcdoc_gsc_cron` | раз в сутки, 03:30 | Google Search Console |
| `calcdoc_yandex_cron` | раз в сутки, 04:10 | Яндекс.Вебмастер + кэш Метрики |
| `calcdoc_psi_cron` | по понедельникам, 04:30 | PageSpeed Insights |
| `calcdoc_social_daily` | раз в сутки, 08:20 | цифры соцсетей |
| `calcdoc_pgen_daily` | раз в сутки, 08:40 | публикация созревших pSEO-партий |
| `calcdoc_queue_daily` | раз в сутки, 09:00 | очередь статей |
| `calcdoc_tg_cron` | каждые 5 минут | Telegram-бот, если настроен токен |

Точное время — по часовому поясу сайта (`gmt_offset=3`).

## 2. Установка на Linux-хостинге

1. Скопировать `calcdoc-cron.sh` в домашний каталог, например
   `/home/USER/calcdoc-cron.sh`, и выдать права:

   ```sh
   chmod +x /home/USER/calcdoc-cron.sh
   ```

2. Проверить вручную (подставить свой путь и php-cli):

   ```sh
   CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html \
   CALCDOC_PHP_BIN=/usr/local/bin/php \
   /bin/sh /home/USER/calcdoc-cron.sh
   echo $?
   ```

   Код 0 — запуск прошёл; 2 — не найден `wp-cron.php`; 0 при занятом
   lock-файле — предыдущий запуск ещё идёт.

3. Добавить задание в cron (панель хостинга или `crontab -e`):

   ```cron
   */5 * * * * CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html CALCDOC_PHP_BIN=/usr/local/bin/php /bin/sh /home/USER/calcdoc-cron.sh >/dev/null 2>&1
   ```

4. В `wp-config.php` **до** строки `/* That's all, stop editing! */` добавить:

   ```php
   define( 'DISABLE_WP_CRON', true );
   ```

   Тогда cron запускается только системой, а не посетителями. Если не
   добавлять — WordPress продолжит запускать cron на заходах; lock-файл
   защитит от одновременного выполнения.

## 3. Если есть WP-CLI

Скрипт сам выберет WP-CLI, если задан `CALCDOC_WP_CLI`:

```sh
CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html \
CALCDOC_PHP_BIN=/usr/local/bin/php \
CALCDOC_WP_CLI=/home/USER/wp-cli.phar \
/bin/sh /home/USER/calcdoc-cron.sh
```

Без WP-CLI скрипт вызывает `php wp-cron.php` — это штатный вход WordPress.

## 4. Проверка

До установки и после:

```sh
wp --path=/home/USER/calc-doc.ru/public_html cron event list
```

Ожидаемые хуки — таблица §1. Если задача просрочена (`next_run_relative`
= `now`), системный cron ещё не сработал или `wp-cron.php` недоступен.

Локально расписание проверено командой:

```
_migration\_tools\wp.cmd cron event list --fields=hook,next_run_relative,recurrence
```

Фактический вывод — `_migration\_tools\cron-events.txt`.

## 5. Откат

Удалить задание из cron и строку `DISABLE_WP_CRON` из `wp-config.php`.
Сами задачи остаются в БД WordPress; они снова начнут запускаться на
заходах посетителей.

## 6. Сторож маркера G4 (calc-doc.ru, с 04.11.2026)

Маркер `cd_last_cron_run` пишет драйвер `~/calcdoc-cron-driver.sh` после
успешного `wp cron event run --due-now`. Если панельный cron замолчал или
события стали падать, маркер просто стареет — сам по себе он ничего не
сигнализирует. Поэтому на проде стоят две вещи:

| Что | Где | Роль |
|---|---|---|
| `calcdoc-cron-watch.php` | `~/` (600) | читает маркер, при возрасте > 1800 с пишет лог, письмо и (best-effort) Telegram |
| `api/health.php` | `public_html/api/` (644) | публичный JSON: 200 = cron в норме, 503 = маркер протух |

Драйвер вызывает сторожа **до** прогона событий; вывод сторожа глушится,
если он ответил `WD_OK`, а любые ошибки сторожа драйвер не роняют
(`|| true`). Троттлинг алертов — 6 часов, опция `cd_cron_alert_sent`.

Каналы алерта:

1. `~/calcdoc-alerts.log` — всегда (читается по SSH);
2. письмо на опцию `cd_alert_email` (сейчас `info@calc-doc.ru`), иначе
   `admin_email`, но только если тот не заглушка вида `*.local`;
3. Telegram владельцу бота — best-effort: на этом хостинге исходящие к
   `api.telegram.org` закрыты (cURL error 28), канал не рабочий.

Ручные проверки (`-f` — на сервере):

```sh
WP="php8.2 ~/wp-cli.phar --path=~/public_html"
$WP option get cd_last_cron_run                 # метка времени, сек
WD_DRY=1 WD_SIM_AGE=4000 $WP eval-file ~/calcdoc-cron-watch.php   # что было бы отправлено
curl -s https://calc-doc.ru/api/health.php      # {"ok":true,...}
bash ~/calcdoc-cron-driver.sh; echo $?          # 0 и маркер обновился
tail -n 20 ~/calcdoc-alerts.log                 # журнал алертов
```

`WD_SIM_AGE` подменяет возраст маркера — так проверяется путь алерта без
порчи боевой опции. Полный набор проверок — `hyg-check-20261104.sh`
(исходник в этом каталоге).

Откат: вернуть `~/calcdoc-cron-driver.sh.bak-20261104-hyg`, удалить
`~/calcdoc-cron-watch.php`, `public_html/api/health.php`, опции
`cd_alert_email` и `cd_cron_alert_sent`.

**Регрессия:** `api/health.php` живёт вне WordPress и перекрывается любой
синхронизацией статики — как и `api/stats.php`. После синка проверять
`sha256sum ~/public_html/api/health.php` (ожидается `af7692e3…05dd`,
2 802 Б) и при расхождении заливать заново из `_migration/wp-root/api/`.

