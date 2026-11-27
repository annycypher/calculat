<?php
/* sitemap-add-units-2.php — добавить 10 оставшихся URL конвертеров единиц в sitemap.xml.
   Близнец sitemap-add-converters.php (тот вставил первые 10). Идемпотентно: если URL уже есть,
   блок не дублируется. Запуск: php _game-test\sitemap-add-units-2.php */
declare(strict_types=1);

$root = dirname(__DIR__);
$file = $root . '/sitemap.xml';
$xml  = (string)@file_get_contents($file);
if ($xml === '') { fwrite(STDERR, "sitemap.xml пустой\n"); exit(1); }

$slugs = array(
    'grammy-v-funty', 'grammy-v-milligrammy', 'grammy-v-tonny',
    'kilogrammy-v-milligrammy', 'kilogrammy-v-tonny',
    'milligrammy-v-funty', 'milligrammy-v-uncii',
    'milligrammy-v-grammy', 'milligrammy-v-kilogrammy', 'milligrammy-v-tonny',
);

$anchor = '<loc>https://calc-doc.ru/converters/unit-converter/</loc>';
$pos = strpos($xml, $anchor);
if ($pos === false) { fwrite(STDERR, "якорь unit-converter не найден\n"); exit(1); }
$end = strpos($xml, '</url>', $pos);
if ($end === false) { fwrite(STDERR, "</url> не найден\n"); exit(1); }
$end += strlen('</url>');

$nl = strpos($xml, "\n", $pos);
$eol = ($nl > 0 && $xml[$nl - 1] === "\r") ? "\r\n" : "\n";

$added = 0;
$block = '';
foreach ($slugs as $slug) {
    $url = 'https://calc-doc.ru/converters/unit-converter/' . $slug . '/';
    if (strpos($xml, '<loc>' . $url . '</loc>') !== false) { continue; }
    $block .= '  <url>' . $eol
           .  '    <loc>' . $url . '</loc>' . $eol
           .  '    <lastmod>2026-10-12</lastmod>' . $eol
           .  '    <changefreq>monthly</changefreq>' . $eol
           .  '    <priority>0.7</priority>' . $eol
           .  '  </url>' . $eol;
    $added++;
}

if ($added === 0) {
    echo 'все 10 URL уже в карте — правка не нужна (loc=' . preg_match_all('#<loc>#', $xml) . ")\n";
    exit(0);
}

$new = substr($xml, 0, $end) . $eol . $block . substr($xml, $end);
if (file_put_contents($file, $new) === false) { fwrite(STDERR, "не удалось записать\n"); exit(1); }
echo 'OK: добавлено ' . $added . ' URL, всего loc=' . preg_match_all('#<loc>#', $new) . "\n";
