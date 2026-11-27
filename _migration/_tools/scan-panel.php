<?php
/**
 * Инвентаризация админки admin-panel-x7k2. Только чтение.
 * Запуск: php _migration\_tools\scan-panel.php
 * Результат: _migration\_tools\out\panel-inventory.json + summary-panel.txt
 */
$ROOT  = dirname(__DIR__, 2);
$PANEL = $ROOT . '/admin-panel-x7k2';
$OUT   = __DIR__ . '/out';
if (!is_dir($OUT)) mkdir($OUT, 0777, true);

function scan_php($path, $src) {
    $txt = file_get_contents($path);
    $r = array(
        'file'    => str_replace(array($src . '/', $src . '\\'), '', str_replace('\\', '/', $path)),
        'lines'   => substr_count($txt, "\n") + 1,
        'bytes'   => filesize($path),
        'json'    => array(),
        'includes'=> array(),
        'ops'     => array(),
        'forms'   => preg_match_all('#<form#i', $txt),
        'buttons' => preg_match_all('#<button#i', $txt),
        'reads'   => preg_match_all('#json_read\s*\(#', $txt),
        'writes'  => preg_match_all('#json_write\s*\(#', $txt),
        'admin'   => preg_match('#role.{0,20}admin|\'admin\'|is_admin#i', $txt) ? 1 : 0,
        'csrf'    => preg_match('#csrf#i', $txt) ? 1 : 0,
    );
    if (preg_match_all('#([a-zA-Z0-9][a-zA-Z0-9\-_]*\.json)#', $txt, $m)) {
        $r['json'] = array_values(array_unique($m[1]));
        sort($r['json']);
    }
    if (preg_match_all("#require_once\s+(?:__DIR__\s*\.\s*'|[^;]*?)([a-zA-Z0-9\-_/\.]+\.php)#", $txt, $m)) {
        $r['includes'] = array_values(array_unique($m[1]));
        sort($r['includes']);
    }
    if (preg_match_all("#\\\$op\s*===?\s*'([a-zA-Z0-9_\-]+)'#", $txt, $m)) {
        $r['ops'] = array_values(array_unique($m[1]));
        sort($r['ops']);
    }
    return $r;
}

// ---------- 1. разделы меню ----------
$ui = file_get_contents($PANEL . '/inc/ui.php');
$sections = array();
if (preg_match_all("#'file'\s*=>\s*'([^']+)',\s*'title'\s*=>\s*'([^']+)',\s*'group'\s*=>\s*'([^']+)',\s*'icon'\s*=>\s*'[^']*',\s*'ready'\s*=>\s*(true|false)#u", $ui, $m, PREG_SET_ORDER)) {
    foreach ($m as $x) {
        $f = $x[1];
        $p = $PANEL . '/' . $f;
        $sec = array('file' => $f, 'title' => $x[2], 'group' => $x[3], 'ready' => ($x[4] === 'true'), 'exists' => is_file($p));
        if (is_file($p)) $sec = array_merge($sec, scan_php($p, $PANEL));
        $sections[] = $sec;
    }
}

// ---------- 2. модули inc ----------
$inc = array();
foreach (glob($PANEL . '/inc/*.php') as $p) $inc[] = scan_php($p, $PANEL);
$seoPages = array();
foreach (glob($PANEL . '/seo/*.php') as $p) $seoPages[] = scan_php($p, $PANEL);

// ---------- 3. карта: JSON -> кто читает/пишет ----------
$map = array();
foreach (array_merge($sections, $inc, $seoPages) as $r) {
    foreach ((isset($r['json']) ? $r['json'] : array()) as $j) {
        if (!isset($map[$j])) $map[$j] = array('read_by' => array(), 'write_by' => array());
        if ($r['writes'] > 0) $map[$j]['write_by'][] = $r['file'];
        if ($r['reads'] > 0)  $map[$j]['read_by'][] = $r['file'];
    }
}

// ---------- 4. cron-задачи ----------
$cron = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($PANEL . '/seo', FilesystemIterator::SKIP_DOTS));
foreach ($it as $fi) {
    if (!$fi->isFile() || !preg_match('#\.php$#', $fi->getFilename())) continue;
    $cron[] = array('file' => str_replace($ROOT . '/', '', str_replace('\\', '/', $fi->getPathname())), 'bytes' => $fi->getSize());
}
foreach (glob($ROOT . '/api/*.php') as $p) $cron[] = array('file' => 'api/' . basename($p), 'bytes' => filesize($p));

$rootFiles = array();
foreach (glob($ROOT . '/*') as $p) {
    if (!is_file($p)) continue;
    $rootFiles[] = array('file' => basename($p), 'bytes' => filesize($p));
}
$out = array('generated_at' => date('Y-m-d H:i:s'), 'sections' => $sections, 'inc' => $inc,
             'seo' => $seoPages, 'json_map' => $map, 'cron_files' => $cron, 'root_files' => $rootFiles);
file_put_contents($OUT . '/panel-inventory.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
// ---------- 5. сводка ----------
$s = array();
$s[] = 'АДМИНКА admin-panel-x7k2 — сводка ' . $out['generated_at'];
$s[] = 'Разделов меню: ' . count($sections) . ' (готово: ' . count(array_filter($sections, function ($x) { return $x['ready']; })) . ')';
$s[] = '';
foreach (array('Обзор', 'Контент', 'Реклама', 'Продвижение', 'Сервис') as $grp) {
    $s[] = '== ' . $grp . ' ==';
    foreach ($sections as $x) {
        if ($x['group'] !== $grp) continue;
        $s[] = sprintf('  %-22s %-26s строк %4d  json: %s  op: %d  reads/writes: %d/%d%s',
            $x['file'], $x['title'], isset($x['lines']) ? $x['lines'] : 0,
            isset($x['json']) ? implode(',', $x['json']) : '-',
            isset($x['ops']) ? count($x['ops']) : 0,
            isset($x['reads']) ? $x['reads'] : 0, isset($x['writes']) ? $x['writes'] : 0,
            (isset($x['admin']) && $x['admin']) ? '  [admin]' : '');
    }
}
$s[] = '';
$s[] = 'МОДУЛИ inc (строк / json):';
foreach ($inc as $r) $s[] = sprintf('  %-26s %4d  %s', $r['file'], $r['lines'], $r['json'] ? implode(',', $r['json']) : '-');
$s[] = '';
$s[] = 'СТРАНИЦЫ seo/:';
foreach ($seoPages as $r) $s[] = sprintf('  %-26s %4d  %s', $r['file'], $r['lines'], $r['json'] ? implode(',', $r['json']) : '-');
$s[] = '';
$s[] = 'JSON-КАРТА (файл -> писателей/читателей):';
ksort($map);
foreach ($map as $j => $v) $s[] = sprintf('  %-28s W:%-2d R:%-2d  %s', $j, count($v['write_by']), count($v['read_by']), implode(',', array_slice($v['write_by'], 0, 4)));
$s[] = '';
$s[] = 'ФАЙЛЫ seo/ и api/ (cron-кандидаты):';
foreach ($cron as $c) $s[] = sprintf('  %-34s %7d Б', $c['file'], $c['bytes']);

$txt = implode(PHP_EOL, $s) . PHP_EOL;
file_put_contents($OUT . '/summary-panel.txt', $txt);

// компактная таблица разделов (для отчёта)
$tsv = array("file\ttitle\tgroup\tready\tlines\tjson\tops\tadmin");
foreach ($sections as $x) {
    $tsv[] = implode("\t", array(
        $x['file'], $x['title'], $x['group'], $x['ready'] ? 'yes' : 'no',
        isset($x['lines']) ? $x['lines'] : '-',
        isset($x['json']) ? implode(',', $x['json']) : '-',
        isset($x['ops']) ? count($x['ops']) : 0,
        (isset($x['admin']) && $x['admin']) ? 'admin' : '',
    ));
}
file_put_contents($OUT . '/sections.tsv', implode(PHP_EOL, $tsv) . PHP_EOL);
echo "sections: " . count($sections) . PHP_EOL;
echo $txt;
