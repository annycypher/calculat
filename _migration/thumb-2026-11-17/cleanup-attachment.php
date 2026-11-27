<?php
/**
 * Уборка после браузерной проверки «изображения записи».
 *
 * @package calcdoc-core
 */

$state = json_decode((string) @file_get_contents('/home/n/novidesiru/cd-thumb-state.json'), true);

if (is_array($state)) {
    $post_id   = (int) ($state['post_id'] ?? 0);
    $attach_id = (int) ($state['attach_id'] ?? 0);

    if ($attach_id > 0) {
        wp_delete_attachment($attach_id, true);
    }

    if ($post_id > 0) {
        wp_delete_post($post_id, true);
    }
}

foreach ((array) glob(calcdoc_cover_dir() . 'cd-thumb-live*') as $file) {
    @unlink((string) $file);
}

foreach ((array) glob(ABSPATH . 'wp-content/uploads/*/cd-thumb-live*.jpg') as $file) {
    @unlink((string) $file);
}

@unlink('/home/n/novidesiru/cd-thumb-state.json');
delete_transient('calcdoc_cover_notice_' . get_current_user_id());

echo 'убрано';
