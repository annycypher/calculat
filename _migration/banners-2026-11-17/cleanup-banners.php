<?php
/**
 * Уборка после проверок: тестовые баннеры и тестовые копии в истории.
 *
 * @package calcdoc-core
 */

$removed = 0;

foreach (get_posts(array('post_type' => 'banner', 'post_status' => 'any', 'posts_per_page' => -1)) as $post) {
    if (strpos((string) $post->post_title, 'CD-') === 0) {
        wp_delete_post((int) $post->ID, true);
        $removed++;
    }
}

$snap = 0;

foreach (array(31, 85) as $id) {
    $target = array('kind' => 'post', 'id' => $id, 'key' => '');
    $dir    = calcdoc_editor_history_dir($target);

    foreach (calcdoc_editor_snapshots($target) as $row) {
        @unlink($dir . '/' . $row['file']);
        $snap++;
    }

    @rmdir($dir);
}

echo 'banners_removed=' . $removed . ' snapshots_removed=' . $snap . "\n";
