<?php
if (!defined('ABSPATH')) { exit; }

$scan = calcdoc_seo_scan();
$total = 0;
$nonempty = 0;
$prod = 0;
$localOk = 0;
$empty = array();
$other = array();

foreach ($scan['pages'] as $row) {
    $total++;
    $c = (string) $row['canonical'];

    if ($c !== '') {
        $nonempty++;
    } else {
        $empty[] = (string) $row['rel'];
    }

    if ($c !== '' && strpos($c, 'https://calc-doc.ru') === 0) {
        $prod++;
    } elseif ($c !== '') {
        $other[] = (string) $row['rel'] . ' => ' . $c;
    }

    if (!empty($row['canonical_ok'])) {
        $localOk++;
    }
}

echo 'total=', $total, ' canonical_nonempty=', $nonempty, ' canonical_prod=', $prod,
    ' canonical_local_ok=', $localOk, PHP_EOL;
echo 'empty=', count($empty), ($empty ? ' ' . implode(', ', array_slice($empty, 0, 10)) : ''), PHP_EOL;
echo 'other=', count($other), ($other ? ' ' . implode(' | ', array_slice($other, 0, 10)) : ''), PHP_EOL;

