<?php
if (!defined('ABSPATH')) { exit; }

global $wpdb;
echo 'db_version: ', (string) get_option('calcdoc_core_db_version'), ' (const ', CALCDOC_CORE_DB_VERSION, ')', PHP_EOL;
foreach (array('seo_scan','gsc_daily','gsc_queries','gsc_log','psi_pages','psi_results') as $t) {
    $name = calcdoc_core_table($t);
    $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name));
    echo 'table ', $name, ': ', ($exists ? 'ok' : 'MISSING'), PHP_EOL;
}
foreach (array('calcdoc_seo_scan','calcdoc_gsc_run','calcdoc_psi_run_all','calcdoc_gsc_token','calcdoc_psi_summary') as $fn) {
    echo 'fn ', $fn, ': ', (function_exists($fn) ? 'ok' : 'MISSING'), PHP_EOL;
}
echo 'urls: ', count(calcdoc_seo_urls()), ' dom: ', class_exists('DOMDocument') ? 'ok' : 'MISSING', ' mb: ', function_exists('mb_strlen') ? 'ok' : 'MISSING', PHP_EOL;
try {
$html = '<html><head><title>Калькулятор вкладов онлайн — расчёт процентов</title>'
    . '<meta name="description" content="' . str_repeat('Описание страницы для проверки длины. ', 4) . '">'
    . '<link rel="canonical" href="' . home_url('/test/') . '"></head><body><main><h1>Калькулятор вкладов</h1>'
    . '<p>Первый абзац про калькулятор вкладов и расчёт процентов по вкладу на сайте.</p><ul><li>раз</li></ul>'
    . '<a href="/about/">О сайте</a><a href="/contact/">Контакты</a></main></body></html>';
$row = calcdoc_seo_analyze('/test/', $html, array('url' => home_url('/test/')));
echo 'analyze score: ', $row['score'], ' tone: ', $row['tone'], ' canonical_ok: ', $row['canonical_ok'] ? 'yes' : 'no', PHP_EOL;
echo 'checks: ', count($row['checks']), ' problems: ', count($row['problems']), PHP_EOL;
} catch (Throwable $e) {
    echo 'ANALYZE ERROR: ', $e->getMessage(), ' @ ', $e->getFile(), ':', $e->getLine(), PHP_EOL;
}
echo 'gsc latest: ', calcdoc_gsc_latest_day(), ' days: ', calcdoc_gsc_days_count(), PHP_EOL;
echo 'gsc cron next: ', (int) wp_next_scheduled('calcdoc_gsc_cron'), ' psi next: ', (int) wp_next_scheduled('calcdoc_psi_cron'), PHP_EOL;
$routes = rest_get_server()->get_routes();
echo 'route gsc: ', isset($routes['/calcdoc/v1/cron/gsc']) ? 'ok' : 'MISSING', ' psi: ', isset($routes['/calcdoc/v1/cron/psi']) ? 'ok' : 'MISSING', PHP_EOL;
echo 'psi pages: ', count(calcdoc_psi_pages()), PHP_EOL;
