<?php
/**
 * Уборка после проверки на копии статьи 41.
 *
 * @package calcdoc-core
 */

$state = json_decode((string) @file_get_contents('/home/n/novidesiru/cd-real-copy-state.json'), true);

if (is_array($state)) {
    $post_id   = (int) ($state['post_id'] ?? 0);
    $attach_id = (int) ($state['attach_id'] ?? 0);
    $slug      = (string) ($state['slug'] ?? '');
    $names     = array();

    if ($attach_id > 0) {
        wp_delete_attachment($attach_id, true);
    }

    if ($post_id > 0) {
        wp_delete_post($post_id, true);
    }

    if ($post_id > 0) {
        $names[] = 'post-' . $post_id;
    }

    if ($slug !== '') {
        $names[] = $slug;
    }

    foreach (array_unique($names) as $name) {
        foreach (array('calc-doc-*', 'card-calc-doc-*') as $pattern) {
            foreach ((array) glob(calcdoc_cover_dir() . $name . '-' . $pattern) as $file) {
                @unlink((string) $file);
            }
        }
    }

    $up_dir = wp_upload_dir();
    foreach ((array) glob(trailingslashit($up_dir['path']) . 'cd-real-copy-src*') as $file) {
        @unlink((string) $file);
    }
}

@unlink('/home/n/novidesiru/cd-real-copy-state.json');

foreach (get_users(array('fields' => 'ID', 'number' => 20)) as $uid) {
    delete_user_meta((int) $uid, 'calcdoc_cover_notice');
    delete_transient('calcdoc_cover_notice_' . (int) $uid);
}

$left_posts = get_posts(
    array(
        'post_type'      => array('post', 'attachment'),
        'post_status'    => 'any',
        's'              => 'CD копия проверки обложки',
        'fields'         => 'ids',
        'posts_per_page' => 5,
    )
);

echo 'осталось записей с копией: ' . count($left_posts) . "\n";
echo 'файлов в media/uploads: ' . count((array) glob(calcdoc_cover_dir() . '*')) . "\n";
echo 'черновиков в базе: ' . count(get_posts(array('post_type' => 'post', 'post_status' => 'draft', 'fields' => 'ids', 'posts_per_page' => 50))) . "\n";
