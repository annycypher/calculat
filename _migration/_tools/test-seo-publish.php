<?php
/**
 * Проверка обновления sitemap.xml и rss.xml при публикации статьи.
 *
 * Запуск: php _migration\_tools\run-test-seo-publish.php
 */

if (!defined('ABSPATH')) {
    exit;
}

$dir = dirname(__DIR__) . '/backup/seo-publish-test';

if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$files = array('sitemap.xml', 'sitemap-units.xml', 'rss.xml');

foreach ($files as $file) {
    copy(ABSPATH . $file, $dir . '/' . $file);
}

$post_id = 0;
$checks  = array();

$checks['shutdown hook'] = has_action('shutdown', 'calcdoc_seo_files_flush') !== false;

try {
    $before_sitemap = (string) file_get_contents(ABSPATH . 'sitemap.xml');
    $before_rss     = (string) file_get_contents(ABSPATH . 'rss.xml');
    $before_build   = (string) (preg_match('#<lastBuildDate>(.*?)</lastBuildDate>#s', $before_rss, $m) ? $m[1] : '');

    $post_id = wp_insert_post(array(
        'post_type'    => 'post',
        'post_status'  => 'draft',
        'post_title'   => 'Тестовая статья Cline для карты сайта',
        'post_name'    => 'cline-sitemap-test',
        'post_content' => 'Проверка обновления карты сайта и RSS при публикации.',
        'post_excerpt' => 'Тестовая статья для проверки обновления sitemap и RSS при публикации.',
        'post_date'    => current_time('mysql'),
    ), true);

    if (is_wp_error($post_id)) {
        throw new RuntimeException($post_id->get_error_message());
    }

    update_post_meta($post_id, '_cd_seo_description', 'Тестовая статья для проверки обновления sitemap и RSS при публикации. Временная запись, будет удалена.');

    calcdoc_seo_files_flush();

    $draft_sitemap = (string) file_get_contents(ABSPATH . 'sitemap.xml');
    $draft_rss     = (string) file_get_contents(ABSPATH . 'rss.xml');

    $checks['draft not in sitemap'] = strpos($draft_sitemap, '/blog/cline-sitemap-test/') === false;
    $checks['draft not in rss']     = strpos($draft_rss, 'Тестовая статья Cline') === false;
    $checks['draft rss unchanged']  = $draft_rss === $before_rss;

    wp_update_post(array(
        'ID'          => (int) $post_id,
        'post_status' => 'publish',
        'post_date'   => current_time('mysql'),
    ));

    calcdoc_seo_files_flush();

    $live_sitemap = (string) file_get_contents(ABSPATH . 'sitemap.xml');
    $live_rss     = (string) file_get_contents(ABSPATH . 'rss.xml');
    $live_http    = (string) @file_get_contents(home_url('/sitemap.xml'));
    $today        = current_time('Y-m-d');

    $checks['post in sitemap']      = strpos($live_sitemap, '/blog/cline-sitemap-test/') !== false;
    $checks['post lastmod today']   = strpos($live_sitemap, '<lastmod>' . $today . '</lastmod>') !== false;
    $checks['post in rss']          = strpos($live_rss, 'Тестовая статья Cline для карты сайта') !== false;
    $checks['post in rss first']    = strpos($live_rss, '<item>') !== false
        && strpos($live_rss, 'Тестовая статья Cline для карты сайта') < strpos($live_rss, '<item>', strpos($live_rss, '<item>') + 1);
    $checks['rss lastBuild changed'] = strpos($live_rss, $before_build) === false;
    $checks['sitemap over http']     = strpos($live_http, '/blog/cline-sitemap-test/') !== false;

    wp_update_post(array('ID' => (int) $post_id, 'post_status' => 'draft'));
    calcdoc_seo_files_flush();

    $unpublished_sitemap = (string) file_get_contents(ABSPATH . 'sitemap.xml');
    $unpublished_rss     = (string) file_get_contents(ABSPATH . 'rss.xml');

    $checks['unpublished removed from sitemap'] = strpos($unpublished_sitemap, '/blog/cline-sitemap-test/') === false;
    $checks['unpublished removed from rss']     = strpos($unpublished_rss, 'Тестовая статья Cline') === false;
} catch (Throwable $e) {
    $checks['exception'] = false;
    echo 'EXCEPTION: ' . $e->getMessage() . PHP_EOL;
} finally {
    if ($post_id > 0) {
        wp_delete_post((int) $post_id, true);
        calcdoc_seo_files_flush();
    }

    foreach ($files as $file) {
        copy($dir . '/' . $file, ABSPATH . $file);
        @unlink($dir . '/' . $file);
    }

    @rmdir($dir);

    delete_option('calcdoc_sitemap_state');
    delete_option('calcdoc_rss_state');
    delete_option('calcdoc_seo_files_build');

    $GLOBALS['calcdoc_seo_files_dirty'] = false;
    $GLOBALS['calcdoc_rss_dirty']       = false;
}

foreach ($checks as $name => $ok) {
    echo $name . ': ' . ($ok ? 'OK' : 'FAIL') . PHP_EOL;
}

echo 'result: ' . (in_array(false, $checks, true) ? 'FAIL' : 'ALL OK') . PHP_EOL;
