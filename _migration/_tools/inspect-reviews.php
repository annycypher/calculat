<?php
/**
 * Выгрузка данных страницы /reviews/ и отзывов для разработки.
 *
 * Запуск: wp eval-file _migration\_tools\inspect-reviews.php
 */

if (!defined('ABSPATH')) {
    exit;
}

$dir = dirname(__DIR__) . '/backup/reviews-inspect-20261029';

if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$page_id = 110;

foreach (array(
    '_cd_main_html' => 'page-110-main.html',
    '_cd_body_html' => 'page-110-body.html',
    '_cd_head_html' => 'page-110-head.html',
) as $meta_key => $file) {
    file_put_contents($dir . '/' . $file, (string) get_post_meta($page_id, $meta_key, true));
}

$rows = array();

foreach (get_posts(array(
    'post_type'      => 'review',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'date',
    'order'          => 'DESC',
)) as $review) {
    $rows[] = array(
        'ID'      => $review->ID,
        'title'   => $review->post_title,
        'date'    => $review->post_date,
        'content' => $review->post_content,
        'meta'    => get_post_meta($review->ID),
    );
}

file_put_contents(
    $dir . '/reviews.json',
    (string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
);

echo 'written: ' . $dir . PHP_EOL;
