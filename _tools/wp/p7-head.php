<?php
/** p7-head.php — HEAD-проверка доступности файлов на проде (только чтение). */
declare(strict_types=1);

$ctx = stream_context_create(array('http' => array('method' => 'HEAD', 'timeout' => 20, 'ignore_errors' => true)));
foreach (array_slice($argv, 1) as $u) {
    $body = @file_get_contents($u, false, $ctx);
    $line = isset($http_response_header[0]) ? $http_response_header[0] : '?';
    $type = '';
    $len  = '';
    foreach ((array) ($http_response_header ?? array()) as $h) {
        if (stripos($h, 'content-type:') === 0) { $type = trim(substr($h, 13)); }
        if (stripos($h, 'content-length:') === 0) { $len = trim(substr($h, 15)); }
    }
    printf("%-58s %s  %s  %s b\n", $u, $line, $type, $len);
}