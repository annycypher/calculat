<?php
/**
 * Разовая уборка после первого прогона импорта:
 *  - удалить дубли отзывов и баннеров (гоняли импорт несколько раз);
 *  - удалить стандартные «Привет, мир!», «Пример страницы» и их комментарии.
 *
 * Запуск: php.exe cli-clean.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

require_once __DIR__ . '\lib-split.php';
require_once __DIR__ . '\lib-posts.php';

$deleted = array();

foreach (array('review', 'banner') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    $seen = array();

    foreach ($ids as $id) {
        $path = (string) get_post_meta($id, CALCDOC_META_LEGACY_PATH, true);

        if ($path === '') {
            continue;
        }

        if (isset($seen[$path])) {
            wp_delete_post($id, true);
            $deleted[] = $type . ' #' . $id . ' (' . $path . ')';
            continue;
        }

        $seen[$path] = $id;
    }
}

foreach (array(1) as $id) {
    $post = get_post($id);

    if ($post instanceof WP_Post && $post->post_type === 'post' && $post->post_name === 'hello-world') {
        wp_delete_post($id, true);
        $deleted[] = 'post #' . $id . ' (hello-world)';
    }
}

$sample = get_page_by_path('sample-page');

if ($sample instanceof WP_Post) {
    wp_delete_post((int) $sample->ID, true);
    $deleted[] = 'page #' . $sample->ID . ' (sample-page)';
}

file_put_contents(
    'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\cleanup.txt',
    implode("\n", $deleted) . "\n"
);
