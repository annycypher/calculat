<?php
/* meta-pool2-check.php — самопроверка Пула 2: длины, дубли по сайту, обрывы, og. */
declare(strict_types=1);

$root = dirname(__DIR__);
$skipUrls = array('/calculators/', '/generators/', '/generators/auto/', '/converters/', '/converters/unit-converter/');
$targets = array();
$lines = preg_split('/\R/u', (string)file_get_contents($root . '/CalcDoc_ТЗ_для_нейросети.md'));
foreach ($lines as $i => $line) {
    $n = $i + 1;
    if ($n < 110 || $n > 199) { continue; }
    $line = trim($line);
    if (strpos($line, '| /') !== 0) { continue; }
    $cells = preg_split('/(?<!\\\\)\|/u', $line);
    if (count($cells) < 5) { continue; }
    $u = str_replace('\\|', '|', trim($cells[1]));
    if ($u === '' || strpos($u, '/converters/unit-converter/') === 0 || in_array($u, $skipUrls, true)) { continue; }
    $targets[] = $u;
}
echo 'страниц Пула 2: ' . count($targets) . "\n\n";

function meta_of(string $html): array {
    $out = array('title' => '', 'desc' => '', 'ogd' => '');
    if (preg_match('#<title>(.*?)</title>#is', $html, $m)) { $out['title'] = trim($m[1]); }
    if (preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m)) { $out['desc'] = $m[1]; }
    if (preg_match('#<meta property="og:description" content="([^"]*)"#u', $html, $m)) { $out['ogd'] = $m[1]; }
    return $out;
}
function norm(string $s): string {
    return mb_strtolower(str_replace('ё', 'е', trim((string)preg_replace('/\s+/u', ' ', $s))), 'UTF-8');
}
$skipTop = array('_backup','backups','_archive','admin-panel-x7k2','content','orig-texts','sweb-migration','shots','img','js','css','fonts','media','icons','libs','_game-test');
$site = array('t' => array(), 'd' => array());
$seen = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.html$/i', $f->getFilename())) { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipTop, true)) { continue; }
    $m = meta_of((string)file_get_contents($f->getPathname()));
    $seen++;
    if ($m['title'] !== '') { $k = norm($m['title']); $site['t'][$k] = (isset($site['t'][$k]) ? $site['t'][$k] : 0) + 1; }
    if ($m['desc'] !== '')  { $k = norm($m['desc']);  $site['d'][$k] = (isset($site['d'][$k]) ? $site['d'][$k] : 0) + 1; }
}
echo 'страниц сайта просмотрено: ' . $seen . "\n\n";

$bad = 0; $ogOut = array(); $rows = array();
foreach ($targets as $url) {
    $file = $root . rtrim($url, '/') . '/index.html';
    if (!is_file($file)) { echo "FAIL нет файла: $url\n"; $bad++; continue; }
    $html = (string)file_get_contents($file);
    $m = meta_of($html);
    $tv = mb_strlen($m['title']); $dv = mb_strlen($m['desc']);
    $issues = array();
    if ($tv === 0 || $tv > 60) { $issues[] = 'T!'; $bad++; }
    if ($dv < 100 || $dv > 160) { $issues[] = 'D!'; $bad++; }
    if (!preg_match('/[.!?…]$/u', $m['desc'])) { $last = (preg_match('/(\p{L}+)$/u', $m['desc'], $w) ? mb_strtolower($w[1]) : ''); $svc = array('в','и','на','с','для','по','от','до','из','к','о','при','или','а','но','за','у','без'); if ($dv >= 158 || in_array($last, $svc, true) || substr($m['desc'], -1) === '-') { $issues[] = 'обрыв'; $bad++; } }
    if (isset($site['t'][norm($m['title'])]) && $site['t'][norm($m['title'])] > 1) { $issues[] = 'дубльT'; $bad++; }
    if (isset($site['d'][norm($m['desc'])]) && $site['d'][norm($m['desc'])] > 1) { $issues[] = 'дубльD'; $bad++; }
    if ($m['ogd'] !== $m['desc']) { $ogOut[] = $url; }
    printf("%-50s %3d %4d %s\n", $url, $tv, $dv, implode(',', $issues));
}
echo "\nрассинхрон og:description (в Пул 6): " . count($ogOut) . ' шт.' . "\n";
echo 'ошибок: ' . $bad . "\n";
exit($bad === 0 ? 0 : 1);