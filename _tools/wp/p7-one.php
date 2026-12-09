<?php
/** p7-one.php — полный дамп полей одного URL из p7-live.json (UTF-8 в файл). */
declare(strict_types=1);

$rows = json_decode((string) file_get_contents($argv[1]), true);
$want = $argv[2] ?? '';
$out  = array();
foreach ($rows as $r) {
    if ($want !== '' && strpos((string) $r['url'], $want) === false) {
        continue;
    }
    $out[] = 'URL: ' . $r['url'] . ' [' . $r['status'] . ']';
    $out[] = 'title: ' . $r['title'];
    $out[] = 'description: ' . $r['description'];
    foreach ($r['og'] as $k => $v) {
        $out[] = $k . ' = ' . $v;
    }
    $out[] = '';
}
file_put_contents(__DIR__ . '/p7-one.out.txt', implode("\n", $out));
echo "записано " . strlen(implode("\n", $out)) . " байт\n";
