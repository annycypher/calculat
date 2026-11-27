#!/bin/sh
#
# Системный запуск WP-Cron для calc-doc.ru.
#
# Обязательная переменная:
#   CALCDOC_SITE_DIR — каталог WordPress (где лежит wp-cron.php).
# Необязательные:
#   CALCDOC_PHP_BIN  — php-cli, по умолчанию php;
#   CALCDOC_WP_CLI   — путь к wp-cli.phar; если задан, используется он.
#
# Пример:
#   CALCDOC_SITE_DIR=/home/USER/calc-doc.ru/public_html \
#   CALCDOC_PHP_BIN=/usr/local/bin/php \
#   /bin/sh /home/USER/calcdoc-cron.sh
#
set -u

SITE_DIR="${CALCDOC_SITE_DIR:-}"
PHP_BIN="${CALCDOC_PHP_BIN:-php}"
WP_CLI="${CALCDOC_WP_CLI:-}"

if [ -z "$SITE_DIR" ] || [ ! -f "$SITE_DIR/wp-cron.php" ]; then
    echo "calcdoc-cron: не найден wp-cron.php в CALCDOC_SITE_DIR=$SITE_DIR" >&2
    exit 2
fi

LOCK="${TMPDIR:-/tmp}/calcdoc-cron.lock"

if ! mkdir "$LOCK" 2>/dev/null; then
    # Предыдущий запуск ещё идёт — второй не нужен.
    exit 0
fi

trap 'rmdir "$LOCK" 2>/dev/null' EXIT HUP INT TERM

if [ -n "$WP_CLI" ] && [ -f "$WP_CLI" ]; then
    "$PHP_BIN" "$WP_CLI" --path="$SITE_DIR" cron event run --due-now --quiet
elif command -v wp >/dev/null 2>&1; then
    wp --path="$SITE_DIR" cron event run --due-now --quiet
else
    "$PHP_BIN" "$SITE_DIR/wp-cron.php"
fi
