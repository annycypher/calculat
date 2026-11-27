<?php
/**
 * Сравнение живой страницы с файлом зеркала: где именно расходится разметка.
 */

$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\prod-2026-10-27\public_html';
$out  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\diff-pages.txt';

$pairs = array(
    'http://calcdocwp.local/'                                     => 'index.html',
    'http://calcdocwp.local/glossary/ndfl.html'                   => 'glossary\ndfl.html',
    'http://calcdocwp.local/blog/vznosy-ip-2026/'                 => 'blog\vznosy-ip-2026\index.html',
);

$lines = array();

foreach ($pairs as $url => $rel) {
    $live = (string) file_get_contents($url);
    $prod = (string) file_get_contents($root . '\\' . $rel);

    $lines[] = '=== ' . $url;
    $lines[] = 'live=' . strlen($live) . ' prod=' . strlen($prod);

    $min = min(strlen($live), strlen($prod));
    $pos = -1;

    for ($i = 0; $i < $min; $i++) {
        if ($live[$i] !== $prod[$i]) {
            $pos = $i;
            break;
        }
    }

    if ($pos === -1) {
        $lines[] = 'префикс совпал до ' . $min;
    } else {
        $lines[] = 'первое расхождение на ' . $pos;
        $lines[] = '  live: ' . str_replace(array("\r", "\n"), array('\r', '\n'), substr($live, max(0, $pos - 80), 240));
        $lines[] = '  prod: ' . str_replace(array("\r", "\n"), array('\r', '\n'), substr($prod, max(0, $pos - 80), 240));
    }

    $lines[] = '';
}

file_put_contents($out, implode("\n", $lines) . "\n");
