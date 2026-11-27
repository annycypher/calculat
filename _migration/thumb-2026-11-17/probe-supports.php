<?php
/**
 * Есть ли у статей поддержка «Изображения записи» и кто её объявляет.
 *
 * @package calcdoc-core
 */

echo 'wp=' . get_bloginfo('version') . ' theme=' . get_option('template') . "\n";
echo 'post_thumbnail=' . (int) post_type_supports('post', 'thumbnail') . "\n";
echo 'theme_support=' . wp_json_encode(get_theme_support('post-thumbnails')) . "\n";
echo 'setup_hook=' . (int) has_action('after_setup_theme', 'calcdoc_theme_setup') . "\n";

$supports = (array) get_all_post_type_supports('post');
echo 'supports=' . implode(',', array_keys($supports)) . "\n";

global $wp_filter;

foreach (array('after_setup_theme', 'init') as $hook) {
    $names = array();

    if (isset($wp_filter[$hook])) {
        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach (array_keys($callbacks) as $name) {
                if (stripos((string) $name, 'thumb') !== false || stripos((string) $name, 'support') !== false) {
                    $names[] = $priority . ':' . $name;
                }
            }
        }
    }

    echo $hook . '=[' . implode(' ', $names) . "]\n";
}

if (isset($wp_filter['post_type_supports'])) {
    echo "post_type_supports_фильтры=" . count($wp_filter['post_type_supports']->callbacks) . "\n";
}

echo 'editor_for_post10=' . (use_block_editor_for_post(get_post(10)) ? 'block' : 'classic') . "\n";
echo 'post10_type=' . get_post_type(10) . ' status=' . get_post_status(10) . "\n";
echo 'thumb10=' . (int) get_post_meta(10, '_thumbnail_id', true) . "\n";
