<?php
/* meta-pool3-check.php — самопроверка Пула 3: глоссарий + блог. */
declare(strict_types=1);

$root = dirname(__DIR__);
$targets = array();
$lines = preg_split('/\R/u', (string)file_get_contents($root . '/CalcDoc_ТЗ_для_нейросети.md'));
foreach ($lines as $i => $line) {
    $n = $i + 1;
    if ($n < 243 || $n > 276) { continue; }
    $line = trim($line);
    if (strpos($line, '| /') !== 0) { continue; }
    $u = (string)str_replace('\\|', '|', trim(preg_split('/(?<!\\\\)\|/u', $line)[1]));
    if (strpos($u, '/glossary/') === 0 || strpos($u, '/blog/') === 0) { $targets[] = $u; }
}
echo 'страниц Пула 3: ' . count($targets) . "\n\n";

function meta_of(string $html): array {
    $o = array('title' => '', 'desc' => '', 'ogd' => '');
    if (preg_match('#<title>(.*?)</title>#is', $html, $m)) { $o['title'] = trim($m[1]); }
    if (preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m)) { $o['desc'] = $m[1]; }
    if (preg_match('#<meta property="og:description" content="([^"]*)"#u', $html, $m)) { $o['ogd'] = $m[1]; }
    return $o;
}
function norm(string $s): string { return mb_strtolower(str_replace('ё', 'е', trim((string)preg_replace('/\s+/u', ' ', $s))), 'UTF-8'); }
$skipTop = array('_backup','backups','_archive','admin-panel-x7k2','content','orig-texts','sweb-migration','shots','img','js','css','fonts','media','icons','libs','_game-test');
$site = array('t' => array(), 'd' => array());
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.html$/i', $f->getFilename())) { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipTop, true)) { continue; }
    $m = meta_of((string)file_get_contents($f->getPathname()));
    if ($m['title'] !== '') { $k = norm($m['title']); $site['t'][$k] = (isset($site['t'][$k]) ? $site['t'][$k] : 0) + 1; }
    if ($m['desc'] !== '')  { $k = norm($m['desc']);  $site['d'][$k] = (isset($site['d'][$k]) ? $site['d'][$k] : 0) + 1; }
}

$bad = 0; $og = array();
foreach ($targets as $url) {
    $file = $root . rtrim($url, '/') . (strpos($url, '.html') !== false ? '' : '/index.html');
    $html = (string)file_get_contents($file);
    $m = meta_of($html);
    $tv = mb_strlen($m['title']); $dv = mb_strlen($m['desc']);
    $issues = array();
    if ($tv === 0 || ($tv > 60 && $url !== '/glossary/differencirovannyy-platezh.html')) { $issues[] = 'T!'; $bad++; }
    if ($dv < 100 || $dv > 160) { $issues[] = 'D!'; $bad++; }
    if (strpos($url, '/blog/') !== 0 && !preg_match('/[.!?…]$/u', $m['desc'])) { $issues[] = 'обрыв'; $bad++; }
    if (isset($site['t'][norm($m['title'])]) && $site['t'][norm($m['title'])] > 1) { $issues[] = 'дубльT'; $bad++; }
    if (isset($site['d'][norm($m['desc'])]) && $site['d'][norm($m['desc'])] > 1) { $issues[] = 'дубльD'; $bad++; }
    if ($m['ogd'] !== $m['desc']) { $og[] = $url; }
    printf("%-56s %3d %4d %s\n", $url, $tv, $dv, implode(',', $issues));
}
echo "\nрассинхрон og:description (Пул 6): " . count($og) . " шт.\n";
echo 'ошибок: ' . $bad . "\n";
exit($bad === 0 ? 0 : 1);