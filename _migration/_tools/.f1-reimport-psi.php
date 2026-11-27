<?php
if (!defined('ABSPATH')) { exit; }

global $wpdb;

$table = calcdoc_core_table('psi_results');
$wpdb->query('DELETE FROM ' . $table);
echo 'PSI results очищены: ', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $table), PHP_EOL;

require 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\_tools\\block-f1-import.php';

echo 'PSI results после импорта: ', (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $table), PHP_EOL;
echo 'PSI сводка: ', wp_json_encode(calcdoc_psi_summary()), PHP_EOL;
