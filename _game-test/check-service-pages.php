<?php
/* _game-test/check-service-pages.php — служебные страницы (для сканера): подтверждения
   Google/Яндекс и шаблон генератора не должны попадать в «сироты». Ничего не пишет.
   Запуск: php _game-test\check-service-pages.php */
declare(strict_types=1);
$inc = dirname(__DIR__) . '/admin-panel-x7k2/inc/';
require $inc . 'config.php';
require $inc . 'auth.php';
require $inc . 'ui.php';
require $inc . 'ads.php';

$svc = ads_service_pages();
$need = array('/google4975606b16bf6ff1.html', '/generators/_template.html', '/yandex_3b32a6793b16fb8b.html', '/offline.html', '/privacy/');
$ok = 0; $fail = 0;
foreach ($need as $u) {
    $has = in_array($u, $svc, true);
    echo ($has ? 'OK   ' : 'FAIL ') . $u . PHP_EOL;
    $has ? $ok++ : $fail++;
}
echo 'служебных страниц в списке: ' . count($svc) . PHP_EOL;
echo 'ИТОГ: OK=' . $ok . ' FAIL=' . $fail . PHP_EOL;
exit($fail > 0 ? 1 : 0);
