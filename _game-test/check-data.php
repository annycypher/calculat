<?php
/* check-data.php — проверка данных панели после правки 30.09.2026 (обложка статьи).

   Читает content/articles.json и content/media.json, проверяет, что JSON цел,
   и печатает: какая обложка прописана у статьи и какие картинки видит медиатека.
   Файлы сайта не меняются.

   Запуск: php _game-test\check-data.php                                            */

$root = dirname(__DIR__);
$bad  = 0;

/** Читаем JSON и сразу говорим, если он сломан. */
function load_json(string $path, bool &$bad): array {
    $raw = (string)@file_get_contents($path);
    $data = json_decode($raw, true);
    $ok = json_last_error() === JSON_ERROR_NONE;
    printf("%-22s %s\n", basename($path), $ok ? 'JSON ok, ' . strlen($raw) . ' байт' : 'JSON ERROR: ' . json_last_error_msg());
    if (!$ok) { $bad = true; return array(); }
    return is_array($data) ? $data : array();
}

$articles = load_json($root . '/content/articles.json', $bad);
$media    = load_json($root . '/content/media.json', $bad);

$withCover = array(); $noCover = 0;
foreach ((array)($articles['articles'] ?? array()) as $rec) {
    $f = (array)($rec['fields'] ?? array());
    $img = trim((string)($f['image'] ?? ''));
    if ($img === '') { $noCover++; continue; }
    $exists = is_file($root . '/media/uploads/' . basename($img));
    $withCover[] = (string)$f['slug'] . ' -> ' . $img . ($exists ? ' (файл есть)' : ' (ФАЙЛА НЕТ!)');
    if (!$exists) { $bad = true; }
}
echo "\nстатей с обложкой: " . count($withCover) . ", без обложки: $noCover\n";
foreach ($withCover as $line) { echo '  ' . $line . "\n"; }

echo "\nмедиатека (content/media.json): " . implode(', ', array_keys($media)) . "\n";
foreach (array_keys($media) as $name) {
    if (!is_file($root . '/media/uploads/' . $name)) { echo "  !! файла нет: $name\n"; $bad = true; }
}

$cover = '';
foreach ((array)($articles['articles'] ?? array()) as $rec) {
    if (($rec['fields']['slug'] ?? '') === 'nalogovy-vychet-i-dosrochnoe') { $cover = (string)($rec['fields']['image'] ?? ''); }
}
if ($cover === '') { echo "\n!! у статьи nalogovy-vychet-i-dosrochnoe обложка не прописана\n"; $bad = true; }
elseif (!isset($media[basename($cover)])) { echo "\n!! обложка $cover не описана в медиатеке (media_snippet не соберёт srcset)\n"; $bad = true; }

echo $bad ? "\nИтог: есть ошибки\n" : "\nИтог: данные в порядке\n";
exit($bad ? 1 : 0);
