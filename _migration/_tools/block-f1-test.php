<?php
/**
 * _migration/_tools/block-f1-test.php — проверка блока F1 (SEO-центр, GSC, Скорость).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-f1-test.php
 *
 * Что проверяем:
 *   1) база и функции: версия схемы, шесть таблиц, ключевые функции, DOM/mb;
 *   2) разбор адресов и список страниц: нормализация, состав, уникальность;
 *   3) анализ страницы: хорошая/плохая разметка, canonical, ключ из H1
 *      и ручной ключ, стоп-слова, плотность, <noscript> не считается;
 *   4) скан: сводка, состояние, поиск страницы;
 *   5) GSC: дни, метрики, топ запросов, график, страницы, рост, аномалии;
 *   6) Скорость: список, последние замеры, сводка, добавление/скрытие/удаление;
 *   7) cron и REST: оба события, маршруты, отказ по чужому токену;
 *   8) экраны админки: меню, обработчики, рендер без исключений, секретов нет;
 *   9) помощники импортёра block-f1-import.php (маска секрета).
 *
 * Сеть не трогается (скан не запускается). Опция ключей страниц
 * сохраняется и возвращается. Тестовая страница PSI удаляется в конце.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Счётчики проверок. */
$GLOBALS['cdf_ok']   = 0;
$GLOBALS['cdf_fail'] = 0;

/** Печать проверки. */
function cdf_check(string $label, bool $ok, string $extra = ''): void
{
    if ($ok) {
        $GLOBALS['cdf_ok']++;
    } else {
        $GLOBALS['cdf_fail']++;
    }

    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

/* ── 1. База и функции ── */
echo PHP_EOL . '1. база и функции' . PHP_EOL;

global $wpdb;

cdf_check('схема БД — версия 6', (int) get_option('calcdoc_core_db_version') === 6, (string) get_option('calcdoc_core_db_version'));

foreach (array('seo_scan', 'gsc_daily', 'gsc_queries', 'gsc_log', 'psi_pages', 'psi_results') as $cdf_table) {
    $cdf_name = calcdoc_core_table($cdf_table);
    cdf_check('таблица ' . $cdf_table . ' есть', (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cdf_name)));
}

foreach (array(
    'calcdoc_seo_analyze', 'calcdoc_seo_scan', 'calcdoc_seo_urls',
    'calcdoc_gsc_metrics', 'calcdoc_gsc_growth', 'calcdoc_psi_summary', 'calcdoc_psi_run_page',
) as $cdf_fn) {
    cdf_check('функция ' . $cdf_fn, function_exists($cdf_fn));
}

cdf_check('DOMDocument доступен', class_exists('DOMDocument'));
cdf_check('mbstring доступен', function_exists('mb_strlen'));

/* ── 2. Адреса и список страниц ── */
echo PHP_EOL . '2. адреса и список страниц' . PHP_EOL;

$cdf_rel = array(
    'https://calc-doc.ru/vklady/'                => '/vklady/',
    'https://calc-doc.ru/glossary/x.html?utm=1'  => '/glossary/x.html',
    home_url('/ipoteka/')                        => '/ipoteka/',
    '/kredit/'                                   => '/kredit/',
);

foreach ($cdf_rel as $in => $want) {
    cdf_check('calcdoc_seo_rel(' . $in . ')', calcdoc_seo_rel((string) $in) === $want, calcdoc_seo_rel((string) $in));
}

cdf_check('пустой адрес → /', calcdoc_seo_rel('') === '/');

$cdf_urls = calcdoc_seo_urls();

cdf_check('страниц в списке больше 100', count($cdf_urls) >= 100, (string) count($cdf_urls));
cdf_check('главная в списке', isset($cdf_urls['/']));
cdf_check('все ключи — пути от /', count(array_filter(array_keys($cdf_urls), static function ($rel) {
    return $rel === '/' || (isset($rel[0]) && $rel[0] === '/' && strpos($rel, 'http') === false);
})) === count($cdf_urls));
cdf_check('адреса уникальны', count($cdf_urls) === count(array_unique(array_values($cdf_urls))));
cdf_check('есть страница глоссария', (bool) preg_grep('#^/glossary/#', array_keys($cdf_urls)));
cdf_check('есть инструмент', (bool) preg_grep('#^/(generators|tools|calculators)/#', array_keys($cdf_urls)));

$cdf_last = calcdoc_seo_lastmods($cdf_urls);
cdf_check('даты изменения собраны', is_array($cdf_last) && count($cdf_last) > 0, (string) count($cdf_last));
cdf_check('у главной есть дата', !empty($cdf_last['/']), (string) ($cdf_last['/'] ?? 'нет'));
cdf_check('даты в формате Y-m-d', (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($cdf_last['/'] ?? '')));


/* ── 3. Анализ страницы ── */
echo PHP_EOL . '3. анализ страницы' . PHP_EOL;

$cdf_desc = 'Калькулятор вкладов онлайн — точный расчёт процентов по вкладу с капитализацией и пополнениями.'
    . ' Без регистрации, бесплатно. Результат сразу на экране.';
$cdf_words = array();

for ($i = 0; $i < 500; $i++) {
    $cdf_words[] = ($i % 200 === 0) ? 'калькулятор' : (($i % 200 === 1) ? 'вкладов' : 'слово');
}

$cdf_paras = array_chunk($cdf_words, 55);
$cdf_body  = '';

foreach ($cdf_paras as $chunk) {
    $cdf_body .= '<p>' . implode(' ', $chunk) . '.</p>';
}

$cdf_good = '<html><head><title>Калькулятор вкладов онлайн — расчёт процентов по вкладу</title>'
    . '<meta name="description" content="' . $cdf_desc . '">'
    . '<link rel="canonical" href="' . home_url('/test-seo/') . '"></head><body>'
    . '<nav><a href="/nav1/">Меню</a></nav>'
    . '<main><h1>Калькулятор вкладов</h1>'
    . '<p>Калькулятор вкладов считает доход по вкладу за минуту.</p>'
    . '<h2>Как считать</h2><h2>Пример</h2>'
    . $cdf_body
    . '<ul><li>ставка</li><li>срок</li></ul>'
    . '<a href="/vklady/">Вклады</a><a href="/ipoteka/">Ипотека</a>'
    . '<img src="/a.png" alt="Схема">'
    . '<noscript><div><a href="/counter/">Счётчик</a></div></noscript>'
    . '</main></body></html>';

$cdf_row = calcdoc_seo_analyze('/test-seo/', $cdf_good, array(
    'keywords' => array('/test-seo/' => 'калькулятор вкладов'),
    'lastmod'  => current_time('Y-m-d'),
    'url'      => home_url('/test-seo/'),
));

cdf_check('хорошая страница: балл ≥ 90', $cdf_row['score'] >= 90, (string) $cdf_row['score']);
cdf_check('хорошая страница: тон ok', $cdf_row['tone'] === 'ok', (string) $cdf_row['tone']);
cdf_check('canonical совпал', $cdf_row['canonical_ok'] === true, (string) $cdf_row['canonical']);
cdf_check('ручной ключ использован', $cdf_row['keyword'] === 'калькулятор вкладов' && $cdf_row['own_keyword'] === true);
cdf_check('title 45–60', mb_strlen($cdf_row['title']) >= 45 && mb_strlen($cdf_row['title']) <= 60, (string) mb_strlen($cdf_row['title']));
cdf_check('description 140–160', mb_strlen($cdf_row['description']) >= 140 && mb_strlen($cdf_row['description']) <= 160, (string) mb_strlen($cdf_row['description']));
cdf_check('слов ≥ 500', $cdf_row['words'] >= 500, (string) $cdf_row['words']);
cdf_check('внутренних ссылок 2, счётчик в noscript не учтён', $cdf_row['links'] === 2, (string) $cdf_row['links']);
cdf_check('картинка с alt', $cdf_row['imgs'] === 1 && $cdf_row['imgs_no_alt'] === 0);
cdf_check('абзацы и списки в норме', $cdf_row['para_max'] <= 700 && $cdf_row['lists'] >= 1);
cdf_check('плотность 0.5–2.5 %', $cdf_row['density'] >= 0.5 && $cdf_row['density'] <= 2.5, (string) $cdf_row['density']);
cdf_check('свежесть 0 дней', $cdf_row['lastmod_days'] === 0, (string) $cdf_row['lastmod_days']);
cdf_check('14 критериев', count($cdf_row['checks']) === 14, (string) count($cdf_row['checks']));

$cdf_bad = calcdoc_seo_analyze('/bad/', '<html><head></head><body><p>текст</p></body></html>', array());

cdf_check('плохая страница: балл < 60', $cdf_bad['score'] < 60, (string) $cdf_bad['score']);
cdf_check('плохая страница: тон err', $cdf_bad['tone'] === 'err', (string) $cdf_bad['tone']);
cdf_check('проблемы перечислены', count($cdf_bad['problems']) >= 8, (string) count($cdf_bad['problems']));
cdf_check('canonical нет — не ok', $cdf_bad['canonical_ok'] === false);
cdf_check('ключ не понятен без H1', $cdf_bad['keyword'] === '');
cdf_check('нет даты → in_sitemap false', $cdf_bad['in_sitemap'] === false);

cdf_check('ключ из H1 без стоп-слов', calcdoc_seo_keyword_from('Калькулятор вкладов онлайн') !== ''
    && mb_stripos(calcdoc_seo_keyword_from('Калькулятор вкладов онлайн'), 'онлайн') === false);
cdf_check('ручной ключ важнее H1', calcdoc_seo_keyword('/x/', 'Калькулятор вкладов', array('/x/' => 'ипотека')) === 'ипотека');
cdf_check('основа слова: калькулятор/калькуляторы', calcdoc_seo_has_key('Калькуляторы вкладов', 'калькулятор вкладов'));
cdf_check('плотность положительная', calcdoc_seo_density(str_repeat('калькулятор вкладов ', 5), 'калькулятор вкладов') > 0);

/* ── 4. Скан ── */
echo PHP_EOL . '4. скан' . PHP_EOL;

$cdf_scan = calcdoc_seo_scan_get();

cdf_check('скан сохранён', is_array($cdf_scan) && count((array) ($cdf_scan['pages'] ?? array())) > 0);
cdf_check('сводка: просканировано > 0', (int) ($cdf_scan['summary']['scanned'] ?? 0) > 0, (string) ($cdf_scan['summary']['scanned'] ?? 'нет'));
cdf_check('сводка: ok+warn+err+служебные = scanned',
    (int) ($cdf_scan['summary']['ok'] ?? 0) + (int) ($cdf_scan['summary']['warn'] ?? 0)
    + (int) ($cdf_scan['summary']['err'] ?? 0) + (int) ($cdf_scan['summary']['service'] ?? 0)
    === (int) ($cdf_scan['summary']['scanned'] ?? -1));
cdf_check('состояние: время есть', (string) calcdoc_seo_scan_state()['at'] !== '');
cdf_check('поиск страницы /privacy/', calcdoc_seo_scan_find($cdf_scan, '/privacy/') !== array());
cdf_check('худшие страницы не пусты', count(calcdoc_seo_scan_worst($cdf_scan, 3)) > 0);


/* ── 5. GSC ── */
echo PHP_EOL . '5. GSC-дашборд' . PHP_EOL;

$cdf_days = calcdoc_gsc_days_count();

cdf_check('дни с данными есть', $cdf_days > 0, (string) $cdf_days);
cdf_check('последний день похож на дату', (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', calcdoc_gsc_latest_day()), calcdoc_gsc_latest_day());

$cdf_dates = calcdoc_gsc_latest_dates(7);

cdf_check('7 последних дат', count($cdf_dates) === min(7, $cdf_days), (string) count($cdf_dates));
cdf_check('даты новые первыми', count($cdf_dates) < 2 || $cdf_dates[0] >= $cdf_dates[1]);

$cdf_m = calcdoc_gsc_metrics($cdf_dates);

cdf_check('клики за неделю не отрицательны', $cdf_m['clicks'] >= 0, (string) $cdf_m['clicks']);
cdf_check('показы за неделю > 0', $cdf_m['impressions'] > 0, (string) $cdf_m['impressions']);
cdf_check('CTR в долях 0–1', $cdf_m['ctr'] >= 0 && $cdf_m['ctr'] <= 1, (string) $cdf_m['ctr']);
cdf_check('средняя позиция > 0', $cdf_m['avg_position'] > 0, (string) $cdf_m['avg_position']);
cdf_check('пустой период → нули', calcdoc_gsc_metrics(array())['clicks'] === 0);

$cdf_top = calcdoc_gsc_top_queries(20, 90);

cdf_check('топ запросов не пуст', count($cdf_top) > 0, (string) count($cdf_top));
cdf_check('топ отсортирован по кликам', count($cdf_top) < 2 || (int) $cdf_top[0]['clicks'] >= (int) $cdf_top[1]['clicks']);
cdf_check('у запроса есть страница', isset($cdf_top[0]['page_url']) && (string) $cdf_top[0]['page_url'] !== '');

$cdf_series = calcdoc_gsc_series(90);

cdf_check('график: точки есть', count($cdf_series) > 0, (string) count($cdf_series));
cdf_check('график: по возрастанию даты', count($cdf_series) < 2 || $cdf_series[0]['day'] <= $cdf_series[count($cdf_series) - 1]['day']);

$cdf_pages = calcdoc_gsc_pages($cdf_dates, 15);

cdf_check('страницы за 7 дней есть', count($cdf_pages) > 0, (string) count($cdf_pages));
cdf_check('страница начинается с домена', strpos((string) $cdf_pages[0]['page_url'], 'http') === 0);
cdf_check('нет дат → нет страниц', calcdoc_gsc_pages(array()) === array());

$cdf_growth = calcdoc_gsc_growth(7, 10);

cdf_check('рост: обе группы — массивы', is_array($cdf_growth['gainers']) && is_array($cdf_growth['losers']));
cdf_check('рост: дельта > 0 у роста', count($cdf_growth['gainers']) === 0 || (int) $cdf_growth['gainers'][0]['delta'] > 0);
cdf_check('рост: дельта < 0 у падения', count($cdf_growth['losers']) === 0 || (int) $cdf_growth['losers'][0]['delta'] < 0);

$cdf_alerts = calcdoc_gsc_alerts();

cdf_check('аномалии — массив', is_array($cdf_alerts));
cdf_check('у аномалии есть тип и текст', count($cdf_alerts) === 0 || (isset($cdf_alerts[0]['type'], $cdf_alerts[0]['text'])));

cdf_check('ключ GSC сохранён', calcdoc_gsc_key() !== null);
cdf_check('сайт GSC выбран', calcdoc_gsc_setting('site') !== '', calcdoc_gsc_setting('site'));

/* ── 6. Скорость (PageSpeed) ── */
echo PHP_EOL . '6. Скорость' . PHP_EOL;

$cdf_psi_pages = calcdoc_psi_pages();

cdf_check('страницы замеров есть', count($cdf_psi_pages) > 0, (string) count($cdf_psi_pages));
cdf_check('ключ PSI сохранён', calcdoc_psi_key() !== '');

$cdf_psi_sum = calcdoc_psi_summary();

cdf_check('сводка: измерено > 0', $cdf_psi_sum['measured'] > 0, (string) $cdf_psi_sum['measured']);
cdf_check('сводка: группы сходятся', $cdf_psi_sum['ge95'] + $cdf_psi_sum['p90'] + $cdf_psi_sum['lt90'] === $cdf_psi_sum['measured']);

$cdf_psi_latest = calcdoc_psi_latest();

cdf_check('последние замеры — по странице', count($cdf_psi_latest) === count($cdf_psi_pages));

$cdf_psi_measured = null;
foreach ($cdf_psi_latest as $cdf_page) {
    if (isset($cdf_page['score'])) {
        $cdf_psi_measured = $cdf_page;
        break;
    }
}

cdf_check('есть страница с баллом', is_array($cdf_psi_measured), (string) ($cdf_psi_measured['score'] ?? 'нет'));
cdf_check('история замеров не пуста', is_array($cdf_psi_measured)
    && count(calcdoc_psi_series((int) $cdf_psi_measured['id'])) > 0);

$cdf_tmp_url = home_url('/f1-test-speed/');
calcdoc_psi_add_page($cdf_tmp_url, 'Тестовая страница F1');
$cdf_tmp = null;

foreach (calcdoc_psi_pages() as $cdf_page) {
    if ($cdf_page['url'] === $cdf_tmp_url) {
        $cdf_tmp = $cdf_page;
    }
}

cdf_check('страница добавлена', is_array($cdf_tmp));

if (is_array($cdf_tmp)) {
    calcdoc_psi_set_active((int) $cdf_tmp['id'], false);
    $cdf_off = null;

    foreach (calcdoc_psi_pages() as $cdf_page) {
        if ((int) $cdf_page['id'] === (int) $cdf_tmp['id']) {
            $cdf_off = $cdf_page;
        }
    }

    cdf_check('страница выключена', is_array($cdf_off) && (int) $cdf_off['active'] === 0);

    calcdoc_psi_delete_page((int) $cdf_tmp['id']);

    $cdf_gone = true;

    foreach (calcdoc_psi_pages() as $cdf_page) {
        if ((int) $cdf_page['id'] === (int) $cdf_tmp['id']) {
            $cdf_gone = false;
        }
    }

    cdf_check('страница удалена', $cdf_gone);
}

/* ── 7. Cron и REST ── */
echo PHP_EOL . '7. cron и REST' . PHP_EOL;

$cdf_gsc_next = (int) wp_next_scheduled('calcdoc_gsc_cron');
$cdf_psi_next = (int) wp_next_scheduled('calcdoc_psi_cron');

cdf_check('сбор GSC запланирован', $cdf_gsc_next > time(), date('d.m.Y H:i', $cdf_gsc_next));
cdf_check('замеры PSI запланированы', $cdf_psi_next > time(), date('d.m.Y H:i', $cdf_psi_next));

$cdf_routes = rest_get_server()->get_routes();

cdf_check('маршрут /calcdoc/v1/cron/gsc', isset($cdf_routes['/calcdoc/v1/cron/gsc']));
cdf_check('маршрут /calcdoc/v1/cron/psi', isset($cdf_routes['/calcdoc/v1/cron/psi']));

$cdf_token = calcdoc_gsc_token();
cdf_check('токен GSC выдан', $cdf_token !== '' && strlen($cdf_token) >= 32, (string) strlen($cdf_token));

$cdf_req = new WP_REST_Request('GET', '/calcdoc/v1/cron/gsc');
$cdf_req->set_query_params(array('token' => 'чужой-токен'));
$cdf_res = rest_do_request($cdf_req);
cdf_check('чужой токен → 404 (точка скрыта)', $cdf_res->get_status() === 404, (string) $cdf_res->get_status());

$cdf_req2 = new WP_REST_Request('GET', '/calcdoc/v1/cron/psi');
$cdf_req2->set_query_params(array('token' => 'чужой-токен'));
cdf_check('PSI: чужой токен → 404', rest_do_request($cdf_req2)->get_status() === 404);

/* ── 8. Экраны админки ── */
echo PHP_EOL . '8. экраны админки' . PHP_EOL;

wp_set_current_user(1);
require_once CALCDOC_CORE_DIR . '/inc/admin-seo.php';

cdf_check('меню зарегистрировано', has_action('admin_menu', 'calcdoc_seo_admin_menu') !== false);

$cdf_actions = array(
    'calcdoc_seo_scan', 'calcdoc_seo_keyword', 'calcdoc_gsc_key', 'calcdoc_gsc_test',
    'calcdoc_gsc_site', 'calcdoc_gsc_delete', 'calcdoc_gsc_regen', 'calcdoc_gsc_refresh',
    'calcdoc_psi_key', 'calcdoc_psi_page', 'calcdoc_psi_toggle', 'calcdoc_psi_delete',
    'calcdoc_psi_run',
);
$cdf_missing = array();

foreach ($cdf_actions as $cdf_action) {
    if (!has_action('admin_post_' . $cdf_action)) {
        $cdf_missing[] = $cdf_action;
    }
}

cdf_check('13 обработчиков admin-post', count($cdf_missing) === 0, implode(', ', $cdf_missing));

$cdf_screens = array(
    'SEO-центр'          => 'calcdoc_screen_seo_center',
    'GSC-дашборд'        => 'calcdoc_screen_gsc',
    'Скорость'           => 'calcdoc_screen_speed',
    'Настройка GSC'      => 'calcdoc_screen_gsc_setup',
);
$cdf_html = array();

foreach ($cdf_screens as $cdf_label => $cdf_fn) {
    try {
        ob_start();
        $cdf_fn();
        $cdf_html[$cdf_label] = (string) ob_get_clean();
        cdf_check('экран «' . $cdf_label . '» рисуется', strlen($cdf_html[$cdf_label]) > 500
            && strpos($cdf_html[$cdf_label], 'class="wrap"') !== false, strlen($cdf_html[$cdf_label]) . ' байт');
    } catch (Throwable $cdf_e) {
        ob_end_clean();
        cdf_check('экран «' . $cdf_label . '» рисуется', false, $cdf_e->getMessage());
    }
}

cdf_check('на экранах нет закрытого ключа', implode('', $cdf_html) === '' || (
    strpos(implode('', $cdf_html), 'PRIVATE KEY') === false
    && strpos(implode('', $cdf_html), 'private_key') === false
));

cdf_check('SEO-центр показывает страницы', strpos($cdf_html['SEO-центр'] ?? '', '/privacy/') !== false);
cdf_check('GSC-дашборд показывает запросы', strpos($cdf_html['GSC-дашборд'] ?? '', '<table') !== false);
cdf_check('Скорость показывает замеры', strpos($cdf_html['Скорость'] ?? '', 'PageSpeed') !== false);

/* ── 9. Помощники импортёра ── */
echo PHP_EOL . '9. помощники block-f1-import.php' . PHP_EOL;

define('CDF1_LIB_ONLY', true);
require_once 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\_tools\\block-f1-import.php';

cdf_check('cdf1_mask объявлена', function_exists('cdf1_mask'));
cdf_check('cdf1_pdo объявлена', function_exists('cdf1_pdo'));
cdf_check('пустой секрет → (пусто)', cdf1_mask('') === '(пусто)');
cdf_check('короткий секрет не раскрыт', cdf1_mask('abc') === 'ab…', cdf1_mask('abc'));
cdf_check('длинный секрет замаскирован', cdf1_mask('AIzaSyABCDEFGHIJKLMNOP') === 'AIzaSy…MNOP', cdf1_mask('AIzaSyABCDEFGHIJKLMNOP'));

$cdf_pdo = cdf1_pdo('C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup'
    . '\\prod-2026-10-27\\public_html\\content\\seo\\gsc.sqlite');

cdf_check('SQLite старой панели читается', $cdf_pdo instanceof PDO);
cdf_check('нет файла → null', cdf1_pdo('C:\\нет-такого.sqlite') === null);

if ($cdf_pdo instanceof PDO) {
    $cdf_old = (int) $cdf_pdo->query('SELECT COUNT(*) FROM seo_daily_stats')->fetchColumn();
    cdf_check('старые дни на месте', $cdf_old > 0, (string) $cdf_old);
}

/* ── Итог ── */
echo PHP_EOL . 'ИТОГО: ' . $GLOBALS['cdf_ok'] . ' OK / ' . $GLOBALS['cdf_fail'] . ' FAIL' . PHP_EOL;
echo 'после теста: страниц PSI ' . count(calcdoc_psi_pages()) . ', ключей ' . count(calcdoc_seo_keywords()) . PHP_EOL;

