<?php
/**
 * Сквозная проверка сохранения статьи без браузера: временная запись,
 * подделанный POST с настоящим nonce, вызов обработчика, проверка в
 * shutdown-функции (обработчик заканчивается exit после редиректа),
 * затем временная запись удаляется.
 *
 * Режимы (аргумент командной строки):
 *   body  — у записи есть тело: меняется только внутренность <main>;
 *   fresh — тела нет: оболочка берётся у статьи-образца.
 *
 * Запуск: php _migration\_tools\article-save-test.php body
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$mode = isset($argv[1]) ? (string) $argv[1] : 'body';
$out  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\article-save-test.txt';

/* Статья-образец: опубликованная, с телом. */
$donor = 0;

foreach ((array) get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 20, 'fields' => 'ids')) as $candidate) {
    if ((string) get_post_meta((int) $candidate, CALCDOC_META_BODY_HTML, true) !== '') {
        $donor = (int) $candidate;
        break;
    }
}

if ($donor === 0) {
    file_put_contents($out, "нет статьи-образца с телом\n");
    exit(1);
}

$donor_body  = (string) get_post_meta($donor, CALCDOC_META_BODY_HTML, true);
$donor_parts = calcdoc_admin_body_parts($donor_body);

$test_id = wp_insert_post(array(
    'post_type'   => 'post',
    'post_status' => 'draft',
    'post_title'  => 'CD TEST ' . $mode,
));

if (!$test_id || is_wp_error($test_id)) {
    file_put_contents($out, "не удалось создать временную запись\n");
    exit(1);
}

if ($mode === 'body') {
    update_post_meta($test_id, CALCDOC_META_BODY_HTML, $donor_body);
    update_post_meta($test_id, CALCDOC_META_MAIN_HTML, $donor_body);
}

$marker = '<p>marker-' . $mode . '-' . wp_generate_password(6, false) . '</p>';
$inner  = '<h1>Проверка</h1>' . "\n" . $marker;

register_shutdown_function(static function () use ($test_id, $donor_parts, $marker, $mode, $out): void {
    $body  = (string) get_post_meta($test_id, CALCDOC_META_BODY_HTML, true);
    $parts = calcdoc_admin_body_parts($body);
    $post  = get_post($test_id);

    $checks   = array();
    $checks[] = 'режим: ' . $mode;
    $checks[] = 'тело собрано: ' . ($parts['wrapped'] ? 'да' : 'НЕТ');
    $checks[] = 'шапка без изменений: ' . ($parts['pre'] === $donor_parts['pre'] ? 'да' : 'НЕТ');
    $checks[] = 'подвал без изменений: ' . ($parts['post'] === $donor_parts['post'] ? 'да' : 'НЕТ');
    $checks[] = 'новый текст на месте: ' . (strpos($parts['inner'], $marker) !== false ? 'да' : 'НЕТ');
    $checks[] = 'заголовок записан: ' . ($post instanceof WP_Post && $post->post_title === 'CD TEST EDITED' ? 'да' : 'НЕТ');
    $checks[] = 'статус: ' . ($post instanceof WP_Post ? $post->post_status : '?');

    wp_delete_post($test_id, true);
    $checks[] = 'временная запись удалена: ' . (get_post($test_id) === null ? 'да' : 'НЕТ');

    file_put_contents($out, implode("\n", $checks) . "\n");
    echo implode(' | ', $checks) . "\n";
});

$_POST = $_REQUEST = array(
    'action'                => 'calcdoc_save_article',
    'cd_id'                 => $test_id,
    'calcdoc_article_nonce' => wp_create_nonce('calcdoc_article_' . $test_id),
    'cd_title'              => 'CD TEST EDITED',
    'cd_status'             => 'draft',
    'cd_body'               => $inner,
    'cd_donor'              => $donor,
    'cd_seo_title'          => 'Тестовый title',
    'cd_seo_description'    => 'Тестовое описание',
    'cd_og_image'           => '',
);

calcdoc_admin_save_article();
