<?php
/**
 * JS-инвентарь, отсутствующие JSON, служебные страницы. Только чтение.
 * Запуск: php _migration\_tools\facts-misc.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$inv  = json_decode(file_get_contents($OUT . '/public-inventory.json'), true);
$s = array();
$s[] = 'JS И ПРОЧЕЕ ' . date('Y-m-d H:i:s');

// ---- JS
$used = $inv['js_usage'];
$files = array();
foreach (glob($ROOT . '/js/*.js') as $p) {
    $files[basename($p)] = filesize($p);
}
$pairs = 0; $unused = array();
foreach ($files as $n => $b) {
    if (preg_match('#\.min\.js$#', $n)) {
        if (isset($files[str_replace('.min.js', '.js', $n)])) $pairs++;
        continue;
    }
    $base = preg_replace('#\.js$#', '', $n);
    if (!isset($used[$n]) && !isset($used[$base . '.min.js'])) $unused[] = $n . ' (' . round($b / 1024) . ' КБ)';
}
$s[] = 'js/: файлов ' . count($files) . ', пар .js/.min.js ' . $pairs . ', суммарно ' . round(array_sum($files) / 1024) . ' КБ';
$s[] = 'JS, не подключённый ни на одной странице sitemap (' . count($unused) . '):';
foreach ($unused as $u) $s[] = '  ' . $u;

// ---- отсутствующие JSON панели
$need = array('actions.json','ads.json','banners.json','users.json','backlinks.json','outreach.json',
              'popular.json','stats-history.json','telegram.json','tg-allowlist.json','tg-reminders.json',
              'tg-state.json','vk.json','tools.json','rename-plan.json','secrets.json','settings.json');
$miss = array(); $have = array();
foreach ($need as $n) {
    if (is_file($ROOT . '/content/' . $n)) $have[] = $n; else $miss[] = $n;
}
$s[] = '';
$s[] = 'JSON панели: есть локально — ' . implode(', ', $have);
$s[] = 'JSON панели: ОТСУТСТВУЮТ локально (' . count($miss) . ') — ' . implode(', ', $miss);
$all = glob($ROOT . '/content/*.json');
$s[] = 'Всего .json в content/: ' . count($all);

// ---- служебные страницы вне sitemap
$s[] = '';
$s[] = 'Служебные HTML вне sitemap:';
$smSet = array();
foreach ($inv['pages'] as $p) $smSet[$p['url']] = true;
foreach (array('404.html', 'offline.html', 'search.html') as $f) {
    $t = file_get_contents($ROOT . '/' . $f);
    $s[] = sprintf('  %-14s %7d Б  noindex=%s  title=%s', $f, filesize($ROOT . '/' . $f),
        preg_match('#noindex#i', $t) ? 'да' : 'НЕТ',
        preg_match('#<title[^>]*>(.*?)</title>#is', $t, $m) ? trim($m[1]) : '-');
}
$wd = glob($ROOT . '/widget-demo-desktop-tab/*.html');
foreach ($wd as $p) {
    $t = file_get_contents($p);
    $s[] = sprintf('  widget-demo/%-20s %7d Б  noindex=%s', basename($p), filesize($p), preg_match('#noindex#i', $t) ? 'да' : 'НЕТ');
}

// ---- robots + sitemap directives
$s[] = '';
$s[] = 'robots.txt:';
foreach (explode("\n", file_get_contents($ROOT . '/robots.txt')) as $line) {
    $line = rtrim($line);
    if ($line === '' || $line[0] === '#') continue;
    $s[] = '  ' . $line;
}

file_put_contents($OUT . '/facts-misc.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
