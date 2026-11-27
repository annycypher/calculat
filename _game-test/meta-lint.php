<?php
/* meta-lint.php — Пул 6 (ТЗ 8.4): линтер мета-тегов. CI падает (exit≠0) при:
   Title > 60, Description вне 100–160, дублях, рассинхроне og, HTML-сущностях/переносах,
   пробеле перед %. Источник истины — content/meta.json. Запуск: php _game-test/meta-lint.php */
declare(strict_types=1);

$root = dirname(__DIR__);
$allowT = array('/glossary/differencirovannyy-platezh.html'); /* Title 62 оставлен по ТЗ 5.10 */
$skipTop = array('_backup','backups','_archive','admin-panel-x7k2','content','orig-texts','sweb-migration','shots','img','js','css','fonts','media','icons','libs','_game-test','Инженерные','Досрочное погашение','вордстат кальк');

function norm(string $s): string { return mb_strtolower(str_replace('ё', 'е', trim((string)preg_replace('/\s+/u', ' ', $s))), 'UTF-8'); }
function url_of(string $rel): string {
    if ($rel === 'index.html') { return '/'; }
    if (substr($rel, -11) === '/index.html') { return '/' . substr($rel, 0, -11) . '/'; }
    return '/' . $rel;
}
$config = json_decode((string)file_get_contents($root . '/content/meta.json'), true);
if (!is_array($config)) { fwrite(STDERR, "STOP: нет content/meta.json\n"); exit(2); }

$tSeen = array(); $dSeen = array(); $err = 0;
foreach ($config as $url => $m) {
    $t = (string)($m['title'] ?? ''); $d = (string)($m['description'] ?? '');
    $tv = mb_strlen($t); $dv = mb_strlen($d);
    if ($tv === 0 || ($tv > 60 && !in_array($url, $allowT, true))) { echo "ERR T len $url ($tv)\n"; $err++; }
    if ($dv < 100 || $dv > 160) { echo "ERR D len $url ($dv)\n"; $err++; }
    foreach (array('t' => $t, 'd' => $d) as $k => $v) {
        if ($v !== '' && preg_match('/&[a-zA-Z#]+;/u', $v)) { echo "ERR сущности $url [$v]\n"; $err++; }
        if ($v !== '' && strpos($v, "\n") !== false) { echo "ERR перенос $url\n"; $err++; }
        if ($v !== '' && preg_match('/ %/u', $v)) { echo "ERR пробел перед % $url\n"; $err++; }
    }
    $tn = norm($t); $dn = norm($d);
    if (isset($tSeen[$tn])) { echo "ERR дубльT $url == $tSeen[$tn]\n"; $err++; } else { $tSeen[$tn] = $url; }
    if (isset($dSeen[$dn])) { echo "ERR дубльD $url == $dSeen[$dn]\n"; $err++; } else { $dSeen[$dn] = $url; }
}

/* сверка страниц с конфигом и og-синхрон */
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.html$/i', $f->getFilename())) { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipTop, true)) { continue; }
    $html = (string)file_get_contents($f->getPathname());
    preg_match('#<title>(.*?)</title>#is', $html, $tm);
    preg_match('#<meta name="description" content="([^"]*)"#u', $html, $dm);
    preg_match('#<meta property="og:title" content="([^"]*)"#u', $html, $om);
    preg_match('#<meta property="og:description" content="([^"]*)"#u', $html, $om2);
    $url = url_of($rel);
    $title = isset($tm[1]) ? trim($tm[1]) : '';
    $desc  = isset($dm[1]) ? $dm[1] : '';
    if (isset($config[$url])) {
        if ($config[$url]['title'] !== $title) { echo "ERR page!=config title $url\n"; $err++; }
        if ($config[$url]['description'] !== $desc) { echo "ERR page!=config desc $url\n"; $err++; }
    }
    if (isset($om[1]) && $om[1] !== $title) { echo "ERR og:title $url\n"; $err++; }
    if (isset($om2[1]) && $om2[1] !== $desc) { echo "ERR og:desc $url\n"; $err++; }
}
echo 'линтер: ошибок ' . $err . ", страниц в конфиге " . count($config) . "\n";
exit($err === 0 ? 0 : 1);