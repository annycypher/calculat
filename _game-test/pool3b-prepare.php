<?php
/* pool3b-prepare.php — подготовка payload для публикации 20 pgen-юнитов в WordPress
   (партия 2: 266–275 и «сироты»: 276–285). Только рендер и сбор данных — ничего не пишет ни локально, ни на сервере.

   Запуск: php _game-test\pool3b-prepare.php --out=%TEMP%\pool3b-payload.json
   PHP 8.2.
*/

declare(strict_types=1);

$pbRoot = dirname(__DIR__);
require_once $pbRoot . '/_archive/panel-x7k2/inc/config.php';
require_once $pbRoot . '/_archive/panel-x7k2/inc/article-template.php';
require_once $pbRoot . '/_archive/panel-x7k2/inc/pgen.php';
require_once $pbRoot . '/_migration/_tools/import/lib-split.php';

$pbOut = '';
foreach ((isset($argv) ? $argv : array()) as $pbA) {
    if (strpos($pbA, '--out=') === 0) { $pbOut = substr($pbA, 6); }
}
if ($pbOut === '') { echo "usage: php pool3b-prepare.php --out=<file.json>\n"; exit(1); }

/* id WP-записи => слаг (URL менять нельзя — берём слаг из WP) */
$pbTargets = array(
    // партия 2 (свободные черновики)
    266 => 'dyuymy-v-futy',
    267 => 'futy-v-dyuymy',
    268 => 'metry-v-yardy',
    269 => 'yardy-v-metry',
    270 => 'uncii-v-grammy',
    271 => 'grammy-v-uncii',
    272 => 'celsiy-v-kelviny',
    273 => 'kelviny-v-celsiy',
    274 => 'kvadratnye-metry-v-kvadratnye-futy',
    275 => 'kvadratnye-futy-v-kvadratnye-metry',
    // «сироты» (готовая партия p-2026-10-19-1)
    276 => 'kilogrammy-v-uncii',
    277 => 'tonny-v-milligrammy',
    278 => 'tonny-v-grammy',
    279 => 'tonny-v-kilogrammy',
    280 => 'tonny-v-uncii',
    281 => 'tonny-v-funty',
    282 => 'uncii-v-milligrammy',
    283 => 'uncii-v-kilogrammy',
    284 => 'uncii-v-tonny',
    285 => 'uncii-v-funty',
);

/* Обратный индекс: слаг → ключ пары (по датасету панели). */
$pbBySlug = array();
foreach (pgen_pairs() as $pbKey => $pbPair) {
    $pbBySlug[(string)$pbPair['slug']] = (string)$pbKey;
}

$pbNow    = date('Y-m-d H:i');
$pbRows   = array();
$pbMiss   = array();
$pbTmpDir = sys_get_temp_dir();

foreach ($pbTargets as $pbId => $pbSlug) {
    if (!isset($pbBySlug[$pbSlug])) { $pbMiss[] = $pbSlug . ' (нет в датасете панели)'; continue; }

    $pbPair = pgen_pair($pbBySlug[$pbSlug]);
    if ($pbPair === null) { $pbMiss[] = $pbSlug . ' (pgen_pair=null)'; continue; }
    $pbPair['slug'] = $pbSlug;   /* слаг WP — истина */

    $pbRender = pgen_render($pbPair);
    if (empty($pbRender['ok'])) { $pbMiss[] = $pbSlug . ' (render: ' . ($pbRender['error'] ?? '?') . ')'; continue; }

    $pbFile = $pbTmpDir . '/pb-' . $pbSlug . '.html';
    file_put_contents($pbFile, (string)$pbRender['html']);
    $pbSplit = cd_split_html($pbFile);
    @unlink($pbFile);

    $pbQa = pgen_qa($pbPair);

    $pbRows[] = array(
        'wp_id'           => (int)$pbId,
        'slug'            => $pbSlug,
        'path'            => '/converters/unit-converter/' . $pbSlug . '/',
        'title'           => (string)$pbPair['title'] . ' — конвертер',
        'date'            => $pbNow,
        'head'            => $pbSplit['head'],
        'body'            => $pbSplit['body'],
        'main'            => $pbSplit['main'],
        'body_attrs'      => $pbSplit['body_attrs'],
        'html_attrs'      => $pbSplit['html_attrs'],
        'seo_title'       => $pbSplit['title'],
        'seo_description' => $pbSplit['description'],
        'og_image'        => $pbSplit['og_image'],
        'hash'            => cd_body_hash($pbSplit['main']),
        'unit_data'       => (string)json_encode($pbPair, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'pair'            => array(
            'key'         => (string)($pbPair['key'] ?? ''),
            'from'        => (string)($pbPair['from'] ?? ''),
            'to'          => (string)($pbPair['to'] ?? ''),
            'category'    => (string)($pbPair['category'] ?? ''),
            'coefficient' => (string)($pbPair['coefficient'] ?? ($pbPair['a'] ?? '')),
            'qa_score'    => (string)($pbQa['score'] ?? ''),
            'qa_words'    => (string)($pbQa['words'] ?? ''),
            'batch'       => 'units-2',
            'party'       => 'p-2026-11-27-1',
        ),
    );
}

$pbJson = (string)json_encode($pbRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
file_put_contents($pbOut, $pbJson);

echo 'страниц в payload: ' . count($pbRows) . "\n";
foreach ($pbRows as $pbRow) {
    echo '  ' . str_pad((string)$pbRow['wp_id'], 4) . str_pad($pbRow['slug'], 38)
       . ' main=' . strlen($pbRow['main']) . ' head=' . strlen($pbRow['head'])
       . ' body=' . strlen($pbRow['body']) . "\n";
}
if ($pbMiss) { echo "НЕ СОБРАНЫ:\n  " . implode("\n  ", $pbMiss) . "\n"; }
echo 'payload: ' . $pbOut . ' (' . strlen($pbJson) . " Б)\n";
