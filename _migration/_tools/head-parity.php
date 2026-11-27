<?php
/**
 * Проверка: не меняет ли фильтр головы уже импортированные страницы.
 *
 * Голова каждой страницы лежит байт-в-байт как на проде, а мета-поля
 * _cd_seo_title/_cd_seo_description импорт тоже заполнил (из meta.json панели).
 * Если значения расходятся, фильтр перепишет голову — и сверка со продом
 * перестанет сходиться. Скрипт ищет такие расхождения.
 *
 * Запуск: php _migration\_tools\head-parity.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\head-parity.txt';

$lines = array();
$same  = 0;
$diff  = array();
$total = 0;

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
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

        $total++;

        /* Подставляем «текущий объект запроса», как это делает тема на странице. */
        global $wp_query;
        $wp_query->queried_object    = get_post((int) $id);
        $wp_query->queried_object_id = (int) $id;

        $filtered = calcdoc_filter_head_meta($head);

        if ($filtered === $head) {
            $same++;
            continue;
        }

        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        $t1 = preg_match('#<title>(.*?)</title>#su', $head, $m1) ? $m1[1] : '';
        $t2 = preg_match('#<title>(.*?)</title>#su', $filtered, $m2) ? $m2[1] : '';

        $diff[] = $path . "\n    было:  " . $t1 . "\n    стало: " . $t2;
    }
}

$lines[] = 'страниц с головой: ' . $total;
$lines[] = 'голова не меняется: ' . $same;
$lines[] = 'голова меняется:    ' . count($diff);
$lines[] = '';

foreach (array_slice($diff, 0, 25) as $d) {
    $lines[] = $d;
}

file_put_contents($out, implode("\n", $lines) . "\n");

echo 'всего ' . $total . ', без изменений ' . $same . ', изменений ' . count($diff) . ' -> ' . $out . "\n";
