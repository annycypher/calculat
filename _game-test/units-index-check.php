<?php
/* units-index-check.php — свежий замер индексации юнит-страниц через GSC URL Inspection API.
 *
 * Читает опубликованные unit_pair, для каждого адреса спрашивает Google (квота 2000/сутки),
 * сводит результат: сколько проиндексировано, какие статусы покрытия, когда последний обход.
 * По умолчанию дополнительно обновляет `index_check` кластера units в опции calcdoc_pgen_clusters
 * (тот же формат, что писал старый pgen), чтобы цифра была видна в админке WP.
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 units-index-check.php --no-save     — только отчёт в консоль;
 *   php8.2 units-index-check.php               — отчёт + обновление состояния кластера.
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$uiSave  = !in_array('--no-save', $argv ?? array(), true);
$uiLimit = 0;
foreach ($argv ?? array() as $uiArg) {
    if (strpos($uiArg, '--limit=') === 0) { $uiLimit = max(1, (int) substr($uiArg, 8)); }
}

$uiKey = calcdoc_gsc_key();
if (!$uiKey) { fwrite(STDERR, "нет сервисного ключа GSC\n"); exit(1); }
$uiSite  = calcdoc_gsc_site($uiKey);
$uiToken = calcdoc_gsc_access_token($uiKey, true);

$uiIds = get_posts(array('post_type' => 'unit_pair', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'ASC', 'fields' => 'ids'));
if ($uiLimit > 0) { $uiIds = array_slice($uiIds, 0, $uiLimit); }

$uiDetails = array();
$uiIndexed = 0;
$uiErrors  = 0;

foreach ($uiIds as $uiId) {
    $uiSlug = (string) get_post_field('post_name', $uiId);
    $uiUrl  = home_url('/converters/unit-converter/' . $uiSlug . '/');
    $uiBody = (string) wp_json_encode(array('inspectionUrl' => $uiUrl, 'siteUrl' => $uiSite, 'languageCode' => 'ru'));

    try {
        $uiRes = calcdoc_gsc_http(
            'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',
            'POST',
            array('Authorization' => 'Bearer ' . $uiToken, 'Content-Type' => 'application/json'),
            $uiBody
        );
    } catch (Throwable $uiE) {
        $uiErrors++;
        $uiDetails[] = array('id' => 'units-' . (string) get_post_meta($uiId, '_cd_pair_key', true), 'url' => '/converters/unit-converter/' . $uiSlug . '/', 'indexed' => false, 'verdict' => 'ERROR', 'coverage' => '', 'error' => $uiE->getMessage());
        continue;
    }

    $uiJson = json_decode((string) $uiRes['body'], true);
    $uiIdx  = $uiJson['inspectionResult']['indexStatusResult'] ?? array();

    $uiVerdict  = (string) ($uiIdx['verdict'] ?? '');
    $uiCoverage = (string) ($uiIdx['coverageState'] ?? '');
    $uiCrawl    = (string) ($uiIdx['lastCrawlTime'] ?? '');
    $uiPassed   = ($uiVerdict === 'PASS');

    if ($uiPassed) { $uiIndexed++; }
    if ($uiRes['code'] !== 200) { $uiErrors++; }

    $uiAgeH = 0;
    if ($uiCrawl !== '') { $uiAgeH = (int) round((time() - strtotime($uiCrawl)) / 3600); }

    $uiDetails[] = array(
        'id'       => 'units-' . (string) get_post_meta($uiId, '_cd_pair_key', true),
        'url'      => '/converters/unit-converter/' . $uiSlug . '/',
        'age_h'    => $uiAgeH,
        'indexed'  => $uiPassed,
        'verdict'  => $uiVerdict !== '' ? $uiVerdict : ('HTTP ' . $uiRes['code']),
        'coverage' => $uiCoverage,
        'error'    => $uiRes['code'] === 200 ? '' : mb_substr((string) $uiRes['body'], 0, 160),
    );
}

$uiChecked = count($uiDetails);
$uiPercent = $uiChecked > 0 ? (int) round(100 * $uiIndexed / $uiChecked) : 0;

echo 'проверено: ' . $uiChecked . ', проиндексировано: ' . $uiIndexed . ' (' . $uiPercent . '%), ошибок API: ' . $uiErrors . "\n";
foreach ($uiDetails as $uiRow) {
    if (!empty($uiRow['indexed'])) { continue; }
    echo '  ✗ ' . $uiRow['url'] . ' — ' . $uiRow['verdict'] . ' | ' . $uiRow['coverage'] . ($uiRow['error'] !== '' ? ' | ' . $uiRow['error'] : '') . "\n";
}

if ($uiSave && $uiChecked > 0) {
    $uiClusters = calcdoc_pgen_clusters();
    $uiCluster  = $uiClusters['units'] ?? calcdoc_pgen_cluster_defaults('units');
    $uiCluster['key'] = 'units';
    $uiCluster['index_check'] = array(
        'checked_at'      => current_time('mysql'),
        'ok'              => $uiErrors === 0,
        'error'           => $uiErrors > 0 ? 'ошибок API: ' . $uiErrors : '',
        'method'          => 'url-inspection',
        'checked'         => $uiChecked,
        'indexed'         => $uiIndexed,
        'percent'         => $uiPercent,
        'verdict'         => $uiPercent >= 60 ? 'ok' : 'wait',
        'freeze_allowed'  => $uiPercent >= 60,
        'cluster_age_days' => (int) calcdoc_pgen_days_since_last('units'),
        'api_errors'      => $uiErrors,
        'details'         => $uiDetails,
    );
    calcdoc_pgen_cluster_save($uiCluster);
    echo "состояние кластера обновлено (index_check)\n";
}
