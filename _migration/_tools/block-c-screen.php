<?php
/**
 * _migration/_tools/block-c-screen.php — рендер экрана «Соцсети» без браузера
 * (как block-b-screen.php: проверка разметки и сохранение HTML для скриншота).
 *
 * Запуск: php _migration\_tools\block-c-screen.php
 * Пишет: shots\block-c\social-calm.html, shots\block-c\social-filled.html
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\\Users\\krs3d\\Local Sites\\calcdocwp\\app\\public\\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$out_dir = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\shots\\block-c';

if (!is_dir($out_dir)) {
    mkdir($out_dir, 0777, true);
}

/**
 * Рендер экрана «Соцсети» в строку.
 */
function cdc_screen_render(): string
{
    ob_start();
    calcdoc_screen_social();

    return (string) ob_get_clean();
}

/**
 * Сохранить фрагмент как самостоятельную HTML-страницу (для скриншота).
 */
function cdc_screen_save(string $file, string $html): void
{
    ob_start();
    calcdoc_admin_css();
    $css = (string) ob_get_clean();
    $css = (string) preg_replace('#^<style>|</style>$#', '', trim($css));

    $page = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<title>CalcDoc — Соцсети</title>'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/common.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/forms.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/list-tables.min.css">'
        . '<style>body{background:#f0f0f1;padding:20px;font-family:-apple-system,Segoe UI,Arial,sans-serif}'
        . $css . '</style></head><body class="wp-admin wp-core-ui" style="--wp-admin-theme-color:#3858e9;'
        . '--wp-admin-theme-color--rgb:56,88,233;--wp-admin-theme-color-darker-10:#2145e6;'
        . '--wp-admin-theme-color-darker-20:#183ad6">' . $html . '</body></html>';

    file_put_contents($file, $page);
}

function cdc_screen_check(string $label, bool $ok): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;
}

/**
 * Пункт «Соцсети» в подменю CalcDoc (проверяем саму регистрацию меню).
 */
function cdc_menu_has_social(): bool
{
    if (empty($GLOBALS['submenu']['calcdoc'])) {
        calcdoc_admin_menu();
    }

    foreach ((array) ($GLOBALS['submenu']['calcdoc'] ?? array()) as $item) {
        if (isset($item[2]) && $item[2] === 'calcdoc-social') {
            return true;
        }
    }

    return false;
}

$html = cdc_screen_render();
cdc_screen_save($out_dir . '\\social-calm.html', $html);

echo '=== обычное состояние (' . strlen($html) . ' B)' . PHP_EOL;
cdc_screen_check('пункт меню «Соцсети» зарегистрирован', cdc_menu_has_social());
cdc_screen_check('четыре плитки сводки', substr_count($html, 'cd-soc-tile') >= 4);
cdc_screen_check('каналов 8 в реестре', substr_count($html, 'id="ch-') === 8,
    (string) substr_count($html, 'id="ch-'));
cdc_screen_check('бейдж РУЧНОЙ у ручных каналов', substr_count($html, '>РУЧНОЙ<') === 7,
    (string) substr_count($html, '>РУЧНОЙ<'));
cdc_screen_check('бейдж ОШИБКА у Telegram без handle', substr_count($html, '>ОШИБКА<') >= 1);
cdc_screen_check('подсказка про @handle', strpos($html, 'Укажите @handle канала') !== false);
cdc_screen_check('график 30 дней (мало данных)', strpos($html, 'Подписчики за 30 дней') !== false);
cdc_screen_check('история пуста — честная подпись', strpos($html, 'история пуста') !== false);
cdc_screen_check('матрица отправок', strpos($html, 'Отправки статей') !== false
    && strpos($html, 'cd-soc-matrix') !== false);
cdc_screen_check('форма отметки отправки', strpos($html, 'Отметить отправку') !== false);
cdc_screen_check('форма «+ Добавить канал»', strpos($html, '+ Добавить канал') !== false);
cdc_screen_check('кнопка «Обновить цифры сейчас»', strpos($html, 'Обновить цифры сейчас') !== false);
cdc_screen_check('токен показан маской', strpos($html, 'Токен: <code>не задан</code>') !== false);
cdc_screen_check('cron 08:20 упомянут', strpos($html, '08:20') !== false);
cdc_screen_check('nonce в формах', substr_count($html, 'name="_wpnonce"') >= 5,
    (string) substr_count($html, 'name="_wpnonce"'));
cdc_screen_check('нет предупреждений PHP',
    stripos($html, 'Warning:') === false && stripos($html, 'Fatal error') === false
    && stripos($html, 'Deprecated:') === false);

/* ── состояние с цифрами: временный канал, реальные данные не трогаем ── */
$demo = calcdoc_social_channel_save(array(
    'title'    => 'CD screen channel',
    'platform' => 'vk',
    'url'      => 'https://vk.com/cdscreen',
    'mode'     => 'manual',
    'note'     => 'временный канал для снимка',
    'enabled'  => true,
    'create'   => true,
));

$demoId = $demo['id'];
$today  = calcdoc_social_today();

calcdoc_social_snapshot_put($demoId, calcdoc_social_add_days($today, -7), 100, 1000, 'manual');
calcdoc_social_snapshot_put($demoId, calcdoc_social_add_days($today, -3), 130, 1300, 'manual');
calcdoc_social_snapshot_put($demoId, $today, 150, 1600, 'manual');

$botBefore = get_option(CALCDOC_SOCIAL_BOT_OPTION, null);
$fakeToken = '1234567890:' . str_repeat('B', 35);
calcdoc_social_bot_save($fakeToken, '@CalcDoc_bot');

$html2 = cdc_screen_render();
cdc_screen_save($out_dir . '\\social-filled.html', $html2);

echo PHP_EOL . '=== с цифрами и токеном (' . strlen($html2) . ' B)' . PHP_EOL;
cdc_screen_check('каналов стало 9', substr_count($html2, 'id="ch-') === 9,
    (string) substr_count($html2, 'id="ch-'));
cdc_screen_check('прирост подписчиков +50 на карточке', strpos($html2, '+50') !== false);
cdc_screen_check('прирост просмотров +600', strpos($html2, '+600') !== false);
cdc_screen_check('спарклайн нарисован (polyline)', strpos($html2, '<polyline') !== false);
cdc_screen_check('подпись «данные на»', strpos($html2, 'данные на') !== false);
cdc_screen_check('источник «вручную»', strpos($html2, 'источник: вручную') !== false);
cdc_screen_check('график 30 дней нарисован', substr_count($html2, '<polyline') >= 2,
    (string) substr_count($html2, '<polyline'));
cdc_screen_check('сумма подписчиков 150 в плитке', strpos($html2, '<b>150</b>') !== false);
cdc_screen_check('токен показан маской', strpos($html2, '1234567890:…BBBB') !== false);
cdc_screen_check('полного токена в HTML нет', strpos($html2, $fakeToken) === false);
cdc_screen_check('нет предупреждений PHP во втором рендере',
    stripos($html2, 'Warning:') === false && stripos($html2, 'Fatal error') === false
    && stripos($html2, 'Deprecated:') === false);

/* Уборка: канал, снимки и токен возвращаем как было. */
calcdoc_social_channel_delete($demoId);

global $wpdb;

$wpdb->delete(calcdoc_core_table('social_snapshots'), array('channel_id' => $demoId), array('%s'));
$wpdb->delete(calcdoc_core_table('social_marks'), array('channel_id' => $demoId), array('%s'));

if ($botBefore === null) {
    delete_option(CALCDOC_SOCIAL_BOT_OPTION);
} else {
    update_option(CALCDOC_SOCIAL_BOT_OPTION, $botBefore, false);
}

echo PHP_EOL . 'временный канал ' . $demoId . ' удалён, файлы: ' . $out_dir . PHP_EOL;

