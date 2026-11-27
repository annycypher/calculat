<?php
/**
 * Разведка списка статей на /blog/ — ничего не меняет.
 */
$pid = 8;

foreach (array('_cd_main_html', '_cd_body_html', '_cd_head_html') as $k) {
    echo $k . ' len=' . strlen((string) get_post_meta($pid, $k, true)) . PHP_EOL;
}

$body = (string) get_post_meta($pid, '_cd_main_html', true);

if ($body === '') {
    $body = (string) get_post_meta($pid, '_cd_body_html', true);
}

preg_match_all('#<a class="card" href="/blog/([a-z0-9-]+)/">#', $body, $m);
echo 'cards=' . count($m[1]) . PHP_EOL;
echo 'order=' . implode(',', $m[1]) . PHP_EOL;
echo 'marker=' . substr_count($body, 'ARTICLE-LIST') . PHP_EOL;
echo 'grid=' . substr_count($body, 'class="grid"') . PHP_EOL;

foreach (array(32, 33, 34) as $id) {
    $p = get_post($id);
    $name = $p instanceof WP_Post ? $p->post_name : '?';
    echo $id . ' ' . $name
        . ' excerpt=' . ($p instanceof WP_Post ? strlen((string) $p->post_excerpt) : 0)
        . ' thumb=' . (int) get_post_meta($id, '_thumbnail_id', true) . PHP_EOL;
    $files = glob('/home/n/novidesiru/public_html/media/uploads/' . $name . '-card-calc-doc-*');
    echo '  cardfiles=' . count((array) $files) . PHP_EOL;
}

$pub = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids'));
echo 'published=' . count($pub) . PHP_EOL;

$sample = (string) get_post_meta(10, '_cd_main_html', true);
preg_match('#<img [^>]*>#', $sample, $im);
echo 'post10 first img: ' . (isset($im[0]) ? $im[0] : 'нет') . PHP_EOL;
