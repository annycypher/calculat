<?php
/**
 * Что реально лежит в начале текста статьи 41 и есть ли статичный файл.
 *
 * @package calcdoc-core
 */

foreach (array(CALCDOC_META_BODY_HTML, CALCDOC_META_MAIN_HTML) as $meta) {
    $html = (string) get_post_meta(41, $meta, true);
    $pos  = strpos($html, '<div class="prose">');

    echo $meta . ': post-cover=' . preg_match_all('/post-cover/', $html)
        . ' calc-doc=' . preg_match_all('/calc-doc/', $html)
        . ' prose_pos=' . var_export($pos, true) . "\n";

    if ($pos !== false) {
        echo '  начало: ' . substr($html, $pos, 320) . "\n";
    }
}

echo 'legacy_path=' . get_post_meta(41, '_cd_legacy_path', true) . "\n";
echo 'has_raw_body=' . (int) calcdoc_has_raw_body() . "\n";
echo 'статика blog/avto-rashod-topliva/index.html='
    . (int) is_file(ABSPATH . 'blog/avto-rashod-topliva/index.html') . "\n";
echo 'обложка по данным плагина: ' . wp_json_encode(calcdoc_cover_data(41)) . "\n";
