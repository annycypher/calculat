<?php
if (!defined('ABSPATH')) { exit; }

@set_time_limit(600);
$start = microtime(true);
$scan  = calcdoc_seo_scan();
$took  = round(microtime(true) - $start, 1);

echo 'took: ', $took, 's', PHP_EOL;
echo 'summary: ', json_encode($scan['summary'], JSON_UNESCAPED_UNICODE), PHP_EOL;
$state = calcdoc_seo_scan_state();
echo 'state: ', json_encode($state, JSON_UNESCAPED_UNICODE), PHP_EOL;
echo 'first3: ', PHP_EOL;
foreach (array_slice($scan['pages'], 0, 3) as $row) {
    echo '  ', $row['rel'], ' score=', $row['score'], ' code=', $row['status_code'], ' canon=', $row['canonical_ok'] ? 'ok' : 'no', ' problems=', count($row['problems']), PHP_EOL;
}
