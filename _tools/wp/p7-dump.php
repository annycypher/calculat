<?php
/** p7-dump.php — показать сырые title/description/og из двух JSON по одной странице. */
declare(strict_types=1);

$live = json_decode((string) file_get_contents($argv[1]), true);
$base = json_decode((string) file_get_contents($argv[2]), true);
$want = $argv[3] ?? '';

foreach ($live as $r) {
    if ($want !== '' && strpos((string) $r['url'], $want) === false) {
        continue;
    }
    echo "=== LIVE " . $r['url'] . "\n";
    echo "  title: " . $r['title'] . "\n";
    echo "  desc : " . $r['description'] . "\n";
    foreach ($r['og'] as $k => $v) {
        echo "  " . $k . " = " . $v . "\n";
    }
}

echo "\n=== BASE posts keys: " . implode(', ', array_keys($base['posts'] ?? array())) . "\n";
echo "=== BASE raw_pages keys: " . implode(', ', array_keys($base['raw_pages'] ?? array())) . "\n";

if (isset($base['raw_pages']['home'])) {
    echo "\n=== BASE raw home fields: " . implode(', ', array_keys($base['raw_pages']['home'])) . "\n";
    echo substr((string) ($base['raw_pages']['home']['head'] ?? ''), 0, 2000) . "\n";
}
