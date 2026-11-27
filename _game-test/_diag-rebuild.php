<?php
/* _diag-rebuild.php — прямой прогон пересборки карточек БЕЗ панели: сохраняет страницу блога
   и rss.xml, вызывает blog_cards_rebuild() на настоящих данных, печатает отчёт и возвращает
   файлы как было. Рядом кладёт «до» и «после» — чтобы можно было сравнить построчно.

   Запуск: php _game-test\_diag-rebuild.php */

declare(strict_types=1);

$site = dirname(__DIR__);
require $site . '/admin-panel-x7k2/inc/config.php';
require $site . '/admin-panel-x7k2/inc/media.php';
require $site . '/admin-panel-x7k2/inc/article-template.php';
require $site . '/admin-panel-x7k2/inc/articles.php';
require $site . '/admin-panel-x7k2/inc/publish.php';

$hub = SITE_ROOT . '/blog/index.html';
$rss = SITE_ROOT . '/rss.xml';
$hubBefore = is_file($hub) ? (string)file_get_contents($hub) : '';
$rssBefore = is_file($rss) ? (string)file_get_contents($rss) : null;
file_put_contents(__DIR__ . '/_diag-hub-before.html', $hubBefore);

$res = blog_cards_rebuild(articles_all()['articles']);

file_put_contents(__DIR__ . '/_diag-hub-after.html', is_file($hub) ? (string)file_get_contents($hub) : '');

/* Возвращаем как было: диагностика ничего не должна оставлять после себя. */
file_put_contents($hub, $hubBefore);
if ($rssBefore === null) { @unlink($rss); } else { file_put_contents($rss, $rssBefore); }

echo 'ok      : ' . ($res['ok'] ? 'да' : 'нет') . "\n";
echo 'ошибка  : ' . (string)$res['error'] . "\n";
echo 'changed : ' . (string)$res['changed'] . "\n";
echo 'файлы   : ' . implode(', ', (array)$res['files']) . "\n";
echo 'копия   : ' . (string)$res['backup'] . "\n";
echo 'отчёт   : ' . json_encode($res['report'], JSON_UNESCAPED_UNICODE) . "\n";
foreach ((array)$res['notes'] as $n) { echo 'заметка : ' . $n . "\n"; }
echo "сравнение: ..\\_game-test\\_diag-hub-before.html ↔ _diag-hub-after.html\n";
