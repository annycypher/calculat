<?php
/**
 * Какие поля текста реально заполнены у статьи 41.
 *
 * @package calcdoc-core
 */

foreach (get_post_meta(41) as $key => $values) {
    if (strpos($key, 'html') === false && strpos($key, 'cd_') === false) {
        continue;
    }

    $value = (string) ($values[0] ?? '');

    echo $key . ': длина=' . strlen($value)
        . ' prose=' . (int) (strpos($value, 'class="prose"') !== false)
        . ' figure=' . substr_count($value, '<figure class="post-cover"')
        . ' calc-doc=' . (int) (strpos($value, '-calc-doc-') !== false) . "\n";
}

echo 'CALCDOC_META_BODY_HTML=' . CALCDOC_META_BODY_HTML . "\n";
echo 'CALCDOC_META_MAIN_HTML=' . CALCDOC_META_MAIN_HTML . "\n";
echo 'cover_dir=' . calcdoc_cover_dir() . "\n";
