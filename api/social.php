<?php
/* api/social.php — публичный список каналов для виджета «Соцсети» на страницах сайта.

   Зачем: страницы сайта статические (HTML), поэтому список каналов виджет берёт
   отдельным запросом. Источник тот же, что у раздела «Соцсети» в админке и у меню
   бота — content/social/channels.json. Добавили канал в панели — он появился
   в виджете, в карточках панели и в боте, код править не нужно.

   Что отдаём (только публичные поля, ничего секретного):
     { "ok": true, "updated": "2026-10-26 15:24:23",
       "channels": [ { "platform": "vk", "name": "ВКонтакте",
                       "title": "ВКонтакте — сообщество CalcDoc",
                       "url": "https://vk.ru/calcdoc" } ] }

   Правила:
     • канал выключен в панели (enabled=false) — в ответ не попадает;
     • ссылка пустая (ещё не завели) — в ответ не попадает, чтобы в виджете
       не было строк-пустышек;
     • telegram.json (токен @CalcDoc_bot) здесь НЕ читается вообще: публичному
       виджету нужны только названия и ссылки;
     • ответ кэшируется на 5 минут — правка в панели доезжает до сайта быстро,
       а лишних запросов к диску нет.

   Совместимость: PHP 5.6–8.x (без стрелочных функций и типизированных свойств).
*/

date_default_timezone_set('Europe/Moscow');

$TTL = 300;                 // секунды кэша на стороне браузера/CDN
$MAX = 12;                  // больше каналов в панель не влезет

/** Ответ JSON и выход. */
function social_api_out($data, $code)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* Подписи площадок — те же, что в панели (inc/social.php, social_platforms()).
   Неизвестная площадка не ломает виджет: показываем «Другая площадка». */
$PLATFORMS = array(
    'telegram'  => 'Telegram',
    'vk'        => 'ВКонтакте',
    'max'       => 'MAX',
    'whatsapp'  => 'WhatsApp',
    'instagram' => 'Instagram',
    'dzen'      => 'Дзен',
    'vc'        => 'vc.ru',
    'youtube'   => 'YouTube',
);

$registry = dirname(__DIR__) . '/content/social/channels.json';

header('Cache-Control: public, max-age=' . $TTL);

if (!is_file($registry)) {
    social_api_out(array('ok' => false, 'error' => 'registry_missing', 'channels' => array()), 200);
}

$raw = @file_get_contents($registry);
if ($raw === false) {
    social_api_out(array('ok' => false, 'error' => 'registry_unreadable', 'channels' => array()), 200);
}

$data = json_decode((string)$raw, true);
if (!is_array($data) || !isset($data['channels']) || !is_array($data['channels'])) {
    social_api_out(array('ok' => false, 'error' => 'registry_broken', 'channels' => array()), 200);
}

$out = array();
foreach ($data['channels'] as $c) {
    if (!is_array($c)) { continue; }
    if (empty($c['enabled'])) { continue; }

    $url = isset($c['url']) ? trim((string)$c['url']) : '';
    if ($url === '' || !preg_match('#^https?://#i', $url)) { continue; }

    $platform = isset($c['platform']) ? strtolower(trim((string)$c['platform'])) : '';
    $out[] = array(
        'platform' => $platform,
        'name'     => isset($PLATFORMS[$platform]) ? $PLATFORMS[$platform] : 'Другая площадка',
        'title'    => isset($c['title']) ? trim((string)$c['title']) : '',
        'url'      => $url,
    );
    if (count($out) >= $MAX) { break; }
}

social_api_out(array(
    'ok'       => true,
    'updated'  => isset($data['updated']) ? (string)$data['updated'] : '',
    'channels' => $out,
), 200);
