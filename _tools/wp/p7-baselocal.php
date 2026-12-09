<?php
/**
 * p7-baselocal.php — сравнить базлайн (metas-012824.json) с ЛОКАЛЬНЫМИ файлами страниц.
 *
 * Задача: понять, откуда в базлайне og-cover.png — из Local/репозитория (копия 27.11)
 * или это отдельный снимок. Проверяем полное совпадение head-строк.
 */

declare(strict_types=1);

$base = json_decode((string) file_get_contents($argv[1]), true);
$root = rtrim((string) $argv[2], "/\\");
$map  = json_decode((string) file_get_contents($argv[3]), true);

$lines = array();
foreach ($map as $url => $rel) {
    $path = (string) parse_url($url, PHP_URL_PATH);
    if ($path === '') {
        $path = '/';
    }
    $rawMap = array('/' => 'home', '/calculators/' => 'tool_archive', '/glossary/' => 'glossary_archive');
    $baseHead = null;
    if (isset($rawMap[$path])) {
        $baseHead = (string) ($base['raw_pages'][$rawMap[$path]]['head'] ?? '');
    } else {
        foreach ((array) $base['posts'] as $id => $p) {
            if (('/' . (string) ($p['slug'] ?? '') . '/') === $path) {
                $baseHead = (string) ($p['_cd_head_html'] ?? '');
                break;
            }
        }
    }

    $file = $root . '/' . $rel;
    if ($baseHead === null || !is_file($file)) {
        $lines[] = sprintf("%-52s базлайн=%s файл=%s", $url, $baseHead === null ? 'нет' : 'есть', is_file($file) ? 'есть' : 'нет');
        continue;
    }

    $html = (string) file_get_contents($file);
    $localHead = $html;
    if (preg_match('~<head[^>]*>(.*?)</head>~isu', $html, $m)) {
        $localHead = $m[1];
    }

    $same = trim($baseHead) === trim($localHead);
    $lines[] = sprintf(
        "%-52s байт базайна=%d файла=%d  head-равенство=%s  og_cover_base=%d og_banner_base=%d og_cover_file=%d og_banner_file=%d",
        $url,
        strlen($baseHead),
        strlen($localHead),
        $same ? 'ДА' : 'нет',
        substr_count($baseHead, 'og-cover.png'),
        substr_count($baseHead, 'og-banner-v2'),
        substr_count($localHead, 'og-cover.png'),
        substr_count($localHead, 'og-banner-v2')
    );
}

echo implode("\n", $lines) . "\n";
file_put_contents(__DIR__ . '/p7-baselocal.out.txt', implode("\n", $lines) . "\n");
