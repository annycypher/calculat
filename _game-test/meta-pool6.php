<?php
/* meta-pool6.php — Пул 6 (ТЗ 8): единый конфиг content/meta.json + синхронизация og:title/og:description.
   Запуск: php _game-test/meta-pool6.php [--dry] */
declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$fail = 0;

$skipTop = array('_backup','backups','_archive','admin-panel-x7k2','content','orig-texts','sweb-migration','shots','img','js','css','fonts','media','icons','libs','_game-test','Инженерные','Досрочное погашение','вордстат кальк');

function meta_of(string $html): array {
    $o = array('title' => '', 'desc' => '', 'ogt' => '', 'ogd' => '');
    if (preg_match('#<title>(.*?)</title>#is', $html, $m)) { $o['title'] = trim($m[1]); }
    if (preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m)) { $o['desc'] = $m[1]; }
    if (preg_match('#<meta property="og:title" content="([^"]*)"#u', $html, $m)) { $o['ogt'] = $m[1]; }
    if (preg_match('#<meta property="og:description" content="([^"]*)"#u', $html, $m)) { $o['ogd'] = $m[1]; }
    return $o;
}
function url_of(string $rel): string {
    if ($rel === 'index.html') { return '/'; }
    if (substr($rel, -11) === '/index.html') { return '/' . substr($rel, 0, -11) . '/'; }
    return '/' . $rel;
}
function save_file(string $file, string $new, string $label): bool {
    global $fail;
    $old = (string)file_get_contents($file);
    if (strncmp($old, "\xEF\xBB\xBF", 3) === 0) { echo "FAIL $label: BOM\n"; $fail++; return false; }
    if (file_put_contents($file, $new) === false) { echo "FAIL $label: write\n"; $fail++; return false; }
    if ((string)file_get_contents($file) !== $new) { echo "FAIL $label: verify\n"; $fail++; return false; }
    return true;
}

$config = array();
$ogFixed = 0; $ogFiles = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.html$/i', $f->getFilename())) { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipTop, true)) { continue; }
    $html = (string)file_get_contents($f->getPathname());
    $m = meta_of($html);
    if ($m['title'] === '') { continue; }
    $url = url_of($rel);
    $config[$url] = array('title' => $m['title'], 'description' => $m['desc']);

    $new = $html; $cnt = 0;
    if ($m['ogt'] !== '' && $m['ogt'] !== $m['title']) {
        $esc = htmlspecialchars($m['title'], ENT_COMPAT, 'UTF-8');
        $new = preg_replace('#<meta property="og:title" content="[^"]*"#u', '<meta property="og:title" content="' . $esc . '"', $new, 1, $c);
        if ($c === 1) { $cnt++; }
    }
    if ($m['ogd'] !== '' && $m['ogd'] !== $m['desc']) {
        $esc = htmlspecialchars($m['desc'], ENT_COMPAT, 'UTF-8');
        $new = preg_replace('#<meta property="og:description" content="[^"]*"#u', '<meta property="og:description" content="' . $esc . '"', $new, 1, $c);
        if ($c === 1) { $cnt++; }
    }
    if ($cnt > 0) {
        echo 'OG ' . $rel . ' (' . $cnt . ")\n";
        if (!$dry) { save_file($f->getPathname(), $new, $rel); }
        $ogFixed += $cnt; $ogFiles++;
    }
}
ksort($config);
echo 'конфиг: страниц ' . count($config) . ", og исправлено тегов $ogFixed в $ogFiles файлах\n";
$json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (!$dry) {
    file_put_contents($root . '/content/meta.json', $json . "\n");
    echo 'записан content/meta.json (' . mb_strlen($json) . " байт)\n";
}
echo ($dry ? 'DRY' : 'готово') . ', ошибок: ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);