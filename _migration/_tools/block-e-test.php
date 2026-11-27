<?php
/**
 * _migration/_tools/block-e-test.php — проверка блока E (данные соцсетей и виджет).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-e-test.php
 *
 * Что проверяем:
 *   1) публичный список каналов: выключенные, пустые и небезопасные ссылки,
 *      лимит 12, подписи площадок, состав полей (ничего секретного);
 *   2) REST /calcdoc/v1/social: маршрут, ответ, кэш, пустой реестр;
 *   3) подключение виджета в <head>: разметка, адрес API, отсутствие дублей,
 *      совпадение файлов плагина и статичного сайта;
 *   4) calcdoc_tg_import(): люди, идемпотентность, offset только вперёд;
 *   5) помощники импортёра (cde_read_json, cde_marks, cde_tg_payload);
 *   6) мостик api/social.php для старого адреса.
 *
 * Сеть не трогается. Опции соцсетей и бота сохраняются и возвращаются в конце.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Счётчики проверок. */
$GLOBALS['cde_ok']   = 0;
$GLOBALS['cde_fail'] = 0;

/** Печать проверки. */
function cde_check(string $label, bool $ok, string $extra = ''): void
{
    if ($ok) {
        $GLOBALS['cde_ok']++;
    } else {
        $GLOBALS['cde_fail']++;
    }

    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

/* ── сохранение рабочих опций ── */
$cde_opts = array(
    'channels' => CALCDOC_SOCIAL_CHANNELS_OPTION,
    'soc_log'  => CALCDOC_SOCIAL_LOG_OPTION,
    'bot'      => CALCDOC_SOCIAL_BOT_OPTION,
    'tg_users' => CALCDOC_TG_USERS_OPTION,
    'tg_state' => CALCDOC_TG_STATE_OPTION,
    'tg_log'   => CALCDOC_TG_LOG_OPTION,
);
$cde_backup = array();

foreach ($cde_opts as $k => $name) {
    $cde_backup[$k] = get_option($name, null);
}

/* ── тестовый реестр ── */
$cde_rows = array(
    array('id' => 'ch-cde-off', 'platform' => 'vk', 'title' => 'Выключенный', 'enabled' => false, 'url' => 'https://vk.ru/off'),
    array('id' => 'ch-cde-js', 'platform' => 'vk', 'title' => 'Опасная ссылка', 'enabled' => true, 'url' => 'javascript:alert(1)'),
    array('id' => 'ch-cde-empty', 'platform' => 'vk', 'title' => 'Без ссылки', 'enabled' => true, 'url' => ''),
);

$cde_platforms = array('vk', 'telegram', 'mastodon', 'whatsapp', 'max', 'instagram', 'dzen', 'vc', 'youtube', 'vk', 'telegram', 'whatsapp');

for ($i = 1; $i <= 12; $i++) {
    $cde_rows[] = array(
        'id'       => 'ch-cde-' . $i,
        'platform' => $cde_platforms[$i - 1],
        'title'    => 'Канал ' . $i,
        'enabled'  => true,
        'url'      => 'https://example.org/c' . $i,
    );
}

$cde_registry = array();

foreach ($cde_rows as $i => $row) {
    $cde_registry[] = array_merge(calcdoc_social_channel_defaults($row['id']), array(
        'id'       => $row['id'],
        'platform' => $row['platform'],
        'title'    => $row['title'],
        'url'      => $row['url'],
        'handle'   => '',
        'mode'     => 'manual',
        'enabled'  => $row['enabled'],
        'note'     => 'тест',
        'created'  => '2026-01-01 00:00:00',
        'updated'  => '2026-10-' . str_pad((string) (($i % 9) + 1), 2, '0', STR_PAD_LEFT) . ' 10:00:00',
    ));
}

calcdoc_social_channels_save($cde_registry);

/* 1. Публичный список. */
echo PHP_EOL . '1. публичный список каналов' . PHP_EOL;

$cde_pub = calcdoc_social_widget_channels();

cde_check('ровно 12 каналов — сработал лимит', count($cde_pub) === 12, 'получено ' . count($cde_pub));
cde_check('выключенный канал не попал', strpos((string) wp_json_encode($cde_pub), 'ch-cde-off') === false);
cde_check('канал без ссылки не попал', strpos((string) wp_json_encode($cde_pub), 'example.org/c0') === false);
cde_check('javascript:-ссылка не попала', strpos((string) wp_json_encode($cde_pub), 'javascript') === false);
cde_check('первый канал — vk', $cde_pub[0]['platform'] === 'vk', (string) $cde_pub[0]['platform']);
cde_check('подпись площадки — «ВКонтакте»', $cde_pub[0]['name'] === 'ВКонтакте', (string) $cde_pub[0]['name']);
cde_check('неизвестная площадка → other', $cde_pub[2]['platform'] === 'other', (string) $cde_pub[2]['platform']);
cde_check('неизвестная площадка → «Другая площадка»', $cde_pub[2]['name'] === 'Другая площадка', (string) $cde_pub[2]['name']);
cde_check('поля ответа ровно platform/name/title/url', array_keys($cde_pub[0]) === array('platform', 'name', 'title', 'url'));
cde_check('в ответе нет mode', strpos((string) wp_json_encode($cde_pub), '"mode"') === false);
cde_check('в ответе нет note', strpos((string) wp_json_encode($cde_pub), '"note"') === false);
cde_check('в ответе нет токена', strpos((string) wp_json_encode($cde_pub), 'token') === false);
cde_check('все ссылки https', count(array_filter($cde_pub, static fn(array $c): bool => strpos($c['url'], 'https://') === 0)) === 12);
cde_check('пустых ссылок в ответе нет', count(array_filter($cde_pub, static fn(array $c): bool => trim($c['url']) === '')) === 0);

$cde_payload = calcdoc_social_widget_payload();

cde_check('payload.ok = true', $cde_payload['ok'] === true);
cde_check('payload.updated — самая поздняя правка реестра', $cde_payload['updated'] === calcdoc_social_widget_updated(), (string) $cde_payload['updated']);
cde_check('payload.updated не пустой', $cde_payload['updated'] !== '');

/* 2. REST-маршрут. */
echo PHP_EOL . '2. REST /calcdoc/v1/social' . PHP_EOL;

$cde_routes = array_keys(rest_get_server()->get_routes());
cde_check('маршрут зарегистрирован', in_array('/calcdoc/v1/social', $cde_routes, true));

$cde_req = new WP_REST_Request('GET', '/calcdoc/v1/social');
$cde_res = rest_do_request($cde_req);

cde_check('ответ 200', $cde_res->get_status() === 200, (string) $cde_res->get_status());

$cde_data = $cde_res->get_data();
cde_check('ответ — массив', is_array($cde_data));
cde_check('ok = true', isset($cde_data['ok']) && $cde_data['ok'] === true);
cde_check('каналов 12', isset($cde_data['channels']) && count($cde_data['channels']) === 12);
cde_check('поле updated есть', isset($cde_data['updated']) && $cde_data['updated'] !== '');
cde_check('Cache-Control 5 минут', (string) $cde_res->get_headers()['Cache-Control'] === 'public, max-age=300', (string) $cde_res->get_headers()['Cache-Control']);
cde_check('X-Content-Type-Options: nosniff', (string) $cde_res->get_headers()['X-Content-Type-Options'] === 'nosniff');
cde_check('в JSON нет служебных полей', strpos((string) wp_json_encode($cde_data), '"last_error"') === false);

/* Доступ без авторизации: REST-запрос без nonce и без пользователя. */
wp_set_current_user(0);
$cde_anon = rest_do_request(new WP_REST_Request('GET', '/calcdoc/v1/social'));
cde_check('публичный доступ без входа', $cde_anon->get_status() === 200);

/* Пустой реестр: не ошибка, просто пустой список. */
calcdoc_social_channels_save(array());
$cde_empty = rest_do_request(new WP_REST_Request('GET', '/calcdoc/v1/social'));
$cde_empty_data = $cde_empty->get_data();
cde_check('пустой реестр → 200', $cde_empty->get_status() === 200);
cde_check('пустой реестр → ok true', isset($cde_empty_data['ok']) && $cde_empty_data['ok'] === true);
cde_check('пустой реестр → каналов 0', isset($cde_empty_data['channels']) && count($cde_empty_data['channels']) === 0);

calcdoc_social_channels_save($cde_registry);

/* 3. Подключение в <head>. */
echo PHP_EOL . '3. подключение виджета' . PHP_EOL;

$cde_markup = calcdoc_social_widget_head_html();

cde_check('стили подключены', strpos($cde_markup, 'social-widget.css') !== false);
cde_check('скрипт подключён', strpos($cde_markup, 'social-widget.js') !== false);
cde_check('скрипт с defer', strpos($cde_markup, 'defer') !== false);
cde_check('адрес API в глобальной переменной', strpos($cde_markup, 'window.CALCDOC_SOCIAL_API') !== false);
cde_check('адрес API ведёт на REST', strpos($cde_markup, 'calcdoc') !== false && strpos($cde_markup, 'v1') !== false);
cde_check('версия в адресах файлов', strpos($cde_markup, '?ver=' . CALCDOC_SOCIAL_WIDGET_VERSION) !== false);

$cde_head = calcdoc_social_widget_head('<html><head><title>Проба</title></head><body></body></html>');
cde_check('разметка попала в head', strpos($cde_head, 'social-widget.css') !== false);
cde_check('закрывающий </head> остался один', substr_count($cde_head, '</head>') === 1);
cde_check('разметка стоит перед </head>', strpos($cde_head, 'social-widget.js') < strpos($cde_head, '</head>'));
cde_check('title не потерялся', strpos($cde_head, '<title>Проба</title>') !== false);

$cde_twice = calcdoc_social_widget_head($cde_head);
cde_check('повторная фильтрация не дублирует стили', substr_count($cde_twice, 'social-widget.css') === 1);
cde_check('повторная фильтрация не дублирует скрипт', substr_count($cde_twice, 'social-widget.js') === 1);
cde_check('повторная фильтрация не меняет строку', $cde_twice === $cde_head);
cde_check('пустой head остаётся пустым', calcdoc_social_widget_head('') === '');

/* Голова без закрывающего </head> — так хранятся перенесённые страницы:
   тема допечатывает </head> после фильтра. */
$cde_no_close = calcdoc_social_widget_head('<title>Без закрывающего тега</title>');
cde_check('голова без </head>: разметка добавлена', strpos($cde_no_close, 'social-widget.css') !== false);
cde_check('голова без </head>: original сохранён', strpos($cde_no_close, '<title>Без закрывающего тега</title>') !== false);
cde_check('голова без </head>: повтор не дублирует', substr_count(calcdoc_social_widget_head($cde_no_close), 'social-widget.css') === 1);

$cde_manual = '<head><link rel="stylesheet" href="/social-widget.css" /></head>';
cde_check('ручное подключение не дублируется', calcdoc_social_widget_head($cde_manual) === $cde_manual);
cde_check('фильтр calcdoc_head_html зарегистрирован', has_filter('calcdoc_head_html', 'calcdoc_social_widget_head') !== false);
cde_check('фильтр calcdoc_bare_head_html зарегистрирован', has_filter('calcdoc_bare_head_html', 'calcdoc_social_widget_head') !== false);

$cde_plugin = 'C:\\Users\\krs3d\\Local Sites\\calcdocwp\\app\\public\\wp-content\\plugins\\calcdoc-core\\assets';
$cde_site   = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs';

cde_check('файл стилей плагина есть', is_file($cde_plugin . '\\social-widget.css'));
cde_check('файл скрипта плагина есть', is_file($cde_plugin . '\\social-widget.js'));
cde_check('стили плагина = стили сайта', md5_file($cde_plugin . '\\social-widget.css') === md5_file($cde_site . '\\social-widget.css'));
cde_check('скрипт плагина = скрипт сайта', md5_file($cde_plugin . '\\social-widget.js') === md5_file($cde_site . '\\js\\social-widget.js'));

$cde_js = (string) file_get_contents($cde_plugin . '\\social-widget.js');
cde_check('JS читает window.CALCDOC_SOCIAL_API', strpos($cde_js, 'window.CALCDOC_SOCIAL_API') !== false);
cde_check('JS сохранил data-api и старый адрес', strpos($cde_js, "'data-api'") !== false && strpos($cde_js, '/api/social.php') !== false);

/* 4. Импорт состояния бота. */
echo PHP_EOL . '4. calcdoc_tg_import()' . PHP_EOL;

delete_option(CALCDOC_TG_USERS_OPTION);
delete_option(CALCDOC_TG_STATE_OPTION);
delete_option(CALCDOC_TG_LOG_OPTION);

$cde_tg = calcdoc_tg_import(array(
    'users' => array(
        array('id' => 1046781335, 'name' => '@AnnyCypher', 'role' => 'owner', 'added' => '2026-10-26 05:03:03', 'last_seen' => '2026-10-26 05:03:06'),
        array('id' => 777000111, 'name' => '', 'role' => '', 'added' => '', 'last_seen' => ''),
        array('id' => 0, 'name' => 'мусор'),
    ),
    'state' => array('offset' => 2504714, 'last_poll' => '2026-10-26 05:03:07', 'last_error' => '', 'updates' => 5, 'replies' => 5),
));

cde_check('создано 2 доступа', $cde_tg['users_created'] === 2, (string) $cde_tg['users_created']);
cde_check('мусорная запись пропущена', $cde_tg['skipped'] === 1, (string) $cde_tg['skipped']);
cde_check('offset перенесён', $cde_tg['offset'] === 2504714, (string) $cde_tg['offset']);
cde_check('в белом списке 2 человека', count(calcdoc_tg_users()) === 2);
cde_check('дата добавления из файла сохранена', calcdoc_tg_users()[0]['added'] === '2026-10-26 05:03:03', (string) calcdoc_tg_users()[0]['added']);
cde_check('пустая роль стала owner', calcdoc_tg_users()[1]['role'] === 'owner', (string) calcdoc_tg_users()[1]['role']);
cde_check('last_seen перенесён', calcdoc_tg_users()[0]['last_seen'] === '2026-10-26 05:03:06');
cde_check('updates перенесены', calcdoc_tg_state()['updates'] === 5, (string) calcdoc_tg_state()['updates']);
cde_check('last_poll перенесён', calcdoc_tg_state()['last_poll'] === '2026-10-26 05:03:07');

$cde_tg2 = calcdoc_tg_import(array(
    'users' => array(
        array('id' => 1046781335, 'name' => '@AnnyCypher', 'role' => 'owner', 'added' => '2026-10-26 05:03:03', 'last_seen' => '2026-10-26 05:03:06'),
        array('id' => 777000111, 'name' => '', 'role' => '', 'added' => '', 'last_seen' => ''),
    ),
    'state' => array('offset' => 2504714, 'updates' => 5, 'replies' => 5),
));

cde_check('повтор: создано 0', $cde_tg2['users_created'] === 0);
cde_check('повтор: обновлено 2', $cde_tg2['users_updated'] === 2, (string) $cde_tg2['users_updated']);
cde_check('повтор: дублей нет', count(calcdoc_tg_users()) === 2);

calcdoc_tg_state_save(array('offset' => 9000000, 'updates' => 10, 'replies' => 9, 'last_poll' => '2026-10-27 10:00:00'));
$cde_tg3 = calcdoc_tg_import(array('state' => array('offset' => 100, 'updates' => 1, 'replies' => 1)));

cde_check('offset не откатывается назад', calcdoc_tg_state()['offset'] === 9000000, (string) calcdoc_tg_state()['offset']);
cde_check('счётчик updates не уменьшается', calcdoc_tg_state()['updates'] === 10, (string) calcdoc_tg_state()['updates']);
cde_check('last_poll не перезаписан старым', calcdoc_tg_state()['last_poll'] === '2026-10-27 10:00:00');
cde_check('импорт не сбрасывает offset', $cde_tg3['offset'] === 9000000);

$cde_tg4 = calcdoc_tg_import(array());
cde_check('пустой payload: создано 0', $cde_tg4['users_created'] === 0);
cde_check('пустой payload: пропущено 0', $cde_tg4['skipped'] === 0);
cde_check('пустой payload: offset на месте', $cde_tg4['offset'] === 9000000);

/* 5. Помощники импортёра. */
echo PHP_EOL . '5. помощники block-e-import.php' . PHP_EOL;

$cde_tools = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\_tools';

define('CDE_LIB_ONLY', true);
require_once $cde_tools . '\\block-e-import.php';

cde_check('cde_read_json объявлена', function_exists('cde_read_json'));
cde_check('cde_marks объявлена', function_exists('cde_marks'));
cde_check('cde_tg_payload объявлена', function_exists('cde_tg_payload'));
cde_check('нет файла → null', cde_read_json($cde_tools . '\\нет-такого.json') === null);
cde_check('не JSON → null', cde_read_json($cde_tools . '\\block-e-import.php') === null);
cde_check('channels.json зеркала читается', is_array(cde_read_json(CDE_DEFAULT_DIR . 'channels.json')));

$cde_marks = cde_marks(array(
    array('channel' => 'vk', 'article_no' => 5, 'date' => '2026-10-01 12:00:00'),
    array('channel_id' => 'ch-x', 'post_id' => 7, 'sent' => '2026-10-02'),
    array('channel_id' => 'ch-x', 'id' => 9),
    'строка',
));

cde_check('отметок 3: строка отброшена', count($cde_marks) === 3, (string) count($cde_marks));
cde_check('площадка vk → channel_id', $cde_marks[0]['channel_id'] === 'vk');
cde_check('article_no сохранён', $cde_marks[0]['article_no'] === 5);
cde_check('дата обрезана до дня', $cde_marks[0]['date'] === '2026-10-01', (string) $cde_marks[0]['date']);
cde_check('post_id важнее номера', $cde_marks[1]['post_id'] === 7 && !isset($cde_marks[1]['article_no']));
cde_check('sent → date', $cde_marks[1]['date'] === '2026-10-02');
cde_check('id → article_no', $cde_marks[2]['article_no'] === 9);
cde_check('пустая дата допустима', $cde_marks[2]['date'] === '');

$cde_tgp = cde_tg_payload(null, null);
cde_check('tg payload: users пуст', $cde_tgp['users'] === array());
cde_check('tg payload: state пуст', $cde_tgp['state'] === array());

$cde_tgp2 = cde_tg_payload(array('users' => array(array('id' => 1))), array('offset' => 42));
cde_check('tg payload: users перенесены', count($cde_tgp2['users']) === 1);
cde_check('tg payload: offset перенесён', $cde_tgp2['state']['offset'] === 42);

/* 6. Мостик api/social.php. */
echo PHP_EOL . '6. старый адрес /api/social.php' . PHP_EOL;

$cde_bridge_src  = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\wp-root\\api\\social.php';
$cde_bridge_live = 'C:\\Users\\krs3d\\Local Sites\\calcdocwp\\app\\public\\api\\social.php';

cde_check('исходник мостика есть', is_file($cde_bridge_src));
cde_check('мостик лежит в корне сайта', is_file($cde_bridge_live));

$cde_bridge = is_file($cde_bridge_live) ? (string) file_get_contents($cde_bridge_live) : '';

cde_check('мостик грузит WordPress', strpos($cde_bridge, 'wp-load.php') !== false);
cde_check('мостик зовёт плагин', strpos($cde_bridge, 'calcdoc_social_widget_payload') !== false);
cde_check('мостик не разбирает JSON реестра', strpos($cde_bridge, 'json_decode') === false);
cde_check('мостик не читает файлы вообще', strpos($cde_bridge, 'file_get_contents') === false);
cde_check('исходник и копия в корне совпадают', md5_file($cde_bridge_src) === md5_file($cde_bridge_live));

/* ── итог и возврат опций ── */
foreach ($cde_opts as $k => $name) {
    if ($cde_backup[$k] === null) {
        delete_option($name);
    } else {
        update_option($name, $cde_backup[$k], false);
    }
}

echo PHP_EOL . 'ИТОГО: ' . $GLOBALS['cde_ok'] . ' OK / ' . $GLOBALS['cde_fail'] . ' FAIL' . PHP_EOL;
echo 'реестр после теста: ' . count(calcdoc_social_channels()) . ' каналов, виджет видит '
    . count(calcdoc_social_widget_channels()) . PHP_EOL;




