<?php
/* publish-article-cli.php — публикация статьи из очереди без панели (CLI, для заливки на прод).
   Запуск: php _game-test/publish-article-cli.php art-vznosy-ip-2026 2026-10-22
   Второй аргумент — дата публикации (пишется в fields.date_published и в JSON-LD).
   Код тот же, что у кнопки «Опубликовать» в панели: article_publish() из inc/publish.php. */
declare(strict_types=1);

$panel = __DIR__ . '/../admin-panel-x7k2';
require $panel . '/inc/config.php';
require $panel . '/inc/media.php';
require $panel . '/inc/article-template.php';
require_once $panel . '/inc/articles.php';
require_once $panel . '/inc/publish.php';

$id   = (string)($argv[1] ?? '');
$date = (string)($argv[2] ?? '');
if ($id === '') { fwrite(STDERR, "Укажите id статьи\n"); exit(1); }

$a = articles_find($id);
if (!is_array($a) || !isset($a['fields'])) { fwrite(STDERR, "Статья не найдена: $id\n"); exit(1); }

$f   = (array)$a['fields'];
$old = (string)($f['date_published'] ?? '');
if ($date !== '') { $f['date_published'] = $date; }

echo 'slug=' . (string)($f['slug'] ?? '') . ' status=' . (string)($a['status'] ?? '')
   . ' date_published=' . (string)$f['date_published'] . ' (было ' . $old . ')' . "\n";

$res = article_publish($f, $id);
echo 'ok=' . (!empty($res['ok']) ? '1' : '0') . ' error=' . (string)$res['error'] . "\n";
foreach ((array)$res['steps'] as $st) { echo '  + ' . (string)$st['what'] . "\n"; }
foreach ((array)$res['notes'] as $n) { echo '  ! ' . (string)$n . "\n"; }
exit(!empty($res['ok']) ? 0 : 1);
