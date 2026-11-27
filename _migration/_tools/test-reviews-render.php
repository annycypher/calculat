<?php
/**
 * Сравнение динамического вывода отзывов с сохранённой страницей /reviews/.
 *
 * Запуск: wp eval-file _migration\_tools\test-reviews-render.php
 */

if (!defined('ABSPATH')) {
    exit;
}

$dir      = dirname(__DIR__) . '/backup/reviews-inspect-20261029';
$orig     = (string) file_get_contents($dir . '/page-110-body.html');
$rendered = calcdoc_reviews_body_html($orig);

file_put_contents($dir . '/rendered-body.html', $rendered);

echo 'body: ' . ($orig === $rendered ? 'IDENTICAL' : 'DIFF') . PHP_EOL;

if ($orig !== $rendered) {
    $max = min(strlen($orig), strlen($rendered));
    $at  = 0;

    while ($at < $max && $orig[$at] === $rendered[$at]) {
        $at++;
    }

    $context = 'first diff at byte ' . $at . PHP_EOL
        . '--- original ---' . PHP_EOL . substr($orig, max(0, $at - 200), 600) . PHP_EOL
        . '--- rendered ---' . PHP_EOL . substr($rendered, max(0, $at - 200), 600) . PHP_EOL;

    file_put_contents($dir . '/body-diff.txt', $context);
    echo 'diff written: ' . $dir . '/body-diff.txt' . PHP_EOL;
}

$head = (string) file_get_contents($dir . '/page-110-head.html');

if (preg_match('#<script type="application/ld\+json">\s*\{\s*"@context".*?"SoftwareApplication".*?</script>#s', $head, $m)) {
    $json     = calcdoc_reviews_jsonld();
    $expected = $m[0];
    $actual   = '<script type="application/ld+json">' . "\n" . $json . "\n  </script>";

    echo 'jsonld: ' . ($expected === $actual ? 'IDENTICAL' : 'DIFF') . PHP_EOL;

    file_put_contents($dir . '/jsonld-expected.txt', $expected);
    file_put_contents($dir . '/jsonld-actual.txt', $actual);
} else {
    echo 'jsonld: BLOCK NOT FOUND' . PHP_EOL;
}
