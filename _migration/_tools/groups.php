<?php
/**
 * Точная классификация URL sitemap + диф локального и прод-sitemap. Только чтение.
 * Запуск: php _migration\_tools\groups.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';

function locs($file) {
    if (!is_file($file)) return array();
    preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', file_get_contents($file), $m);
    return array_map('trim', $m[1]);
}
function cls($path) {
    if ($path === '/') return '01 главная';
    if ($path === '/blog/') return '02 список блога';
    if (preg_match('#^/blog/[^/]+/$#', $path)) return '03 статья блога';
    if ($path === '/calculators/') return '04 каталог калькуляторов';
    if (preg_match('#^/calculators/[^/]+/$#', $path)) return '05 категория калькуляторов';
    if (preg_match('#^/calculators/[^/]+/[^/]+/$#', $path)) return '06 калькулятор';
    if ($path === '/converters/') return '07 каталог конвертеров';
    if (preg_match('#^/converters/unit-converter/$#', $path)) return '08 конвертер единиц';
    if (preg_match('#^/converters/unit-converter/[^/]+/$#', $path)) return '09 pSEO-пара единиц';
    if (preg_match('#^/converters/[^/]+/$#', $path)) return '10 конвертер';
    if ($path === '/generators/') return '11 каталог генераторов';
    if (preg_match('#^/generators/[^/]+/$#', $path)) return '12 генератор';
    if ($path === '/games/') return '13 каталог игр';
    if (preg_match('#^/games/[^/]+/$#', $path)) return '14 игра';
    if ($path === '/glossary/') return '15 каталог глоссария';
    if (preg_match('#^/glossary/[^/]+\.html$#', $path)) return '16 термин глоссария';
    return '17 инфо-страница';
}

$local = array();
foreach (array('sitemap.xml', 'sitemap-units.xml') as $f) {
    foreach (locs($ROOT . '/' . $f) as $u) $local[$u] = true;
}
$prod = array();
foreach (array('sitemap.xml', 'sitemap-units.xml') as $f) {
    foreach (locs($OUT . '/prod-' . $f) as $u) $prod[$u] = true;
}

$groups = array();
foreach ($local as $u => $x) {
    $g = cls(parse_url($u, PHP_URL_PATH));
    $groups[$g][] = str_replace('https://calc-doc.ru', '', $u);
}
ksort($groups);

$s = array();
$s[] = 'КЛАССИФИКАЦИЯ URL ' . date('Y-m-d H:i:s');
$s[] = 'Уникальных URL: локально ' . count($local) . ', прод ' . count($prod);
$s[] = 'Только локально: ' . count(array_diff_key($local, $prod)) . ' | Только на проде: ' . count(array_diff_key($prod, $local));
$s[] = '';
foreach ($groups as $g => $list) {
    $s[] = '== ' . $g . ' (' . count($list) . ') ==';
    foreach ($list as $u) $s[] = '  ' . $u;
}

// построчный диф sitemap.xml (первые 20 расхождений)
$l = file($ROOT . '/sitemap.xml', FILE_IGNORE_NEW_LINES);
$p = file($OUT . '/prod-sitemap.xml', FILE_IGNORE_NEW_LINES);
$s[] = '';
$s[] = 'ДИФ sitemap.xml: строк локально ' . count($l) . ', на проде ' . count($p);
$diff = 0;
for ($i = 0, $n = min(count($l), count($p)); $i < $n; $i++) {
    if ($l[$i] !== $p[$i]) {
        $diff++;
        if ($diff <= 20) {
            $s[] = '  строка ' . ($i + 1);
            $s[] = '    локал: ' . trim($l[$i]);
            $s[] = '    прод : ' . trim($p[$i]);
        }
    }
}
$s[] = '  расходящихся строк всего: ' . $diff;

// набор URL в порядке sitemap.xml
$s[] = '';
$s[] = 'Порядок URL в sitemap.xml локально vs прод (первые расхождения по составу):';
$ls = array_values(array_diff(locs($ROOT . '/sitemap.xml'), locs($OUT . '/prod-sitemap.xml')));
$ps = array_values(array_diff(locs($OUT . '/prod-sitemap.xml'), locs($ROOT . '/sitemap.xml')));
$s[] = '  есть локально, нет на проде: ' . (count($ls) ? implode(' ', $ls) : 'нет');
$s[] = '  есть на проде, нет локально: ' . (count($ps) ? implode(' ', $ps) : 'нет');

file_put_contents($OUT . '/groups.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
