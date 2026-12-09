<?php
/** p7-keys.php — какие мета-ключи есть в базлайне (структура снимка). */
declare(strict_types=1);

$base = json_decode((string) file_get_contents($argv[1]), true);
$keys = array();
foreach ($base['posts'] as $id => $p) {
    foreach (array_keys($p) as $k) {
        $keys[$k] = ($keys[$k] ?? 0) + 1;
    }
}
echo "мета-ключи в постах базлайна:\n";
foreach ($keys as $k => $v) {
    echo sprintf("  %-28s %d\n", $k, $v);
}
if (isset($base['raw_pages']['home'])) {
    echo "\nключи raw_pages: " . implode(', ', array_keys($base['raw_pages']['home'])) . "\n";
}
echo "\ncreated: " . ($base['created'] ?? '?') . "\n";
