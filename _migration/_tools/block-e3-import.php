<?php
/**
 * block-e3-import.php — перенос данных этапа Э3.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-e3-import.php
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-e3-import.php -- --force
 *
 * Что делает:
 *   1) settings.json → опция calcdoc_settings (не трогает auto_publish_off и ключи Метрики);
 *   2) links.json → wp_cd_links + сводка/страницы/битые в опциях;
 *   3) wordstat.csv → wp_cd_wordstat_loads / wp_cd_wordstat_phrases (только если пусто или --force);
 *   4) пересобирает js/search-index.js.
 */

if (!defined('ABSPATH')) {
    exit;
}

$base   = 'C:/Users/krs3d/.cline/data/workspaces/chat/calc_docs/_migration/backup/prod-2026-10-27/public_html';
$tools  = 'C:/Users/krs3d/.cline/data/workspaces/chat/calc_docs/_migration/_tools';
$force  = in_array('--force', (array) ($args ?? array()), true);
$report = array();

/* 1. Настройки. */
$settings_file = $base . '/content/settings.json';
$old = is_file($settings_file) ? json_decode((string) file_get_contents($settings_file), true) : null;

if (is_array($old)) {
    $cur = get_option(CALCDOC_SETTINGS_OPTION, array());
    $cur = is_array($cur) ? $cur : array();
    $cur['site_name']        = (string) ($old['brand'] ?? ($cur['site_name'] ?? 'CalcDoc'));
    $cur['email']            = (string) ($old['email'] ?? ($cur['email'] ?? ''));
    $cur['socials']          = array_values(array_filter(array_map('strval', (array) ($old['socials'] ?? array()))));
    $cur['blacklist']        = array_values(array_filter(array_map('strval', (array) ($old['blacklist'] ?? array()))));
    $cur['maintenance_on']   = !empty($old['maintenance']['on']);
    $cur['maintenance_text'] = (string) ($old['maintenance']['text'] ?? '');
    $cur['login_hours_from'] = (string) ($old['login_hours']['from'] ?? '');
    $cur['login_hours_to']   = (string) ($old['login_hours']['to'] ?? '');
    update_option(CALCDOC_SETTINGS_OPTION, $cur);
    $report[] = 'settings: socials=' . count($cur['socials']) . ', blacklist=' . count($cur['blacklist']);
} else {
    $report[] = 'settings: файл не найден';
}

/* 2. Перелинковка. */
$links_file = $base . '/content/links.json';

if (is_file($links_file)) {
    $scan = json_decode((string) file_get_contents($links_file), true);

    if (is_array($scan)) {
        $res = calcdoc_e3_links_import($scan);
        $report[] = 'links: pages=' . $res['pages'] . ', edges=' . $res['edges'] . ($res['ok'] ? '' : ' (' . $res['error'] . ')');
    } else {
        $report[] = 'links: JSON не разобран';
    }
} else {
    $report[] = 'links: файл не найден';
}

/* 3. Вордстат: CSV, выгруженный из старого SQLite. */
$totals = calcdoc_e3_wordstat_totals();
$ws_csv = $tools . '/wordstat.csv';

if (($force || $totals['phrases'] === 0) && is_file($ws_csv)) {
    $parsed = calcdoc_e3_wordstat_read_csv($ws_csv);

    if ($parsed['ok'] && $parsed['rows'] !== array()) {
        $res = calcdoc_e3_wordstat_import_rows($parsed['rows'], array(
            'cluster'  => 'Вордстат',
            'filename' => 'wordstat.csv',
            'format'   => 'csv',
        ));
        $report[] = 'wordstat: total=' . $res['total'] . ', added=' . $res['added']
            . ', updated=' . $res['updated'] . ', skipped=' . $res['skipped'];
    } else {
        $report[] = 'wordstat: CSV не разобран — ' . $parsed['error'];
    }
} else {
    $report[] = 'wordstat: уже загружено (' . $totals['phrases'] . ' фраз), пропуск';
}

/* 4. Поисковый индекс. */
$idx = calcdoc_e3_search_index_build();
$report[] = 'index: ' . ($idx['ok'] ? $idx['count'] . ' записей, ' . $idx['bytes'] . ' байт' : 'ошибка: ' . $idx['error']);

echo '=== Э3: импорт ===' . PHP_EOL;

foreach ($report as $line) {
    echo $line . PHP_EOL;
}
