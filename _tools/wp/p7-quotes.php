<?php
/** p7-quotes.php — вытащить строки отчётов, где говорится про head/title/description/og «без изменений». */
declare(strict_types=1);

$dir = dirname(__DIR__, 2) . '/_reports';
$files = array_slice($argv, 1);
$syn = '~байт-в-байт|байт в байт|title|description|og:|meta|не измен|полност[а-я]* совпа|нул[её]в|0 расхожд|сверк~iu';

$out = array();
foreach ($files as $f) {
    $p = $dir . '/' . $f;
    if (!is_file($p)) {
        $out[] = "=== НЕТ ФАЙЛА: {$f}";
        continue;
    }
    $out[] = "=== {$f}";
    $lines = preg_split('~\R~u', (string) file_get_contents($p)) ?: array();
    foreach ($lines as $i => $ln) {
        if (preg_match($syn, $ln)) {
            $t = trim($ln);
            $out[] = '  ' . ($i + 1) . ': ' . (function_exists('mb_substr') ? mb_substr($t, 0, 190) : substr($t, 0, 190));
        }
    }
}

$txt = implode("\n", $out) . "\n";
file_put_contents(__DIR__ . '/p7-quotes.out.txt', $txt);
echo $txt;
