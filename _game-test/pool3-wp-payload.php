<?php
/* pool3-wp-payload.php — собрать данные для импорта опубликованной pgen-партии в WordPress.

   Берёт записи pgen-items.json нужной партии (status=published), разбирает локально
   отрендеренные страницы теми же правилами, что миграция (_migration/_tools/import/lib-split.php),
   и пишет JSON: slug, path, title, date, head, body, main, attrs, seo, og_image, hash, unit_data, pair.

   Запуск: php _game-test\pool3-wp-payload.php --party=p-2026-11-27-1 --out=%TEMP%\pool3-payload.json
   PHP 8.2, ничего не публикует.
*/

declare(strict_types=1);

$pwRoot = dirname(__DIR__);
require_once $pwRoot . '/_migration/_tools/import/lib-split.php';

$pwParty = '';
$pwOut   = '';
foreach ((isset($argv) ? $argv : array()) as $pwA) {
    if (strpos($pwA, '--party=') === 0) { $pwParty = substr($pwA, 8); }
    if (strpos($pwA, '--out=') === 0) { $pwOut = substr($pwA, 6); }
}
if ($pwParty === '' || $pwOut === '') {
    echo "usage: php pool3-wp-payload.php --party=<id> --out=<file.json>\n";
    exit(1);
}

$pwItems = json_decode((string)file_get_contents($pwRoot . '/content/pgen-items.json'), true);
if (!is_array($pwItems)) { echo "pgen-items.json не прочитан\n"; exit(1); }

/* Состав партии берём из pgen-parties.json: панель при публикации пишет только статус и дату. */
$pwParties = json_decode((string)file_get_contents($pwRoot . '/content/pgen-parties.json'), true);
$pwIds = array();
foreach ((array)$pwParties as $pwOne) {
    if ((string)($pwOne['id'] ?? '') !== $pwParty) { continue; }
    foreach ((array)($pwOne['items'] ?? array()) as $pwId) { $pwIds[(string)$pwId] = true; }
}
if (!$pwIds) { echo "партия " . $pwParty . " не найдена или пуста\n"; exit(1); }

$pwPayload = array();
$pwMissing = array();
foreach ($pwItems as $pwIt) {
    if (!isset($pwIds[(string)($pwIt['id'] ?? '')])) { continue; }
    if ((string)($pwIt['status'] ?? '') !== 'published') { continue; }

    $pwPath = (string)($pwIt['url'] ?? '');
    $pwFile = cd_mirror_file($pwRoot, $pwPath);
    if ($pwPath === '' || !is_file($pwFile)) { $pwMissing[] = $pwPath; continue; }

    $pwP = cd_split_html($pwFile);

    /* Заголовок — как у миграции: H1 из <main>, иначе <title>. */
    $pwTitle = (string)($pwIt['title'] ?? '');
    if (preg_match('~<h1[^>]*>(.*?)</h1>~isu', $pwP['main'], $pwM)) {
        $pwH1 = trim((string)preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($pwM[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($pwH1 !== '') { $pwTitle = $pwH1; }
    }

    $pwD = (array)($pwIt['data_json'] ?? array());
    $pwPayload[] = array(
        'slug'            => (string)($pwIt['slug'] ?? ''),
        'path'            => $pwPath,
        'title'           => $pwTitle,
        'date'            => (string)($pwIt['published_at'] ?? date('Y-m-d H:i')),
        'head'            => $pwP['head'],
        'body'            => $pwP['body'],
        'main'            => $pwP['main'],
        'body_attrs'      => $pwP['body_attrs'],
        'html_attrs'      => $pwP['html_attrs'],
        'seo_title'       => $pwP['title'],
        'seo_description' => $pwP['description'],
        'og_image'        => $pwP['og_image'],
        'hash'            => cd_body_hash($pwP['main']),
        'unit_data'       => (string)json_encode($pwD, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'pair'            => array(
            'key'         => (string)($pwD['key'] ?? ''),
            'from'        => (string)($pwD['from'] ?? ''),
            'to'          => (string)($pwD['to'] ?? ''),
            'category'    => (string)($pwD['category'] ?? ''),
            'coefficient' => (string)($pwD['coefficient'] ?? ''),
            'qa_score'    => (string)($pwIt['qa_score'] ?? ''),
            'qa_words'    => (string)($pwIt['qa_words'] ?? ''),
            'batch'       => (string)($pwIt['batch'] ?? ''),
            'party'       => $pwParty,
        ),
    );
}

$pwJson = (string)json_encode($pwPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
file_put_contents($pwOut, $pwJson);

echo 'партия: ' . $pwParty . "\n";
echo 'записей в payload: ' . count($pwPayload) . "\n";
foreach ($pwPayload as $pwRow) {
    echo '  ' . str_pad($pwRow['slug'], 36) . ' main=' . strlen($pwRow['main'])
       . ' head=' . strlen($pwRow['head']) . ' body=' . strlen($pwRow['body'])
       . ' hash=' . substr($pwRow['hash'], 0, 12) . "\n";
}
if ($pwMissing) { echo 'НЕТ ФАЙЛОВ: ' . implode(', ', $pwMissing) . "\n"; }
echo 'payload: ' . $pwOut . ' (' . strlen($pwJson) . " Б)\n";
