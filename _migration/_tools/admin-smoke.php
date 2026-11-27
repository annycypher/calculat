<?php
/**
 * Дым-тест экранов админки без браузера.
 *
 * Оборачивает рендер обеих страниц в буфер: если PHP ругнётся или в разметке
 * не будет ожидаемого числа строк — это видно здесь, а не в браузере.
 * Плюс считает, сколько записей уже имеют свои SEO-поля (пока ноль — голова
 * страниц остаётся байт-в-байт прод-копией).
 *
 * Запуск: php _migration\_tools\admin-smoke.php
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\admin-smoke.txt';

wp_set_current_user(1);

if (!function_exists('calcdoc_screen_articles')) {
    file_put_contents($out, "ПЛАГИН НЕ ЗАГРУЖЕН: нет calcdoc_screen_articles\n");
    exit(1);
}

$lines = array();
$lines[] = 'пользователь: #1, edit_posts: ' . (current_user_can('edit_posts') ? 'да' : 'нет');

/* Сколько записей уже переопределяют голову. */
global $wpdb;
$lines[] = 'записей с _cd_seo_title: '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_cd_seo_title' AND meta_value<>''");
$lines[] = 'записей с _cd_seo_description: '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_cd_seo_description' AND meta_value<>''");
$lines[] = 'записей с _cd_og_image: '
    . (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_cd_og_image' AND meta_value<>''");

/* Рендер экранов. */
foreach (array('Статьи' => 'calcdoc_screen_articles', 'Мета-теги' => 'calcdoc_screen_meta_tags') as $label => $fn) {
    ob_start();
    $fn();
    $html = (string) ob_get_clean();

    $rows = substr_count($html, '<tr>');

    $lines[] = '';
    $lines[] = '=== ' . $label . ': ' . strlen($html) . ' B, строк <tr> ' . $rows;

    foreach (array('Fatal error', 'Warning:', 'Notice:', 'Deprecated:') as $needle) {
        if (stripos($html, $needle) !== false) {
            $lines[] = '  ! в разметке есть ' . $needle;
        }
    }

    if (preg_match_all('#<b>[^<]{5,120}</b>#u', $html, $m)) {
        $lines[] = '  примеры заголовков: ' . implode(' | ', array_slice($m[0], 0, 3));
    }

    if (preg_match('#<span class="cd-len [^"]*">(\d+)</span>#u', $html, $m)) {
        $lines[] = '  первый значок длины: ' . $m[1];
    }
}

/* Одна запись: мета-бокс. */
$ids = get_posts(array('post_type' => 'post', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids'));

if ($ids) {
    $post = get_post((int) $ids[0]);

    ob_start();
    calcdoc_admin_meta_box($post);
    $box = (string) ob_get_clean();

    $lines[] = '';
    $lines[] = '=== мета-бокс записи #' . $post->ID . ': ' . strlen($box) . ' B, полей '
        . substr_count($box, 'name="cd_seo_') . ', есть ошибки: '
        . (stripos($box, 'Warning:') === false ? 'нет' : 'ДА');
}

file_put_contents($out, implode("\n", $lines) . "\n");

echo implode(' | ', $lines) . "\n";
