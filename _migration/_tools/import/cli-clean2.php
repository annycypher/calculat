<?php
/**
 * Удаление стандартного содержимого WordPress, оставшегося после установки:
 * записи «Привет, мир!» и черновика страницы «Политика конфиденциальности».
 * Настоящая политика перенесена со старого сайта как страница /privacy/.
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$lines = array();

foreach (array(1, 3) as $id) {
    $post = get_post($id);

    if (!$post instanceof WP_Post) {
        continue;
    }

    $path = (string) get_post_meta($id, CALCDOC_META_LEGACY_PATH, true);

    if ($path !== '') {
        continue;
    }

    wp_delete_post($id, true);
    $lines[] = 'deleted #' . $id . ' ' . $post->post_type . ' [' . $post->post_status . '] ' . $post->post_title;
}

file_put_contents(
    'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\leftovers-cleanup.txt',
    implode("\n", $lines) . "\n"
);
