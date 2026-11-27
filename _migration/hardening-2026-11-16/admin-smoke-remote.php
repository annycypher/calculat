<?php
/**
 * admin-smoke-remote.php — дым-тест админ-экранов calcdoc-core на проде (read-only).
 *
 * Запуск: /usr/bin/php8.2 ~/admin-smoke-remote.php
 * Ничего не пишет: только рендер экранов в буфер и подсчёт ошибок.
 */
define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require '/home/n/novidesiru/public_html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$screens = array(
    'Статьи'   => 'calcdoc_screen_articles',
    'Мета-теги' => 'calcdoc_screen_meta_tags',
);

foreach ($screens as $label => $fn) {
    if (!function_exists($fn)) {
        printf("%s: ФУНКЦИИ НЕТ (%s)\n", $label, $fn);
        continue;
    }
    ob_start();
    $fn();
    $html = (string) ob_get_clean();

    $errs = array();
    foreach (array('Fatal error', 'Warning:', 'Notice:', 'Deprecated:') as $needle) {
        if (stripos($html, $needle) !== false) {
            $errs[] = $needle;
        }
    }
    printf("%s: %d B, строк <tr> %d, ошибки: %s\n",
        $label, strlen($html), substr_count($html, '<tr>'), $errs ? implode(', ', $errs) : 'нет');
}

printf("file_edit=%s, DISALLOW_FILE_MODS=%s\n",
    defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT ? 'off' : 'on',
    defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS ? 'on' : 'off');
