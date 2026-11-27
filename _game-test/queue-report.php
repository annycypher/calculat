<?php
/* queue-report.php — состояние очереди статей (CLI, только чтение).
   Запуск: php -d extension=pdo_sqlite _game-test/queue-report.php */
declare(strict_types=1);

$panel = __DIR__ . '/../admin-panel-x7k2';
require $panel . '/inc/config.php';
require $panel . '/inc/media.php';
require $panel . '/inc/article-template.php';
require_once $panel . '/inc/articles.php';
require_once $panel . '/inc/articles-queue.php';

$today = date('Y-m-d');
$all   = articles_all()['articles'];

echo "СЕГОДНЯ: $today\n";

$st = array();
foreach ($all as $a) { $k = (string)($a['status'] ?? 'published'); $st[$k] = ($st[$k] ?? 0) + 1; }
ksort($st);
foreach ($st as $k => $v) { echo '  ' . $k . ' = ' . $v . "\n"; }

echo "\nОПУБЛИКОВАНО (дата публикации, для недельного лимита):\n";
foreach ($all as $a) {
    if (!articles_is_published($a)) { continue; }
    if ((string)($a['published_at'] ?? '') < '2026-10-01') { continue; }
    echo '  ' . (string)($a['published_at'] ?? '?') . '  /blog/' . (string)($a['fields']['slug'] ?? '') . '/'
       . '  [status=' . (string)($a['status'] ?? 'published') . "]\n";
}

echo "\nОЧЕРЕДЬ (по дате publish_at):\n";
$sched = array_values(array_filter($all, function ($a) { return in_array((string)($a['status'] ?? ''), array('scheduled', 'ready', 'draft-hold'), true); }));
usort($sched, function ($x, $y) { return strcmp((string)($x['publish_at'] ?? ''), (string)($y['publish_at'] ?? '')); });
foreach ($sched as $i => $a) {
    $f     = (array)$a['fields'];
    $blocks = (array)($f['blocks'] ?? array());
    $texts  = array();
    array_walk_recursive($blocks, function ($v) use (&$texts) {
        if (is_string($v) && $v !== '') { $texts[] = strip_tags($v); }
    });
    $plain = implode(' ', $texts);
    $words = preg_match_all('/\S+/u', $plain);
    $cov   = (string)($a['cover'] ?? $f['cover'] ?? '');
    $covOk = articles_cover_image_path($a) !== '' ? 'есть в images/' : ('нет файла (' . ($cov !== '' ? $cov : 'cover пуст') . ')');
    $calcs = preg_match_all('#/calculators/[a-z0-9\-]+/#', json_encode($f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $num   = preg_match_all('/\d/u', $plain);
    $due   = (string)($a['publish_at'] ?? '');
    $tick  = ($due !== '' && $due <= $today) ? 'тик СЕГОДНЯ переведёт в ready' : 'тик ждёт до ' . $due;
    echo '  ' . ($i + 1) . ') ' . ($due !== '' ? $due : 'без даты') . '  ' . (string)($a['status'] ?? '') . '  /blog/' . (string)($f['slug'] ?? '') . "/\n";
    echo '     ' . (string)($f['title'] ?? '') . "\n";
    echo '     слов=' . $words . ' блоков=' . count((array)($f['blocks'] ?? array())) . ' цифр=' . $num
       . ' ссылок-калькуляторов=' . $calcs . ' обложка: ' . $covOk . "\n";
    echo '     ' . $tick . "\n";
}

echo "\nНЕДЕЛЬНЫЙ ЛИМИТ (проверка как у кнопки, без force):\n";
$w = articles_queue_week_warning();
echo '  ' . ($w !== '' ? $w : 'нет блокировки — в текущей неделе (с ' . date('Y-m-d', strtotime('monday this week')) . ') других публикаций нет') . "\n";
echo '  ready сейчас: ' . count(articles_queue_ready()) . "\n";
