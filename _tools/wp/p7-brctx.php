<?php
/** p7-brctx.php — показать контекст вокруг «[» в теле страницы (диагностика шорткодов). */
declare(strict_types=1);

$ctx = stream_context_create(array('http' => array('timeout' => 40, 'ignore_errors' => true)));
$html = (string) @file_get_contents($argv[1], false, $ctx);

$body = $html;
if (preg_match('~<body[^>]*>(.*)</body>~isu', $html, $m)) {
    $body = $m[1];
}

$out = array();
$pos = 0;
$i = 0;
while (($pos = strpos($body, '[', $pos)) !== false && $i < 12) {
    $out[] = '--- #' . $i . ' поз ' . $pos . "\n" . str_replace("\n", ' ⏎ ', substr($body, max(0, $pos - 90), 180));
    $pos++;
    $i++;
}
file_put_contents(__DIR__ . '/p7-brctx.out.txt', implode("\n", $out) . "\n");
echo "записано " . count($out) . " фрагментов\n";
