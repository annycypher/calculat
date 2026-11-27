<?php
/* _game-test/_diag-gen-forms.php — разведка по 6 генераторам: балл/слова, ключ, первый абзац
   (сканерный), и подписи полей формы (что реально умеет генератор). Только чтение. */
declare(strict_types=1);
require_once __DIR__ . '/../admin-panel-x7k2/inc/config.php';
require_once __DIR__ . '/../admin-panel-x7k2/inc/seo.php';
require_once __DIR__ . '/../admin-panel-x7k2/inc/pages.php';

$pages = array('/generators/report/', '/generators/power-of-attorney/', '/generators/leave-request/',
               '/generators/invoice/', '/generators/resume/', '/generators/auto/raspiska/');
foreach ($pages as $rel) {
    $html = seo_read($rel);
    $row  = seo_analyze($rel, $html, array());
    $p    = seo_parse($html);
    $h1   = isset($p['h1s'][0]) ? (string)$p['h1s'][0] : '';
    $key  = seo_keyword($rel, $h1);
    echo str_repeat('=', 70) . "\n";
    echo $rel . "  score=" . (int)$row['score'] . ' words=' . (int)$row['words'] . "\n";
    echo '  H1 : ' . $h1 . "\n";
    echo '  KEY: ' . $key . "\n";
    $fp = (string)$p['first_para'];
    echo '  1st: ' . (mb_strlen($fp) > 150 ? mb_substr($fp, 0, 150) . '…' : $fp) . "\n";
    // подписи полей формы
    $labels = array();
    if (preg_match_all('#<label[^>]*>(.*?)</label>#is', $html, $m)) {
        foreach ($m[1] as $lt) { $lt = trim((string)preg_replace('/\s+/u', ' ', strip_tags($lt))); if ($lt !== '') { $labels[] = $lt; } }
    }
    echo '  поля: ' . implode(' | ', array_slice($labels, 0, 14)) . "\n";
    foreach ((array)$row['problems'] as $pr) { echo '      · ' . $pr . "\n"; }
}
