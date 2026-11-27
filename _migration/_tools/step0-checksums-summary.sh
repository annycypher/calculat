#!/bin/sh
# Read-only summary of WordPress core checksum mismatches.
cd /home/n/novidesiru/public_html || exit 99
export COLUMNS=200
tmp=/tmp/calc-verify.$$.log
/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html core verify-checksums > "$tmp" 2>&1
rc=$?
echo "WP_EXIT=$rc"
echo "MISSING_COUNT=$(grep -c '^Warning: File doesn.t exist:' "$tmp")"
echo "UNEXPECTED_COUNT=$(grep -c '^Warning: File should not exist:' "$tmp")"
echo "MISSING_PATHS"
grep "doesn.t exist" "$tmp" | sed "s/^Warning: File doesn.t exist: //"
echo "UNEXPECTED_PATHS"
grep "should not exist" "$tmp" | sed "s/^Warning: File should not exist: //"
echo "TAIL"
tail -n 5 "$tmp"
rm -f "$tmp"
