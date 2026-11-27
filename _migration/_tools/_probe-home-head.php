<?php
/**
 * _probe-home-head.php — только чтение: где лежит голова главной в локальном WP.
 *
 * Запуск: php.exe _migration\_tools\_probe-home-head.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

echo 'CALCDOC_META_HEAD_HTML: ' . (defined('CALCDOC_META_HEAD_HTML') ? CALCDOC_META_HEAD_HTML : 'НЕ ОПРЕДЕЛЕНА') . "\n";
echo 'CALCDOC_META_LEGACY_PATH: ' . (defined('CALCDOC_META_LEGACY_PATH') ? CALCDOC_META_LEGACY_PATH : 'НЕ ОПРЕДЕЛЕНА') . "\n";

$o = get_option('cd_raw_pages');
echo "\nопция cd_raw_pages: " . (is_array($o) ? 'array, ключей ' . count($o) : gettype($o)) . "\n";

if (is_array($o) && isset($o['home'])) {
    echo '  home: ключи ' . implode(',', array_keys($o['home'])) . "\n";

    if (isset($o['home']['head'])) {
        $h = (string) $o['home']['head'];
        echo '  head: ' . strlen($h) . ' б, первая строка: '
            . substr(str_replace(array("\r", "\n"), ' ', $h), 0, 110) . "\n";
    }
}

echo "\nзаписи с головой (тип / id / путь / размер):\n";

$found = 0;

foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $head = (string) get_post_meta((int) $id, CALCDOC_META_HEAD_HTML, true);

        if ($head === '') {
            continue;
        }

        $found++;
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($found <= 3 || $path === '/' || $path === '') {
            echo '  ' . $type . ' #' . $id . '  «' . $path . '»  ' . strlen($head) . ' б'
                . '  ' . substr(str_replace(array("\r", "\n"), ' ', $head), 0, 70) . "\n";
        }
    }
}

echo 'всего с головой: ' . $found . "\n";

/* Есть ли запись главной среди типов? */
echo "\nпоиск главной по пути:\n";

foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($path === '/' || stripos($path, 'vznosy') !== false) {
            $head = (string) get_post_meta((int) $id, CALCDOC_META_HEAD_HTML, true);
            echo '  ' . $type . ' #' . $id . '  «' . $path . '»  голова ' . strlen($head) . " б\n";
        }
    }
}

echo "\nпервые 12 путей:\n";

foreach (array('page', 'post') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => 12,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        echo '  ' . $type . ' #' . $id . '  «'
            . get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true) . "»\n";
    }
}

echo "\nдлина внутренностей <head> в кандидате v3:\n";

$candPath = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\deploy\home-css-a\candidates\v3\index.html';
$cand = (string) file_get_contents($candPath);

if (preg_match('#<head\b[^>]*>(.*?)</head>#is', $cand, $m)) {
    echo '  файл ' . strlen($cand) . ' б, внутри <head> ' . strlen($m[1]) . " б\n";
    echo '  начало: ' . substr(str_replace(array("\r", "\n"), ' ', $m[1]), 0, 90) . "\n";
} else {
    echo "  <head> не найден\n";
}

/* Какие адреса импортированы: всего и «вне инвентаря» */
echo "\nпути импортированных записей:\n";

$all  = 0;
$hits = array();

foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($path === '') {
            continue;
        }

        $all++;

        if (preg_match('#404|offline|search|_template|vznosy#', $path)) {
            $hits[] = $type . ' #' . $id . '  ' . $path;
        }
    }
}

echo '  всего с путём: ' . $all . "\n";

foreach ($hits as $h) {
    echo '  ' . $h . "\n";
}

