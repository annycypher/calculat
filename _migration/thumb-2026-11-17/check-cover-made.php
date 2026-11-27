<?php
/**
 * Что получилось после выбора картинки в браузере.
 *
 * @package calcdoc-core
 */

$state = json_decode((string) @file_get_contents('/home/n/novidesiru/cd-thumb-state.json'), true);

if (!is_array($state)) {
    echo 'state: нет файла состояния';
    exit;
}

$post_id = (int) ($state['post_id'] ?? 0);
$slug    = (string) get_post_field('post_name', $post_id);
$files   = (array) glob(calcdoc_cover_dir() . $slug . '-calc-doc-*.jpg');
$body    = (string) get_post_meta($post_id, CALCDOC_META_BODY_HTML, true);
$thumb   = (int) get_post_meta($post_id, '_thumbnail_id', true);
$name    = basename((string) ($files[0] ?? ''));

echo 'thumbnail_id=' . $thumb
    . ' файлов=' . count($files)
    . ' в тексте=' . (int) ($name !== '' && strpos($body, $name) !== false)
    . ' фигур=' . substr_count($body, '<figure class="post-cover"')
    . ' файл=' . $name;
