<?php
/**
 * Разница двух вариантов оболочки: общий префикс/суффикс отрезаем,
 * печатаем только середину. Нужен, чтобы понять, чем на самом деле
 * отличаются «12 шапок» и «86 подвалов».
 *
 * Запуск: php shell-diff.php <файл A> <файл B>
 */

$a = (string) file_get_contents($argv[1]);
$b = (string) file_get_contents($argv[2]);

$min = min(strlen($a), strlen($b));
$start = 0;

while ($start < $min && $a[$start] === $b[$start]) {
    $start++;
}

$endA = strlen($a) - 1;
$endB = strlen($b) - 1;

while ($endA >= $start && $endB >= $start && $a[$endA] === $b[$endB]) {
    $endA--;
    $endB--;
}

$ctx = 120;
$from = max(0, $start - $ctx);

echo 'A: ' . basename($argv[1]) . ' (' . strlen($a) . " B)\n";
echo 'B: ' . basename($argv[2]) . ' (' . strlen($b) . " B)\n";
echo 'первое расхождение с байта ' . $start . "\n\n";
echo "--- A:\n" . substr($a, $from, $ctx + ($endA - $start + 1) + $ctx) . "\n\n";
echo "--- B:\n" . substr($b, $from, $ctx + ($endB - $start + 1) + $ctx) . "\n";
