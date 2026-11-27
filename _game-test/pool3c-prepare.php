<?php
/* pool3c-prepare.php — подготовка партии 3 (10 юнитов: speed 4, time 4, volume 2).
 *
 * Делает два payload:
 *   1) --items=<file>  — для плагина `calcdoc_pgen_import()`: создаёт в WP черновики unit_pair
 *      с метами пары (status=ready, party_id=p-2026-12-11-1);
 *   2) --meta=<file>   — для `pool3-wp-import.php --meta-only`: полный рендер страницы
 *      (head/body/main/attrs/SEO/og/unit_data) — плагин рендер не делает.
 *
 * Ничего не публикует: черновики невидимы, публикация — по таймеру WP 11.12.2026.
 *
 * Запуск (локально): php _game-test/pool3c-prepare.php --items=%TEMP%\b3-items.json --meta=%TEMP%\b3-meta.json
 */

declare(strict_types=1);

$pcRoot = dirname(__DIR__);
require_once $pcRoot . '/_archive/panel-x7k2/inc/config.php';
require_once $pcRoot . '/_archive/panel-x7k2/inc/article-template.php';
require_once $pcRoot . '/_archive/panel-x7k2/inc/pgen.php';
require_once $pcRoot . '/_migration/_tools/import/lib-split.php';

$pcItemsOut = ''; $pcMetaOut = '';
foreach ((isset($argv) ? $argv : array()) as $pcArg) {
    if (strpos($pcArg, '--items=') === 0) { $pcItemsOut = substr($pcArg, 8); }
    if (strpos($pcArg, '--meta=') === 0)  { $pcMetaOut = substr($pcArg, 7); }
}
if ($pcItemsOut === '' || $pcMetaOut === '') { echo "нужны --items= и --meta=\n"; exit(1); }

/* Партия 3: ключ пары => слаг. Speed 4, time 4, volume 2 (новые кластеры). */
$pcPairs = array(
    'ms-kmh'  => 'metry-v-sekundu-v-kilometry-v-chas',
    'kmh-ms'  => 'kilometry-v-chas-v-metry-v-sekundu',
    'kmh-mph' => 'kilometry-v-chas-v-mili-v-chas',
    'mph-kmh' => 'mili-v-chas-v-kilometry-v-chas',
    's-min'   => 'sekundy-v-minuty',
    'min-s'   => 'minuty-v-sekundy',
    'min-h'   => 'minuty-v-chasy',
    'h-min'   => 'chasy-v-minuty',
    'l-m3'    => 'litry-v-kubicheskie-metry',
    'm3-l'    => 'kubicheskie-metry-v-litry',
);

$pcParty = 'p-2026-12-11-1';
$pcDate  = date('Y-m-d H:i');
$pcTmp   = sys_get_temp_dir();
$pcItems = array();
$pcMetas = array();
$pcBad   = array();

foreach ($pcPairs as $pcKey => $pcSlug) {
    $pcPair = pgen_pair($pcKey);
    if ($pcPair === null) { $pcBad[] = $pcKey . ': нет пары'; continue; }
    $pcPair['slug'] = $pcSlug;

    $pcQa = pgen_qa($pcPair);

    $pcItems[] = array(
        'id'         => 'units-' . $pcKey,
        'cluster'    => PGEN_CLUSTER_KEY,
        'key'        => $pcKey,
        'slug'       => $pcSlug,
        'title'      => (string) $pcPair['title'] . ' — конвертер',
        'url'        => '/converters/unit-converter/' . $pcSlug . '/',
        'data_json'  => $pcPair,
        'status'     => 'ready',
        'qa_score'   => (int) ($pcQa['score'] ?? 0),
        'qa_words'   => (int) ($pcQa['words'] ?? 0),
        'created_at' => date('Y-m-d'),
        'party_id'   => $pcParty,
    );

    $pcRender = pgen_render($pcPair);
    if (empty($pcRender['ok'])) { $pcBad[] = $pcKey . ': render — ' . ($pcRender['error'] ?? '?'); continue; }

    $pcFile = $pcTmp . '/b3-' . $pcSlug . '.html';
    file_put_contents($pcFile, (string) $pcRender['html']);
    $pcSplit = cd_split_html($pcFile);
    @unlink($pcFile);

    $pcMetas[] = array(
        'slug'            => $pcSlug,
        'path'            => '/converters/unit-converter/' . $pcSlug . '/',
        'title'           => (string) $pcPair['title'] . ' — конвертер',
        'date'            => $pcDate,
        'head'            => $pcSplit['head'],
        'body'            => $pcSplit['body'],
        'main'            => $pcSplit['main'],
        'body_attrs'      => $pcSplit['body_attrs'],
        'html_attrs'      => $pcSplit['html_attrs'],
        'seo_title'       => $pcSplit['title'],
        'seo_description' => $pcSplit['description'],
        'og_image'        => $pcSplit['og_image'],
        'hash'            => cd_body_hash($pcSplit['main']),
        'unit_data'       => (string) json_encode($pcPair, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'pair'            => array(
            'key'         => (string) ($pcPair['key'] ?? $pcKey),
            'from'        => (string) ($pcPair['from'] ?? ''),
            'to'          => (string) ($pcPair['to'] ?? ''),
            'category'    => (string) ($pcPair['category'] ?? ''),
            'coefficient' => (string) ($pcPair['coefficient'] ?? ($pcPair['a'] ?? '')),
            'qa_score'    => (string) ($pcQa['score'] ?? ''),
            'qa_words'    => (string) ($pcQa['words'] ?? ''),
            'batch'       => 'units-3',
            'party'       => $pcParty,
        ),
    );
}

file_put_contents($pcItemsOut, (string) json_encode(array('items' => $pcItems), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
file_put_contents($pcMetaOut, (string) json_encode($pcMetas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

echo 'items: ' . count($pcItems) . ', мет: ' . count($pcMetas) . "\n";
foreach ($pcMetas as $pcRow) {
    echo '  ' . str_pad($pcRow['slug'], 44) . ' main=' . strlen($pcRow['main']) . ' head=' . strlen($pcRow['head']) . ' body=' . strlen($pcRow['body']) . "\n";
}
if ($pcBad) { echo "ПРОБЛЕМЫ:\n  " . implode("\n  ", $pcBad) . "\n"; }
echo 'items → ' . $pcItemsOut . ' (' . filesize($pcItemsOut) . " Б)\n";
echo 'meta  → ' . $pcMetaOut . ' (' . filesize($pcMetaOut) . " Б)\n";
