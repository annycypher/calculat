<?php
/**
 * p7-brackets.php — найти страницы с «[» в теле (риск do_shortcode при глобальном фильтре).
 * Читает уже скачанный HTML страниц из STDIN-списка URL, ничего не пишет на сайт.
 *
 * Запуск: php p7-brackets.php <url> [<url> ...]
 */

declare(strict_types=1);

function br_get(string $url): string
{
    $ctx = stream_context_create(array('http' => array(
        'method' => 'GET', 'timeout' => 40, 'follow_location' => 1, 'ignore_errors' => true,
        'header' => "User-Agent: CalcDoc-Acceptance/1.0\r\nAccept: text/html\r\n",
    )));
    return (string) @file_get_contents($url, false, $ctx);
}

$out = array();
foreach (array_slice($argv, 1) as $u) {
    $html = br_get($u);
    if ($html === '') {
        $out[] = sprintf("%-58s НЕ СКАЧАНО", $u);
        continue;
    }
    // тело: от <body до </body>
    $body = $html;
    if (preg_match('~<body[^>]*>(.*)</body>~isu', $html, $m)) {
        $body = $m[1];
    }
    $n = substr_count($body, '[');
    $shortcodes = array();
    if (preg_match_all('~\[([a-z0-9_\-]{2,32})\b~i', $body, $mm)) {
        foreach ($mm[1] as $s) {
            $shortcodes[strtolower($s)] = ($shortcodes[strtolower($s)] ?? 0) + 1;
        }
    }
    $out[] = sprintf(
        "%-58s «[»=%d  похоже на шорткод: %s",
        $u,
        $n,
        $shortcodes === array() ? 'нет' : implode(', ', array_map(
            static fn($k, $v) => $k . '×' . $v,
            array_keys($shortcodes),
            $shortcodes
        ))
    );
}

echo implode("\n", $out) . "\n";
file_put_contents(__DIR__ . '/p7-brackets.out.txt', implode("\n", $out) . "\n");
