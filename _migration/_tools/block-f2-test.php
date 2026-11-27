<?php
/**
 * block-f2-test.php — проверки БЛОКА F2 (аналитика, проверка сайта, популярное).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-f2-test.php
 *
 * Тест не трогает реальные сутки: запись проверяется на 2099-01-01,
 * после проверки строка и итоги восстанавливаются.
 */

if (!defined('ABSPATH')) {
    exit;
}

global $wpdb;

$GLOBALS['f2_ok'] = 0;
$GLOBALS['f2_fail'] = 0;

function f2_ok(bool $cond, string $label, string $detail = ''): void
{
    if ($cond) {
        $GLOBALS['f2_ok']++;
        echo 'OK   ', $label, PHP_EOL;
    } else {
        $GLOBALS['f2_fail']++;
        echo 'FAIL ', $label, ($detail !== '' ? ' — ' . $detail : ''), PHP_EOL;
    }
}

echo '=== F2: файлы и функции ===', PHP_EOL;

$core = CALCDOC_CORE_DIR;

foreach (array('inc/stats.php', 'inc/popular.php', 'inc/metrika.php', 'inc/yandex.php', 'inc/health.php', 'inc/admin-analytics.php') as $file) {
    f2_ok(is_file($core . '/' . $file), 'файл ' . $file);
}

foreach (array(
    'calcdoc_stats_record', 'calcdoc_stats_period', 'calcdoc_stats_payload', 'calcdoc_stats_tools_count',
    'calcdoc_popular_build', 'calcdoc_popular_data', 'calcdoc_metrika_period', 'calcdoc_metrika_all_time',
    'calcdoc_yandex_run', 'calcdoc_health_summary', 'calcdoc_health_links',
) as $fn) {
    f2_ok(function_exists($fn), 'функция ' . $fn);
}

$bridge = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\wp-root\\api\\stats.php';
$bridgeCode = is_file($bridge) ? (string) file_get_contents($bridge) : '';
f2_ok(strpos($bridgeCode, 'wp-load.php') !== false, 'мостик загружает WordPress');
f2_ok(strpos($bridgeCode, 'calcdoc_stats_http_payload') !== false, 'мостик зовёт счётчик плагина');
f2_ok(strpos($bridgeCode, '$DIR') === false && strpos($bridgeCode, 'file_get_contents') === false, 'мостик не читает старые файлы');

echo '=== F2: схема БД ===', PHP_EOL;

f2_ok((string) get_option('calcdoc_core_db_version') === '6', 'версия схемы 6', (string) get_option('calcdoc_core_db_version'));
f2_ok(defined('CALCDOC_CORE_DB_VERSION') && CALCDOC_CORE_DB_VERSION === '6', 'константа схемы 6');

foreach (array('stats_daily', 'stats_known', 'stats_totals') as $table) {
    $name = calcdoc_core_table($table);
    f2_ok((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)), 'таблица ' . $name);
}

$cols = $wpdb->get_col('SHOW COLUMNS FROM ' . calcdoc_core_table('stats_daily'));
foreach (array('day', 'hits', 'visitors', 'pages', 'sources', 'devices', 'refs', 'newcomers', 'returning') as $col) {
    f2_ok(in_array($col, (array) $cols, true), 'колонка stats_daily.' . $col);
}

$totRows = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . calcdoc_core_table('stats_totals'));
f2_ok($totRows === 1, 'в stats_totals ровно одна строка', (string) $totRows);

echo '=== F2: импорт старых данных ===', PHP_EOL;

$bounds = calcdoc_stats_bounds();
$totals = calcdoc_stats_totals();
$period = calcdoc_stats_period(60);

f2_ok($bounds['days'] >= 40, 'дней в базе не меньше 40', (string) $bounds['days']);
f2_ok($bounds['from'] === '2026-09-15', 'первая дата 2026-09-15', $bounds['from']);
f2_ok($totals['hits'] >= 1439, 'hits_total не меньше 1439', (string) $totals['hits']);
f2_ok($totals['visits'] >= 283, 'visits_total не меньше 283', (string) $totals['visits']);
f2_ok($period['hits'] >= 1439, 'за 60 дней не меньше 1439 просмотров', (string) $period['hits']);
f2_ok($period['visits'] >= 283, 'за 60 дней не меньше 283 посетителей', (string) $period['visits']);
f2_ok(count((array) $period['pages']) >= 80, 'страниц в счётчике не меньше 80', (string) count((array) $period['pages']));
f2_ok(isset($period['pages']['/']), 'в топе есть главная');

$yaCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . calcdoc_core_table('gsc_queries') . " WHERE engine = 'yandex'");
f2_ok($yaCount >= 40, 'запросов Яндекса не меньше 40', (string) $yaCount);

$knownCount = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . calcdoc_core_table('stats_known'));
f2_ok($knownCount >= 190, 'реестр посетителей не меньше 190', (string) $knownCount);

$state = get_option(CALCDOC_STATS_KNOWN_STATE, array());
f2_ok(is_array($state) && preg_match('/^\d{4}-\d{2}$/', (string) ($state['month'] ?? '')) === 1, 'соль месяца сохранена');
f2_ok(strlen((string) ($state['salt'] ?? '')) >= 8, 'соль месяца не короче 8 знаков');

echo '=== F2: протокол счётчика ===', PHP_EOL;

f2_ok(calcdoc_stats_page_path('/calculators/finance/deposit/', '', '') === '/calculators/finance/deposit/', 'явный путь сохраняется');
f2_ok(calcdoc_stats_page_path('/blog/index.html', '', '') === '/blog/', 'index.html срезается');
f2_ok(calcdoc_stats_page_path('/api/stats.php', '', '') === '', 'служебный /api/ не пишется');
f2_ok(calcdoc_stats_page_path('/wp-admin/', '', '') === '', '/wp-admin/ не пишется');
f2_ok(calcdoc_stats_page_path('', 'https://calc-doc.ru/about/', 'calc-doc.ru') === '/about/', 'Referer своего сайта даёт путь');
f2_ok(calcdoc_stats_page_path('', 'https://yandex.ru/search/?q=x', 'calc-doc.ru') === '', 'чужой Referer путь не даёт');
f2_ok(calcdoc_stats_page_path('//evil.example/', '', '') === '', 'двойной слэш отклоняется');

f2_ok(calcdoc_stats_source('', 'calc-doc.ru') === 'direct', 'пустой источник = direct');
f2_ok(calcdoc_stats_source('calc-doc.ru', 'calc-doc.ru') === 'internal', 'свой домен = internal');
f2_ok(calcdoc_stats_source('yandex.ru', 'calc-doc.ru') === 'search', 'yandex.ru = search');
f2_ok(calcdoc_stats_source('vk.com', 'calc-doc.ru') === 'social', 'vk.com = social');
f2_ok(calcdoc_stats_source('example.com', 'calc-doc.ru') === 'other', 'чужой сайт = other');

f2_ok(calcdoc_stats_device('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)') === 'mobile', 'iPhone = mobile');
f2_ok(calcdoc_stats_device('Mozilla/5.0 (iPad; CPU OS 17_0)') === 'tablet', 'iPad = tablet');
f2_ok(calcdoc_stats_device('Mozilla/5.0 (Windows NT 10.0; Win64; x64)') === 'desktop', 'Windows = desktop');

f2_ok(calcdoc_stats_is_bot('Googlebot/2.1') === true, 'Googlebot — робот');
f2_ok(calcdoc_stats_is_bot('Mozilla/5.0 (Windows NT 10.0)') === false, 'браузер — не робот');
f2_ok(calcdoc_stats_is_bot('') === true, 'пустой UA — робот');

f2_ok(calcdoc_stats_tools_count() >= 33, 'инструментов не меньше 33', (string) calcdoc_stats_tools_count());
f2_ok(calcdoc_stats_period(7)['days'] === 7, 'период 7 дней = 7 точек');
f2_ok(count(calcdoc_stats_period(7)['series']) === 7, 'серия 7 дней ровная');
f2_ok(calcdoc_stats_percent(1, 4) === 25.0, 'процент 1/4 = 25');
f2_ok(calcdoc_stats_percent(1, 0) === 0.0, 'процент при нуле = 0');
f2_ok(calcdoc_stats_source_title('search') === 'Из поиска', 'подпись источника search');
f2_ok(calcdoc_stats_device_title('mobile') === 'Телефоны', 'подпись устройства mobile');

$payload = calcdoc_stats_payload(calcdoc_stats_day_get(calcdoc_stats_today()), calcdoc_stats_today(), false);
foreach (array('ok', 'date', 'visits', 'users', 'hits', 'tools', 'visits_total', 'hits_total', 'users_all_time', 'recorded', 'sources', 'devices', 'newcomers', 'returning') as $key) {
    f2_ok(array_key_exists($key, $payload), 'в ответе поле ' . $key);
}
f2_ok($payload['ok'] === true && $payload['recorded'] === 0, 'peek не записывает визит');
f2_ok($payload['tools'] === calcdoc_stats_tools_count(), 'в ответе число инструментов');
f2_ok($payload['users_all_time'] === null || is_int($payload['users_all_time']), 'users_all_time — число или null');

$testDay = '2099-01-01';
$beforeTotals = calcdoc_stats_totals();
$wpdb->delete(calcdoc_core_table('stats_daily'), array('day' => $testDay), array('%s'));
delete_option('calcdoc_stats_salt_' . $testDay);

$_GET = array('p' => '/calculators/finance/deposit/');
$serverA = array('REMOTE_ADDR' => '203.0.113.5', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'HTTP_REFERER' => 'https://yandex.ru/search/?q=вклад', 'HTTP_HOST' => 'calc-doc.ru');
$r1 = calcdoc_stats_record(true, $testDay, $serverA);
f2_ok($r1['recorded'] === 1, 'первый визит записан');
f2_ok($r1['hits'] === 1 && $r1['visits'] === 1, 'после первого визита hits=1, visits=1');
f2_ok(($r1['sources']['search'] ?? 0) === 1, 'источник search записан');
f2_ok(($r1['devices']['desktop'] ?? 0) === 1, 'устройство desktop записано');
f2_ok(($r1['sources'] ?? array()) === array('search' => 1), 'карта источников ровно одна');
f2_ok(($r1['newcomers'] + $r1['returning']) === 1, 'первый визит учтён как новый или вернувшийся');

$r2 = calcdoc_stats_record(true, $testDay, $serverA);
f2_ok($r2['hits'] === 2 && $r2['visits'] === 1, 'повторный визит: hits=2, visits=1');
f2_ok($r2['newcomers'] === $r1['newcomers'] && $r2['returning'] === $r1['returning'], 'повторный визит не меняет новые/вернувшиеся');

$serverB = $serverA;
$serverB['REMOTE_ADDR'] = '203.0.113.9';
$r3 = calcdoc_stats_record(true, $testDay, $serverB);
f2_ok($r3['hits'] === 3 && $r3['visits'] === 2, 'другой IP: hits=3, visits=2');

$serverBot = $serverA;
$serverBot['HTTP_USER_AGENT'] = 'Googlebot/2.1';
$r4 = calcdoc_stats_record(true, $testDay, $serverBot);
f2_ok($r4['recorded'] === 0 && $r4['hits'] === 3, 'робот не записан');

$day = calcdoc_stats_day_get($testDay);
f2_ok(($day['pages']['/calculators/finance/deposit/'] ?? 0) === 3, 'страница записана 3 раза');
f2_ok($day['hits'] === 3 && count($day['visitors']) === 2, 'сутки в БД совпадают с ответом');

$afterTotals = calcdoc_stats_totals();
f2_ok($afterTotals['hits'] === $beforeTotals['hits'] + 3, 'итоги: +3 просмотра', (string) $afterTotals['hits']);
f2_ok($afterTotals['visits'] === $beforeTotals['visits'] + 2, 'итоги: +2 посетителя', (string) $afterTotals['visits']);

/* Уборка тестовых суток и восстановление итогов. */
$wpdb->delete(calcdoc_core_table('stats_daily'), array('day' => $testDay), array('%s'));
delete_option('calcdoc_stats_salt_' . $testDay);
$wpdb->update(calcdoc_core_table('stats_totals'), array(
    'visits' => (int) $beforeTotals['visits'],
    'hits'   => (int) $beforeTotals['hits'],
), array('id' => 1), array('%d', '%d'), array('%d'));
$_GET = array();
f2_ok(calcdoc_stats_day_get($testDay)['hits'] === 0, 'тестовые сутки удалены');
f2_ok(calcdoc_stats_totals()['hits'] === $beforeTotals['hits'], 'итоги восстановлены');


echo '=== F2: популярное ===', PHP_EOL;

$popular = calcdoc_popular_build();
f2_ok(!empty($popular['ok']), 'popular.json записан', (string) ($popular['error'] ?? ''));
f2_ok((int) $popular['count'] === 10, 'в топе 10 страниц', (string) $popular['count']);
f2_ok((int) $popular['days'] === 7, 'окно 7 дней', (string) $popular['days']);
f2_ok(is_file(calcdoc_popular_file()), 'файл popular.json существует');

$popularData = calcdoc_popular_data();
f2_ok(isset($popularData['version'], $popularData['built_at'], $popularData['top'], $popularData['days']), 'формат popular.json полный');
f2_ok(count((array) $popularData['top']) === 10, 'в файле 10 строк');
f2_ok((int) $popularData['min_hits'] > 0, 'min_hits больше нуля');
f2_ok(strpos((string) $popularData['top'][0]['page'], '/') === 0, 'адрес страницы начинается со слэша');
f2_ok((string) $popularData['top'][0]['title'] !== '', 'у первой страницы есть название');
$autoTitle = calcdoc_popular_title('/calculators/auto/');
f2_ok($autoTitle === 'Авто', 'название термина /calculators/auto/', $autoTitle);
f2_ok(calcdoc_popular_is_service('/api/stats.php') === true, '/api/ — служебный');
f2_ok(calcdoc_popular_is_service('/wp-admin/') === true, '/wp-admin/ — служебный');
f2_ok(calcdoc_popular_is_service('/calculators/') === false, '/calculators/ — не служебный');

echo '=== F2: проверка сайта ===', PHP_EOL;

$scan = calcdoc_seo_scan_get();
f2_ok(count((array) ($scan['pages'] ?? array())) === 106, 'в SEO-скане 106 страниц', (string) count((array) ($scan['pages'] ?? array())));

$health = calcdoc_health_summary($scan);
foreach (array('alt', 'desc', 'short', 'links', 'dupes', 'canonical', 'stale', 'scanned') as $key) {
    f2_ok(array_key_exists($key, $health), 'в сводке проверки поле ' . $key);
}
f2_ok($health['scanned'] === 106, 'сводка проверяет 106 страниц', (string) $health['scanned']);
f2_ok($health['canonical'] === 106, 'canonical отсутствует у 106 (известный хвост F1)', (string) $health['canonical']);
f2_ok(is_array(calcdoc_health_links($scan)), 'битые ссылки — массив');
f2_ok(is_array(calcdoc_health_alt($scan)), 'alt — массив');
f2_ok(is_array(calcdoc_health_desc($scan)['empty']), 'описания — массив');

$testScan = array('pages' => array(
    array('rel' => '/a/', 'imgs_no_alt' => 2, 'description' => '', 'dupe_title_pages' => array('/b/'), 'dupe_desc_pages' => array(), 'link_paths' => array('/no-such-page-2099/'), 'canonical_ok' => false, 'canonical' => '', 'lastmod_days' => 999, 'service' => false),
    array('rel' => '/b/', 'imgs_no_alt' => 0, 'description' => 'коротко', 'dupe_title_pages' => array('/a/'), 'dupe_desc_pages' => array(), 'link_paths' => array(), 'canonical_ok' => true, 'canonical' => '/b/', 'lastmod_days' => 1, 'service' => false),
));
f2_ok(count(calcdoc_health_alt($testScan)) === 1, 'alt: одна проблемная страница');
f2_ok(calcdoc_health_alt($testScan)[0]['count'] === 2, 'alt: две картинки');
f2_ok(count(calcdoc_health_desc($testScan)['empty']) === 1, 'описания: одна пустая');
f2_ok(count(calcdoc_health_desc($testScan)['short']) === 1, 'описания: одно короткое');
f2_ok(count(calcdoc_health_dupes($testScan)['titles']) === 2, 'дубли title: две стороны пары');
$testLinks = calcdoc_health_links($testScan);
f2_ok(count($testLinks) === 1 && $testLinks[0]['to'] === '/no-such-page-2099/', 'битая ссылка найдена');
f2_ok($testLinks[0]['count'] === 1, 'у битой ссылки один источник');
f2_ok(count(calcdoc_health_canonical($testScan)) === 1, 'canonical: одна проблема');
f2_ok(count(calcdoc_health_freshness($testScan)) === 1, 'свежесть: одна устаревшая');
f2_ok(calcdoc_health_link_rel(home_url('/about/')) === '/about/', 'внешняя ссылка своего домена нормализована');
f2_ok(calcdoc_health_link_rel('mailto:a@b.ru') === '', 'mailto не считается');


echo '=== F2: Метрика ===', PHP_EOL;

$metSettings = calcdoc_metrika_settings();
f2_ok($metSettings['token'] !== '', 'токен Метрики импортирован');
f2_ok($metSettings['counter'] === '112558731', 'номер счётчика Метрики', $metSettings['counter']);
f2_ok(calcdoc_metrika_ready(), 'Метрика готова к работе');
f2_ok(calcdoc_metrika_mask($metSettings['token']) !== $metSettings['token'], 'токен показывается маской');

$metPeriod = calcdoc_metrika_period(7);
f2_ok(!empty($metPeriod['ok']), 'Метрика отдаёт период', (string) ($metPeriod['error'] ?? ''));
f2_ok((int) $metPeriod['totals']['visits'] >= 0, 'визиты Метрики — число');
f2_ok(count((array) $metPeriod['by_day']) <= 7, 'в периоде не больше 7 дней');

$metAll = calcdoc_metrika_all_time();
f2_ok(!empty($metAll['ok']), 'Метрика отдаёт all_time', (string) ($metAll['error'] ?? ''));
f2_ok((int) $metAll['users'] >= 300, 'пользователей за всё время не меньше 300', (string) $metAll['users']);
f2_ok(calcdoc_stats_all_time_users() === (int) $metAll['users'], 'счётчик берёт users_all_time из кэша Метрики');

echo '=== F2: Яндекс и расписание ===', PHP_EOL;

$ya = calcdoc_yandex_settings();
f2_ok(calcdoc_yandex_connected(), 'Яндекс OAuth подключён');
f2_ok((string) $ya['host_id'] !== '', 'host_id Яндекса сохранён', (string) $ya['host_id']);
f2_ok(calcdoc_yandex_mask((string) $ya['refresh_token']) !== (string) $ya['refresh_token'], 'refresh-токен показывается маской');
f2_ok((int) wp_next_scheduled('calcdoc_yandex_cron') > 0, 'крон Яндекса запланирован');
$routes = rest_get_server()->get_routes();
f2_ok(isset($routes['/calcdoc/v1/cron/yandex']), 'REST-маршрут cron/yandex есть');
f2_ok(isset($routes['/calcdoc/v1/stats']), 'REST-маршрут stats есть');
f2_ok(strpos((string) $ya['last_error'], 'secret') === false, 'в last_error нет секрета');

echo '=== F2: экраны ===', PHP_EOL;

wp_set_current_user(1);
require_once CALCDOC_CORE_DIR . '/inc/admin-analytics.php';
$savedGet = $_GET;
$screenCases = array(
    'dashboard'       => array('calcdoc_screen_dashboard', array('page' => 'calcdoc-dashboard')),
    'analytics-own'   => array('calcdoc_screen_analytics', array('page' => 'calcdoc-analytics', 'tab' => 'own')),
    'analytics-metrika' => array('calcdoc_screen_analytics', array('page' => 'calcdoc-analytics', 'tab' => 'metrika')),
    'analytics-yandex' => array('calcdoc_screen_analytics', array('page' => 'calcdoc-analytics', 'tab' => 'yandex')),
    'health'          => array('calcdoc_screen_health', array('page' => 'calcdoc-health')),
    'popular'         => array('calcdoc_screen_popular', array('page' => 'calcdoc-popular')),
);

foreach ($screenCases as $name => $case) {
    $_GET = $case[1];
    ob_start();
    $error = '';

    try {
        call_user_func($case[0]);
    } catch (Throwable $e) {
        $error = $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
    }

    $html = (string) ob_get_clean();
    f2_ok($error === '', 'экран ' . $name . ' без исключения', $error);
    f2_ok(strlen($html) > 1000, 'экран ' . $name . ' отрисован', (string) strlen($html));
    f2_ok(!preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated:)/i', $html), 'экран ' . $name . ' без PHP-замечаний');
}

$_GET = $savedGet;

echo '=== F2: секреты не печатаются ===', PHP_EOL;

$_GET = array('page' => 'calcdoc-analytics', 'tab' => 'yandex');
ob_start();
calcdoc_screen_analytics();
$yaHtml = (string) ob_get_clean();
$_GET = $savedGet;

f2_ok(strpos($yaHtml, (string) $ya['refresh_token']) === false, 'refresh-токен не попал в HTML');
f2_ok(strpos($yaHtml, (string) $ya['client_secret']) === false, 'client_secret не попал в HTML');
f2_ok(strpos($yaHtml, (string) $metSettings['token']) === false, 'токен Метрики не попал в HTML');

echo '=== F2: живой фронт ===', PHP_EOL;

$api = wp_remote_get(home_url('/api/stats.php?peek=1'), array('timeout' => 20, 'redirection' => 0));
f2_ok(!is_wp_error($api), 'GET /api/stats.php отвечает');
$apiCode = is_wp_error($api) ? 0 : (int) wp_remote_retrieve_response_code($api);
$apiJson = is_wp_error($api) ? array() : json_decode((string) wp_remote_retrieve_body($api), true);
f2_ok($apiCode === 200, 'код /api/stats.php = 200', (string) $apiCode);
f2_ok(is_array($apiJson) && ($apiJson['ok'] ?? false) === true, 'ответ счётчика — ok:true');
f2_ok(is_array($apiJson) && ($apiJson['recorded'] ?? null) === 0, 'peek не записал визит');
f2_ok(is_array($apiJson) && isset($apiJson['tools'], $apiJson['visits_total'], $apiJson['hits_total']), 'в живом ответе есть tools и итоги');

$popPage = wp_remote_get(home_url('/popular/'), array('timeout' => 20));
f2_ok(!is_wp_error($popPage) && (int) wp_remote_retrieve_response_code($popPage) === 200, 'страница /popular/ открывается');
$popJson = wp_remote_get(home_url('/popular.json'), array('timeout' => 20));
f2_ok(!is_wp_error($popJson) && (int) wp_remote_retrieve_response_code($popJson) === 200, 'файл /popular.json открывается');
$popDecoded = is_wp_error($popJson) ? array() : json_decode((string) wp_remote_retrieve_body($popJson), true);
f2_ok(is_array($popDecoded) && count((array) ($popDecoded['top'] ?? array())) === 10, 'в живом popular.json 10 строк');

echo PHP_EOL, 'F2: ', $GLOBALS['f2_ok'], ' OK / ', $GLOBALS['f2_fail'], ' FAIL', PHP_EOL;

