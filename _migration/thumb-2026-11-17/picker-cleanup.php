<?php
/**
 * Убрать оба проверочных черновика, обе картинки и созданные файлы обложек.
 *
 * @package calcdoc-core
 */

$path  = '/home/n/novidesiru/cd-picker-state.json';
$state = json_decode((string) @file_get_contents($path), true);

if (!is_array($state)) {
    echo "уборка: нет файла состояния (нечего убирать)\n";
    exit(0);
}

$removed = array();

foreach (array('draft1', 'draft2') as $key) {
    $id = (int) ($state[$key] ?? 0);

    if ($id <= 0) {
        continue;
    }

    $slug = (string) get_post_field('post_name', $id);

    if ($slug === '') {
        $slug = 'post-' . $id;
    }

    foreach (calcdoc_cover_thumb_old_files($slug, $id) as $file) {
        if (is_file($file) && @unlink($file)) {
            $removed[] = basename($file);
        }
    }

    wp_delete_post($id, true);
}

foreach (array('a1', 'a2') as $key) {
    $att = (int) ($state[$key] ?? 0);

    if ($att > 0) {
        wp_delete_attachment($att, true);

        foreach (array('path1', 'path2') as $pkey) {
            $file = (string) ($state[$pkey] ?? '');

            if ($file !== '' && is_file($file) && @unlink($file)) {
                $removed[] = basename($file);
            }
        }
    }
}

$admin = (int) (get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'))[0] ?? 0);

if ($admin > 0) {
    delete_user_meta($admin, 'calcdoc_cover_notice');
}

@unlink($path);

echo 'убрано файлов: ' . count($removed) . ' (' . implode(', ', $removed) . ")\n";
echo 'черновики и вложения удалены' . "\n";
