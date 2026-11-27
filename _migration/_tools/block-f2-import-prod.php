<?php
/**
 * _migration/_tools/block-f2-import-prod.php — добор счётчика на СЕРВЕРЕ.
 *
 * Зачем: на проде api/stats.php оставался файловой версией счётчика, поэтому
 * визиты после 28.10.2026 писали в api/data/*.json, а таблицы wp_cd_stats_*
 * стояли. Скрипт переносит эти сутки в БД и подтягивает итоги и реестр.
 *
 * Запуск (на сервере, после заливки мостика api/stats.php):
 *   php8.2 ~/wp-cli.phar --path=~/public_html eval-file ~/block-f2-import-prod.php
 *
 * Повторный прогон безопасен:
 *   • сутки — REPLACE, но только если в файле просмотров или посетителей
 *     больше, чем в БД (данные в БД не «откатываются» назад);
 *   • текущие сутки переносятся только если в БД за них ещё пусто
 *     (мостик их ещё не писал);
 *   • итоги берём максимумом из файла и БД;
 *   • реестр «новый/вернувшийся» — INSERT ... ON DUPLICATE KEY UPDATE
 *     (первый день посетителя сохраняется, last_seen только растёт).
 *
 * Секретов не печатает.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

$dir   = defined('CDF2_DATA_DIR') ? CDF2_DATA_DIR : '/home/n/novidesiru/public_html/api/data/';
$today = calcdoc_stats_today();

echo 'Данные счётчика: ', $dir, PHP_EOL;
echo 'Сутки сайта сейчас: ', $today, PHP_EOL;

/* ── 1. Сутки из файлов ── */
$days    = 0;
$skipped = 0;
$hits    = 0;
$visits  = 0;

foreach ((array) glob($dir . '*.json') as $file) {
    $day = basename((string) $file, '.json');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        continue;
    }

    if ($day > $today) {
        echo '  ', $day, ': сутки из будущего — пропуск', PHP_EOL;
        continue;
    }

    $raw = json_decode((string) file_get_contents((string) $file), true);

    if (!is_array($raw)) {
        echo '  ', $day, ': файл не читается — пропуск', PHP_EOL;
        continue;
    }

    $state = array(
        'day'       => $day,
        'hits'      => (int) ($raw['hits'] ?? 0),
        'visitors'  => calcdoc_stats_int_map($raw['visitors'] ?? array()),
        'pages'     => calcdoc_stats_int_map($raw['pages'] ?? array()),
        'sources'   => calcdoc_stats_int_map($raw['sources'] ?? array()),
        'devices'   => calcdoc_stats_int_map($raw['devices'] ?? array()),
        'refs'      => calcdoc_stats_int_map($raw['refs'] ?? array()),
        'newcomers' => (int) ($raw['newcomers'] ?? 0),
        'returning' => (int) ($raw['returning'] ?? 0),
    );

    $have = calcdoc_stats_day_get($day);

    if ($day === $today && (int) $have['hits'] > 0) {
        echo '  ', $day, ': за текущие сутки уже пишет мостик — не перезаписываю', PHP_EOL;
        continue;
    }

    if ($have['hits'] >= $state['hits'] && count($have['visitors']) >= count($state['visitors'])) {
        $skipped++;
        continue;
    }

    calcdoc_stats_day_save($state);
    $days++;
    $hits   += (int) $state['hits'];
    $visits += count($state['visitors']);

    echo '  ', $day, ': записано — просмотров ', $state['hits'],
        ', посетителей ', count($state['visitors']), PHP_EOL;
}

echo 'Сутки: записано ', $days, ', без изменений ', $skipped,
    ', просмотров ', $hits, ', посетителей ', $visits, PHP_EOL;

/* ── 2. Итоги за всё время ── */
$tot = json_decode((string) @file_get_contents($dir . 'totals.json'), true);

if (is_array($tot)) {
    $cur  = calcdoc_stats_totals();
    $fh   = (int) ($tot['hits'] ?? 0);
    $fv   = (int) ($tot['visits'] ?? 0);
    $hitsN = max($fh, (int) $cur['hits']);
    $visN  = max($fv, (int) $cur['visits']);

    if ($hitsN !== (int) $cur['hits'] || $visN !== (int) $cur['visits']) {
        $wpdb->replace(calcdoc_core_table('stats_totals'), array(
            'id'         => 1,
            'visits'     => $visN,
            'hits'       => $hitsN,
            'since'      => (string) ($cur['since'] !== '' ? $cur['since'] : ($tot['since'] ?? $today)),
            'updated_at' => current_time('mysql'),
        ), array('%d', '%d', '%d', '%s', '%s'));

        echo 'Итоги: было ', (int) $cur['visits'], '/', (int) $cur['hits'],
            ', стало ', $visN, '/', $hitsN, PHP_EOL;
    } else {
        echo 'Итоги: в БД уже не меньше файла (', $visN, '/', $hitsN, ')', PHP_EOL;
    }
} else {
    echo 'Итоги: totals.json не найден — пропуск', PHP_EOL;
}

/* ── 3. Реестр «новый/вернувшийся» ── */
$known = json_decode((string) @file_get_contents($dir . 'known.json'), true);
$month = wp_date('Y-m');

if (!is_array($known) || !is_array($known['seen'] ?? null)) {
    echo 'Реестр: known.json не найден — пропуск', PHP_EOL;
} elseif ((string) ($known['month'] ?? '') !== $month) {
    echo 'Реестр: файл за ', (string) ($known['month'] ?? '?'),
        ', сейчас ', $month, ' — пропуск', PHP_EOL;
} else {
    $salt = (string) ($known['salt'] ?? '');

    if ($salt !== '') {
        // Та же соль, что у файла: хеши sha256(соль|IP|UA)[:16] совпадают с плагином.
        update_option(CALCDOC_STATS_KNOWN_STATE, array(
            'version' => 1,
            'month'   => (string) $known['month'],
            'salt'    => $salt,
        ), false);
    }

    $table = calcdoc_core_table('stats_known');
    $added = 0;

    foreach ((array) $known['seen'] as $hash => $first) {
        $hash  = (string) $hash;
        $first = (string) $first;

        if (!preg_match('/^[a-f0-9]{16}$/', $hash) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $first)) {
            continue;
        }

        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (visitor_hash, first_seen, last_seen) VALUES (%s, %s, %s)
             ON DUPLICATE KEY UPDATE last_seen = GREATEST(last_seen, VALUES(last_seen))",
            $hash,
            $first,
            $first
        ));
        $added++;
    }

    echo 'Реестр «новый/вернувшийся» за ', $month, ': перенесено ', $added,
        ' хешей, соль выровнена с файлом', PHP_EOL;
}

echo 'Готово.', PHP_EOL;
