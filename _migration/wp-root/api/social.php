<?php
/**
 * api/social.php на WordPress — старый адрес реестра каналов (БЛОК E).
 *
 * Зачем файл: статические страницы (и их кэш в браузерах) просят именно
 * /api/social.php. После переезда реестр живёт в опции calcdoc_social_channels,
 * поэтому файл больше не читает content/social/channels.json, а загружает
 * WordPress и отдаёт тот же JSON, что REST-маршрут /wp-json/calcdoc/v1/social.
 *
 * Ответ не меняется: { ok, updated, channels: [{platform,name,title,url}] }.
 * Кэш — 5 минут, как раньше. Секретов в ответе нет.
 *
 * Файл кладётся в корень сайта как api/social.php. Исходник для заливки:
 * _migration\wp-root\api\social.php. Заливать ПОСЛЕ синхронизации статики,
 * иначе общий sync вернёт старую файловую версию.
 */

declare(strict_types=1);

$cd_root = dirname(__DIR__);

/**
 * Ответ JSON и выход.
 *
 * @param array<string, mixed> $data
 */
function calcdoc_social_bridge_out(array $data, int $code): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!is_file($cd_root . '/wp-load.php')) {
    calcdoc_social_bridge_out(array('ok' => false, 'error' => 'wp_missing', 'channels' => array()), 500);
}

require $cd_root . '/wp-load.php';

if (!function_exists('calcdoc_social_widget_payload')) {
    calcdoc_social_bridge_out(array('ok' => false, 'error' => 'plugin_missing', 'channels' => array()), 500);
}

calcdoc_social_bridge_out(calcdoc_social_widget_payload(), 200);
