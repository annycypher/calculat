<?php
/**
 * Итоговое состояние после всех проверок: мусор, черновики, файлы.
 *
 * @package calcdoc-core
 */

$drafts = get_posts(
    array(
        'post_type'      => 'post',
        'post_status'    => 'draft',
        'posts_per_page' => 20,
        'fields'         => 'ids',
    )
);

echo 'черновиков: ' . count($drafts) . "\n";

foreach ($drafts as $id) {
    echo '  ' . $id . ': ' . get_the_title((int) $id) . "\n";
}

$leftovers = get_posts(
    array(
        'post_type'      => array('post', 'attachment'),
        'post_status'    => 'any',
        's'              => 'CD ',
        'posts_per_page' => 20,
        'fields'         => 'ids',
    )
);

echo 'тестовых записей с «CD »: ' . count($leftovers) . ' (' . implode(', ', $leftovers) . ")\n";
echo 'файлов в media/uploads: ' . count((array) glob(calcdoc_cover_dir() . '*')) . "\n";
echo 'файлов cd-thumb-live: ' . count((array) glob(calcdoc_cover_dir() . 'cd-thumb-live*')) . "\n";
echo 'файлов cd-cover-test: ' . count((array) glob(calcdoc_cover_dir() . 'cd-cover-test*')) . "\n";
echo 'файлов post-4*: ' . count((array) glob(calcdoc_cover_dir() . 'post-4*')) . "\n";

$up = wp_upload_dir();
echo 'файлов cd-real-copy в uploads: ' . count((array) glob(trailingslashit($up['path']) . 'cd-real-copy*')) . "\n";
