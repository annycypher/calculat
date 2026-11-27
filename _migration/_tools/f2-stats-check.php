<?php
/**
 * _migration/_tools/f2-stats-check.php — быстрая проверка счётчика блока F2
 * на сервере (read-only, ничего не пишет).
 *
 * Запуск:
 *   php8.2 ~/wp-cli.phar --path=~/public_html eval-file ~/f2-stats-check.php
 *
 * Печатает: цифры свода за 40 суток (то, что видят экраны «Сводка» и
 * «Аналитика»), итоги за всё время и последние сутки из wp_cd_stats_daily.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

$period = calcdoc_stats_period(40);

echo 'Свод за 40 суток:', PHP_EOL;

foreach ($period as $key => $value) {
    if (is_array($value)) {
        printf("  %-10s массив, элементов %d%s", $key, count($value), PHP_EOL);
        continue;
    }

    if (is_scalar($value) || $value === null) {
        printf("  %-10s %s%s", $key, (string) $value, PHP_EOL);
    }
}

$totals = calcdoc_stats_totals();
echo 'Итоги за всё время: visits ', $totals['visits'], ', hits ', $totals['hits'],
    ', since ', $totals['since'], ', updated ', $totals['updated_at'], PHP_EOL;

$rows = $wpdb->get_results(
    'SELECT day, hits, newcomers, returning, updated_at FROM ' . calcdoc_core_table('stats_daily')
    . ' ORDER BY day DESC LIMIT 5',
    ARRAY_A
);

echo 'Последние сутки в БД:', PHP_EOL;

foreach ((array) $rows as $row) {
    echo '  ', $row['day'], ' — просмотров ', $row['hits'],
        ', новых ', $row['newcomers'], ', вернувшихся ', $row['returning'],
        ', обновлено ', $row['updated_at'], PHP_EOL;
}

echo 'Сутки сайта сейчас: ', calcdoc_stats_today(), PHP_EOL;
