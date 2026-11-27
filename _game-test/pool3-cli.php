<?php
/* pool3-cli.php — публикация оставшихся pgen-юнитов партиями (Пул 3 ТЗ внедрения v1.1).

   Тонкая обёртка над функциями панели (inc/pgen.php) — те же вызовы, что кнопки Programmatic Center:
     php _game-test\pool3-cli.php --status        — сколько записей по статусам, какие партии есть
     php _game-test\pool3-cli.php --qa            — «Скан черновиков»: QA всех неопубликованных, вердикты
     php _game-test\pool3-cli.php --make-party=10 — собрать партию из первых N готовых (ready) вне партий
     php _game-test\pool3-cli.php --publish=<id>  — опубликовать партию (страницы + sitemap-units + robots + очередь)

   Ничего не публикует без явной команды. PHP 8.2.
*/

declare(strict_types=1);

$plRoot = dirname(__DIR__);
require_once $plRoot . '/_archive/panel-x7k2/inc/config.php';
require_once $plRoot . '/_archive/panel-x7k2/inc/article-template.php';
require_once $plRoot . '/_archive/panel-x7k2/inc/pgen.php';

ini_set('display_errors', '1');
error_reporting(E_ALL);

$plArgv = isset($argv) && is_array($argv) ? $argv : array();
$plMode = '';
$plNum  = 0;
foreach ($plArgv as $plA) {
    if (strpos($plA, '--make-party=') === 0) { $plMode = 'make'; $plNum = (int)substr($plA, 13); }
    elseif (strpos($plA, '--publish=') === 0) { $plMode = 'publish'; $plModeArg = substr($plA, 10); }
    elseif ($plA === '--qa') { $plMode = 'qa'; }
    elseif ($plA === '--status') { $plMode = 'status'; }
}

echo "== pgen (пул 3) ==\n";

if ($plMode === 'status' || $plMode === '') {
    $plItems = pgen_items();
    $plBy = array();
    foreach ($plItems as $plIt) {
        $plS = (string)($plIt['status'] ?? '?');
        $plBy[$plS] = (int)($plBy[$plS] ?? 0) + 1;
    }
    ksort($plBy);
    echo 'записей: ' . count($plItems) . "\n";
    foreach ($plBy as $plS => $plN) { echo '  ' . $plS . ': ' . $plN . "\n"; }
    echo "партии:\n";
    foreach (pgen_parties() as $plP) {
        echo '  ' . $plP['id'] . ' · ' . $plP['status'] . ' · ' . count((array)$plP['items']) . ' элементов'
           . ($plP['published_at'] !== '' ? ' · опубликована ' . $plP['published_at'] : '') . "\n";
    }
    echo 'можно публиковать сейчас: ' . (pgen_can_publish() ? 'да' : 'нет, до ' . pgen_next_publish_date()) . "\n";
    exit(0);
}

if ($plMode === 'qa') {
    $plRes = pgen_qa_drafts();
    echo 'проверено: ' . $plRes['checked'] . ', ready: ' . $plRes['ready'] . ', rejected: ' . $plRes['rejected'] . "\n";
    foreach ($plRes['rows'] as $plRow) {
        echo '  ' . str_pad($plRow['slug'], 34) . ' ' . str_pad($plRow['verdict'], 9)
           . ' score=' . str_pad((string)$plRow['score'], 4) . ' words=' . str_pad((string)$plRow['words'], 5)
           . ($plRow['problems'] ? ' · ' . implode('; ', (array)$plRow['problems']) : '') . "\n";
    }
    exit(0);
}

if ($plMode === 'make') {
    if ($plNum <= 0) { echo "укажите размер партии: --make-party=10\n"; exit(1); }
    $plInParty = array();
    foreach (pgen_parties() as $plP) {
        foreach ((array)$plP['items'] as $plId) { $plInParty[(string)$plId] = true; }
    }
    $plIds = array();
    foreach (pgen_items() as $plIt) {
        if ((string)($plIt['status'] ?? '') !== 'ready') { continue; }
        if (isset($plInParty[(string)$plIt['id']])) { continue; }
        $plIds[] = (string)$plIt['id'];
        if (count($plIds) >= $plNum) { break; }
    }
    if (!$plIds) { echo "готовых страниц вне партий нет — сначала --qa\n"; exit(1); }
    $plParty = array(
        'id' => pgen_new_party_id(), 'cluster' => PGEN_CLUSTER_KEY, 'created_at' => date('Y-m-d'),
        'scheduled_at' => pgen_next_publish_date(), 'published_at' => '', 'status' => 'ready', 'items' => $plIds,
    );
    $plAll = pgen_parties();
    $plAll[] = $plParty;
    pgen_parties_save($plAll);
    echo 'создана партия ' . $plParty['id'] . ' из ' . count($plIds) . " элементов:\n";
    foreach ($plIds as $plId) {
        $plOne = pgen_item_by_id($plId);
        echo '  ' . ($plOne['slug'] ?? $plId) . "\n";
    }
    exit(0);
}

if ($plMode === 'publish') {
    $plRes = pgen_publish_party((string)$plModeArg);
    echo 'ok=' . (!empty($plRes['ok']) ? 'да' : 'НЕТ') . (!empty($plRes['error']) ? ' error=' . $plRes['error'] : '') . "\n";
    echo 'опубликовано: ' . count((array)($plRes['published'] ?? array())) . ', ошибок: ' . (int)($plRes['failed'] ?? -1) . "\n";
    foreach ((array)($plRes['errors'] ?? array()) as $plE) { echo '  · ' . $plE . "\n"; }
    echo 'sitemap-units: ok=' . ($plRes['sitemap']['ok'] ?? '?') . ' count=' . ($plRes['sitemap']['count'] ?? '?') . "\n";
    exit(!empty($plRes['ok']) ? 0 : 1);
}

echo "режимы: --status | --qa | --make-party=N | --publish=<id>\n";
exit(1);
