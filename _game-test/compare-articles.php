<?php
/* compare-articles.php — сравнение двух файлов статей (прод vs локально).
   Запуск: php _game-test/compare-articles.php _backup/prod-20261022/content/articles.json content/articles.json */
$a = $argv[1] ?? '';
$b = $argv[2] ?? '';
foreach (array($a, $b) as $p) {
    if ($p === '' || !is_file($p)) { fwrite(STDERR, "Нет файла: $p\n"); exit(1); }
}
function load_articles(string $p): array {
    $d = json_decode((string)file_get_contents($p), true);
    if (!is_array($d) || !isset($d['articles'])) { fwrite(STDERR, "Плохой JSON: $p\n"); exit(1); }
    $out = array();
    foreach ($d['articles'] as $x) { $out[(string)($x['id'] ?? '')] = $x; }
    return $out;
}
$x = load_articles($a);
$y = load_articles($b);

function statuses(array $list): string {
    $s = array();
    foreach ($list as $art) { $st = (string)($art['status'] ?? 'published'); $s[$st] = ($s[$st] ?? 0) + 1; }
    ksort($s);
    $p = array();
    foreach ($s as $k => $v) { $p[] = $k . '=' . $v; }
    return implode(' ', $p);
}

echo 'A = ' . $a . "\n  всего=" . count($x) . '  ' . statuses($x) . "\n";
echo 'B = ' . $b . "\n  всего=" . count($y) . '  ' . statuses($y) . "\n";

$onlyA = array_diff(array_keys($x), array_keys($y));
$onlyB = array_diff(array_keys($y), array_keys($x));
echo 'только в A (' . count($onlyA) . '): ' . implode(', ', $onlyA) . "\n";
echo 'только в B (' . count($onlyB) . '): ' . implode(', ', $onlyB) . "\n";

$diff = array();
foreach (array_intersect(array_keys($x), array_keys($y)) as $id) {
    if (json_encode($x[$id]) !== json_encode($y[$id])) { $diff[] = $id; }
}
echo 'отличаются (' . count($diff) . '): ' . implode(', ', $diff) . "\n";
