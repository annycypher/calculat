<?php
/**
 * _migration/_tools/block-d-screen.php — рендер экрана «Соцсети» без браузера.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-d-screen.php
 *
 * Что проверяет: экран отдаёт HTML, в нём есть карточки бота (приём, белый список,
 * напоминания), все нужные формы с nonce, и нигде не печатается полный токен.
 * Результат печатается, файл HTML не создаётся.
 */

$admins = get_users(array('role' => 'administrator', 'number' => 1, 'fields' => 'ID'));

if (count($admins) === 0) {
    echo '  FAIL нет ни одного администратора' . PHP_EOL;
    return;
}

/* В WP-CLI is_admin() = false, поэтому inc/admin.php не подключён: подключаем сами. */
if (!function_exists('calcdoc_screen_social')) {
    require_once CALCDOC_CORE_DIR . '/inc/admin.php';
}

wp_set_current_user((int) $admins[0]);

try {
    ob_start();
    calcdoc_screen_social();
    $html = (string) ob_get_clean();
} catch (Throwable $e) {
    ob_end_clean();
    echo '  FAIL рендер упал: ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')' . PHP_EOL;
    return;
}

/** Печать проверки. */
function cds_check(string $label, bool $ok, string $extra = ''): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

echo 'HTML: ' . strlen($html) . ' байт' . PHP_EOL;

cds_check('экран рендерится', strlen($html) > 5000);
cds_check('карточка «Приём сообщений»', strpos($html, 'Приём сообщений') !== false);
cds_check('кнопка включения/выключения', strpos($html, 'приём сообщений') !== false);
cds_check('блок «Белый список бота»', strpos($html, 'Белый список бота') !== false);
cds_check('форма выдачи доступа', strpos($html, 'name="cd_tg_id"') !== false);
cds_check('блок «Напоминания»', strpos($html, 'Проверить напоминания (без отправки)') !== false);
cds_check('nonce приёма сообщений', strpos($html, 'name="_wpnonce"') !== false);
cds_check('состояние offset видно', strpos($html, 'offset:') !== false);

$token = calcdoc_social_token();

if ($token !== '') {
    cds_check('полного токена в разметке нет', strpos($html, $token) === false);
    cds_check('маска токена есть', strpos($html, calcdoc_social_token_mask($token)) !== false);
}

cds_check('журнал соцсетей не сломан', strpos($html, 'Соцсети') !== false);
cds_check('ошибок PHP в разметке нет', stripos($html, 'Fatal error') === false && stripos($html, 'Warning:') === false);

/* Самостоятельная HTML-страница для скриншота (как в block-c-screen.php). */
$out_dir = 'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\shots\\block-d';

if (!is_dir($out_dir)) {
    mkdir($out_dir, 0777, true);
}

ob_start();
calcdoc_admin_css();
$css = (string) ob_get_clean();
$css = (string) preg_replace('#^<style>|</style>$#', '', trim($css));

$page = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
    . '<title>CalcDoc — Соцсети (бот)</title>'
    . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/common.min.css">'
    . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/forms.min.css">'
    . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/list-tables.min.css">'
    . '<style>body,body.wp-admin{background:#f0f0f1;padding:20px;min-width:0;max-width:100vw;'
    . 'font-family:-apple-system,Segoe UI,Arial,sans-serif}'
    . '@media (max-width:600px){.cd-soc-form input[type=text],.cd-soc-form input[type=number],'
    . '.cd-soc-form input[type=password],.cd-soc-form select{max-width:100%}}'
    . $css . '</style></head><body class="wp-admin wp-core-ui" style="--wp-admin-theme-color:#3858e9;'
    . '--wp-admin-theme-color--rgb:56,88,233;--wp-admin-theme-color-darker-10:#2145e6;'
    . '--wp-admin-theme-color-darker-20:#183ad6">' . $html . '</body></html>';

file_put_contents($out_dir . '\\social-bot.html', $page);
echo '  OK   HTML для скриншота: ' . $out_dir . '\\social-bot.html (' . strlen($page) . ' B)' . PHP_EOL;

/* Отдельная страница только с блоком бота: скриншот без прокрутки по каналам. */
$pos = strpos($html, '<h3 style="margin-bottom:4px">Приём сообщений</h3>');

if ($pos !== false) {
    $part = substr($html, $pos);
    $partPage = '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<title>CalcDoc — бот (фрагмент)</title>'
        . '<link rel="stylesheet" href="http://calcdocwp.local/wp-admin/css/forms.min.css">'
        . '<style>html,body{min-width:0;max-width:100%;margin:0;background:#f0f0f1;padding:16px;'
        . 'font-family:-apple-system,Segoe UI,Arial,sans-serif;font-size:13px;color:#1d2327}'
        . 'h3{margin:18px 0 8px;font-size:16px}.button{display:inline-block;padding:4px 10px;border:1px solid #2271b1;'
        . 'border-radius:3px;background:#f6f7f7;color:#2271b1;font-size:13px;line-height:1.8;cursor:pointer}'
        . '.button-primary{background:#2271b1;color:#fff;border-color:#2271b1}'
        . '@media (max-width:600px){.cd-soc-form input[type=text],.cd-soc-form input[type=number],'
        . '.cd-soc-form input[type=password],.cd-soc-form select{max-width:100%}}'
        . $css . '</style></head><body class="wp-admin wp-core-ui">' . $part . '</body></html>';

    file_put_contents($out_dir . '\\social-bot-part.html', $partPage);
    echo '  OK   HTML блока бота: ' . $out_dir . '\\social-bot-part.html (' . strlen($partPage) . ' B)' . PHP_EOL;
}
