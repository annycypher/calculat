<?php
/**
 * Сверка статей и меты с диском. Только чтение.
 * Запуск: php _migration\_tools\facts-articles.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$s = array();
$s[] = 'СТАТЬИ И МЕТА vs ДИСК ' . date('Y-m-d H:i:s');

$sm = array();
foreach (array('sitemap.xml', 'sitemap-units.xml') as $f) {
    preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', file_get_contents($ROOT . '/' . $f), $m);
    foreach ($m[1] as $u) $sm[trim($u)] = $f;
}

$art = json_decode(file_get_contents($ROOT . '/content/articles.json'), true);
$s[] = 'СТАТЬИ (articles.json): ' . count($art['articles']);
$s[] = '  №  статус       publish_at    на диске  в sitemap  url';
foreach ($art['articles'] as $a) {
    $url = isset($a['url']) ? $a['url'] : '';
    $abs = rtrim($ROOT, '/') . $url . (substr($url, -1) === '/' ? 'index.html' : '');
    $s[] = sprintf('  %-2s %-12s %-12s %-9s %-10s %s',
        isset($a['article_no']) ? $a['article_no'] : '-',
        $a['status'],
        isset($a['publish_at']) ? substr($a['publish_at'], 0, 10) : '-',
        is_file($abs) ? 'да' : 'НЕТ',
        isset($sm['https://calc-doc.ru' . $url]) ? 'да' : 'нет',
        $url);
}

// файлы блога, которых нет среди статей
$disk = array();
foreach (glob($ROOT . '/blog/*', GLOB_ONLYDIR) as $d) $disk['/blog/' . basename($d) . '/'] = true;
$known = array();
foreach ($art['articles'] as $a) $known[$a['url']] = true;
$s[] = '';
$s[] = 'Папки блога без записи в articles.json:';
foreach ($disk as $u => $x) if (!isset($known[$u])) $s[] = '  ' . $u;

// meta.json: ключи без файла и страницы без меты
$meta = json_decode(file_get_contents($ROOT . '/content/meta.json'), true);
$s[] = '';
$s[] = 'meta.json: ключей ' . count($meta);
$noFile = array(); $noMeta = array();
foreach ($meta as $k => $v) {
    if ($k === 'version') continue;
    $p = $ROOT . $k;
    if (substr($k, -1) === '/') $p .= 'index.html';
    if (!is_file($p)) $noFile[] = $k;
}
$noMeta = array();
foreach ($sm as $u => $f) {
    $k = str_replace('https://calc-doc.ru', '', $u);
    if (!isset($meta[$k])) $noMeta[] = $k;
}
$s[] = 'Ключи meta.json без файла на диске (' . count($noFile) . '): ' . implode(' ', $noFile);
$s[] = 'Страницы sitemap без записи в meta.json (' . count($noMeta) . '): ' . implode(' ', array_slice($noMeta, 0, 40));

// pgen
$pi = json_decode(file_get_contents($ROOT . '/content/pgen-items.json'), true);
$st = array(); $cl = array(); $noDisk = array();
foreach ($pi as $x) {
    $st[$x['status']] = (isset($st[$x['status']]) ? $st[$x['status']] : 0) + 1;
    $cl[$x['cluster']] = (isset($cl[$x['cluster']]) ? $cl[$x['cluster']] : 0) + 1;
    $p = $ROOT . $x['url'] . 'index.html';
    if (!is_file($p)) $noDisk[] = $x['url'];
}
$s[] = '';
$s[] = 'pgen-items: ' . count($pi) . ' | статусы: ' . json_encode($st, JSON_UNESCAPED_UNICODE) . ' | кластеры: ' . json_encode($cl, JSON_UNESCAPED_UNICODE);
$s[] = 'pgen-страниц без файла на диске: ' . count($noDisk) . ' ' . implode(' ', array_slice($noDisk, 0, 10));

// glossary
$g = json_decode(file_get_contents($ROOT . '/content/glossary.json'), true);
$s[] = 'glossary: терминов ' . count($g['terms']) . ', страниц ' . count(glob($ROOT . '/glossary/*', GLOB_ONLYDIR));

file_put_contents($OUT . '/facts-articles.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
