<?php
/**
 * Какие JSON упоминает код панели и какие из них реально есть. Только чтение.
 * Запуск: php _migration\_tools\facts-json-map.php
 */
$ROOT  = dirname(__DIR__, 2);
$PANEL = $ROOT . '/admin-panel-x7k2';
$OUT   = __DIR__ . '/out';

$names = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PANEL, FilesystemIterator::SKIP_DOTS));
foreach ($it as $fi) {
    if (!$fi->isFile() || !preg_match('#\.php$#', $fi->getFilename())) continue;
    $t = file_get_contents($fi->getPathname());
    if (preg_match_all("#([a-zA-Z0-9][a-zA-Z0-9\-_]*\.json)#", $t, $m)) {
        foreach ($m[1] as $n) {
            if (strpos($n, 'package') === 0 || strpos($n, 'composer') === 0) continue;
            $names[$n] = true;
        }
    }
}
ksort($names);

// где искать данные
$dirs = array('content', 'content/seo', 'content/social', 'content/stats', 'content/logs', 'content/mail');
$s = array();
$s[] = 'JSON В КОДЕ ПАНЕЛИ: ' . count($names) . ' имён';
$s[] = sprintf('%-30s %-8s %s', 'файл', 'есть?', 'где лежит');
$miss = 0;
foreach (array_keys($names) as $n) {
    $where = array();
    foreach ($dirs as $d) {
        if (is_file($ROOT . '/' . $d . '/' . $n)) $where[] = $d;
    }
    if (!$where) $miss++;
    $s[] = sprintf('%-30s %-8s %s', $n, $where ? 'да' : 'НЕТ', implode(', ', $where));
}
$s[] = '';
$s[] = 'Нет ни в одной из папок данных: ' . $miss;

// что реально есть в content/ (без images)
$s[] = '';
$s[] = 'Содержимое content/ по типам:';
$ext = array();
foreach (glob($ROOT . '/content/*') as $p) {
    if (is_dir($p)) { $ext['dir:' . basename($p)] = count(glob($p . '/*')); continue; }
    $e = strtolower(pathinfo($p, PATHINFO_EXTENSION));
    $ext[$e] = (isset($ext[$e]) ? $ext[$e] : 0) + 1;
}
ksort($ext);
foreach ($ext as $k => $v) $s[] = '  ' . $k . ': ' . $v;

file_put_contents($OUT . '/facts-json-map.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
