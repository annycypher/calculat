<?php
/* verify-articles-2026.php — проверка импорта 12 статей: KEYS, FORBIDDEN, LINKS. */
declare(strict_types=1);
$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/articles.php';

$dir = $root . '/статьи 2026';
$files = array('CalcDoc_статьи_тексты_01-03.md', 'CalcDoc_статьи_тексты_04-06.md',
               'CalcDoc_статьи_тексты_07-09.md', 'CalcDoc_статьи_тексты_10-12.md');

function v_words(string $text): string
{
    $t = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    return mb_strtolower(preg_replace('/\s+/u', ' ', $t));
}
function v_blocks_text(array $blocks, bool $withLinks = false): string
{
    $t = '';
    foreach ($blocks as $b) {
        $t .= ' ' . (string)($b['text'] ?? '');
        foreach ((array)($b['items'] ?? array()) as $it) { $t .= ' ' . (string)$it; }
        foreach ((array)($b['head'] ?? array()) as $it)  { $t .= ' ' . (string)$it; }
        foreach ((array)($b['rows'] ?? array()) as $row) {
            foreach ((array)$row as $c) { $t .= ' ' . (string)$c; }
        }
    }
    if (!$withLinks) {
        /* убираем текст анкоров, чтобы FORBIDDEN проверялся вне ссылок */
        $t = preg_replace('#<a\b[^>]*>.*?</a>#isu', ' ', $t);
    }
    return $t;
}

$out = array('articles' => array(), 'missing_keys' => array(), 'forbidden_hits' => array(),
             'links_missing' => array(), 'errors' => array());

$bySlug = array();
foreach (articles_all()['articles'] as $a) {
    $bySlug[(string)($a['fields']['slug'] ?? '')] = $a;
}

foreach ($files as $file) {
    $raw = (string)file_get_contents($dir . '/' . $file);
    $raw = str_replace(array("\r\n", "\r"), "\n", $raw);
    $chunks = preg_split('/^=== СТАТЬЯ №(\d+) ===$/mu', $raw, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    for ($k = 1; $k + 1 < count($chunks); $k += 2) {
        $no   = (int)$chunks[$k];
        $body = (string)$chunks[$k + 1];
        $one  = function ($label) use ($body) {
            return preg_match('/^' . preg_quote($label, '/') . ':\s*(.*)$/mu', $body, $m) ? trim($m[1]) : '';
        };
        $slug = trim(basename(rtrim($one('SLUG'), '/')));
        if (!isset($bySlug[$slug])) { $out['errors'][] = 'нет статьи ' . $slug; continue; }
        $f     = (array)$bySlug[$slug]['fields'];
        $plain = v_words(v_blocks_text((array)$f['blocks'], false));
        $full  = v_words(v_blocks_text((array)$f['blocks'], true));

        $keys = array_filter(array_map('trim', explode(';', $one('KEYS'))));
        $miss = array();
        foreach ($keys as $key) {
            if (mb_strpos($plain, mb_strtolower($key)) === false) { $miss[] = $key; }
        }
        if (count($miss) > 0) { $out['missing_keys'][$slug] = $miss; }

        $forb = array_filter(array_map('trim', explode(';', $one('FORBIDDEN'))));
        $hits = array();
        foreach ($forb as $phrase) {
            $p = mb_strtolower($phrase);
            $inPlain = mb_substr_count($plain, $p);
            $inFull  = mb_substr_count($full, $p);
            if ($inPlain > 0) { $hits[] = $phrase . ' (' . $inPlain . ')'; }
            elseif ($inFull > 0) { /* только в анкорах — допустимо */ }
        }
        if (count($hits) > 0) { $out['forbidden_hits'][$slug] = $hits; }

        $links = array();
        if (preg_match_all('/^LINKS:\s*(.+?)\s*\|\s*(\S+)\s*$/mu', $body, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $row) { $links[] = trim($row[2]); }
        }
        $relUrls = array();
        foreach ((array)$f['related'] as $rel) { $relUrls[] = (string)$rel['url']; }
        $lmiss = array();
        foreach ($links as $url) {
            $path = (string)preg_replace('#^https?://calc-doc\.ru#', '', $url);
            if (!in_array($path, $relUrls, true)) { $lmiss[] = $path; }
        }
        if (count($lmiss) > 0) { $out['links_missing'][$slug] = $lmiss; }

        $out['articles'][] = array('no' => $no, 'slug' => $slug, 'keys' => count($keys),
            'keys_ok' => count($keys) - count($miss), 'links' => count($links));
    }
}

$out['summary'] = array(
    'articles' => count($out['articles']),
    'missing_keys' => count($out['missing_keys']),
    'forbidden_hits' => count($out['forbidden_hits']),
    'links_missing' => count($out['links_missing']),
    'errors' => count($out['errors']),
);
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
