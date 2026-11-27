<?php
/* tick-test.php — сухая проверка articles_queue_tick() без публикации (CLI).
   Запуск: php -d extension=pdo_sqlite _game-test/tick-test.php
   Тик только помечает готовые статьи статусом `ready`; страницы он не создаёт. */
declare(strict_types=1);

$panel = __DIR__ . '/../admin-panel-x7k2';
require $panel . '/inc/config.php';
require $panel . '/inc/media.php';
require $panel . '/inc/article-template.php';
require_once $panel . '/inc/articles.php';
require_once $panel . '/inc/articles-queue.php';

$res = articles_queue_tick();
echo 'ok=' . (isset($res['ok']) ? ($res['ok'] ? '1' : '0') : '?') . "\n";
echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
