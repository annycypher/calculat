<?php
/**
 * _migration/_tools/block-a-screen.php — рендер экрана «Статьи» без браузера
 * (как admin-smoke.php: проверка разметки и сохранение HTML для скриншота).
 *
 * Запуск: php _migration\_tools\block-a-screen.php
 * Пишет: shots\block-a\articles-empty.html, shots\block-a\articles-ready.html
 * и печатает список проверок в консоль.
 */

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(1);

$out_dir = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\shots\block-a';

if (!is_dir($out_dir)) {
    mkdir($out_dir, 0777, true);
}

/**
 * Рендер экрана «Статьи» в строку.
 */
function cd_block_a_render(): string
{
    ob_start();
    calcdoc_screen_articles();

    return (string) ob_get_clean();
}

/**
 * Сохранить фрагмент как самостоятельную HTML-страницу (для скриншота).
 */
function cd_block_a_save(string $file, string $html): void
{
    ob_start();
    calcdoc_admin_css();
    $css = (string) ob_get_clean();
    $css = preg_replace('#^<style>|</style>$#', '', trim($css));

    $page = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<title>CalcDoc — Статьи</title>'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/common.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/forms.min.css">'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/list-tables.min.css">'
        . '<style>body{background:#f0f0f1;padding:20px;font-family:-apple-system,Segoe UI,Arial,sans-serif}'
        . $css . '</style></head><body class="wp-admin wp-core-ui" style="--wp-admin-theme-color:#3858e9;'
        . '--wp-admin-theme-color--rgb:56,88,233;--wp-admin-theme-color-darker-10:#2145e6;'
        . '--wp-admin-theme-color-darker-20:#183ad6">' . $html . '</body></html>';

    file_put_contents($file, $page);
}

/**
 * Создать «созревшую» статью для проверки кнопки (дата правится в базе — только Local).
 */
function cd_block_a_test_post(): int
{
    global $wpdb;

    $id = wp_insert_post(array(
        'post_type'   => 'post',
        'post_status' => 'future',
        'post_title'  => 'CD test queue (скриншот)',
        'post_date'   => date('Y-m-d H:i:s', (int) current_time('timestamp') + 2 * HOUR_IN_SECONDS),
    ), true);

    if (is_wp_error($id)) {
        echo 'ошибка вставки: ' . $id->get_error_message() . PHP_EOL;
        exit(1);
    }

    $wpdb->update(
        $wpdb->posts,
        array(
            'post_date'     => date('Y-m-d H:i:s', (int) current_time('timestamp') - HOUR_IN_SECONDS),
            'post_date_gmt' => gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS),
        ),
        array('ID' => (int) $id)
    );

    clean_post_cache((int) $id);

    return (int) $id;
}

function cd_block_a_check(string $label, bool $ok): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . PHP_EOL;
}

$html = cd_block_a_render();
cd_block_a_save($out_dir . '\articles-empty.html', $html);

echo '=== состояние без созревших статей (' . strlen($html) . ' B)' . PHP_EOL;
cd_block_a_check('блок очереди есть', strpos($html, 'cd-queue') !== false);
cd_block_a_check('счётчики 22/0/9/2',
    strpos($html, 'Опубликовано: <b>22</b>') !== false
    && strpos($html, 'готовы к публикации: <b>0</b>') !== false
    && strpos($html, 'запланировано: <b>9</b>') !== false
    && strpos($html, 'черновиков без даты: <b>2</b>') !== false);
cd_block_a_check('кнопка «Опубликовать созревшие» заблокирована',
    (bool) preg_match('#Опубликовать созревшие</button>#u', $html)
    && (bool) preg_match('#<button class="button button-primary" disabled>Опубликовать созревшие#u', $html));
cd_block_a_check('переключатель автомата включён (выключенный автомат)',
    (bool) preg_match('#name="cd_auto_off" value="1" checked#u', $html));
cd_block_a_check('строка состояния автомата', strpos($html, 'Автомат публикации: выключен.</b>') !== false);
cd_block_a_check('правило недели показано', strpos($html, 'одна статья в неделю') !== false);
cd_block_a_check('нет предупреждений PHP',
    stripos($html, 'Warning:') === false && stripos($html, 'Fatal error') === false
    && stripos($html, 'Deprecated:') === false);

/* Состояние «есть созревшая»: временная статья. */
$test_id = cd_block_a_test_post();
$html2   = cd_block_a_render();
cd_block_a_save($out_dir . '\articles-ready.html', $html2);

echo PHP_EOL . '=== состояние с одной созревшей статьёй (' . strlen($html2) . ' B)' . PHP_EOL;
cd_block_a_check('счётчик готовых = 1', strpos($html2, 'готовы к публикации: <b>1</b>') !== false);
cd_block_a_check('статья в списке', strpos($html2, 'CD test queue (скриншот)') !== false);
cd_block_a_check('кнопка активна и с числом',
    (bool) preg_match('#>Опубликовать созревшие \(1\)</button>#u', $html2));
cd_block_a_check('текст подтверждения содержит статью',
    (bool) preg_match('#window\.confirm\(.*CD test queue \(скриншот\)#u', $html2));
cd_block_a_check('есть кнопка «Опубликовать всё равно»', strpos($html2, 'Опубликовать всё равно') !== false);
cd_block_a_check('нет предупреждений PHP',
    stripos($html2, 'Warning:') === false && stripos($html2, 'Fatal error') === false);

wp_delete_post($test_id, true);

echo PHP_EOL . 'временная статья #' . $test_id . ' удалена' . PHP_EOL;
echo 'файлы: ' . $out_dir . PHP_EOL;
