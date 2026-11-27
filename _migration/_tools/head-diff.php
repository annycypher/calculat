<?php
/**
 * Где именно фильтр меняет голову одной страницы.
 *
 * Запуск: php _migration\_tools\head-diff.php /reviews/
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$path = $argv[1] ?? '';

$ids = get_posts(array(
    'post_type'      => array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary'),
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'meta_key'       => CALCDOC_META_LEGACY_PATH,
    'meta_value'     => $path,
));

if (!$ids) {
    echo "не найдено: " . $path . "\n";
    exit(1);
}

$id   = (int) $ids[0];
$head = (string) get_post_meta($id, CALCDOC_META_HEAD_HTML, true);

global $wp_query;
$wp_query->queried_object    = get_post($id);
$wp_query->queried_object_id = $id;

$filtered = calcdoc_filter_head_meta($head);

$min   = min(strlen($head), strlen($filtered));
$start = 0;

while ($start < $min && $head[$start] === $filtered[$start]) {
    $start++;
}

$endA = strlen($head) - 1;
$endB = strlen($filtered) - 1;

while ($endA >= $start && $endB >= $start && $head[$endA] === $filtered[$endB]) {
    $endA--;
    $endB--;
}

$from = max(0, $start - 80);

echo 'страница ' . $path . ' (#' . $id . ")\n";
echo 'первое расхождение с байта ' . $start . "\n\n";
echo "было:\n" . substr($head, $from, ($endA - $start + 1) + 160) . "\n\n";
echo "стало:\n" . substr($filtered, $from, ($endB - $start + 1) + 160) . "\n";
