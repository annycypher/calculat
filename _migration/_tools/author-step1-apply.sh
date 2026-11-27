#!/bin/sh
# STEP 0.3 — проставить post_author=1 у 39 записей (посты + страницы).
# post_modified НЕ меняем: прямой UPDATE, только колонка post_author.
# Явный список ID из снимка author-before-20261104.csv.
set -u
WP="php8.2 /home/n/novidesiru/wp-cli.phar --path=/home/n/novidesiru/public_html"
IDS="8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28,29,30,31,32,33,34,35,36,37,38,39,40,41,109,110,111,112,113"

echo "=== BEFORE"
$WP db query "SELECT COUNT(*) AS zero_author FROM wp_posts WHERE post_author=0 AND post_type IN ('post','page') AND post_status <> 'auto-draft'"

echo "=== APPLY"
$WP db query "UPDATE wp_posts SET post_author=1 WHERE ID IN ($IDS) AND post_author=0"
echo "rc=$?"

echo "=== AFTER_MAP"
$WP db query "SELECT post_type, post_status, post_author, COUNT(*) AS c FROM wp_posts WHERE post_type IN ('post','page') GROUP BY post_type, post_status, post_author ORDER BY post_type, post_status"

echo "=== STILL_ZERO"
$WP db query "SELECT COUNT(*) AS zero_left FROM wp_posts WHERE post_author=0"
$WP post list --post_type=post,page --post_status=any --post_author=0 --fields=ID,post_type,post_status --format=csv

echo "=== MODIFIED_UNCHANGED_SAMPLE (ID 32, 41, 110)"
$WP db query "SELECT ID, post_author, post_date, post_modified FROM wp_posts WHERE ID IN (32,41,110)"

echo "=== FUTURE_LIST"
$WP post list --post_type=post --post_status=future --fields=ID,post_author,post_date --format=csv

echo "=== DONE"
