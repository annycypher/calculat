<?php
/**
 * Готовит проверку в браузере: черновик статьи и картинка в библиотеке.
 *
 * @package calcdoc-core
 */

$src  = calcdoc_cover_dir() . 'avto1-calc-doc-a358.jpg';
$slug = 'cd-thumb-live';

$post_id = (int) wp_insert_post(array(
    'post_type'   => 'post',
    'post_status' => 'draft',
    'post_title'  => 'CD-THUMB-LIVE',
    'post_name'   => $slug,
));

$body = '<main><div class="prose"><p>Проверка картинки записи.</p></div></main>';
update_post_meta($post_id, CALCDOC_META_BODY_HTML, $body);
update_post_meta($post_id, CALCDOC_META_MAIN_HTML, calcdoc_body_parts($body)['inner']);
update_post_meta($post_id, '_cd_body_md5', md5($body));

$bits = wp_upload_bits('cd-thumb-live.jpg', null, (string) file_get_contents($src));
$attach_id = (int) wp_insert_attachment(array(
    'post_mime_type' => 'image/jpeg',
    'post_title'     => 'CD-THUMB-LIVE',
    'post_status'    => 'inherit',
), (string) $bits['file']);

require_once ABSPATH . 'wp-admin/includes/image.php';
wp_generate_attachment_metadata($attach_id, (string) $bits['file']);

file_put_contents(
    '/home/n/novidesiru/cd-thumb-state.json',
    wp_json_encode(array('post_id' => $post_id, 'attach_id' => $attach_id, 'file' => $bits['file']))
);

echo 'post_id=' . $post_id . "\n";
echo 'attach_id=' . $attach_id . "\n";
