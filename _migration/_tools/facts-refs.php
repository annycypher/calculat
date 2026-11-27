<?php
/**
 * Ссылки внутри страниц: CSS/JS/служебные, слоты РСЯ, тема. Только чтение.
 * Запуск: php _migration\_tools\facts-refs.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$inv  = json_decode(file_get_contents($OUT . '/public-inventory.json'), true);
$s = array();
$s[] = 'ССЫЛКИ И БЛОКИ НА СТРАНИЦАХ ' . date('Y-m-d H:i:s');

$patterns = array(
    'header.css'          => '#header\.css#',
    'home.css'            => '#home\.css#',
    'ads.css'             => '#ads\.css#',
    'seo-article.css'     => '#seo-article\.css#',
    'bundle.css'          => '#bundle\.css#',
    'print.css'           => '#print\.css#',
    'metrica-goals.js'    => '#metrica-goals\.js#',
    'search-results.js'   => '#search-results\.js#',
    'manifest'            => '#rel="manifest"#',
    'service-worker'      => '#serviceWorker|service-worker#',
    'search.html (ссылка)'=> '#href="/search\.html"#',
    'action-bar'          => '#class="action-bar[^"]*"#',
    'social-widget'       => '#class="social-widget#',
    'share-под-h1'        => '#data-share|share\.js#',
    'banner-слот'         => '#class="banner[^"]*"#',
    'RSS'                 => '#rss\.xml#',
);
$cnt = array(); $pagesWith = array();
foreach ($patterns as $name => $re) { $cnt[$name] = 0; $pagesWith[$name] = 0; }
$slotNames = array(); $themes = array(); $total = 0;

foreach ($inv['pages'] as $p) {
    if (empty($p['exists'])) continue;
    $abs = $p['file'];
    if (!preg_match('#^[A-Za-z]:/#', $abs)) $abs = $ROOT . '/' . $abs;
    if (!is_file($abs)) continue;
    $html = file_get_contents($abs);
    $total++;
    foreach ($patterns as $name => $re) {
        $n = preg_match_all($re, $html);
        $cnt[$name] += $n;
        if ($n > 0) $pagesWith[$name]++;
    }
    if (preg_match_all('#<!--SLOT:([A-Za-z0-9_\-]+)-->#', $html, $m)) {
        foreach ($m[1] as $sn) $slotNames[$sn] = (isset($slotNames[$sn]) ? $slotNames[$sn] : 0) + 1;
    }
    if (preg_match_all('#data-theme="([^"]*)"#', $html, $m)) {
        foreach ($m[1] as $t) $themes[$t] = (isset($themes[$t]) ? $themes[$t] : 0) + 1;
    }
}
$s[] = 'Проверено страниц: ' . $total;
$s[] = 'Совпадений (всего / страниц):';
foreach ($cnt as $k => $v) $s[] = sprintf('  %-22s %4d / %3d', $k, $v, $pagesWith[$k]);
arsort($slotNames);
$s[] = '';
$s[] = 'Имена слотов РСЯ (' . count($slotNames) . '):';
foreach ($slotNames as $k => $v) $s[] = sprintf('  %-24s %4d', $k, $v);
$s[] = '';
$s[] = 'Значения data-theme: ' . json_encode($themes, JSON_UNESCAPED_UNICODE);

file_put_contents($OUT . '/facts-refs.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
