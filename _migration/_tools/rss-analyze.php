<?php
/**
 * Сверка rss.xml с опубликованными статьями WordPress.
 *
 * Запуск: php _migration\_tools\run-rss-analyze.php
 */

if (!defined('ABSPATH')) {
    exit;
}

$xml = (string) file_get_contents(ABSPATH . 'rss.xml');

preg_match_all('#<item>\s*<title>(.*?)</title>\s*<link>(.*?)</link>\s*<guid[^>]*>(.*?)</guid>\s*<pubDate>(.*?)</pubDate>\s*<description>(.*?)</description>\s*</item>#s', $xml, $m, PREG_SET_ORDER);

echo 'rss_items=' . count($m) . PHP_EOL;
echo 'lastBuildDate=' . (preg_match('#<lastBuildDate>(.*?)</lastBuildDate>#s', $xml, $b) ? $b[1] : '') . PHP_EOL;

foreach ($m as $i => $row) {
    echo 'RSS ' . ($i + 1) . ' | ' . html_entity_decode($row[1], ENT_QUOTES, 'UTF-8')
        . ' | ' . $row[2] . ' | ' . $row[4] . PHP_EOL;
}

echo '--- WP posts ---' . PHP_EOL;

$posts = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'no_found_rows'  => true,
));

echo 'wp_posts=' . count($posts) . PHP_EOL;

foreach ($posts as $post) {
    $title = (string) get_post_meta($post->ID, '_cd_seo_title', true);
    $desc  = (string) get_post_meta($post->ID, '_cd_seo_description', true);

    echo 'WP ' . $post->ID . ' | ' . $post->post_date . ' | ' . get_permalink($post->ID)
        . ' | title=' . $post->post_title
        . ' | seo_title=' . $title
        . ' | seo_desc=' . $desc . PHP_EOL;
}

echo 'timezone=' . (string) get_option('timezone_string') . ' gmt_offset=' . (string) get_option('gmt_offset') . PHP_EOL;
