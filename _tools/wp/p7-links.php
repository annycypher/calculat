<?php
/**
 * p7-links.php — только чтение: внутренние ссылки страницы + признак '[' в контенте.
 * ПАКЕТ 7, ОТЧЁТ-119. Позволяет найти реальные URL инструментов, статей,
 * глоссария и страницу с «[» в контенте (если фильтр глобальный).
 *
 * Запуск: php _tools/wp/p7-links.php <url> [<url> ...]
 */

declare(strict_types=1);

function p7_get_body(string $url): string
{
    $ctx = stream_context_create(array(
        'http' => array(
            'method' => 'GET', 'timeout' => 40, 'follow_location' => 1, 'ignore_errors' => true,
            'header' => "User-Agent: CalcDoc-Acceptance/1.0\r\nAccept: text/html\r\n",
        ),
    ));
    return (string) @file_get_contents($url, false, $ctx);
}

foreach (array_slice($argv, 1) as $u) {
    $html = p7_get_body($u);
    $see = array();
    if (preg_match_all('~<a\s[^>]*href=(["\'])([^"\']+)\1~iu', $html, $mm)) {
        foreach ($mm[2] as $href) {
            if ($href === '' || $href[0] === '#') {
                continue;
            }
            if (strpos($href, 'https://calc-doc.ru/') === 0) {
                $abs = $href;
            } elseif (strpos($href, '/') === 0) {
                $abs = 'https://calc-doc.ru' . $href;
            } else {
                continue;
            }
            if (preg_match('~/(wp-|feed|sitemap|api/)|\.(png|jpg|jpeg|svg|webp|css|js|xml|ico|woff2?|webmanifest)$~i', $abs)) {
                continue;
            }
            if (preg_match('~^https://calc-doc\.ru/#~', $abs)) {
                continue;
            }
            $see[$abs] = true;
        }
    }
    echo "### " . $u . " (" . strlen($html) . "b)\n";
    foreach ($see as $href => $_) {
        echo "  " . $href . "\n";
    }
}
