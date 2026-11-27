<?php
/**
 * Сверка перенесённых страниц с продакшн-зеркалом.
 *
 * Для каждого адреса из карт сайта: код ответа, <title>, description,
 * canonical, число <h1>, og:image, набор слотов <!--SLOT:*--> и hash
 * нормализованного <main>. Результат — parity.csv и краткая сводка.
 *
 * Запуск: php.exe crawl-parity.php
 */

const MIRROR = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\prod-2026-10-27\public_html';
const REPORT = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27';
$parity_base = getenv('PARITY_BASE');
define('BASE', rtrim($parity_base !== false && $parity_base !== '' ? $parity_base : 'http://calcdocwp.local', '/'));

function norm(string $html): string
{
    $out = array();

    foreach (preg_split('#\r\n|\r|\n#', $html) as $line) {
        $line = trim($line);

        if ($line !== '') {
            $out[] = $line;
        }
    }

    return implode("\n", $out);
}

function grab(string $pattern, string $subject): string
{
    return preg_match($pattern, $subject, $m) ? $m[1] : '';
}

function slots(string $html): string
{
    preg_match_all('#<!--\s*SLOT:([a-z0-9-]+)\s*-->#i', $html, $m);

    $names = array_values(array_unique($m[1]));
    sort($names);

    return implode(',', $names);
}

function mirror_file(string $path): string
{
    if ($path === '/') {
        return MIRROR . '\index.html';
    }

    if (substr($path, -5) === '.html') {
        return MIRROR . str_replace('/', '\\', $path);
    }

    return MIRROR . str_replace('/', '\\', rtrim($path, '/')) . '\index.html';
}

function fetch(string $url): array
{
    $context = stream_context_create(array(
        'http' => array('ignore_errors' => true, 'timeout' => 15),
    ));

    $body = @file_get_contents($url, false, $context);
    $code = 0;

    if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
        $code = (int) $m[1];
    }

    return array($code, is_string($body) ? $body : '');
}

/* Список адресов — из карт сайта продакшена. */
$paths = array();

foreach (array('sitemap.xml', 'sitemap-units.xml') as $name) {
    $xml = (string) file_get_contents(MIRROR . '\\' . $name);

    if (preg_match_all('#<loc>(.*?)</loc>#', $xml, $m)) {
        foreach ($m[1] as $loc) {
            $path = (string) parse_url($loc, PHP_URL_PATH);
            $path = '/' . trim($path, '/');

            if ($path !== '/' && substr($path, -5) !== '.html') {
                $path .= '/';
            }

            $paths[$path] = true;
        }
    }
}

ksort($paths);

$rows   = array();
$fails  = array();
$okMain = 0;

foreach (array_keys($paths) as $path) {
    $url  = BASE . $path;
    $file = mirror_file($path);

    list($code, $live) = fetch($url);
    echo $path . ' ' . $code . ' ' . strlen($live) . "\n";
    @ob_flush();
    flush();
    $prod = is_file($file) ? (string) file_get_contents($file) : '';

    $prod_main = grab('#<main\b[^>]*>(.*?)</main>#is', $prod);
    $live_main = grab('#<main\b[^>]*>(.*?)</main>#is', $live);

    $prod_title = grab('#<title[^>]*>(.*?)</title>#is', $prod);
    $live_title = grab('#<title[^>]*>(.*?)</title>#is', $live);

    $prod_desc  = grab('#<meta[^>]+name="description"[^>]+content="([^"]*)"#i', $prod);
    $live_desc  = grab('#<meta[^>]+name="description"[^>]+content="([^"]*)"#i', $live);

    $prod_canon = grab('#<link[^>]+rel="canonical"[^>]+href="([^"]*)"#i', $prod);
    $live_canon = grab('#<link[^>]+rel="canonical"[^>]+href="([^"]*)"#i', $live);

    $prod_h1 = (string) preg_match_all('#<h1\b#i', $prod);
    $live_h1 = (string) preg_match_all('#<h1\b#i', $live);

    $prod_og = grab('#<meta[^>]+property="og:image"[^>]+content="([^"]*)"#i', $prod);
    $live_og = grab('#<meta[^>]+property="og:image"[^>]+content="([^"]*)"#i', $live);

    $hash_prod = sha1(norm($prod_main));
    $hash_live = sha1(norm($live_main));

    $same = ($hash_prod === $hash_live) && $prod_main !== '';
    $same ? $okMain++ : $fails[] = $path;

    $rows[] = array(
        $path,
        (string) $code,
        $same ? 'ok' : 'DIFF',
        $live_title,
        $prod_title,
        $live_desc,
        $live_canon,
        $live_h1,
        $live_og,
        slots($live),
        slots($prod),
        substr($hash_prod, 0, 12),
        substr($hash_live, 0, 12),
        (string) strlen(norm($live_main)),
        (string) strlen(norm($prod_main)),
        $prod_desc,
        $prod_canon,
        $prod_h1,
        $prod_og,
    );
}

$csv = implode(';', array(
    'path', 'status', 'main', 'title_live', 'title_prod', 'description', 'canonical',
    'h1', 'og_image', 'slots_live', 'slots_prod', 'hash_prod', 'hash_live', 'len_live', 'len_prod',
    'description_prod', 'canonical_prod', 'h1_prod', 'og_image_prod',
)) . "\n";

foreach ($rows as $row) {
    $csv .= implode(';', array_map(static function ($v): string {
        return str_replace(';', ',', (string) $v);
    }, $row)) . "\n";
}

file_put_contents(REPORT . '\parity.csv', $csv);

$titleBad = 0;
$descBad  = 0;
$descEmpty = 0;
$canonBad = 0;
$canonEmpty = 0;
$h1Bad    = 0;
$h1NotOne = 0;
$ogBad    = 0;
$ogEmpty  = 0;
$slotBad  = 0;
$statuses = array();
$fieldFails = array();

foreach ($rows as $row) {
    if ($row[1] !== '200') {
        $statuses[$row[1]] = ($statuses[$row[1]] ?? 0) + 1;
    }

    if ($row[3] !== $row[4]) {
        $titleBad++;
        $fieldFails[] = $row[0] . ': title';
    }

    if ($row[5] === '') {
        $descEmpty++;
    }

    if ($row[5] !== $row[15]) {
        $descBad++;
        $fieldFails[] = $row[0] . ': description';
    }

    if ($row[6] === '') {
        $canonEmpty++;
    }

    if ($row[6] !== $row[16]) {
        $canonBad++;
        $fieldFails[] = $row[0] . ': canonical';
    }

    if ($row[7] !== '1') {
        $h1NotOne++;
    }

    if ($row[7] !== $row[17]) {
        $h1Bad++;
        $fieldFails[] = $row[0] . ': h1 ' . $row[7] . ' vs ' . $row[17];
    }

    if ($row[8] === '') {
        $ogEmpty++;
    }

    if ($row[8] !== $row[18]) {
        $ogBad++;
        $fieldFails[] = $row[0] . ': og:image';
    }

    if ($row[9] !== $row[10]) {
        $slotBad++;
        $fieldFails[] = $row[0] . ': slots';
    }
}

$summary = array(
    'urls'           => count($rows),
    'main_ok'        => $okMain,
    'main_diff'      => count($fails),
    'not_200'        => $statuses,
    'title_diff'     => $titleBad,
    'desc_diff'      => $descBad,
    'desc_empty'     => $descEmpty,
    'canon_diff'     => $canonBad,
    'canon_empty'    => $canonEmpty,
    'h1_diff'        => $h1Bad,
    'h1_not_one'     => $h1NotOne,
    'og_diff'        => $ogBad,
    'og_empty'       => $ogEmpty,
    'slots_diff'     => $slotBad,
    'field_diff_paths' => $fieldFails,
    'main_diff_paths'  => $fails,
);

file_put_contents(REPORT . '\parity-summary.txt', print_r($summary, true));
