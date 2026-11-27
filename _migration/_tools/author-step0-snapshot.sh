#!/bin/sh
# STEP 0.2 — снимок «до» правки post_author (только чтение).
# Запуск на сервере: bash ~/author-step0-snapshot.sh
set -u
WP="php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"
DB=/home/n/novidesiru/backups/db
OUT=$DB/author-before-20261104.csv

$WP post list --post_type=post,page --post_status=any \
  --fields=ID,post_type,post_status,post_author,post_date --format=csv > "$OUT" 2>/dev/null
echo "SNAPSHOT_LINES=$(wc -l < "$OUT")"
sha256sum "$OUT"

echo "=== USERS"
$WP user list --fields=ID,user_login,roles,user_registered

echo "=== THEME"
$WP theme list --fields=name,status,version

echo "=== PERMALINKS"
echo "permalink_structure=[$($WP option get permalink_structure)]"

echo "=== AUTHOR_MAP"
$WP db query "SELECT post_type, post_status, post_author, COUNT(*) AS c FROM wp_posts WHERE post_type IN ('post','page') GROUP BY post_type, post_status, post_author ORDER BY post_type, post_status"

echo "=== ZERO_AUTHOR_IDS"
$WP post list --post_type=post,page --post_status=any --post_author=0 --fields=ID,post_type,post_status,post_date --format=csv

echo "=== FUTURE"
$WP post list --post_type=post --post_status=future --fields=ID,post_author,post_date --format=csv

echo "=== USER1_CAPS"
$WP eval 'var_dump(user_can(1, "edit_posts"), user_can(1, "edit_others_posts"));'

ACT=$($WP theme list --status=active --field=name)
echo "ACTIVE_THEME=$ACT"
echo "=== THEME_AUTHOR_GREP"
grep -rn -E "the_author|get_the_author|author_link|get_author_posts_url" \
  "/home/n/novidesiru/public_html/wp-content/themes/$ACT" --include=*.php 2>/dev/null | head -40
echo "=== PLUGIN_AUTHOR_GREP"
grep -rn -E "the_author|get_the_author|get_author_posts_url" \
  /home/n/novidesiru/public_html/wp-content/plugins/calcdoc-core --include=*.php 2>/dev/null | head -20
