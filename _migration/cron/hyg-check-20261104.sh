#!/bin/bash
# hyg-check-20261104.sh — проверки после гигиены 04.11.2026.
# Покрывает: сторож cd_last_cron_run, api/health.php, драйвер cron, ?ver= у виджета.
# Запуск: tr -d '\r' < ~/hyg-check-20261104.sh | bash
set -u

BASE="${CALCDOC_BASE:-/home/n/novidesiru}"
PHP_BIN="${PHP_BIN:-/usr/bin/php8.2}"
WP_CLI="$BASE/wp-cli.phar"
SITE="$BASE/public_html"

WP() { "$PHP_BIN" "$WP_CLI" --path="$SITE" "$@"; }

echo "== 1. маркер G4"
TS=$(WP option get cd_last_cron_run 2>/dev/null)
NOW=$(date +%s)
echo "cd_last_cron_run=$TS now=$NOW age=$((NOW - TS))s"

echo "== 2. сторож: нормальный маркер"
WP eval-file "$BASE/calcdoc-cron-watch.php"

echo "== 3. сторож: состаренный маркер, dry-run (без отправки)"
WD_DRY=1 WD_SIM_AGE=4000 WP eval-file "$BASE/calcdoc-cron-watch.php"

echo "== 4. сторож: троттлинг 6 ч"
WP option update cd_cron_alert_sent "$NOW" --autoload=no >/dev/null
WD_SIM_AGE=4000 WP eval-file "$BASE/calcdoc-cron-watch.php"

echo "== 4b. сторож: реальный путь алерта (лог; почта/TG выключены, чтобы не пугать владельца)"
WP option delete cd_cron_alert_sent >/dev/null 2>&1
WP option delete cd_alert_email >/dev/null 2>&1
WD_SIM_AGE=4000 WP eval-file "$BASE/calcdoc-cron-watch.php"
tail -n 4 "$BASE/calcdoc-alerts.log"
WP option delete cd_cron_alert_sent >/dev/null 2>&1
WP option update cd_alert_email info@calc-doc.ru --autoload=no >/dev/null
echo "cd_alert_email=$(WP option get cd_alert_email)"

echo "== 5. api/health.php: норма"
curl -s -o /tmp/cd_h.json -w 'http=%{http_code}\n' https://calc-doc.ru/api/health.php
cat /tmp/cd_h.json; echo

echo "== 6. api/health.php: протухший маркер (ждём 503)"
WP option update cd_last_cron_run 1 --autoload=no >/dev/null
curl -s -o /tmp/cd_h503.json -w 'http=%{http_code}\n' https://calc-doc.ru/api/health.php
cat /tmp/cd_h503.json; echo
WP option update cd_last_cron_run "$TS" --autoload=no >/dev/null
WP option delete cd_cron_alert_sent >/dev/null 2>&1
curl -s -o /dev/null -w 'health_after_restore=%{http_code}\n' https://calc-doc.ru/api/health.php

echo "== 7. драйвер cron целиком"
"$BASE/calcdoc-cron-driver.sh"
echo "driver_rc=$?"
TS2=$(WP option get cd_last_cron_run 2>/dev/null)
echo "marker_after=$TS2"

echo "== 8. ?ver= у виджета (filemtime)"
stat -c '%n %Y' "$SITE/wp-content/plugins/calcdoc-core/assets/social-widget.css" \
    "$SITE/wp-content/plugins/calcdoc-core/assets/social-widget.js"
curl -s https://calc-doc.ru/ | grep -o 'social-widget\.\(css\|js\)?ver=[0-9]*'
