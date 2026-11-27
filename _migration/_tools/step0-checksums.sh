#!/bin/sh
# Read-only diagnostics for the WordPress core checksum mismatch.
cd /home/n/novidesiru/public_html || exit 99
export COLUMNS=200

echo "=== core verify-checksums ==="
/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html core verify-checksums
echo "EXIT=$?"

echo "=== long existing filenames ==="
find wp-includes/php-ai-client -type f -printf '%f\n' | awk 'length($0) >= 28' | sort

echo "=== file count ==="
find wp-includes/php-ai-client -type f | wc -l
