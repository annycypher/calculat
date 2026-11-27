<?php
/**
 * Проверка редактора статьи без браузера.
 *
 * 1) «Разрезали и собрали обратно» даёт байт-в-байт то же тело — на всех
 *    записях с телом. Это главное: правка текста не должна трогать шапку,
 *    подвал и подключаемые файлы.
 * 2) Текст в поле редактора равен внутренности <main>.
 * 3) У записи без тела экран предлагает оболочку-образец и не падает.
 *
 * Запуск: php _migration\_tools\article-roundtrip.php
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$out   = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\article-roundtrip.txt';
$lines = array();

if (!function_exists('calcdoc_admin_body_parts')) {
    file_put_contents($out, "НЕТ ФУНКЦИЙ РЕДАКТОРА: calcdoc_admin_body_parts\n");
    exit(1);
}

/* 1. Разрез и сборка. */
$ids   = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
));

$with_body = 0;
$same      = 0;
$bad       = array();

foreach ($ids as $id) {
    $body = (string) get_post_meta((int) $id, CALCDOC_META_BODY_HTML, true);

    if ($body === '') {
        continue;
    }

    $with_body++;
    $parts = calcdoc_admin_body_parts($body);

    if ($parts['wrapped'] && calcdoc_admin_body_join($parts, $parts['inner']) === $body) {
        $same++;
    } else {
        $bad[] = '#' . $id;
    }
}

$lines[] = 'записей с телом: ' . $with_body . ', сборка совпала байт-в-байт: ' . $same
    . ($bad ? ', расхождения: ' . implode(', ', $bad) : '');

/* 2. Поле редактора = внутренность <main>. */
$sample = 0;

foreach ($ids as $id) {
    if ((string) get_post_meta((int) $id, CALCDOC_META_BODY_HTML, true) !== '') {
        $sample = (int) $id;
        break;
    }
}

if ($sample > 0) {
    $_GET['id'] = $sample;

    ob_start();
    calcdoc_screen_article();
    $html = (string) ob_get_clean();

    $body  = (string) get_post_meta($sample, CALCDOC_META_BODY_HTML, true);
    $inner = calcdoc_admin_body_parts($body)['inner'];
    $in    = preg_match('#<textarea id="cd_body"[^>]*>(.*?)</textarea>#s', $html, $m)
        ? html_entity_decode($m[1], ENT_QUOTES)
        : '';

    $lines[] = '';
    $lines[] = '=== экран статьи #' . $sample . ': ' . strlen($html) . ' B, поле совпало с <main>: '
        . ($in === $inner ? 'да' : 'НЕТ') . ', размер текста: ' . mb_strlen($in);

    foreach (array('Fatal error', 'Warning:', 'Notice:', 'Deprecated:') as $needle) {
        if (stripos($html, $needle) !== false) {
            $lines[] = '  ! в разметке есть ' . $needle;
        }
    }
}

/* 3. Запись без тела. */
$empty = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'posts_per_page' => 1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
    'meta_query'     => array(
        array('key' => CALCDOC_META_LEGACY_PATH, 'compare' => 'EXISTS'),
        array('key' => CALCDOC_META_BODY_HTML, 'compare' => 'NOT EXISTS'),
    ),
));

if (!$empty) {
    foreach ($ids as $id) {
        if ((string) get_post_meta((int) $id, CALCDOC_META_BODY_HTML, true) === '') {
            $empty = array((int) $id);
            break;
        }
    }
}

if ($empty) {
    $_GET['id'] = (int) $empty[0];

    ob_start();
    calcdoc_screen_article();
    $html = (string) ob_get_clean();

    $lines[] = '';
    $lines[] = '=== запись без тела #' . (int) $empty[0] . ': оболочка-образец: '
        . (strpos($html, 'name="cd_donor"') !== false ? 'есть' : 'НЕТ')
        . ', ошибок PHP: ' . (stripos($html, 'Warning:') === false ? 'нет' : 'ДА');
}

file_put_contents($out, implode("\n", $lines) . "\n");

echo implode(' | ', $lines) . "\n";
