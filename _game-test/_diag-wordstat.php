<?php
declare(strict_types=1);
require __DIR__ . '/../admin-panel-x7k2/inc/config.php';
require __DIR__ . '/../admin-panel-x7k2/inc/wordstat.php';
$f = isset($argv[1]) ? (string)$argv[1] : (dirname(__DIR__) . '/shots/wordstat-samples/wordstat_top_queries.csv');
$raw = (string)file_get_contents($f);
echo 'len=' . strlen($raw) . "\n";
echo 'bom=' . ((substr($raw, 0, 3) === "\xEF\xBB\xBF") ? 'yes' : 'no') . "\n";
echo 'mb_internal=' . mb_internal_encoding() . "\n";
$n = wordstat_normalize_newlines(wordstat_strip_bom($raw));
$lines = explode("\n", $n);
echo 'lines=' . count($lines) . "\n";
echo 'line0=[' . (isset($lines[0]) ? $lines[0] : '') . "]\n";
$cells = str_getcsv((string)$lines[0], ';');
echo 'cells0 count=' . count($cells) . "\n";
foreach ($cells as $i => $c) {
    echo '  [' . $i . '] phraseHead=' . (wordstat_is_phrase_header((string)$c) ? '1' : '0')
       . ' countHead=' . (wordstat_is_count_header((string)$c) ? '1' : '0')
       . ' lower=[' . mb_strtolower(trim((string)$c)) . "]\n";
}
$p = wordstat_parse_csv($raw);
echo 'ok=' . (!empty($p['ok']) ? '1' : '0') . ' err=' . (string)($p['error'] ?? '') . ' rows=' . count((array)($p['rows'] ?? array())) . "\n";
