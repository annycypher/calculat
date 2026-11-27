<?php
/**
 * Что осталось в базе вне импорта: записи без _cd_legacy_path.
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$out   = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\leftovers.txt';
$lines = array();

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary', 'review', 'banner') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $path = (string) get_post_meta($id, CALCDOC_META_LEGACY_PATH, true);

        if ($path === '') {
            $lines[] = $type . ' #' . $id . ' [' . get_post_status($id) . '] ' . get_the_title($id);
        }
    }
}

$lines[] = '--- counts';
$lines[] = 'posts published: ' . (int) wp_count_posts('post')->publish;

file_put_contents($out, implode("\n", $lines) . "\n");
