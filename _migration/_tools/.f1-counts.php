<?php
if (!defined('ABSPATH')) { exit; }

define('CDF1_LIB_ONLY', true);
require_once 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\_tools\\block-f1-import.php';

global $wpdb;
$pdo = cdf1_pdo('C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup'
    . '\\prod-2026-10-27\\public_html\\content\\seo\\gsc.sqlite');

foreach (array('seo_daily_stats', 'seo_queries', 'psi_pages', 'psi_results') as $table) {
    $old = ($pdo instanceof PDO) ? (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() : -1;
    $map = array('seo_daily_stats' => 'gsc_daily', 'seo_queries' => 'gsc_queries', 'psi_pages' => 'psi_pages', 'psi_results' => 'psi_results');
    $new = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . calcdoc_core_table($map[$table]));
    echo $table, ': old ', $old, ' -> new ', $new, PHP_EOL;
}

$dupes = (int) $wpdb->get_var('SELECT COUNT(*) FROM (SELECT day, COUNT(*) c FROM ' . calcdoc_core_table('gsc_daily')
    . " WHERE engine='gsc' GROUP BY day HAVING c > 1) x");
echo 'дубли дней GSC: ', $dupes, PHP_EOL;
echo 'ключ страниц: ', count(calcdoc_seo_keywords()), PHP_EOL;

if ($pdo instanceof PDO) {
    $engines = $pdo->query('SELECT engine, COUNT(*) c FROM seo_queries GROUP BY engine')->fetchAll(PDO::FETCH_ASSOC);
    echo 'движки старых запросов: ';
    foreach ($engines as $row) {
        echo $row['engine'], '=', $row['c'], ' ';
    }
    echo PHP_EOL;

    $distinct = (int) $pdo->query('SELECT COUNT(*) FROM (SELECT page_id, run_date, strategy FROM psi_results GROUP BY page_id, run_date, strategy) x')->fetchColumn();
    echo 'уникальных замеров PSI (страница+день+стратегия): ', $distinct, PHP_EOL;
}

