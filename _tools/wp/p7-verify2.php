<?php
/**
 * p7-verify.php — сверка <title>, meta description и og:* для ПАКЕТА 7 (ОТЧЁТ-119).
 *
 * «До-деплойный базлайн»: _backups/2026-12-04-pool3b/metas-012824.json
 * (снят 2026-12-04T01:28:24+00:00 — ДО деплоя live-html, ОТЧЁТ-115).
 *
 * Вход: P7_LIVE=<json живого прода>, P7_BASE=<metas-012824.json>
 * Выход: по строке на страницу (OK/FAIL) + DIFF-строки.
 */

declare(strict_types=1);

$livePath = (string) getenv('P7_LIVE');
$basePath = (string) getenv('P7_BASE');

foreach (array('P7_LIVE' => $livePath, 'P7_BASE' => $basePath) as $n => $p) {
    if ($p === '' || !is_file($p)) {
        fwrite(STDERR, "Нет {$n}: {$p}\n");
        exit(2);
    }
}

$live = json_decode((string) file_get_contents($livePath), true);
$base = json_decode((string) file_get_contents($basePath), true);
if (!is_array($live) || !is_array($base)) {
    fwrite(STDERR, "JSON не прочитан\n");
    exit(3);
}

/** Значение content= из тега meta. */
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

/** Извлечь title, description, og:* из строки head. */
function p7_tags(string $head): array
{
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

/** Найти head-строку базлайна по URL. */
function p7_base_head(string $url, array $base): array
{
    $posts = isset($base['posts']) && is_array($base['posts']) ? $base['posts'] : array();
    $raw   = isset($base['raw_pages']) && is_array($base['raw_pages']) ? $base['raw_pages'] : array();

    $path = (string) parse_url($url, PHP_URL_PATH);
    if ($path === '') {
        $path = '/';
    }

    $rawMap = array(
        '/'                            => 'home',
        '/calculators/'                => 'tool_archive',
        '/calculators/unit-converter/' => 'unit_archive',
        '/games/'                      => 'game_archive',
        '/glossary/'                   => 'glossary_archive',
    );

    if (isset($rawMap[$path])) {
        $k    = $rawMap[$path];
        $head = isset($raw[$k]) && is_array($raw[$k]) ? (string) ($raw[$k]['head'] ?? '') : '';
        return array('type' => 'raw', 'name' => $k, 'head' => $head);
    }

    foreach ($posts as $id => $p) {
        if (!is_array($p)) {
            continue;
        }
        $slug = (string) ($p['slug'] ?? '');
        $pt   = (string) ($p['post_type'] ?? '');
        if ($slug !== '' && ('/' . $slug . '/' === $path || '/' . $slug === $path)) {
            return array('type' => $pt === '' ? 'post' : $pt, 'name' => $id . ':' . $slug, 'head' => (string) ($p['_cd_head_html'] ?? ''));
        }
    }

    return array('type' => 'unknown', 'name' => $path, 'head' => '');
}

$diffs = 0;
$fails = 0;

foreach ($live as $r) {
    $url = (string) ($r['url'] ?? '');
    $bh  = p7_base_head($url, $base);
    $b   = p7_tags($bh['head']);

    $lt = array(
        'title'       => (string) ($r['title'] ?? ''),
        'description' => (string) ($r['description'] ?? ''),
        'og'          => is_array($r['og']) ? $r['og'] : array(),
    );

    $line = array();

    if ($b['title'] !== $lt['title']) {
        $line[] = 'DIFF title: base[' . strlen($b['title']) . '] live[' . strlen($lt['title']) . ']';
    }
    if ($b['description'] !== $lt['description']) {
        $line[] = 'DIFF description: base[' . strlen($b['description']) . '] live[' . strlen($lt['description']) . ']';
    }

    $keys = array_unique(array_merge(array_keys($b['og']), array_keys($lt['og'])));
    sort($keys);
    foreach ($keys as $k) {
        $bv = $b['og'][$k] ?? null;
        $lv = $lt['og'][$k] ?? null;
        if ($bv !== $lv) {
            $line[] = 'DIFF ' . $k . ': base[' . ($bv === null ? 'нет' : strlen((string) $bv)) . '] live[' . ($lv === null ? 'нет' : strlen((string) $lv)) . ']';
        }
    }

    $ok = $line === array();
    if (!$ok) {
        $fails++;
        $diffs += count($line);
    }

    printf(
        "%s\t%s\t%s\t%s\tog_base=%d\tog_live=%d\ttitle=%d\tdesc=%d\n",
        $ok ? 'OK' : 'FAIL',
        $url,
        $bh['type'],
        $bh['name'],
        count($b['og']),
        count($lt['og']),
        strlen($lt['title']),
        strlen($lt['description'])
    );

    foreach ($line as $l) {
        echo "\t" . $l . "\n";
    }
}

echo "---\nстраниц: " . count($live) . ", расхождений: " . $diffs . ", страниц с расхождением: " . $fails . "\n";
