<?php
/**
 * p7-local.php — сверка живого прода с ЛОКАЛЬНОЙ копией страниц на диске.
 *
 * Локальная копия = сохранённые страницы сайта в репозитории (tmp-каталог `site-local/`),
 * если он есть; иначе — источник импорта (`blog/`, `calculators/`, `about/index.html`, ...).
 *
 * Запуск: php p7-local.php <p7-live.json> <root-dir> <map.json>
 * map.json: { "https://calc-doc.ru/путь/": "относительный/файл.html" }
 */

declare(strict_types=1);

$livePath = $argv[1] ?? '';
$root     = rtrim($argv[2] ?? '', "/\\");
$mapPath  = $argv[3] ?? '';

$live = json_decode((string) file_get_contents($livePath), true);
$map  = json_decode((string) file_get_contents($mapPath), true);

function p7_meta_content(string $tag): string
{
    if (preg_match('~content\s*=\s*"([^"]*)"~isu', $tag, $m)) {
        return $m[1];
    }
    if (preg_match("~content\\s*=\\s*'([^']*)'~isu", $tag, $m)) {
        return $m[1];
    }
    return '';
}

function p7_parse_head(string $html): array
{
    // Берём только <head>...</head>, чтобы не поймать og из JSON-LD тела.
    $head = $html;
    if (preg_match('~<head[^>]*>(.*?)</head>~isu', $html, $m)) {
        $head = $m[1];
    }
    $out = array('title' => '', 'description' => '', 'og' => array());
    if (preg_match('~<title[^>]*>(.*?)</title>~isu', $head, $m)) {
        $out['title'] = trim($m[1]);
    }
    if (preg_match('~<meta\s+[^>]*name\s*=\s*["\']description["\'][^>]*>~isu', $head, $m)) {
        $out['description'] = p7_meta_content($m[0]);
    }
    if (preg_match_all('~<meta\s+[^>]*property\s*=\s*["\'](og:[^"\']+)["\'][^>]*>~isu', $head, $mm, PREG_SET_ORDER)) {
        foreach ($mm as $set) {
            $out['og'][strtolower($set[1])] = p7_meta_content($set[0]);
        }
    }
    return $out;
}

$diffs = 0;
foreach ($live as $r) {
    $url  = (string) $r['url'];
    $rel  = $map[$url] ?? '';
    $lt = array(
        'title' => (string) $r['title'],
        'description' => (string) $r['description'],
        'og' => is_array($r['og']) ? $r['og'] : array(),
    );

    if ($rel === '') {
        printf("SKIP\t%s\t(нет в карте)\n", $url);
        continue;
    }
    $file = $root . '/' . $rel;
    if (!is_file($file)) {
        printf("MISS\t%s\t%s (файла нет)\n", $url, $rel);
        continue;
    }

    $loc = p7_parse_head((string) file_get_contents($file));
    $lines = array();

    if ($loc['title'] !== $lt['title']) {
        $lines[] = 'DIFF title: local[' . strlen($loc['title']) . '] live[' . strlen($lt['title']) . ']';
    }
    if ($loc['description'] !== $lt['description']) {
        $lines[] = 'DIFF description: local[' . strlen($loc['description']) . '] live[' . strlen($lt['description']) . ']';
    }
    $keys = array_unique(array_merge(array_keys($loc['og']), array_keys($lt['og'])));
    sort($keys);
    foreach ($keys as $k) {
        $a = $loc['og'][$k] ?? null;
        $b = $lt['og'][$k] ?? null;
        if ($a !== $b) {
            $lines[] = 'DIFF ' . $k . ': local[' . ($a === null ? 'нет' : strlen((string) $a)) . '] live[' . ($b === null ? 'нет' : strlen((string) $b)) . ']';
        }
    }

    if ($lines !== array()) {
        $diffs += count($lines);
    }

    printf(
        "%s\t%s\t%s\tog_local=%d\tog_live=%d\n",
        $lines === array() ? 'OK' : 'FAIL',
        $url,
        $rel,
        count($loc['og']),
        count($lt['og'])
    );
    foreach ($lines as $l) {
        echo "\t" . $l . "\n";
    }
}
echo "---\nстрок расхождений: " . $diffs . "\n";
