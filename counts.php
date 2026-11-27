<?php
// counts.php — единый источник чисел «сколько у нас инструментов».
// Считает реальные страницы-инструменты (папки с index.html), а не выдуманные числа.
// Используется /api/stats.php (число «инструментов» на главной) и
// _game-test/check-counts.php (сверка чисел в статических страницах).

function calcdoc_counts()
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $root = __DIR__;

    // Раздел => [путь, глубина вложенности папок до index.html].
    // calculators/<категория>/<инструмент>/index.html — глубина 2;
    // converters|generators|games/<инструмент>/index.html — глубина 1.
    $sections = array(
        'calculators' => array('dir' => $root . '/calculators', 'depth' => 2),
        'converters'  => array('dir' => $root . '/converters',  'depth' => 1),
        'generators'  => array('dir' => $root . '/generators',  'depth' => 1),
        'games'       => array('dir' => $root . '/games',       'depth' => 1),
    );

    $counts = array();
    foreach ($sections as $key => $cfg) {
        $counts[$key] = calcdoc_count_tools((string) $cfg['dir'], (int) $cfg['depth']);
    }

    // «инструменты» на главной считаем так же, как api/stats.php считал по sitemap.xml:
    // калькуляторы + конвертеры + генераторы (игры — отдельный раздел, в это число не входят).
    $counts['tools'] = $counts['calculators'] + $counts['converters'] + $counts['generators'];
    $counts['total'] = $counts['tools'] + $counts['games'];

    // Числа по каталогам калькуляторов (для сверки «счётных» цифр в сниппетах).
    foreach (array('finance', 'construction', 'auto', 'engineering') as $cat) {
        $counts['calculators_' . $cat] = calcdoc_count_tools($root . '/calculators/' . $cat, 1);
    }

    $cache = $counts;
    return $counts;
}

function calcdoc_count_tools($dir, $depth)
{
    if (!is_dir($dir)) {
        return 0;
    }
    if ($depth <= 0) {
        return is_file($dir . '/index.html') ? 1 : 0;
    }
    $n = 0;
    $entries = scandir($dir);
    foreach ($entries as $e) {
        if ($e === '.' || $e === '..' || $e === '' || $e[0] === '_') {
            continue;
        }
        $sub = $dir . '/' . $e;
        if (is_dir($sub)) {
            $n += calcdoc_count_tools($sub, $depth - 1);
        }
    }
    return $n;
}
