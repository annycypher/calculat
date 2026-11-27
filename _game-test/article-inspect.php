<?php
/* article-inspect.php — карточка одной статьи по слагу (CLI, только чтение).
   Запуск: php -d extension=pdo_sqlite _game-test/article-inspect.php kak-oplachivaetsya-bolnichnyy */
declare(strict_types=1);

$panel = __DIR__ . '/../admin-panel-x7k2';
require $panel . '/inc/config.php';
require $panel . '/inc/media.php';
require $panel . '/inc/article-template.php';
require_once $panel . '/inc/articles.php';
require_once $panel . '/inc/articles-queue.php';

$slug = (string)($argv[1] ?? '');
if ($slug === '') { fwrite(STDERR, "Укажите слаг\n"); exit(1); }

$art = array();
foreach (articles_all()['articles'] as $a) {
    if ((string)($a['fields']['slug'] ?? '') === $slug) { $art = $a; break; }
}
if (!$art) { fwrite(STDERR, "Не найдено: $slug\n"); exit(1); }

echo 'id=' . (string)$art['id'] . '  status=' . (string)($art['status'] ?? '') . "\n";
echo 'publish_at=' . (string)($art['publish_at'] ?? '—') . '  published_at=' . (string)($art['published_at'] ?? '—') . "\n";
$f = (array)$art['fields'];
foreach (array('title', 'seo_title', 'category', 'author', 'date_published', 'date_modified', 'cover', 'image') as $k) {
    echo '  ' . $k . ' = ' . (string)($f[$k] ?? '—') . "\n";
}
echo '  seo_title_len=' . mb_strlen((string)($f['seo_title'] ?? ''), 'UTF-8')
   . '  excerpt_len=' . mb_strlen((string)($f['excerpt'] ?? ''), 'UTF-8') . "\n";

$types = array();
$hrefs = array();
$plain = '';
foreach ((array)($f['blocks'] ?? array()) as $b) {
    $t = (string)($b['type'] ?? '?');
    $types[$t] = ($types[$t] ?? 0) + 1;
    $strings = array();
    array_walk_recursive($b, function ($v) use (&$strings) {
        if (is_string($v) && $v !== '') { $strings[] = $v; }
    });
    foreach ($strings as $s) {
        $plain .= ' ' . strip_tags($s);
        if (preg_match_all('#href\s*=\s*"([^"]+)"#i', $s, $m)) {
            foreach ($m[1] as $h) { $hrefs[] = $h; }
        }
    }
}
$faq = preg_match('/частые вопросы|вопросы и ответы|FAQ/ui', $plain);
ksort($types);
echo 'блоки: ';
foreach ($types as $t => $n) { echo $t . '=' . $n . ' '; }
echo "\nFAQ-раздел в тексте=" . ($faq ? 'есть' : 'НЕТ') . '  ссылок=' . count($hrefs) . '  уникальных=' . count(array_unique($hrefs)) . "\n";
$hrefs = array_values(array_unique($hrefs));
foreach (array_slice($hrefs, 0, 15) as $h) { echo '  -> ' . $h . "\n"; }
echo 'поля: ' . implode(', ', array_keys($f)) . "\n";

echo 'обложка: cover=' . (string)($f['cover'] ?? '—') . ' файл=' . (articles_cover_image_path($art) !== '' ? 'есть' : 'НЕТ') . "\n";
