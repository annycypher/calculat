<?php
/**
 * api/stats.php на WordPress — старый адрес счётчика CalcDoc (БЛОК F2).
 *
 * Зачем файл: статические страницы и их кэш в браузерах просят именно
 * /api/stats.php. После переезда данные живут в таблицах wp_cd_stats_*,
 * поэтому файл не читает api/data/*.json, а загружает WordPress и отдаёт
 * тот же JSON, что раньше:
 *
 *   GET /api/stats.php          — учесть визит и вернуть цифры;
 *   GET /api/stats.php?peek=1   — только вернуть цифры;
 *   GET /api/stats.php?p=/path/ — записать просмотр странице.
 *
 * Ответ: ok, date, visits, users, hits, tools, visits_total, hits_total,
 * users_all_time, recorded, sources, devices, newcomers, returning.
 *
 * Файл кладётся в корень сайта как api/stats.php. Исходник для заливки:
 * _migration\wp-root\api\stats.php. Заливать ПОСЛЕ синхронизации статики,
 * иначе общий sync вернёт старую файловую версию.
 */

declare(strict_types=1);

$cd_root = dirname(__DIR__);

/** Ответ JSON и выход. */
function calcdoc_stats_bridge_out(array $data, int $code): void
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
    calcdoc_stats_bridge_out(array('ok' => false, 'error' => 'wp_missing'), 500);
}

require $cd_root . '/wp-load.php';

if (!function_exists('calcdoc_stats_http_payload')) {
    calcdoc_stats_bridge_out(array('ok' => false, 'error' => 'plugin_missing'), 500);
}

try {
    calcdoc_stats_bridge_out(calcdoc_stats_http_payload(), 200);
} catch (Throwable $e) {
    calcdoc_stats_bridge_out(array('ok' => false, 'error' => 'storage'), 200);
}
