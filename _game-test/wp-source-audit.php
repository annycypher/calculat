<?php
/* wp-source-audit.php — Э0 ТЗ «Единый источник = WordPress»: карта URL → источник контента.

   Что делает (только чтение):
     • берёт все адреса из sitemap.xml и sitemap-units.xml на сайте;
     • для каждого определяет источник: post:<тип> + id, term (tool_cat), option (cd_raw_pages) или файл;
     • вынимает из источника видимую дату «Обновлено» и dateModified (ISO);
     • проверяет, существует ли одноимённый файл на сервере (дубль-тень) и его дату;
     • печатает TSV: path, source, id, main_len, upd, dm, file_exists, file_date, shadow.

   Запуск (на сервере, read-only): php8.2 wp-source-audit.php
   Ничего не меняет, файлы не пишет. PHP 8.2.
*/

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$saRoot = '/home/n/novidesiru/public_html';
$saUrls = array();
foreach (array($saRoot . '/sitemap.xml', $saRoot . '/sitemap-units.xml') as $saMap) {
    $saXml = (string)@file_get_contents($saMap);
    if (preg_match_all('~<loc>([^<]+)</loc>~', $saXml, $saM)) {
        foreach ($saM[1] as $saU) { $saUrls[$saU] = true; }
    }
}
ksort($saUrls);

/* Архивы из опции: путь → ключ cd_raw_pages. */
$saRawMap = array(
    '/'                          => 'home',
    '/calculators/'              => 'tool_archive',
    '/converters/unit-converter/' => 'unit_archive',
    '/games/'                    => 'game_archive',
    '/glossary/'                 => 'glossary_archive',
);
$saRaw = get_option('cd_raw_pages');
if (!is_array($saRaw)) { $saRaw = array(); }

/* Термы, чьи архивы стоят на «нестандартных» адресах. */
$saTermPaths = array(
    '/converters/'     => 'converters',
    '/generators/'     => 'generators',
    '/generators/auto/' => 'auto-gen',
);

$saMonths = array('января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6,
                  'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12);

function sa_date(string $html): string
{
    global $saMonths;
    /* Между числом и месяцем может стоять неразрывный пробел (&nbsp; / U+00A0) — \s его не берёт. */
    $sp = '[\s\x{00A0}]+';
    if (!preg_match('~Обновлено:[\s\x{00A0}]*(\d{1,2})' . $sp . '([а-яё]+)' . $sp . '(\d{4})~u', $html, $m)) { return ''; }
    $mn = $saMonths[mb_strtolower($m[2], 'UTF-8')] ?? 0;
    if ($mn === 0) { return ''; }
    return sprintf('%04d-%02d-%02d', (int)$m[3], $mn, (int)$m[1]);
}

function sa_dm(string $html): string
{
    return preg_match('~dateModified\W+([0-9]{4}-[0-9]{2}-[0-9]{2})~', $html, $m) ? $m[1] : '';
}

$saOut = array();
foreach ($saUrls as $saUrl => $_) {
    $saPath = (string)parse_url($saUrl, PHP_URL_PATH);
    $saType = 'unknown';
    $saId   = '';
    $saMain = '';
    $saHead = '';

    $saPid = (int)url_to_postid($saUrl);
    if ($saPid > 0) {
        $saPost = get_post($saPid);
        if ($saPost) {
            $saType = 'post:' . $saPost->post_type;
            $saId   = (string)$saPost->ID;
            $saMain = (string)get_post_meta($saPid, '_cd_main_html', true);
            $saHead = (string)get_post_meta($saPid, '_cd_head_html', true);
        }
    }

    if ($saType === 'unknown' && isset($saRawMap[$saPath]) && !empty($saRaw[$saRawMap[$saPath]]['main'])) {
        $saType = 'option';
        $saId   = (string)$saRawMap[$saPath];
        $saMain = (string)($saRaw[$saId]['main'] ?? '');
        $saHead = (string)($saRaw[$saId]['head'] ?? '');
    }

    if ($saType === 'unknown' && preg_match('~^/calculators/([^/]+)/$~', $saPath, $saM)) {
        $saTerm = get_term_by('slug', $saM[1], 'tool_cat');
        if ($saTerm) {
            $saType = 'term';
            $saId   = (string)$saTerm->term_id;
            $saMain = (string)get_term_meta((int)$saTerm->term_id, '_cd_main_html', true);
            $saHead = (string)get_term_meta((int)$saTerm->term_id, '_cd_head_html', true);
        }
    }

    if ($saType === 'unknown' && isset($saTermPaths[$saPath])) {
        $saTerm = get_term_by('slug', $saTermPaths[$saPath], 'tool_cat');
        if ($saTerm) {
            $saType = 'term';
            $saId   = (string)$saTerm->term_id;
            $saMain = (string)get_term_meta((int)$saTerm->term_id, '_cd_main_html', true);
            $saHead = (string)get_term_meta((int)$saTerm->term_id, '_cd_head_html', true);
        }
    }

    if ($saType === 'unknown' && preg_match('~^/glossary/([^/]+)\.html$~', $saPath, $saM)) {
        $saPost = get_page_by_path($saM[1], OBJECT, 'glossary');
        if ($saPost) {
            $saType = 'post:glossary';
            $saId   = (string)$saPost->ID;
            $saMain = (string)get_post_meta((int)$saPost->ID, '_cd_main_html', true);
            $saHead = (string)get_post_meta((int)$saPost->ID, '_cd_head_html', true);
        }
    }

    $saFile = ($saPath === '/') ? $saRoot . '/index.html' : $saRoot . rtrim($saPath, '/') . '/index.html';
    $saFileOk = is_file($saFile);
    /* Тень = файл реально отдаётся вместо WP: только плоские .html (каталоги обслуживает index.php). */
    $saShadow = ($saFileOk && substr($saPath, -5) === '.html') ? 'SHADOW' : '';

    $saOut[] = implode("\t", array(
        $saPath, $saType, $saId, strlen($saMain), sa_date($saMain), sa_dm($saHead),
        $saFileOk ? '1' : '0', $saFileOk ? date('Y-m-d', (int)filemtime($saFile)) : '', $saShadow,
    ));
}

echo implode("\n", $saOut), "\n";
