<?php
/**
 * Сверка текущих sitemap.xml / sitemap-units.xml с содержимым WordPress.
 *
 * Запуск: php _migration\_tools\run-sitemap-analyze.php
 */

if (!defined('ABSPATH')) {
    exit;
}

function sitemap_path(string $url): string
{
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    $path = '/' . trim($path, '/');

    return $path === '/' ? '/' : $path . '/';
}

function sitemap_xml(string $file): array
{
    $out = array();
    $xml = (string) file_get_contents($file);

    if (preg_match_all('#<url>\s*<loc>(.*?)</loc>\s*<lastmod>(.*?)</lastmod>#s', $xml, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $out[sitemap_path($row[1])] = trim($row[2]);
        }
    }

    if (preg_match_all('#<url><loc>(.*?)</loc><lastmod>(.*?)</lastmod></url>#s', $xml, $m, PREG_SET_ORDER)) {
        foreach ($m as $row) {
            $out[sitemap_path($row[1])] = trim($row[2]);
        }
    }

    return $out;
}

$main_file  = ABSPATH . 'sitemap.xml';
$units_file = ABSPATH . 'sitemap-units.xml';
$main       = sitemap_xml($main_file);
$units      = sitemap_xml($units_file);
$candidates = array();

$add = static function (string $url, string $lastmod, string $source) use (&$candidates): void {
    if ($url === '') {
        return;
    }

    $path = sitemap_path($url);

    if (!isset($candidates[$path])) {
        $candidates[$path] = array('lastmod' => $lastmod, 'source' => $source);
    }
};

$add(home_url('/'), (string) get_option('calcdoc_home_updated', ''), 'home');

$front = (int) get_option('page_on_front');

foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary', 'review') as $type) {
    if (!post_type_exists($type)) {
        continue;
    }

    $posts = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'no_found_rows'  => true,
    ));

    foreach ($posts as $post) {
        if ($type === 'page' && $post->ID === $front) {
            continue;
        }

        if ($type === 'review') {
            continue;
        }

        $updated = (string) get_post_meta($post->ID, '_cd_updated', true);
        $lastmod = $updated !== '' ? $updated : substr((string) $post->post_modified, 0, 10);
        $add((string) get_permalink($post->ID), $lastmod, $type . ':' . $post->ID . ':' . $post->post_name);
    }
}

$terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));

if (is_array($terms)) {
    foreach ($terms as $term) {
        if (!$term instanceof WP_Term) {
            continue;
        }

        $link = get_term_link($term);

        if (is_wp_error($link)) {
            continue;
        }

        $add((string) $link, '', 'term:' . $term->term_id . ':' . $term->slug . ':count=' . $term->count);
    }
}

foreach (array('tool', 'unit_pair', 'game', 'glossary') as $type) {
    $link = get_post_type_archive_link($type);

    if (is_string($link) && $link !== '') {
        $add($link, '', 'archive:' . $type);
    }
}

$page_for_posts = (int) get_option('page_for_posts');

if ($page_for_posts > 0) {
    $add((string) get_permalink($page_for_posts), '', 'posts-page:' . $page_for_posts);
}

$all = $main + $units;
$missing = array_diff_key($all, $candidates);
$extra   = array_diff_key($candidates, $all);

echo 'main=' . count($main) . ' units=' . count($units) . ' total=' . count($all)
    . ' candidates=' . count($candidates) . PHP_EOL;
echo 'missing=' . count($missing) . ' extra=' . count($extra) . PHP_EOL;

foreach ($missing as $path => $lastmod) {
    echo 'MISSING ' . $path . ' lastmod=' . $lastmod . PHP_EOL;
}

foreach ($extra as $path => $row) {
    echo 'EXTRA ' . $path . ' source=' . $row['source'] . ' lastmod=' . $row['lastmod'] . PHP_EOL;
}

echo '--- lastmod mismatches (existing vs candidate) ---' . PHP_EOL;

$bad = 0;

foreach ($all as $path => $lastmod) {
    if (isset($candidates[$path]) && $candidates[$path]['lastmod'] !== ''
        && $candidates[$path]['lastmod'] !== $lastmod) {
        echo 'LASTMOD ' . $path . ' xml=' . $lastmod . ' wp=' . $candidates[$path]['lastmod']
            . ' ' . $candidates[$path]['source'] . PHP_EOL;
        $bad++;
    }
}

echo 'lastmod_mismatch=' . $bad . PHP_EOL;
