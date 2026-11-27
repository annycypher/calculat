<?php
/**
 * check-home-head.php — ТОЛЬКО ЧТЕНИЕ: голова главной на проде против головы в локальной БД.
 *
 * Зачем: _probe-home-head.php печатает лишь длину, head-parity.php проверяет
 * идемпотентность фильтра. Здесь считается sha1 обеих голов байт-в-байт.
 *
 * Запуск (PHP из Local + явный порт MySQL, иначе wp-load не подключится):
 *   C:\Users\krs3d\AppData\Roaming\Local\lightning-services\php-8.3.29+1\bin\win64\php.exe ^
 *     -c C:\Users\krs3d\AppData\Roaming\Local\run\tiVko5zNA\conf\php\php.ini ^
 *     -d mysqli.default_port=10017 ^
 *     _migration\_tools\check-home-head.php [_migration\deploy\home-css-a\prod-before-v5\index.html]
 *
 * Аргумент — локальная копия прод-страницы. Метки только ASCII: вывод не зависит
 * от кодовой страницы консоли. Код возврата: 0 — совпало, 3 — расхождение.
 */

$root = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs';
$file = isset($argv[1]) ? $argv[1] : ($root . '\\_migration\\deploy\\home-css-a\\prod-before-v5\\index.html');

if (!is_file($file)) {
    fwrite(STDERR, "FAIL: file not found: $file\n");
    exit(1);
}

$html = (string) file_get_contents($file);

if (!preg_match('#<head\b[^>]*>(.*?)</head>#is', $html, $m)) {
    fwrite(STDERR, "FAIL: <head> not found in $file\n");
    exit(1);
}

$prodHead = $m[1];

echo 'file:      ' . basename($file) . ' (' . strlen($html) . " b)\n";
echo 'prod head: ' . strlen($prodHead) . ' b  sha1 ' . sha1($prodHead) . "\n";

define('WP_USE_THEMES', false);

require 'C:\\Users\\krs3d\\Local Sites\\calcdocwp\\app\\public\\wp-load.php';

$dbHead = '';
$dbPath = '';
$dbId   = 0;
$hits   = 0;

/* Основное место головы главной — опция cd_raw_pages['home']['head'] (см. _probe-home-head.php). */
$raw = get_option('cd_raw_pages');

if (is_array($raw) && isset($raw['home']['head'])) {
    $dbHead = (string) $raw['home']['head'];
    $dbPath = '/';
    $dbId   = 0;
    $hits   = 1;
    echo "source:    option cd_raw_pages['home']['head']\n";
}

foreach (array('page', 'post', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($path !== '/' && $path !== '') {
            continue;
        }

        $head = (string) get_post_meta((int) $id, CALCDOC_META_HEAD_HTML, true);

        if ($head === '') {
            continue;
        }

        $hits++;
        $dbHead = $head;
        $dbPath = $path;
        $dbId   = (int) $id;
    }
}

if ($hits === 0) {
    echo "db head:   NOT FOUND (no post with legacy path '/' and head)\n";
    echo "MATCH:     NO\n";
    exit(2);
}

echo 'db:        path "' . $dbPath . '" #' . $dbId . ' (records with head: ' . $hits . ")\n";
echo 'db head:   ' . strlen($dbHead) . ' b  sha1 ' . sha1($dbHead) . "\n";
echo 'MATCH:     ' . ($dbHead === $prodHead ? 'YES' : 'NO') . "\n";

if ($dbHead !== $prodHead) {
    $a = substr_count($prodHead, "\n");
    $b = substr_count($dbHead, "\n");
    echo 'LF:        prod ' . $a . ', db ' . $b . "\n";
    echo 'same-norm: ' . (str_replace(array("\r\n", "\r"), "\n", $dbHead) === str_replace(array("\r\n", "\r"), "\n", $prodHead) ? 'YES' : 'NO') . "\n";
}

exit($dbHead === $prodHead ? 0 : 3);
