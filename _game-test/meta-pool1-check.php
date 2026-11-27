<?php
/* meta-pool1-check.php — самопроверка Пула 1: длины Title/Description, дубли по сайту,
   обрыв на полуслове, синхронность og:description у юнитов и JSON-LD.
   Запуск: php _game-test/meta-pool1-check.php */

declare(strict_types=1);

$root = dirname(__DIR__);
$static = array('/', '/reviews/', '/calculators/', '/calculators/finance/', '/calculators/construction/', '/calculators/auto/', '/calculators/engineering/', '/generators/', '/generators/auto/', '/converters/', '/converters/unit-converter/', '/blog/', '/glossary/');
$unitUrls = array();
foreach ((array)glob($root . '/converters/unit-converter/*', GLOB_ONLYDIR) as $d) { $unitUrls[] = '/converters/unit-converter/' . basename($d) . '/'; }
sort($unitUrls);
$blogUrl = '/blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/';
$targets = array_merge($static, $unitUrls, array($blogUrl));

function page_path(string $root, string $url): string {
    return $root . ($url === '/' ? '/index.html' : rtrim($url, '/') . '/index.html');
}
function meta_of(string $html): array {
    $out = array('title' => '', 'desc' => '', 'ogt' => '', 'ogd' => '');
    if (preg_match('#<title>(.*?)</title>#is', $html, $m)) { $out['title'] = trim($m[1]); }
    if (preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m)) { $out['desc'] = $m[1]; }
    if (preg_match('#<meta property="og:title" content="([^"]*)"#u', $html, $m)) { $out['ogt'] = $m[1]; }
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

$bad = 0; $ogOut = array();
printf("%-62s %3s %4s %s\n", 'URL', 'T', 'D', 'OG/иное');
foreach ($targets as $url) {
    $file = page_path($root, $url);
    if (!is_file($file)) { echo "FAIL нет файла: $url\n"; $bad++; continue; }
    $html = (string)file_get_contents($file);
    $m = meta_of($html);
    $tv = mb_strlen($m['title']); $dv = mb_strlen($m['desc']);
    $issues = array();
    if ($tv === 0 || $tv > 60) { $issues[] = 'T!' ; $bad++; }
    if ($dv < 100 || $dv > 160) { $issues[] = 'D!'; $bad++; }
    if (!preg_match('/[.!?…]$/u', $m['desc'])) { $issues[] = 'обрыв'; $bad++; }
    if (isset($site['t'][norm($m['title'])]) && $site['t'][norm($m['title'])] > 1) { $issues[] = 'дубльT'; $bad++; }
    if (isset($site['d'][norm($m['desc'])]) && $site['d'][norm($m['desc'])] > 1) { $issues[] = 'дубльD'; $bad++; }
    $isUnit = (strpos($url, '/converters/unit-converter/') === 0 && $url !== '/converters/unit-converter/');
    if ($isUnit) {
        if ($m['ogd'] !== $m['desc']) { $issues[] = 'og!'; $bad++; }
        if (substr_count($html, $m['desc']) !== 3) { $issues[] = 'вхождений!=3'; $bad++; }
    } elseif ($m['ogd'] !== $m['desc']) {
        $ogOut[] = $url;
    }
    printf("%-62s %3d %4d %s\n", $url, $tv, $dv, implode(',', $issues));
}

echo "\nрассинхрон og:description (в Пул 6): " . (count($ogOut) ? implode(', ', $ogOut) : 'нет') . "\n";
echo 'ошибок: ' . $bad . "\n";
exit($bad === 0 ? 0 : 1);