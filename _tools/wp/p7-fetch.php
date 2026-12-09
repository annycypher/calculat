<?php
/**
 * p7-fetch.php — только чтение прод-страниц (правило 1): title, description, og:*.
 * ПАКЕТ 7, ОТЧЁТ-119.
 *
 * Запуск: php _tools/wp/p7-fetch.php <out.json> <url> [<url> ...]
 * Выход: JSON-массив {url, status, bytes, title, description, og{}}; в STDERR — сводка.
 */

declare(strict_types=1);

$out   = $argv[1] ?? '';
$urls  = array_slice($argv, 2);

if ($out === '' || $urls === array()) {
    fwrite(STDERR, "usage: php p7-fetch.php <out.json> <url> [<url> ...]\n");
    exit(2);
}

function p7_get(string $url): array
{
    $ctx = stream_context_create(array(
        'http' => array(
            'method'          => 'GET',
            'timeout'         => 40,
            'follow_location' => 1,
            'ignore_errors'   => true,
            'header'          => "User-Agent: CalcDoc-Acceptance/1.0\r\nAccept: text/html\r\n",
        ),
    ));

    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    $len = strlen((string) $body);

    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('~^HTTP/\d\.\d\s+(\d{3})~', $h, $m)) {
                $status = (int) $m[1];
            }
            if (preg_match('~^Content-Length:\s*(\d+)~i', $h, $m)) {
                $len = (int) $m[1];
            }
        }
    }

    return array((string) $body, $status, $len);
}

$rows = array();
foreach ($urls as $u) {
    $body = '';
    $status = 0;
    $len = 0;
    try {
        [$body, $status, $len] = p7_get($u);
    } catch (\Throwable $e) {
        fwrite(STDERR, "ERR " . $u . ': ' . $e->getMessage() . "\n");
    }

    $row = array(
        'url' => $u, 'status' => $status, 'bytes' => $len, 'error' => '',
        'title' => '', 'description' => '', 'descriptionRaw' => '', 'og' => array(),
    );

    if ($body === '') {
        $row['error'] = 'empty body';
    } else {
        if (preg_match('~<title[^>]*>(.*?)</title>~isu', $body, $m)) {
            $row['title'] = trim($m[1]);
        }
        if (preg_match('~<meta\s+[^>]*name\s*=\s*["\']description["\'][^>]*>~isu', $body, $m)) {
            $row['descriptionRaw'] = trim($m[0]);
            if (preg_match('~content\s*=\s*"([^"]*)"~isu', $m[0], $c)) {
                $row['description'] = $c[1];
            }
        }
        if (preg_match_all('~<meta\s+[^>]*property\s*=\s*["\'](og:[^"\']+)["\'][^>]*>~isu', $body, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $tag) {
                $prop = strtolower($tag[1]);
                $val = '';
                if (preg_match('~content\s*=\s*"([^"]*)"~isu', $tag[0], $c)) {
                    $val = $c[1];
                } elseif (preg_match("~content\\s*=\\s*'([^']*)'~isu", $tag[0], $c)) {
                    $val = $c[1];
                }
                $row['og'][$prop] = $val;
            }
        }
    }

    $rows[] = $row;
    fwrite(STDERR, sprintf("%s %d %db title[%d] desc[%d] og=%d\n", $u, $status, $len, strlen($row['title']), strlen($row['description']), count($row['og'])));
}

$json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
file_put_contents($out, (string) $json);
echo "OK " . $out . " (" . strlen((string) $json) . " bytes)\n";

