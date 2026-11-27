<?php
// check-counts.php — сверка чисел инструментов на статических страницах с counts.php.
// Запуск из корня проекта:  php _game-test\check-counts.php

require_once dirname(__DIR__) . '/counts.php';

$c = calcdoc_counts();
echo 'counts: calc=' . $c['calculators'] . ' conv=' . $c['converters']
   . ' gen=' . $c['generators'] . ' games=' . $c['games']
   . ' tools=' . $c['tools'] . ' total=' . $c['total'] . "\n";

$fail = 0;
$root = dirname(__DIR__);

function check_absent($file, $patterns)
{
    global $fail;
    $html = @file_get_contents($file);
    if ($html === false) {
        echo "  НЕТ ФАЙЛА: $file\n";
        $fail++;
        return;
    }
    foreach ($patterns as $p) {
        $n = substr_count($html, $p);
        if ($n > 0) {
            echo "  НАЙДЕНО ($n): $p  в $file\n";
            $fail++;
        }
    }
}

// Устаревшие «жёсткие» числа, которых не должно остаться ни в одном активном HTML.
$stale = array('6 конвертер', '7 конвертер', 'Семь конвертер', '6 инструмент', '6 генератор',
               '21 калькулятор', '33 инструмент', '<strong>6 конвертеров</strong>');
$files = array($root . '/index.html');
foreach (array('calculators', 'converters', 'generators', 'about', 'blog') as $sec) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $sec, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        if ($fi->isFile() && substr($fi->getFilename(), -5) === '.html') {
            $files[] = $fi->getPathname();
        }
    }
}
foreach ($files as $f) {
    check_absent($f, $stale);
}

// Фактические числа должны присутствовать в ключевых местах.
function check_present($file, $needle, $what)
{
    global $fail;
    $html = (string) @file_get_contents($file);
    if (strpos($html, $needle) === false) {
        echo "  НЕТ ($what): $needle  в $file\n";
        $fail++;
    }
}

$idx = $root . '/index.html';
check_present($idx, 'id="stTools">' . $c['tools'] . '<', 'число инструментов');
check_present($idx, '<strong>' . $c['converters'] . ' конвертеров</strong>', 'конвертеры в таблице');
check_present($idx, $c['calculators_finance'] . ' калькуляторов', 'финансы');
check_present($idx, $c['calculators_construction'] . ' калькуляторов', 'стройка');
check_present($idx, $c['calculators_auto'] . ' калькулятора', 'авто');
check_present($idx, $c['calculators_engineering'] . ' калькулятора', 'инженерные');
check_present($root . '/calculators/index.html', $c['calculators'] . ' бесплатных калькуляторов', 'калькуляторы (хаб)');
check_present($root . '/converters/index.html', 'Восемь конвертеров', 'конвертеры (хаб)');
check_present($root . '/about/index.html', $c['converters'] . ' конвертеров', 'конвертеры (о проекте)');

echo ($fail === 0 ? "OK: счётные числа согласованы с counts.php.\n" : "FAIL: $fail расхождений.\n");
exit($fail === 0 ? 0 : 1);
