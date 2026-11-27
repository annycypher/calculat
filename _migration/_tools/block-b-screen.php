<?php
/**
 * _migration/_tools/block-b-screen.php — рендер экрана «Programmatic» без браузера
 * (как block-a-screen.php: проверка разметки и сохранение HTML для скриншота).
 *
 * Запуск: php _migration\_tools\block-b-screen.php
 * Пишет: shots\block-b\pgen-calm.html, shots\block-b\pgen-frozen.html
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$out_dir = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots\block-b';

if (!is_dir($out_dir)) {
    mkdir($out_dir, 0777, true);
}

/**
 * Рендер экрана «Programmatic» в строку.
 */
function cdb_screen_render(): string
{
    ob_start();
    calcdoc_screen_pgen();

    return (string) ob_get_clean();
}

/**
 * Сохранить фрагмент как самостоятельную HTML-страницу (для скриншота).
 */
function cdb_screen_save(string $file, string $html): void
{
    ob_start();
    calcdoc_admin_css();
    $css = (string) ob_get_clean();
    $css = (string) preg_replace('#^<style>|</style>$#', '', trim($css));

    $page = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<title>CalcDoc — Programmatic</title>'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/common.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/forms.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/list-tables.min.css">'
        . '<style>body{background:#f0f0f1;padding:20px;font-family:-apple-system,Segoe UI,Arial,sans-serif}'
        . $css . '</style></head><body class="wp-admin wp-core-ui" style="--wp-admin-theme-color:#3858e9;'
        . '--wp-admin-theme-color--rgb:56,88,233;--wp-admin-theme-color-darker-10:#2145e6;'
        . '--wp-admin-theme-color-darker-20:#183ad6">' . $html . '</body></html>';

    file_put_contents($file, $page);
}

function cdb_screen_check(string $label, bool $ok): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;
}

/**
 * Пункт «Programmatic» в подменю CalcDoc (проверяем саму регистрацию меню).
 */
function cdb_menu_has_pgen(): bool
{
    if (empty($GLOBALS['submenu']['calcdoc'])) {
        calcdoc_admin_menu();
    }

    foreach ((array) ($GLOBALS['submenu']['calcdoc'] ?? array()) as $item) {
        if (isset($item[2]) && $item[2] === 'calcdoc-pgen') {
            return true;
        }
    }

    return false;
}

$html = cdb_screen_render();
cdb_screen_save($out_dir . '\\pgen-calm.html', $html);

echo '=== обычное состояние (' . strlen($html) . ' B)' . PHP_EOL;
cdb_screen_check('пункт меню «Programmatic» зарегистрирован', cdb_menu_has_pgen());
cdb_screen_check('счётчики 20/30/20', strpos($html, '<b>20</b> опубликовано') !== false
    && strpos($html, '<b>30</b> черновиков') !== false
    && strpos($html, 'вне партий: <b>20</b>') !== false);
cdb_screen_check('партий 3, ждут 1', strpos($html, 'партий: <b>3</b>') !== false
    && strpos($html, 'ждут публикации: <b>1</b>') !== false);
cdb_screen_check('блок «Что заблокировано сейчас» пуст',
    strpos($html, 'Что заблокировано сейчас') !== false
    && strpos($html, 'Ничего: таймеры прошли') !== false);
cdb_screen_check('кластер units в таблице', strpos($html, 'Конверсии единиц') !== false);
cdb_screen_check('таймер свободен', strpos($html, 'cd-badge-ok">свободен') !== false);
cdb_screen_check('индексация 6 из 20 (30 %)', strpos($html, '6 из 20 (30 %)') !== false);
cdb_screen_check('порог заморозки показан', strpos($html, 'порог заморозки &lt; 30 %') !== false);
cdb_screen_check('заморозка недоступна (кластер молодой)',
    strpos($html, 'заморозка недоступна: кластер 28 дн. &lt; 30') !== false);
cdb_screen_check('партия p-2026-10-19-1 ждёт', strpos($html, 'p-2026-10-19-1') !== false);
cdb_screen_check('кнопка публикации партии (10)',
    strpos($html, 'Опубликовать партию (10)') !== false);
cdb_screen_check('две опубликованные партии', substr_count($html, 'cd-badge-ok">опубликована') === 2);
cdb_screen_check('форма заморозки с nonce',
    strpos($html, 'action" value="calcdoc_pgen_freeze"') !== false
    && strpos($html, 'name="_wpnonce"') !== false);
cdb_screen_check('кнопка «Отметить публикацию сегодня»',
    strpos($html, 'Отметить публикацию сегодня') !== false);
cdb_screen_check('журнал показан', strpos($html, 'Журнал Programmatic') !== false);
cdb_screen_check('нет предупреждений PHP',
    stripos($html, 'Warning:') === false && stripos($html, 'Fatal error') === false
    && stripos($html, 'Deprecated:') === false);

/* Замороженное состояние: временный кластер, реальные данные не трогаем. */
calcdoc_pgen_cluster_save(array(
    'key'               => 'cdtest',
    'name'              => 'CD test cluster',
    'last_published_at' => calcdoc_pgen_add_days(calcdoc_pgen_today(), -3),
    'frozen_until'      => calcdoc_pgen_add_days(calcdoc_pgen_today(), 20),
    'frozen_at'         => calcdoc_pgen_today(),
    'freeze_reason'     => 'CD test: индексация ниже порога',
));

$html2 = cdb_screen_render();
cdb_screen_save($out_dir . '\\pgen-frozen.html', $html2);

echo PHP_EOL . '=== замороженный кластер (' . strlen($html2) . ' B)' . PHP_EOL;
cdb_screen_check('блок «Что заблокировано» заполнен',
    strpos($html2, 'CD test cluster» заморожен до') !== false);
cdb_screen_check('плашка «до 2026-11-17»',
    strpos($html2, 'cd-badge-bad">до ' . calcdoc_pgen_add_days(calcdoc_pgen_today(), 20)) !== false);
cdb_screen_check('причина заморозки на экране', strpos($html2, 'CD test: индексация ниже порога') !== false);
cdb_screen_check('кнопка «Разморозить»', strpos($html2, '>Разморозить</button>') !== false);
cdb_screen_check('таймер показан как ожидание',
    strpos($html2, 'cd-badge-warn">ждёт до ' . calcdoc_pgen_add_days(calcdoc_pgen_today(), 11)) !== false);

/* Уборка временного кластера. */
$all = calcdoc_pgen_clusters();
unset($all['cdtest']);
update_option(CALCDOC_PGEN_CLUSTERS_OPTION, $all, false);

echo PHP_EOL . 'временный кластер cdtest удалён, файлы: ' . $out_dir . PHP_EOL;
