#!/bin/sh
# STEP 0.4b — кто изменён сегодня + есть ли обработка автор-архива (только чтение).
set -u
WP="php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"
echo "=== MODIFIED_TODAY"
$WP db query "SELECT ID, post_type, post_status, post_author, post_date, post_modified FROM wp_posts WHERE post_type IN ('post','page') AND DATE(post_modified) = CURDATE()"
echo "=== AUTHOR_REWRITE"
$WP eval 'echo get_option("permalink_structure"), PHP_EOL; echo home_url("/blog/author/admin/"), PHP_EOL;'
echo "=== THEME_ROBOTS_GREP"
grep -rn "robots\|is_author" /home/n/novidesiru/public_html/wp-content/themes/calcdoc --include=*.php 2>/dev/null | head -10
echo "=== DONE"
