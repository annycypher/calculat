<?php
/**
 * Статья /blog/avto-rashod-topliva/: кто это и как устроена её обложка.
 *
 * @package calcdoc-core
 */

$post = get_page_by_path('blog/avto-rashod-topliva', OBJECT, 'post');

if (!$post) {
    $found = get_posts(
        array(
            'post_type'      => 'post',
            'post_status'    => 'any',
            'name'           => 'avto-rashod-topliva',
            'posts_per_page' => 3,
        )
    );
    $post = $found[0] ?? null;
}

if (!$post) {
    echo 'статья не найдена';
    exit;
}

$body = (string) get_post_meta($post->ID, CALCDOC_META_BODY_HTML, true);

echo 'ID=' . $post->ID . ' slug=' . $post->post_name . ' тип=' . $post->post_type . "\n";
echo 'legacy=' . get_post_meta($post->ID, '_cd_legacy_path', true) . "\n";
echo 'в теле: post-cover=' . preg_match_all('/post-cover/', $body)
    . ' calc-doc=' . preg_match_all('/calc-doc/', $body) . "\n";
echo 'обложка по плагину: ' . wp_json_encode(calcdoc_cover_data((int) $post->ID)) . "\n";
echo 'файлы по маске slug: ' . wp_json_encode(array_map('basename', (array) glob(calcdoc_cover_dir() . $post->post_name . '-*calc-doc-*'))) . "\n";
