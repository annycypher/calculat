<?php
/* stats-peek.php — проверить ответ /api/stats.php без записи визита (peek=1). */
declare(strict_types=1);

$_GET['peek'] = '1';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTP_USER_AGENT'] = 'test';

require dirname(__DIR__) . '/api/stats.php';
