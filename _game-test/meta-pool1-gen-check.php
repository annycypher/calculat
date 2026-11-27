<?php
/* meta-pool1-gen-check.php — сверка генераторов с тем, что записано на страницах. */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/pgen.php';
require $root . '/admin-panel-x7k2/inc/reviews-site.php';

$bad = 0;
$items = pgen_items();
$bySlug = array();
foreach ($items as $it) { if ((string)$it['status'] === 'published') { $bySlug[(string)$it['slug']] = (string)$it['key']; } }
foreach ((array)glob($root . '/converters/unit-converter/*/index.html') as $f) {
    $slug = basename(dirname($f));
    $html = (string)file_get_contents($f);
    preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m);
    $page = isset($m[1]) ? $m[1] : '';
    if (!isset($bySlug[$slug])) { echo "FAIL нет пары для $slug\n"; $bad++; continue; }
    $pair = pgen_pair($bySlug[$slug]);
    $gen  = $pair === null ? '' : pgen_description($pair);
    if ($gen !== $page) { echo "FAIL $slug\n  генератор: $gen\n  страница:  $page\n"; $bad++; }
}
echo 'юнит-страниц сверено: ' . count((array)glob($root . '/converters/unit-converter/*/index.html')) . ', расхождений: ' . $bad . "\n";

$rf = $root . '/reviews/index.html';
$rh = (string)file_get_contents($rf);
preg_match('#<meta name="description" content="([^"]*)"#u', $rh, $rm);
$rpage = isset($rm[1]) ? $rm[1] : '';
$rgen  = reviews_page_description(array_fill(0, 5, array()), array('rating_cnt' => 5, 'average' => 4.8));
echo 'отзывы: ' . ($rgen === $rpage ? 'OK' : 'РАСХОЖДЕНИЕ') . "\n";
echo '  страница: ' . $rpage . "\n";
echo '  генератор: ' . $rgen . "\n";
if ($rgen !== $rpage) { $bad++; }
exit($bad === 0 ? 0 : 1);