<?php
/* counts.php — единый источник чисел «сколько у нас инструментов».
 *
 * 27.11.2026 (после перехода на WordPress и удаления контентных index.html):
 *   главный источник — `sitemap.xml` (карта собирается плагином из опубликованных записей WP).
 *   Порядок фолбэков: sitemap.xml → WordPress (wp_count_posts + таксономия tool_cat) →
 *   старое сканирование папок (совместимость, на проде теперь даёт нули).
 *
 * Используется /api/stats.php (число «инструментов» на главной) и
 * _game-test/check-counts.php (сверка чисел в статических страницах).
 * Прямой заход в этот файл — 404 (только для include).
 */

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(404);
    exit;
}

function calcdoc_counts()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $root = __DIR__;

    $counts = calcdoc_counts_from_sitemap($root . '/sitemap.xml');
    if ($counts === null) {
        $counts = calcdoc_counts_from_wp($root);
    }
    if ($counts === null) {
        $counts = calcdoc_counts_from_folders($root);
    }

    $cache = $counts;
    return $counts;
}

/** Карта сайта: считаем «листовые» адреса разделов (категории и хабы не в счёт). */
function calcdoc_counts_from_sitemap($file)
{
    if (!is_file($file)) {
        return null;
    }
    $xml = (string) @file_get_contents($file);
    if ($xml === '' || !preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~u', $xml, $m)) {
        return null;
    }

    $cats = array('finance', 'construction', 'auto', 'engineering');
    $c = array('calculators' => 0, 'converters' => 0, 'generators' => 0, 'games' => 0);
    foreach ($cats as $cat) {
        $c['calculators_' . $cat] = 0;
    }

    $seen = 0;
    foreach ($m[1] as $loc) {
        $path = (string) parse_url(html_entity_decode(trim((string) $loc), ENT_QUOTES, 'UTF-8'), PHP_URL_PATH);
        if ($path === '') {
            continue;
        }
        $seen++;

        if (preg_match('~^/calculators/([a-z0-9-]+)/[a-z0-9-]+/$~', $path, $mm)) {
            $c['calculators']++;
            if (in_array($mm[1], $cats, true)) {
                $c['calculators_' . $mm[1]]++;
            }
            continue;
        }
        if (preg_match('~^/converters/[a-z0-9-]+/$~', $path)) { $c['converters']++; continue; }
        if (preg_match('~^/generators/[a-z0-9-]+/$~', $path)) { $c['generators']++; continue; }
        if (preg_match('~^/games/[a-z0-9-]+/$~', $path))       { $c['games']++; }
    }

    if ($seen === 0) {
        return null;
    }

    $c['tools'] = $c['calculators'] + $c['converters'] + $c['generators'];
    $c['total'] = $c['tools'] + $c['games'];
    return $c;
}


/** Фолбэк: типы записей WordPress и таксономия tool_cat. */
function calcdoc_counts_from_wp($root)
{
    if (!is_file($root . '/wp-load.php')) {
        return null;
    }
    if (!function_exists('wp_count_posts')) {
        require_once $root . '/wp-load.php';
    }
    if (!function_exists('wp_count_posts')) {
        return null;
    }

    $tools = wp_count_posts('tool');
    $games = wp_count_posts('game');
    $g = (int) ($games->publish ?? 0);

    $c = array('calculators' => 0, 'converters' => 0, 'generators' => 0, 'games' => $g);
    foreach (array('finance', 'construction', 'auto', 'engineering') as $cat) {
        $c['calculators_' . $cat] = 0;
    }

    if (function_exists('taxonomy_exists') && taxonomy_exists('tool_cat')) {
        $terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                $n    = (int) $term->count;
                $slug = (string) $term->slug;
                if ($slug === 'converters') {
                    $c['converters'] += $n;
                } elseif ($slug === 'generators') {
                    $c['generators'] += $n;
                } elseif (in_array($slug, array('finance', 'construction', 'auto', 'engineering'), true)) {
                    $c['calculators'] += $n;
                    $c['calculators_' . $slug] += $n;
                }
            }
        }
    }

    $c['tools'] = $c['calculators'] + $c['converters'] + $c['generators'];
    if ($c['tools'] === 0 && (int) ($tools->publish ?? 0) > 0) {
        $c['tools'] = (int) $tools->publish;   /* таксономии нет — общее число не теряем */
    }
    if ($c['tools'] === 0 && $g === 0) {
        return null;
    }
    $c['total'] = $c['tools'] + $g;
    return $c;
}

/** Последний фолбэк: прежний подсчёт папок с index.html (до 27.11.2026). */
function calcdoc_counts_from_folders($root)
{
    $sections = array(
        'calculators' => array('dir' => $root . '/calculators', 'depth' => 2),
        'converters'  => array('dir' => $root . '/converters',  'depth' => 1),
        'generators'  => array('dir' => $root . '/generators',  'depth' => 1),
        'games'       => array('dir' => $root . '/games',       'depth' => 1),
    );

    $counts = array();
    foreach ($sections as $key => $cfg) {
        $counts[$key] = calcdoc_count_tools((string) $cfg['dir'], (int) $cfg['depth']);
    }

    $counts['tools'] = $counts['calculators'] + $counts['converters'] + $counts['generators'];
    $counts['total'] = $counts['tools'] + $counts['games'];

    foreach (array('finance', 'construction', 'auto', 'engineering') as $cat) {
        $counts['calculators_' . $cat] = calcdoc_count_tools($root . '/calculators/' . $cat, 1);
    }

    return $counts;
}

function calcdoc_count_tools($dir, $depth)
{
    if (!is_dir($dir)) {
        return 0;
    }
    if ($depth <= 0) {
        return is_file($dir . '/index.html') ? 1 : 0;
    }
    $n = 0;
    $entries = scandir($dir);
    foreach ((array) $entries as $e) {
        if ($e === '.' || $e === '..' || $e === '' || $e[0] === '_') {
            continue;
        }
        $sub = $dir . '/' . $e;
        if (is_dir($sub)) {
            $n += calcdoc_count_tools($sub, $depth - 1);
        }
    }
    return $n;
}
