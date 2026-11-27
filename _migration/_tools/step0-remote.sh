#!/bin/sh
# Step 0 read-only acceptance checks for calc-doc.ru WordPress.
# Run on the server via plink -m; does not write to the site or database.
set -u
export COLUMNS=200
cd /home/n/novidesiru/public_html || exit 99

WP="/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"

run() {
  echo "=== $* ==="
  "$@" 2>&1
  rc=$?
  echo "EXIT=$rc"
}

run $WP core version
run $WP core verify-checksums
run $WP db check
run $WP option get siteurl
run $WP option get home
run $WP option get permalink_structure
run $WP search-replace 'http://calcdocwp.local' 'https://calc-doc.ru' \
  --all-tables --precise --skip-columns=guid --dry-run --format=count
run $WP cron event list --fields=hook,next_run_relative,recurrence --format=csv
run $WP eval 'echo "WP_OK";'
