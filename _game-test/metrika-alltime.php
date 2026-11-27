<?php
/* metrika-alltime.php — разово обновить и показать «пользователей за всё время».
   Токен берётся из content/secrets.json, в вывод не попадает. Запуск: php _game-test\metrika-alltime.php */
declare(strict_types=1);

define('SITE', dirname(__DIR__));
require SITE . '/admin-panel-x7k2/inc/config.php';
require SITE . '/admin-panel-x7k2/inc/metrika.php';

$r = metrika_all_time(false);
echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
