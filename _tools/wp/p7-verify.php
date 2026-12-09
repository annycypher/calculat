<?php
/**
 * p7-verify.php — сверка <title>, meta description и og:* для ПАКЕТА 7 (ОТЧЁТ-119).
 *
 * Источник «до-деплойного базлайна»: _backups/2026-12-04-pool3b/metas-012824.json
 * (снят 2026-12-04T01:28:24+00:00 — ДО деплоя live-html, см. ОТЧЁТ-115).
 *
 * Вход: P7_LIVE=<путь к JSON живого прода, p7-heads-prod.json>
 *       P7_BASE=<путь к metas-012824.json>
 * Вывод: построчно сравнение title/description/og:* — равны или нет.
 *
 * Сравнение: из базлайна берутся _cd_head_html записи (пост или raw-страница),
 * вытаскиваются те же теги, что и у живого прода; в обоих случаях теги
 * нормализуются через str_replace (пробелы в атрибутах) — только для
 * сопоставления, байт-в-байт значения приходят из исходных строк.
 */

declare(strict_types=1);

$livePath = getenv('P7_LIVE');
$basePath = getenv('P7_BASE');

if (!is_string($livePath) || $livePath === '' || !is_file($livePath)) {
    fwrite(STDERR, "Нет P7_LIVE: {$livePath}\n");
    exit(2);
}
if (!is_string($basePath) || $basePath === '' || !is_file($basePath)) {
    fwrite(STDERR, "Нет P7_BASE: {$basePath}\n");
    exit(2);
}

$live = json_decode((string) file_get_contents($livePath), true);
if (!is_array($live)) {
    fwrite(STDERR, "P7_LIVE не JSON\n");
    exit(3);
}
$base = json_decode((string) file_get_contents($basePath), true);
if (!is_array($base)) {
    fwrite(STDERR, "P7_BASE не JSON\n");
    exit(3);
}

/** Извлечь теги из head-строки. */
function p7_tags(string $head): array
{
    $out = array('title' => '', 'description' => '', 'og' => array());
    $m = preg_match('~<title[^>]*>(.*?)</title>~isu', $head, $mm);
    if ($m) {
        $out['title'] = trim($mm[1]);
    }
    $m = preg_match('~<meta\s+[^>]*name\s*=\s*["\']description["\'][^>]*>~isu', $head, $mm);
    if ($m) {
        $c = preg_match('~content\s*=\s*"([^"]*)"~isu', $mm[0], $cc);
        $out['description'] = $c ? $cc[1] : '';
    }
    if (preg_match_all('~<meta\s+[^>]*property\s*=\s*["\'](og:[^"\']+)["\'][^>]*>~isu', $head, $mm)) {
        foreach ($mm[0] as $i => $tag) {
            $prop = strtolower($mm[1][$i]);
            $c = preg_match('~content\s*=\s*"([^"]*)"~isu', $tag, $cc)
                ? $cc[1]
                : preg_match("~content\s*=\s*'([^']*)'~isu", $tag, $cc)
                    ? $cc[1] : '';
            $out['og'][$prop] = $c;
        }
    }
    return $out;
}

/** head-строки базлайна по URL страницы. */
function p7_base_head(string $url, array $base): array
{
    $posts = isset($base['posts']) && is_array($base['posts']) ? $base['posts'] : array();
    $raw = isset($base['raw_pages']) && is_array($base['raw_pages']) ? $base['raw_pages'] : array();

    $path = (string) parse_url($url, PHP_URL_PATH); // '/', '/calculators/', ...
    $path = $path === '' ? '/' : $path;

    // Соответствие архивов/сырых страниц: raw_pages ─ host`.
    $rawMap = array(
        '/'                          => 'home',
        '/calculators/'              => 'tool_archive',
        '/calculators/unit-converter/' => 'unit_archive',
        '/games/'                    => 'game_archive',
        '/glossary/'                 => 'glossary_archive',
    );
    if (isset($rawMap[$path])) {
        $k = $rawMap[$path];
        $head = '';
        if (isset($raw[$k]) && is_array($raw[$k])) {
            $head = (string) ($raw[$k]['head'] ?? '');
        }
        return array('type' => 'raw', 'key' => $k, 'head' => $head);
    }

    // Поиск среди постов по slug.
    foreach ($posts as $id => $p) {
        if (!is_array($p)) {
            continue;
        }
        $slug = (string) ($p['slug'] ?? '');
        $pt   = (string) ($p['post_type'] ?? '');
        $type = $pt === 'tool' ? 'tool' : ($pt === 'unit_pair' ? 'unit' : ($pt === 'game' ? 'game' : ($pt === 'glossary' ? 'glossary' : 'post')));

        if ($slug !== '' && ('/' . $slug . '/' === $path || '/' . $slug === $path)) {
            return array('type' => $type, 'id' => $id, 'slug' => $slug, 'head' => (string) ($p['_cd_head_html'] ?? ''));
        }
    }

    return array('type' => 'unknown', 'path' => $path, 'head' => '');
}

$rows = array();
foreach ($live as $r) {
    $url = (string) $r['url'];
    $bh = p7_base_head($url, $base);
    $bt = p7_tags($bh['head']);
    $lt = array(
        'title'       => (string) ($r['title'] ?? ''),
        'description' => (string) ($r['description'] ?? ''),
        'og'          => is_array($r['og']) ? $r['og'] : array(),
    );

    $ok = true;
    if ($bt['title'] !== $lt['title']) {
        $ok = false;
        $rows[] = "DIFF title  base[" . strlen($bt['title']) . "]='" . mb_substr($bt['title'], 0, 60) . "' live[" . strlen($lt['title']) . "]='" . mb_substr($lt['title'], 0, 60) . "'";
    }
    if ($bt['description'] !== $lt['description']) {
        $ok = false;
        $rows[] = "DIFF desc   base[" . strlen($bt['description']) . "] live[" . strlen($lt['description']) . "]";
    }
    $keys = array_unique(array_merge(array_keys($bt['og']), array_keys($lt['og'])));
    foreach ($keys as $k) {
        $b = $bt['og'][$k] ?? null;
        $l = $lt['og'][$k] ?? null;
        if ($b !== $l) {
            $ok = false;
            $rows[] = "DIFF og:{$k} base[" . strlen((string) $b) . "] live[" . strlen((string) $l) . "]";
        }
    }

    printf(
        "%s\t%s\t%s\t%s\t%d\n",
        $ok ? 'OK' : 'FAIL',
        $url,
        $bh['type'],
        ($bh['slug'] ?? $bh['key'] ?? $bh['path'] ?? '?'),
        count($bt['og'])
    );
}

foreach ($rows as $line) {
    echo $line . "\n";
}
