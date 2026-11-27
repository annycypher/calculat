<?php
/**
 * _migration/_tools/block-f2-import.php — перенос данных аналитики (БЛОК F2)
 * из зеркала старой панели в WordPress.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-f2-import.php
 *
 * Что переносится (повторный прогон не дублирует):
 *   api/data/YYYY-MM-DD.json → wp_cd_stats_daily;
 *   api/data/totals.json     → wp_cd_stats_totals;
 *   api/data/known.json      → wp_cd_stats_known + соль месяца;
 *   content/seo/gsc.sqlite   → 40 запросов Яндекса (engine='yandex');
 *   content/metrika-cache.json → кэш Метрики;
 *   content/secrets.json     → токен и счётчик Метрики (если пусто);
 *   yandex-client*.json + seo_settings → OAuth Яндекса (если пусто).
 *
 * Секреты не печатаются: в отчёте только маски.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

/** Корень зеркала (public_html). */
if (!defined('CDF2_MIRROR')) {
    define(
        'CDF2_MIRROR',
        'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup\\prod-2026-10-27\\public_html\\'
    );
}

/** Маска секрета. */
function cdf2_mask(string $value): string
{
    $value = trim($value);

    if ($value === '') {
        return '(пусто)';
    }

    return mb_strlen($value) > 10
        ? mb_substr($value, 0, 4) . '…' . mb_substr($value, -4)
        : mb_substr($value, 0, 2) . '…';
}

/** SQLite старой панели. */
function cdf2_pdo(string $file): ?PDO
{
    if (!is_file($file) || !extension_loaded('pdo_sqlite')) {
        return null;
    }

    try {
        return new PDO('sqlite:' . $file, null, null, array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
    } catch (Exception $e) {
        echo 'SQLite: ', $e->getMessage(), PHP_EOL;

        return null;
    }
}

/* Только объявления помощников — для block-f2-test.php. */
if (defined('CDF2_LIB_ONLY')) {
    return;
}

/* ── 1. Сутки счётчика ── */
$dir     = CDF2_MIRROR . 'api\\data\\';
$days    = 0;
$hits    = 0;
$visits  = 0;
$skipped = 0;

foreach ((array) glob($dir . '*.json') as $file) {
    $day = basename((string) $file, '.json');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
        continue;
    }

    $raw = json_decode((string) file_get_contents((string) $file), true);

    if (!is_array($raw)) {
        continue;
    }

    $visitors = calcdoc_stats_int_map($raw['visitors'] ?? array());
    $pages    = calcdoc_stats_int_map($raw['pages'] ?? array());
    $state    = array(
        'day'       => $day,
        'hits'      => (int) ($raw['hits'] ?? 0),
        'visitors'  => $visitors,
        'pages'     => $pages,
        'sources'   => calcdoc_stats_int_map($raw['sources'] ?? array()),
        'devices'   => calcdoc_stats_int_map($raw['devices'] ?? array()),
        'refs'      => calcdoc_stats_int_map($raw['refs'] ?? array()),
        'newcomers' => (int) ($raw['newcomers'] ?? 0),
        'returning' => (int) ($raw['returning'] ?? 0),
    );
    $exists = calcdoc_stats_day_get($day);

    if ($exists['hits'] === $state['hits']
        && count($exists['visitors']) === count($visitors)
        && count($exists['pages']) === count($pages)
        && count($exists['sources']) === count((array) $state['sources'])) {
        $skipped++;
        continue;
    }

    calcdoc_stats_day_save($state);
    $days++;
    $hits   += (int) $state['hits'];
    $visits += count($visitors);
}

echo 'Счётчик: перенесено дней ', $days, ' (пропущено без изменений ', $skipped, '), просмотров ', $hits,
    ', посетителей ', $visits, PHP_EOL;

/* ── 2. Итоги за всё время ── */
$totals = json_decode((string) @file_get_contents($dir . 'totals.json'), true);

if (is_array($totals)) {
    $current = calcdoc_stats_totals();

    if ($current['hits'] === 0 && $current['visits'] === 0) {
        $wpdb->replace(calcdoc_core_table('stats_totals'), array(
            'id'         => 1,
            'visits'     => (int) ($totals['visits'] ?? 0),
            'hits'       => (int) ($totals['hits'] ?? 0),
            'since'      => (string) ($totals['since'] ?? calcdoc_stats_today()),
            'updated_at' => (string) ($totals['updated_at'] ?? current_time('mysql')),
        ), array('%d', '%d', '%d', '%s', '%s'));

        echo 'Итоги за всё время: visits ', (int) ($totals['visits'] ?? 0), ', hits ', (int) ($totals['hits'] ?? 0), PHP_EOL;
    } else {
        echo 'Итоги за всё время: уже заполнены, не перезаписываю', PHP_EOL;
    }
}

/* ── 3. Реестр «новый/вернувшийся» ── */
$known      = json_decode((string) @file_get_contents($dir . 'known.json'), true);
$knownAdded = 0;

if (is_array($known) && isset($known['seen']) && is_array($known['seen'])) {
    $state = get_option(CALCDOC_STATS_KNOWN_STATE, array());

    if (!is_array($state) || (string) ($state['month'] ?? '') === '') {
        update_option(CALCDOC_STATS_KNOWN_STATE, array(
            'version' => 1,
            'month'   => (string) ($known['month'] ?? wp_date('Y-m')),
            'salt'    => (string) ($known['salt'] ?? calcdoc_stats_rand_hex(8)),
        ), false);
    }

    $knTable = calcdoc_core_table('stats_known');

    foreach ($known['seen'] as $hash => $first) {
        $hash  = (string) $hash;
        $first = (string) $first;

        if (!preg_match('/^[a-f0-9]{16}$/', $hash) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $first)) {
            continue;
        }

        $exists = $wpdb->get_var($wpdb->prepare("SELECT visitor_hash FROM {$knTable} WHERE visitor_hash = %s", $hash));

        if ($exists === null) {
            $knownAdded++;
        }

        $wpdb->replace($knTable, array(
            'visitor_hash' => $hash,
            'first_seen'   => $first,
            'last_seen'    => $first,
        ), array('%s', '%s', '%s'));
    }
}

echo 'Реестр посетителей: +', $knownAdded, ' хешей', PHP_EOL;

/* ── 4. 40 запросов Яндекса из старого SQLite ── */
$pdo       = cdf2_pdo(CDF2_MIRROR . 'content\\seo\\gsc.sqlite');
$yaAdded   = 0;
$yaSkipped = 0;
$qTable    = calcdoc_core_table('gsc_queries');

if ($pdo !== null) {
    $hasEngine = false;

    foreach ($pdo->query('PRAGMA table_info(seo_queries)')->fetchAll() as $col) {
        if (($col['name'] ?? '') === 'engine') {
            $hasEngine = true;
        }
    }

    foreach ($pdo->query('SELECT * FROM seo_queries ORDER BY id')->fetchAll() as $row) {
        $engine = $hasEngine ? (string) ($row['engine'] ?? 'gsc') : 'gsc';

        if ($engine !== 'yandex') {
            continue;
        }

        $query = mb_substr((string) $row['query'], 0, 255);
        $day   = (string) $row['snapshot_date'];
        $exists = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$qTable} WHERE engine = 'yandex' AND snapshot_date = %s AND query = %s",
            $day,
            $query
        ));

        if ($exists > 0) {
            $yaSkipped++;
            continue;
        }

        $ok = $wpdb->insert($qTable, array(
            'query'         => $query,
            'page_url'      => mb_substr((string) $row['page_url'], 0, 255),
            'snapshot_date' => $day,
            'engine'        => 'yandex',
            'impressions'   => (int) $row['impressions'],
            'clicks'        => (int) $row['clicks'],
            'position'      => (float) $row['position'],
            'ctr'           => (float) $row['ctr'],
        ), array('%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f'));

        if ($ok !== false) {
            $yaAdded++;
        }
    }
}

echo 'Яндекс: +', $yaAdded, ' запросов (уже было ', $yaSkipped, ')', PHP_EOL;

/* ── 5. Реквизиты Метрики ── */
$secrets = json_decode((string) @file_get_contents(CDF2_MIRROR . 'content\\secrets.json'), true);
$met     = calcdoc_metrika_settings();

if (is_array($secrets) && isset($secrets['metrika']) && is_array($secrets['metrika'])) {
    $token   = trim((string) ($secrets['metrika']['token'] ?? ''));
    $counter = trim((string) ($secrets['metrika']['counter'] ?? ''));

    if ($met['token'] === '' && $token !== '') {
        calcdoc_metrika_save($token, $counter);
        echo 'Метрика: токен перенесён (', cdf2_mask($token), '), счётчик ', $counter, PHP_EOL;
    } else {
        echo 'Метрика: реквизиты уже есть (', cdf2_mask($met['token']), ')', PHP_EOL;
    }
}

/* ── 6. Кэш Метрики (если опции ещё нет) ── */
$metCacheFile = CDF2_MIRROR . 'content\\metrika-cache.json';

if (!get_option(CALCDOC_METRIKA_CACHE, null) && is_file($metCacheFile)) {
    $cache = json_decode((string) file_get_contents($metCacheFile), true);

    if (is_array($cache)) {
        update_option(CALCDOC_METRIKA_CACHE, $cache, false);
        echo 'Кэш Метрики: перенесён (отчётов ', count((array) ($cache['items'] ?? array())), ')', PHP_EOL;
    }
}

/* ── 7. OAuth Яндекса ── */
if ($pdo !== null) {
    $params = array();

    foreach ($pdo->query('SELECT param_name, param_value FROM seo_settings')->fetchAll() as $row) {
        $params[(string) $row['param_name']] = (string) $row['param_value'];
    }

    $ya = calcdoc_yandex_settings();

    $clientFile = trim((string) ($params['ya_client_file'] ?? ''));
    $client     = array();

    if ($clientFile !== '' && is_file(CDF2_MIRROR . 'content\\seo\\' . $clientFile)) {
        $decoded = json_decode((string) file_get_contents(CDF2_MIRROR . 'content\\seo\\' . $clientFile), true);
        $client  = is_array($decoded) ? $decoded : array();
    }

    if ($ya['client_id'] === '' && isset($client['client_id'])) {
        calcdoc_yandex_set('client_id', (string) $client['client_id']);
    }

    if ($ya['client_secret'] === '' && isset($client['client_secret'])) {
        calcdoc_yandex_set('client_secret', (string) $client['client_secret']);
    }

    if ($ya['refresh_token'] === '' && ($params['ya_refresh_token'] ?? '') !== '') {
        calcdoc_yandex_set('refresh_token', (string) $params['ya_refresh_token']);
    }

    if ((int) $ya['token_exp'] === 0 && (int) ($params['ya_token_exp'] ?? 0) > 0) {
        calcdoc_yandex_set('token_exp', (int) $params['ya_token_exp']);
    }

    if ((string) $ya['access_token'] === '' && ($params['ya_access_token'] ?? '') !== '') {
        calcdoc_yandex_set('access_token', (string) $params['ya_access_token']);
    }

    if ((string) $ya['host_id'] === '' && ($params['ya_host_id'] ?? '') !== '') {
        calcdoc_yandex_set('host_id', (string) $params['ya_host_id']);
    }

    $ya = calcdoc_yandex_settings();
    echo 'Яндекс OAuth: ', calcdoc_yandex_connected() ? 'подключён' : 'не подключён',
        ', host_id ', ($ya['host_id'] !== '' ? (string) $ya['host_id'] : '—'), PHP_EOL;
}

/* ── 8. popular.json ── */
$popular = calcdoc_popular_build();
echo 'Популярное: ', $popular['ok'] ? 'собрано' : 'ошибка', ', страниц ', (int) $popular['count'],
    ', дней ', (int) $popular['days'], PHP_EOL;

/* ── 9. Сводка ── */
$bounds = calcdoc_stats_bounds();
$totals = calcdoc_stats_totals();
echo 'В WordPress: дней ', (int) $bounds['days'], ' (', $bounds['from'], '..', $bounds['to'], '), visits_total ',
    (int) $totals['visits'], ', hits_total ', (int) $totals['hits'], PHP_EOL;
echo 'Запросов Яндекса в базе: ', (int) $wpdb->get_var(
    $wpdb->prepare("SELECT COUNT(*) FROM {$qTable} WHERE engine = %s", 'yandex')
), PHP_EOL;

