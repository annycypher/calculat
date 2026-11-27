#!/bin/sh
# STEP 0.4 — проверка результата правки post_author (только чтение).
set -u
WP="php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"

echo "=== ZERO_BY_TYPE"
$WP db query "SELECT post_type, post_status, COUNT(*) AS c FROM wp_posts WHERE post_author=0 GROUP BY post_type, post_status ORDER BY c DESC"

echo "=== CONTENT_ZERO (должно быть пусто)"
$WP db query "SELECT ID, post_type, post_status FROM wp_posts WHERE post_author=0 AND post_type IN ('post','page')"

echo "=== AUTHOR_BY_TYPE"
$WP db query "SELECT post_type, post_status, post_author, COUNT(*) AS c FROM wp_posts WHERE post_type IN ('post','page') GROUP BY post_type, post_status, post_author"

echo "=== AUTHOR_USER"
$WP user get admin --fields=ID,user_login,display_name,roles

echo "=== MODIFIED_CHECK (post_modified не должен быть сегодняшним)"
$WP db query "SELECT COUNT(*) AS modified_today FROM wp_posts WHERE post_type IN ('post','page') AND DATE(post_modified)=CURDATE()"

echo "=== SITEMAP_FILES"
ls -la /home/n/novidesiru/public_html/sitemap*.xml 2>/dev/null | head -5
echo "=== RSS"
ls -la /home/n/novidesiru/public_html/rss.xml 2>/dev/null | head -3
echo "=== DONE"
