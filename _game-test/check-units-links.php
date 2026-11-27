<?php
/* _game-test/check-units-links.php — проверка перелинковки кластера units после правки
   pgen_neighbors(): у каждой опубликованной пары в seo-links должны быть ВСЕ опубликованные
   пары своей категории (кроме себя) + хаб, черновики и чужие категории — не должны попадать.
   Ничего не пишет. Запуск: php _game-test\check-units-links.php */
declare(strict_types=1);

$inc = dirname(__DIR__) . '/admin-panel-x7k2/inc/';
require $inc . 'config.php';
require $inc . 'auth.php';
require $inc . 'ui.php';
require $inc . 'pgen.php';

$ok = 0; $fail = 0; $msgs = array();
function chk(bool $cond, string $label, int &$ok, int &$fail, array &$msgs) {
    if ($cond) { $ok++; } else { $fail++; $msgs[] = 'FAIL: ' . $label; }
}

$pairs = pgen_pairs();
$published = pgen_published_keys();
$byCat = array();
foreach ($published as $k) {
    if (isset($pairs[$k])) { $byCat[$pairs[$k]['category']][] = $k; }
}
echo 'опубликованных пар: ' . count($published) . PHP_EOL;
foreach ($byCat as $c => $ks) { echo '  ' . $c . ': ' . count($ks) . PHP_EOL; }

foreach ($published as $k) {
    if (!isset($pairs[$k])) { continue; }
    $p = $pairs[$k];
    $nb = pgen_neighbors($k);
    $keys = array();
    foreach ($nb as $x) { $keys[] = (string)$x['key']; }
    $expOthers = array_values(array_filter($byCat[$p['category']] ?? array(), function ($x) use ($k) { return $x !== $k; }));

    chk(count(array_diff($expOthers, $keys)) === 0, $k . ': не хватает соседей (' . implode(',', array_diff($expOthers, $keys)) . ')', $ok, $fail, $msgs);
    chk(!in_array($k, $keys, true), $k . ': ссылка на саму себя', $ok, $fail, $msgs);
    chk(count(array_diff($keys, $published)) === 0, $k . ': попал черновик (' . implode(',', array_diff($keys, $published)) . ')', $ok, $fail, $msgs);
    $foreign = array();
    foreach ($keys as $x) { if (($pairs[$x]['category'] ?? '') !== $p['category']) { $foreign[] = $x; } }
    chk(count($foreign) === 0, $k . ': чужая категория (' . implode(',', $foreign) . ')', $ok, $fail, $msgs);

    printf("  %-22s соседей=%2d (ожидалось %d)%s", $k, count($keys), count($expOthers), PHP_EOL);
}

// черновик не должен ссылаться на неопубликованное
$draftKey = '';
foreach (pgen_items() as $it) { if ((string)($it['status'] ?? '') === 'draft') { $draftKey = (string)$it['key']; break; } }
if ($draftKey !== '') {
    $keys = array();
    foreach (pgen_neighbors($draftKey) as $x) { $keys[] = (string)$x['key']; }
    chk(count(array_diff($keys, $published)) === 0, 'черновик ' . $draftKey . ': непубликованные в ссылках', $ok, $fail, $msgs);
    echo '  черновик ' . $draftKey . ': соседей=' . count($keys) . PHP_EOL;
}

// рендер живой страницы: сколько ссылок на unit-страницы попало в HTML
$any = $published[0];
$r = pgen_render($pairs[$any]);
$cnt = preg_match_all('#<a href="/converters/unit-converter/[a-z0-9-]+/"#', (string)$r['html'], $mm);
echo 'рендер ' . $any . ': ссылок на unit-страницы = ' . $cnt . PHP_EOL;
chk($cnt >= 10, 'в рендере ' . $any . ' мало ссылок (' . $cnt . ')', $ok, $fail, $msgs);

echo PHP_EOL . 'ИТОГ: OK=' . $ok . '  FAIL=' . $fail . PHP_EOL;
foreach ($msgs as $m) { echo $m . PHP_EOL; }
exit($fail > 0 ? 1 : 0);
