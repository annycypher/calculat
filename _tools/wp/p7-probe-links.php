<?php
/** p7-probe-links.php — разовый зонд: сколько ссылок и в каком виде в HTML хаба. */
declare(strict_types=1);

$ctx = stream_context_create(array('http' => array('timeout' => 30, 'ignore_errors' => true)));
$h = (string) @file_get_contents('https://calc-doc.ru/calculators/', false, $ctx);
echo 'bytes=' . strlen($h) . "\n";
preg_match_all('~href=(["\'])([^"\']+)\1~iu', $h, $m);
echo 'href total=' . count($m[2]) . "\n";
$uniq = array_values(array_unique($m[2]));
echo 'unique=' . count($uniq) . "\n";
foreach (array_slice($uniq, 0, 20) as $x) {
    echo '  ' . $x . "\n";
}
$pos = mb_strpos($h, 'кредит', 0, 'UTF-8');
echo "первое 'кредит' в позиции: " . var_export($pos, true) . "\n";
if ($pos !== false) {
    echo mb_substr($h, max(0, $pos - 300), 600, 'UTF-8') . "\n";
}
