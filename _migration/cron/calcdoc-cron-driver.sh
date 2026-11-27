#!/bin/bash
# calcdoc-cron-driver.sh — панельный драйвер WP-Cron + маркер G4.
# Устанавливается в /home/n/novidesiru/calcdoc-cron-driver.sh (режим 700).
# Маркер пишется только после успешного wp cron event run --due-now.
set -u

BASE="${CALCDOC_BASE:-/home/n/novidesiru}"
PHP_BIN="${PHP_BIN:-/usr/bin/php8.2}"
WP_CLI="${WP_CLI:-$BASE/wp-cli.phar}"
SITE="${SITE:-$BASE/public_html}"

cd "$SITE" || exit 1

# Сторож маркера G4: если прошлый прогон не отметился — алерт владельцу
# (почта + лог; Telegram best-effort, на этом хостинге он закрыт).
# Сторож никогда не роняет драйвер (|| true), а на нормальный ответ WD_OK
# молчит, чтобы не засорять вывод cron.
if [ -f "$BASE/calcdoc-cron-watch.php" ]; then
    WD_OUT=$("$PHP_BIN" "$WP_CLI" --path="$SITE" eval-file "$BASE/calcdoc-cron-watch.php" 2>&1) || true

    case "$WD_OUT" in
        ''|*WD_OK*) : ;;
        *) printf '%s\n' "$WD_OUT" >&2 ;;
    esac
fi

CRON_OUT=$("$PHP_BIN" "$WP_CLI" --path="$SITE" cron event run --due-now 2>&1)
RC=$?
if [ "$RC" -ne 0 ]; then
    printf '%s\n' "$CRON_OUT" >&2
    echo "G4_CRON_RUN_FAILED rc=$RC" >&2
    exit "$RC"
fi

TS=$(date +%s 2>/dev/null) || TS=""
case "$TS" in
    ''|*[!0-9]*)
        echo "G4_MARKER_WRITE_FAILED: bad timestamp" >&2
        exit 0
        ;;
esac

if ! "$PHP_BIN" "$WP_CLI" --path="$SITE" option update cd_last_cron_run "$TS" --autoload=no >/dev/null 2>&1; then
    echo "G4_MARKER_WRITE_FAILED: option update failed" >&2
    exit 0
fi

exit 0
