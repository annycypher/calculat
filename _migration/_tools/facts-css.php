<?php
/**
 * CSS: файлы и переменные темы. Только чтение.
 * Запуск: php _migration\_tools\facts-css.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$s = array();
$s[] = 'CSS И ТЕМА ' . date('Y-m-d H:i:s');

$files = array();
foreach (glob($ROOT . '/*.css') as $p) $files[] = array('file' => basename($p), 'bytes' => filesize($p));
foreach (glob($ROOT . '/css/*.css') as $p) $files[] = array('file' => 'css/' . basename($p), 'bytes' => filesize($p));
$s[] = 'Файлы CSS:';
foreach ($files as $f) $s[] = sprintf('  %-28s %7d Б', $f['file'], $f['bytes']);

// переменные из bundle.css
$css = file_get_contents($ROOT . '/bundle.css');
$s[] = '';
$s[] = 'bundle.css: селекторы с переменными';
preg_match_all('#([^{}]{1,120})\{([^}]*--[^}]*)\}#', $css, $m, PREG_SET_ORDER);
$blocks = 0;
foreach ($m as $b) {
    $sel = trim(preg_replace('#\s+#', ' ', $b[1]));
    if (strlen($sel) > 90) continue;
    $vars = array();
    preg_match_all('#(--[a-zA-Z0-9\-]+)\s*:\s*([^;]+);#', $b[2], $vv, PREG_SET_ORDER);
    foreach ($vv as $v) $vars[] = $v[1] . ':' . trim($v[2]);
    if ($vars) {
        $blocks++;
        $s[] = '  {' . $sel . '}';
        foreach ($vars as $v) $s[] = '     ' . $v;
    }
}
$s[] = '  блоков с переменными: ' . $blocks;

// ключевые правила темы
$s[] = '';
$s[] = 'Вхождения data-theme в CSS: ' . preg_match_all('#data-theme#', $css);
$s[] = 'Вхождения prefers-color-scheme: ' . preg_match_all('#prefers-color-scheme#', $css);
$s[] = 'Шрифты (@font-face): ' . preg_match_all('#@font-face#', $css);
if (preg_match_all('#@font-face\s*\{([^}]*)\}#', $css, $ff, PREG_SET_ORDER)) {
    foreach ($ff as $f) {
        if (preg_match('#font-family\s*:\s*([^;]+)#', $f[1], $x)) $s[] = '  ' . trim($x[1]);
        if (preg_match('#src\s*:\s*([^;]+)#', $f[1], $y)) $s[] = '     src: ' . trim($y[1]);
    }
}

file_put_contents($OUT . '/facts-css.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
