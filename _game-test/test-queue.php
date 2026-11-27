<?php
/* test-queue.php — проверка тика очереди на «сегодняшней» дате с восстановлением файла. */
declare(strict_types=1);
$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/articles.php';
require $root . '/admin-panel-x7k2/inc/articles-queue.php';

$file = CONTENT_DIR . '/articles.json';
$bak  = (string)file_get_contents($file);
if ($bak === '') { fwrite(STDERR, "нет articles.json\n"); exit(1); }
$shaBefore = hash('sha256', $bak);

$list = articles_all()['articles'];
$found = 0;
foreach ($list as $i => $a) {
    if ((string)($a['fields']['slug'] ?? '') === 'vznosy-ip-2026') {
        $list[$i]['publish_at'] = date('Y-m-d');
        $list[$i]['status']     = 'scheduled';
        $found++;
    }
}
if ($found !== 1) { fwrite(STDERR, "тестовая статья не найдена\n"); exit(1); }
if (!articles_save_all($list)) { fwrite(STDERR, "не записал тестовую копию\n"); exit(1); }

$res   = articles_queue_tick();
$after = articles_find('art-vznosy-ip-2026');
$ok    = ((string)($after['status'] ?? '') === 'ready');

file_put_contents($file, $bak);
$shaAfter = hash('sha256', (string)file_get_contents($file));

echo json_encode(array(
    'tick' => $res,
    'status_after' => (string)($after['status'] ?? ''),
    'ok' => $ok,
    'restored' => ($shaBefore === $shaAfter),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";

exit(($ok && $shaBefore === $shaAfter) ? 0 : 1);
