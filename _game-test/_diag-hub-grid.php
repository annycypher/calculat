<?php
/* _diag-hub-grid.php — фактическая структура списка статей в blog/index.html:
   сколько секций «Статьи», сколько сеток .grid и карточек, где именно они лежат.
   Запуск: php _game-test\_diag-hub-grid.php */

declare(strict_types=1);
$file = dirname(__DIR__) . '/blog/index.html';
$html = (string)file_get_contents($file);
echo 'файл: ' . $file . ' (' . strlen($html) . ' байт)' . "\n";

preg_match_all('#<h2 class="section-title">Статьи</h2>#u', $html, $m, PREG_OFFSET_CAPTURE);
echo 'секций «Статьи»: ' . count($m[0]) . "\n";
foreach ($m[0] as $i => $x) {
    echo '  #' . $i . ' на позиции ' . $x[1] . ' → ' . str_replace("\n", '\n', substr($html, $x[1], 240)) . "\n";
}
preg_match_all('#<div class="grid">#', $html, $g, PREG_OFFSET_CAPTURE);
echo 'сеток .grid: ' . count($g[0]) . ' (позиции: ' . implode(', ', array_column($g[0], 1)) . ")\n";

preg_match_all('#<a class="card" href="([^"]+)"#', $html, $c, PREG_OFFSET_CAPTURE);
echo 'карточек: ' . count($c[0]) . "\n";
$skolko = 0; $slugs = array();
foreach ($c[1] as $x) {
    $slugs[$x[0]] = (isset($slugs[$x[0]]) ? $slugs[$x[0]] + 1 : 1);
    if (strpos($x[0], 'skolko') !== false) { $skolko++; }
}
echo '  дубли адресов: ';
$dups = array();
foreach ($slugs as $u => $n) { if ($n > 1) { $dups[] = $u . ' ×' . $n; } }
echo $dups === array() ? 'нет' : implode(', ', $dups);
echo "\n  карточек skolko: " . $skolko . "\n";
foreach (array_slice($c[0], 0, 3) as $i => $x) {
    $lineStart = strrpos(substr($html, 0, $x[1]), "\n") + 1;
    echo '  карточка #' . $i . ' на позиции ' . $x[1] . ', отступ ' . ($x[1] - $lineStart) . ' пробелов' . "\n";
}
