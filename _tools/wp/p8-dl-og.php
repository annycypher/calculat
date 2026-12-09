<?php
/**
 * p8-dl-og.php — скачать og-баннер с прода (GET, бинарно) + контроль размера и sha256.
 * Только чтение прода. Кладёт файл в корень репозитория (там же, где og-cover.png).
 *
 * Запуск: php p8-dl-og.php
 */

declare(strict_types=1);

$url  = 'https://calc-doc.ru/og-banner-v2-1200x630.png';
$dest = dirname(__DIR__, 2) . '/og-banner-v2-1200x630.png';

$ctx = stream_context_create(array('http' => array(
    'method' => 'GET', 'timeout' => 60, 'follow_location' => 1, 'ignore_errors' => true,
    'header' => "User-Agent: CalcDoc-Acceptance/1.0\r\nAccept: image/png,*/*\r\n",
)));
$bin = @file_get_contents($url, false, $ctx);

if ($bin === false || $bin === '') {
    fwrite(STDERR, "GET не удался: {$url}\n");
    exit(2);
}

$status = 0;
foreach ($http_response_header ?? array() as $h) {
    if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) {
        $status = (int) $m[1];
    }
}

file_put_contents($dest, $bin);

$len  = strlen($bin);
$sha  = hash('sha256', $bin);
$magic = bin2hex(substr($bin, 0, 8));
$isPng = substr($bin, 1, 3) === 'PNG';
$expect = 153962;

$out = array(
    'url=' . $url,
    'status=' . $status,
    'dest=' . $dest,
    'bytes=' . $len,
    'expected=' . $expect,
    'size_match=' . ($len === $expect ? 'ДА' : 'НЕТ'),
    'sha256=' . $sha,
    'magic=' . $magic,
    'is_png=' . ($isPng ? 'ДА' : 'НЕТ'),
);

echo implode("\n", $out) . "\n";
file_put_contents(__DIR__ . '/p8-og-dl.out.txt', implode("\n", $out) . "\n");