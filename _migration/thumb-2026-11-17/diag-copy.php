<?php
/**
 * Диагностика экрана правки записи: блокнот редактора, скрытые блоки,
 * ошибки в HTML.
 *
 * @package calcdoc-core
 */

$ids = array(74, 41);

foreach ($ids as $id) {
    $post = get_post($id);

    if (!$post instanceof WP_Post) {
        continue;
    }

    echo '── #' . $id . ' ' . $post->post_type . "\n";
    echo '  block_editor=' . (function_exists('use_block_editor_for_post') && use_block_editor_for_post($post) ? 'yes' : 'no') . "\n";
    echo '  supports_thumb=' . (post_type_supports((string) $post->post_type, 'thumbnail') ? 'yes' : 'no') . "\n";
    echo '  meta_thumb=' . (string) get_post_meta($id, '_thumbnail_id', true) . "\n";
}

$user_id = 1;
echo "\nuser meta (скрытые блоки):\n";
echo '  metaboxhidden_post=' . wp_json_encode(get_user_meta($user_id, 'metaboxhidden_post', true)) . "\n";
echo '  metaboxhidden_tool=' . wp_json_encode(get_user_meta($user_id, 'metaboxhidden_tool', true)) . "\n";
echo '  screen_layout_post=' . (string) get_user_meta($user_id, 'screen_layout_post', true) . "\n";

echo "\nадмин-скрипты, зарегистрированные вручную:\n";

global $wp_scripts;

foreach (array('calcdoc', 'cd-', 'admin') as $needle) {
    if (!isset($wp_scripts->registered)) {
        break;
    }

    foreach ((array) $wp_scripts->registered as $handle => $script) {
        if (strpos((string) $handle, (string) $needle) === 0) {
            echo '  ' . $handle . ' → ' . (string) $script->src . "\n";
        }
    }
}

echo "\nверсия WP: " . get_bloginfo('version') . "\n";
echo 'тема: ' . get_option('template') . ' / ' . get_option('stylesheet') . "\n";
