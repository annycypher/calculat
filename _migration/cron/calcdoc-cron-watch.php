<?php
/**
 * calcdoc-cron-watch.php — сторож маркера G4 (cd_last_cron_run).
 *
 * Зачем: маркер cd_last_cron_run пишет только калкдок-драйвер
 * (~/calcdoc-cron-driver.sh) после успешного «wp cron event run --due-now».
 * Если панельный cron перестал запускать драйвер или события WP-Cron начали
 * падать, маркер просто стареет — и об этом никто не узнаёт. Сторож читает
 * маркер и, если он старше порога, сообщает об этом тремя путями:
 *
 *   1) письмо на cd_alert_email (иначе admin_email, если тот не заглушка);
 *   2) строка в ~/calcdoc-alerts.log — видно по SSH в любой момент;
 *   3) Telegram владельцу бота — best-effort: на RU-хостинге исходящие к
 *      api.telegram.org часто закрыты, поэтому канал не основной.
 *
 * Плюс публичная проверка без секретов: https://calc-doc.ru/api/health.php
 * (исходник _migration\wp-root\api\health.php), HTTP 503 при протухшем маркере.
 *
 * Запуск (wp-cli даёт полный контекст WordPress, поэтому доступны
 * calcdoc_tg_users()/calcdoc_tg_send() из inc/bot.php):
 *
 *   php8.2 ~/wp-cli.phar --path=~/public_html eval-file ~/calcdoc-cron-watch.php
 *
 * Переменные окружения:
 *   WD_LIMIT    порог в секундах (по умолчанию 1800 = 30 мин);
 *   WD_DRY=1    ничего не отправлять, только напечатать, что было бы отправлено;
 *   WD_SIM_AGE  подменить возраст маркера (сек) — для проверки пути алерта.
 *
 * Коды выхода всегда 0 (кроме запуска вне WordPress): сторож вызывается из
 * драйвера и не должен его ронять. Повторный алерт — не чаще раза в 6 часов
 * (опция cd_cron_alert_sent).
 *
 * Исходник для заливки: _migration\cron\calcdoc-cron-watch.php.
 */

if (!defined('ABSPATH')) {
    fwrite(STDERR, "WD_FAIL: запускать через wp eval-file\n");
    exit(1);
}

$cd_limit = 1800;
$cd_env   = getenv('WD_LIMIT');

if (is_string($cd_env) && $cd_env !== '' && ctype_digit($cd_env)) {
    $cd_limit = (int) $cd_env;
}

$cd_dry = getenv('WD_DRY') === '1';
$cd_now = time();
$cd_ts  = (int) get_option('cd_last_cron_run', 0);
$cd_sim = getenv('WD_SIM_AGE');

if (is_string($cd_sim) && $cd_sim !== '' && ctype_digit($cd_sim)) {
    $cd_ts = $cd_now - (int) $cd_sim;
}

$cd_age   = $cd_ts > 0 ? max(0, $cd_now - $cd_ts) : -1;
$cd_stale = $cd_age < 0 || $cd_age > $cd_limit;

if (!$cd_stale) {
    echo 'WD_OK age=' . $cd_age . 's limit=' . $cd_limit . "s\n";
    exit(0);
}

$cd_throttle = 21600;
$cd_last     = (int) get_option('cd_cron_alert_sent', 0);

if ($cd_last > 0 && $cd_now - $cd_last < $cd_throttle) {
    echo 'WD_THROTTLED age=' . $cd_age . 's last_alert='
        . (int) round(($cd_now - $cd_last) / 60) . "m\n";
    exit(0);
}

$cd_when = $cd_ts > 0 ? wp_date('d.m.Y H:i', $cd_ts) : 'маркер не записан ни разу';

$cd_text = '<b>calc-doc.ru: WP-Cron молчит</b>' . "\n"
    . 'Маркер cd_last_cron_run: ' . $cd_when . "\n"
    . ($cd_age >= 0 ? 'Возраст: ' . (int) round($cd_age / 60) . " мин\n" : '')
    . 'Порог: ' . (int) round($cd_limit / 60) . " мин\n"
    . "Проверить: https://calc-doc.ru/api/health.php\n"
    . 'Панель: https://calc-doc.ru/wp-admin/admin.php?page=calcdoc-health';

$cd_plain = wp_strip_all_tags($cd_text);

/** Получатель почты: опция cd_alert_email, иначе admin_email (если он не заглушка). */
$cd_mail = trim((string) get_option('cd_alert_email', ''));

if ($cd_mail === '') {
    $cd_mail = trim((string) get_option('admin_email', ''));
}

$cd_mail_ok = $cd_mail !== '' && filter_var($cd_mail, FILTER_VALIDATE_EMAIL)
    && strpos($cd_mail, '.local') === false && strpos($cd_mail, 'example.') === false;

if ($cd_dry) {
    echo 'WD_DRY age=' . $cd_age . 's mail=' . ($cd_mail_ok ? $cd_mail : 'нет адреса') . "\n"
        . $cd_plain . "\n";
    exit(0);
}

// Локальный лог алертов: читается по SSH даже когда почта и Telegram врут.
$cd_log_file = dirname(rtrim(ABSPATH, '/')) . '/calcdoc-alerts.log';
@file_put_contents(
    $cd_log_file,
    '[' . wp_date('Y-m-d H:i:s') . '] age=' . $cd_age . 's ' . $cd_plain . "\n\n",
    FILE_APPEND
);

$cd_done = array();

if ($cd_mail_ok && function_exists('wp_mail')) {
    $cd_ok = wp_mail(
        $cd_mail,
        'calc-doc.ru: WP-Cron не отчитывается (' . (int) round(max(0, $cd_age) / 60) . ' мин)',
        $cd_plain
    );

    $cd_done[] = 'mail=' . ($cd_ok ? 'ok' : 'fail') . '(' . $cd_mail . ')';
} else {
    $cd_done[] = 'mail=skip(нет рабочего адреса)';
}

// Telegram: на проде api.telegram.org недоступен (RU-хостинг), поэтому только
// как дополнительный канал — падение здесь ничего не блокирует.
if (function_exists('calcdoc_tg_send') && function_exists('calcdoc_tg_users')) {
    $cd_chats = array();

    foreach (calcdoc_tg_users() as $cd_u) {
        if ((string) ($cd_u['role'] ?? '') === 'owner') {
            $cd_chats[] = (int) $cd_u['id'];
        }
    }

    if (count($cd_chats) > 0) {
        $cd_r = calcdoc_tg_send($cd_chats[0], $cd_text);
        $cd_done[] = 'tg=' . (empty($cd_r['ok']) ? 'fail:' . (string) ($cd_r['error'] ?? '') : 'ok');
    } else {
        $cd_done[] = 'tg=skip(нет получателей)';
    }
} else {
    $cd_done[] = 'tg=skip(бот не загружен)';
}

update_option('cd_cron_alert_sent', $cd_now, false);

echo 'WD_ALERT age=' . $cd_age . 's ' . implode(' ', $cd_done) . "\n";
exit(0);
