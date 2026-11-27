<?php
/* check-articles-json.php — валидация content/articles.json (кодировка, JSON, статусы очереди). */
$file = __DIR__ . '/../content/articles.json';
$raw  = file_get_contents($file);
if ($raw === false) { fwrite(STDERR, "нет файла $file\n"); exit(1); }

echo 'utf8=' . (mb_check_encoding($raw, 'UTF-8') ? 'ok' : 'BAD') . PHP_EOL;
echo 'bom=' . (substr($raw, 0, 3) === "\xEF\xBB\xBF" ? 'YES' : 'no') . PHP_EOL;

$d = json_decode($raw, true);
echo 'json_err=' . json_last_error() . (json_last_error() ? ' (' . json_last_error_msg() . ')' : '') . PHP_EOL;
if (!is_array($d) || !isset($d['articles'])) { exit(1); }

echo 'articles=' . count($d['articles']) . PHP_EOL;
$byStatus = array();
foreach ($d['articles'] as $a) {
    $s = (string)($a['status'] ?? 'published');
    $byStatus[$s] = ($byStatus[$s] ?? 0) + 1;
}
ksort($byStatus);
foreach ($byStatus as $s => $n) { echo '  ' . $s . '=' . $n . PHP_EOL; }

$ids = array();
$dups = 0;
foreach ($d['articles'] as $a) {
    $id = (string)($a['id'] ?? '');
    if (isset($ids[$id])) { $dups++; }
    $ids[$id] = true;
}
echo 'dups=' . $dups . PHP_EOL;
echo 'numbers=' . count(array_filter($d['articles'], function ($a) { return !empty($a['article_no']); })) . PHP_EOL;
