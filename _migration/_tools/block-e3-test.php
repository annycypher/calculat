<?php
/**
 * block-e3-test.php — проверки этапа Э3.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-e3-test.php
 *
 * Тест создаёт временные записи и возвращает настройки/мету/порядок назад.
 * Снимок перелинковки и Вордстат только читает; для Вордстата добавляет
 * и удаляет служебный кластер __e3_test__.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('calcdoc_e3_screen_meta_bulk')) {
    require_once CALCDOC_CORE_DIR . '/inc/admin-e3.php';
}

if (!function_exists('calcdoc_admin_ids')) {
    require_once CALCDOC_CORE_DIR . '/inc/admin.php';
}

$GLOBALS['e3_ok']   = 0;
$GLOBALS['e3_fail'] = 0;

function e3_check(string $label, bool $ok, string $extra = ''): void
{
    if ($ok) {
        $GLOBALS['e3_ok']++;
        echo 'OK   ' . $label . PHP_EOL;
    } else {
        $GLOBALS['e3_fail']++;
        echo 'FAIL ' . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
    }
}

wp_set_current_user(1);
global $wpdb;

echo '=== Э3: файлы, функции, схема ===' . PHP_EOL;

foreach (array('inc/e3.php', 'inc/admin-e3.php') as $file) {
    e3_check('файл ' . $file, is_file(CALCDOC_CORE_DIR . '/' . $file));
}

foreach (array(
    'calcdoc_e3_meta_bulk_preview', 'calcdoc_e3_meta_bulk_apply', 'calcdoc_e3_catalog_groups',
    'calcdoc_e3_catalog_save', 'calcdoc_e3_add_tool_steps', 'calcdoc_e3_add_tool_start',
    'calcdoc_e3_banner_save', 'calcdoc_e3_ad_slots', 'calcdoc_e3_review_moderate',
    'calcdoc_e3_links_import', 'calcdoc_e3_links_orphans', 'calcdoc_e3_search_index_build',
    'calcdoc_e3_wordstat_import_rows', 'calcdoc_e3_wordstat_read_csv', 'calcdoc_e3_wordstat_coverage',
) as $fn) {
    e3_check('функция ' . $fn, function_exists($fn));
}

e3_check('версия плагина 1.1.0', defined('CALCDOC_CORE_VERSION') && CALCDOC_CORE_VERSION === '1.1.0', (string) CALCDOC_CORE_VERSION);
e3_check('версия схемы 6', (string) get_option('calcdoc_core_db_version') === '6', (string) get_option('calcdoc_core_db_version'));

foreach (array('wordstat_loads', 'wordstat_phrases') as $table) {
    $name = calcdoc_core_table($table);
    e3_check('таблица ' . $table, (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)));
}

e3_check('тип записи ad_slot', post_type_exists('ad_slot'));

echo '=== Э3: настройки ===' . PHP_EOL;

$savedSettings = get_option(CALCDOC_SETTINGS_OPTION);
$defaults = calcdoc_settings_defaults();

foreach (array('email', 'socials', 'blacklist', 'maintenance_on', 'maintenance_text', 'login_hours_from', 'login_hours_to') as $key) {
    e3_check('ключ настроек ' . $key, array_key_exists($key, $defaults));
}

$clean = calcdoc_sanitize_settings(array(
    'site_name'  => ' Test ',
    'maintenance_on' => '1',
    'blacklist'  => "слово\n\n ещё ",
    'email'      => 'a@b.ru',
));

e3_check('очистка: site_name trim', $clean['site_name'] === 'Test', (string) $clean['site_name']);
e3_check('очистка: maintenance_on', $clean['maintenance_on'] === true);
e3_check('очистка: blacklist строки', $clean['blacklist'] === array('слово', 'ещё'), json_encode($clean['blacklist'], JSON_UNESCAPED_UNICODE));

echo '=== Э3: массовая мета ===' . PHP_EOL;

$test_id = wp_insert_post(array(
    'post_type'   => 'post',
    'post_status' => 'draft',
    'post_title'  => 'E3 массовая мета',
    'post_name'   => 'e3-meta-test',
), true);
$test_id = is_wp_error($test_id) ? 0 : (int) $test_id;
e3_check('тестовая запись создана', $test_id > 0);

if ($test_id > 0) {
    update_post_meta($test_id, CALCDOC_META_SEO_TITLE, 'старый title');
    $rows = calcdoc_e3_meta_bulk_preview(array($test_id), '[Название] — расчёт онлайн | {site}');
    e3_check('предпросмотр: одна строка', count($rows) === 1);
    e3_check('предпросмотр: подстановка названия', strpos((string) ($rows[0]['to'] ?? ''), 'E3 массовая мета') === 0, (string) ($rows[0]['to'] ?? ''));
    e3_check('предпросмотр: подстановка сайта', strpos((string) ($rows[0]['to'] ?? ''), (string) get_bloginfo('name')) !== false);

    $res = calcdoc_e3_meta_bulk_apply(array($test_id), '[Название] — расчёт онлайн');
    e3_check('применение: одна запись', $res['applied'] === 1 && $res['changed'] === 1);
    e3_check('применение: meta title', get_post_meta($test_id, CALCDOC_META_SEO_TITLE, true) === 'E3 массовая мета — расчёт онлайн');
    e3_check('применение: обычный заголовок не изменён', get_the_title($test_id) === 'E3 массовая мета');

    $res2 = calcdoc_e3_meta_bulk_apply(array($test_id), '[Название] — описание', 'description');
    e3_check('описание: meta description', get_post_meta($test_id, CALCDOC_META_SEO_DESCRIPTION, true) === 'E3 массовая мета — описание' && $res2['applied'] === 1);

echo '=== Э3: каталог ===' . PHP_EOL;

$groups = calcdoc_e3_catalog_groups();
$count  = 0;
$first  = null;

foreach ($groups as $group) {
    $count += count($group['tools']);

    if ($first === null && $group['tools'] !== array()) {
        $first = $group['tools'][0];
    }
}

e3_check('каталог: рубрики есть', count($groups) >= 7, (string) count($groups));
e3_check('каталог: инструменты есть', $count >= 40, (string) $count);

if ($first instanceof WP_Post) {
    $old_order = (int) $first->menu_order;
    $res = calcdoc_e3_catalog_save(array($first->ID => 777));
    clean_post_cache($first->ID);
    e3_check('каталог: порядок сохранён', $res['saved'] === 1 && (int) get_post($first->ID)->menu_order === 777);
    calcdoc_e3_catalog_save(array($first->ID => $old_order));
}

echo '=== Э3: новый инструмент ===' . PHP_EOL;

$steps = calcdoc_e3_add_tool_steps();
e3_check('чек-лист: 14 шагов', count($steps) === 14, (string) count($steps));
e3_check('чек-лист: первый шаг — страница', ($steps[0]['check'] ?? '') === 'page');
e3_check('чек-лист: последний шаг — готовность', (int) ($steps[13]['no'] ?? 0) === 14);

$old_state = get_option(CALCDOC_E3_ADD_TOOL);
$term = get_term((int) ($groups[0]['term']->term_id ?? 0), 'tool_cat');
$start = array('ok' => false, 'id' => 0, 'url' => '', 'error' => '');

if ($term instanceof WP_Term) {
    $start = calcdoc_e3_add_tool_start(array(
        'name'     => 'E3 тестовый инструмент',
        'slug'     => 'e3-test-tool',
        'term_id'  => (int) $term->term_id,
        'template' => 'finance',
    ));
}

e3_check('создание: черновик', $start['ok'] && $start['id'] > 0, $start['error']);
$new_id = (int) $start['id'];

if ($new_id > 0) {
    $new = get_post($new_id);
    e3_check('создание: тип tool', $new instanceof WP_Post && $new->post_type === 'tool');
    e3_check('создание: статус draft', $new instanceof WP_Post && $new->post_status === 'draft');
    e3_check('создание: рубрика', has_term((int) $term->term_id, 'tool_cat', $new_id));
    e3_check('создание: шаблон в мете', get_post_meta($new_id, '_cd_tool_template', true) === 'finance');
    e3_check('создание: состояние', (int) (calcdoc_e3_add_tool_state()['current']['post_id'] ?? 0) === $new_id);
    e3_check('создание: отметить шаг', calcdoc_e3_add_tool_toggle(1) && in_array(1, calcdoc_e3_add_tool_state()['current']['done'], true));
    e3_check('создание: снять шаг', calcdoc_e3_add_tool_toggle(1) && !in_array(1, calcdoc_e3_add_tool_state()['current']['done'], true));
    $check = calcdoc_e3_add_tool_check('page', calcdoc_e3_add_tool_state()['current']);
    e3_check('автопроверка page', is_array($check) && !empty($check['ok']));
    e3_check('закрытие чек-листа', calcdoc_e3_add_tool_finish() && calcdoc_e3_add_tool_state()['current'] === array());
    wp_delete_post($new_id, true);
}

if ($old_state === false) {
    delete_option(CALCDOC_E3_ADD_TOOL);
} else {
    update_option(CALCDOC_E3_ADD_TOOL, $old_state, false);
}

echo '=== Э3: баннеры, реклама, отзывы ===' . PHP_EOL;

$banners = calcdoc_e3_banner_rows();
e3_check('баннеры: две записи', count($banners) >= 2, (string) count($banners));

if ($banners !== array()) {
    $bid   = (int) $banners[0]->ID;
    $before = calcdoc_e3_banner_data($bid);
    $tmp = $before;
    $tmp['alt'] = 'E3 тестовый alt';
    e3_check('баннер: сохранение', calcdoc_e3_banner_save($bid, $tmp));
    e3_check('баннер: alt записан', get_post_meta($bid, '_cd_alt', true) === 'E3 тестовый alt');
    calcdoc_e3_banner_save($bid, $before);
    e3_check('баннер: alt восстановлен', get_post_meta($bid, '_cd_alt', true) === $before['alt']);
}

$slots = calcdoc_e3_ad_slots(true);
e3_check('реклама: 11 слотов', count($slots) === 11, (string) count($slots));

if ($slots !== array()) {
    $slot_post = reset($slots);
    $slot_id   = (int) $slot_post->ID;
    $old_active = get_post_meta($slot_id, '_cd_ad_active', true);
    $old_code   = get_post_meta($slot_id, '_cd_ad_code', true);
    e3_check('реклама: сохранение слота', calcdoc_e3_ad_slot_save($slot_id, array('active' => 1, 'code' => '<!-- test -->', 'type' => 'rsya')));
    e3_check('реклама: код записан', get_post_meta($slot_id, '_cd_ad_code', true) === '<!-- test -->');
    update_post_meta($slot_id, '_cd_ad_active', $old_active);
    update_post_meta($slot_id, '_cd_ad_code', $old_code);
}

$review_id = wp_insert_post(array(
    'post_type'   => 'review',
    'post_status' => 'pending',
    'post_title'  => 'E3 тестовый отзыв',
    'post_content' => 'Текст тестового отзыва',
), true);
$review_id = is_wp_error($review_id) ? 0 : (int) $review_id;
e3_check('отзыв: создан pending', $review_id > 0 && get_post_status($review_id) === 'pending');

if ($review_id > 0) {
    $res = calcdoc_e3_review_moderate($review_id, 'approve');
    e3_check('отзыв: одобрен', $res['ok'] && get_post_status($review_id) === 'publish');
    $res = calcdoc_e3_review_moderate($review_id, 'pending');
    e3_check('отзыв: снят', $res['ok'] && get_post_status($review_id) === 'pending');
    $res = calcdoc_e3_review_moderate($review_id, 'delete');
    e3_check('отзыв: удалён', $res['ok'] && get_post($review_id) === null);
}

echo '=== Э3: перелинковка ===' . PHP_EOL;

$summary = calcdoc_e3_links_summary();
e3_check('снимок: сводка есть', $summary !== array());
e3_check('снимок: страниц 121', (int) ($summary['scanned'] ?? 0) === 121, (string) ($summary['scanned'] ?? 0));
e3_check('снимок: ссылок в тексте 5132', (int) ($summary['links_text'] ?? 0) === 5132, (string) ($summary['links_text'] ?? 0));
e3_check('снимок: рёбер в базе 5132', calcdoc_e3_links_count() === 5132, (string) calcdoc_e3_links_count());
e3_check('снимок: сирот 26', (int) ($summary['orphans'] ?? 0) === 26, (string) ($summary['orphans'] ?? 0));
e3_check('снимок: сироты без служебных 23', count(calcdoc_e3_links_orphans()) === 23, (string) count(calcdoc_e3_links_orphans()));
e3_check('снимок: битых 3', count(calcdoc_e3_links_broken_rows()) === 3, (string) count(calcdoc_e3_links_broken_rows()));


}


echo '=== Э3: поисковый индекс ===' . PHP_EOL;

$tmp_index = get_temp_dir() . 'e3-search-index-' . wp_generate_password(6, false) . '.js';
$filter = static function () use ($tmp_index): string {
    return $tmp_index;
};
add_filter('calcdoc_search_index_path', $filter);
$idx = calcdoc_e3_search_index_build();
remove_filter('calcdoc_search_index_path', $filter);

e3_check('индекс: собран', !empty($idx['ok']), (string) ($idx['error'] ?? ''));
e3_check('индекс: записей не меньше 100', (int) ($idx['count'] ?? 0) >= 100, (string) ($idx['count'] ?? 0));

$js = is_file($tmp_index) ? (string) file_get_contents($tmp_index) : '';
e3_check('индекс: формат export const SEARCH', strpos($js, 'export const SEARCH = [') !== false);
e3_check('индекс: главная в списке', strpos($js, '"u":"/"') !== false);
e3_check('индекс: глоссарий .html', strpos($js, '.html"') !== false);

if (is_file($tmp_index)) {
    unlink($tmp_index);
}

echo '=== Э3: Вордстат ===' . PHP_EOL;

$ws_table = calcdoc_core_table('wordstat_phrases');
$ld_table = calcdoc_core_table('wordstat_loads');
$wpdb->query($wpdb->prepare("DELETE FROM {$ws_table} WHERE cluster = %s", '__e3_test__'));

$res = calcdoc_e3_wordstat_import_rows(array(
    array('phrase' => 'e3 тестовая фраза', 'freq' => '1 234', 'cluster' => '__e3_test__'),
    array('phrase' => 'e3 вторая фраза', 'freq' => 7, 'cluster' => '__e3_test__'),
), array('cluster' => '__e3_test__', 'filename' => 'e3-test.csv'));

e3_check('вордстат: импорт двух фраз', $res['ok'] && $res['total'] === 2 && $res['added'] === 2);
e3_check('вордстат: частота с пробелом', (int) $wpdb->get_var($wpdb->prepare("SELECT freq FROM {$ws_table} WHERE phrase = %s AND cluster = %s", 'e3 тестовая фраза', '__e3_test__')) === 1234);

$again = calcdoc_e3_wordstat_import_rows(array(
    array('phrase' => 'e3 тестовая фраза', 'freq' => 99, 'cluster' => '__e3_test__'),
), array('cluster' => '__e3_test__'));
e3_check('вордстат: повторное обновление', $again['updated'] === 1 && (int) $wpdb->get_var($wpdb->prepare("SELECT freq FROM {$ws_table} WHERE phrase = %s AND cluster = %s", 'e3 тестовая фраза', '__e3_test__')) === 99);

$tmp_csv = get_temp_dir() . 'e3-wordstat-' . wp_generate_password(6, false) . '.csv';
file_put_contents($tmp_csv, "phrase;freq;cluster\nтест CSV;42;__e3_test__\n");
$parsed = calcdoc_e3_wordstat_read_csv($tmp_csv);
unlink($tmp_csv);
e3_check('вордстат: CSV разобран', $parsed['ok'] && count($parsed['rows']) === 1 && $parsed['rows'][0]['freq'] === 42);
e3_check('вордстат: кластер из CSV', ($parsed['rows'][0]['cluster'] ?? '') === '__e3_test__');

$totals = calcdoc_e3_wordstat_totals();
e3_check('вордстат: фразы в базе', $totals['phrases'] >= 2, (string) $totals['phrases']);
e3_check('вордстат: кластеры в базе', $totals['clusters'] >= 1, (string) $totals['clusters']);
e3_check('вордстат: топ-фразы', calcdoc_e3_wordstat_phrases(5) !== array());

$cover = calcdoc_e3_wordstat_coverage(20);
e3_check('вордстат: покрытие считается', $cover['checked'] >= 0 && $cover['covered'] <= $cover['checked']);

$wpdb->query($wpdb->prepare("DELETE FROM {$ws_table} WHERE cluster = %s", '__e3_test__'));
$wpdb->query($wpdb->prepare("DELETE FROM {$ld_table} WHERE cluster = %s", '__e3_test__'));

echo '=== Э3: экраны ===' . PHP_EOL;

foreach (array(
    'calcdoc_e3_screen_meta_bulk', 'calcdoc_e3_screen_catalog', 'calcdoc_e3_screen_add_tool',
    'calcdoc_e3_screen_glossary', 'calcdoc_e3_screen_banners', 'calcdoc_e3_screen_ads',
    'calcdoc_e3_screen_reviews', 'calcdoc_e3_screen_links', 'calcdoc_e3_screen_wordstat',
    'calcdoc_e3_screen_settings',
) as $screen) {
    ob_start();
    $error = '';

    try {
        $screen();
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }

    $html = (string) ob_get_clean();
    e3_check('экран ' . $screen, $error === '' && strlen($html) > 100 && strpos($html, 'Fatal error') === false, $error);
}

if ($test_id > 0) {
    wp_delete_post($test_id, true);
}

if ($savedSettings === false) {
    delete_option(CALCDOC_SETTINGS_OPTION);
} else {
    update_option(CALCDOC_SETTINGS_OPTION, $savedSettings);
}

echo PHP_EOL . 'ИТОГО Э3: OK ' . $GLOBALS['e3_ok'] . ', FAIL ' . $GLOBALS['e3_fail'] . PHP_EOL;
