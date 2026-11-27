<?php
/**
 * api/health.php на WordPress — публичная проверка «жив ли WP-Cron».
 *
 * Зачем файл: маркер cd_last_cron_run пишет ~/calcdoc-cron-driver.sh по
 * расписанию панели. Если панельный cron упал или замолчал, сайт продолжает
 * открываться, а фоновая работа (бот, напоминания, GSC, PSI, статьи) стоит.
 * Этот адрес отдаёт возраст маркера в машинно-читаемом виде, чтобы его мог
 * проверить любой внешний монитор или человек браузером:
 *
 *   GET /api/health.php
 *
 *   ok / status / cron_age_sec / cron_limit_sec / cron_last_run / checked_at
 *
 * HTTP 200 — cron в норме, HTTP 503 — маркер старше порога или его нет.
 * Секретов в ответе нет: только возраст маркера и время проверки.
 *
 * Файл кладётся в корень сайта как api/health.php. Исходник для заливки:
 * _migration\wp-root\api\health.php. Заливать ПОСЛЕ синхронизации статики,
 * иначе общий sync вернёт статику поверх (как было со api/stats.php).
 */

declare(strict_types=1);

$cd_root = dirname(__DIR__);

/** Порог молчания cron в секундах: 30 минут. */
const CALCDOC_HEALTH_LIMIT = 1800;

/** Ответ JSON и выход. */
function calcdoc_health_out(array $data, int $code): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!is_file($cd_root . '/wp-load.php')) {
    calcdoc_health_out(array('ok' => false, 'status' => 'error', 'error' => 'wp_missing'), 500);
}

require $cd_root . '/wp-load.php';

$cd_now = time();
$cd_ts  = (int) get_option('cd_last_cron_run', 0);
$cd_age = $cd_ts > 0 ? max(0, $cd_now - $cd_ts) : null;
$cd_bad = $cd_age === null || $cd_age > CALCDOC_HEALTH_LIMIT;

calcdoc_health_out(array(
    'ok'             => !$cd_bad,
    'status'         => $cd_age === null ? 'never' : ($cd_bad ? 'stale' : 'ok'),
    'cron_age_sec'   => $cd_age,
    'cron_limit_sec' => CALCDOC_HEALTH_LIMIT,
    'cron_last_run'  => $cd_ts > 0 ? gmdate('c', $cd_ts) : null,
    'checked_at'     => gmdate('c', $cd_now),
), $cd_bad ? 503 : 200);
