<?php
/* Диагностика данных панели: что реально лежит в srv-articles.json. */
$file = __DIR__ . '/../srv-articles.json';
$raw  = (string)@file_get_contents($file);
echo 'файл: ' . $file . "\n";
echo 'байт: ' . strlen($raw) . "\n";
echo 'первые 80 символов: ' . substr($raw, 0, 80) . "\n";
$j = json_decode($raw, true);
echo 'ошибка json: ' . json_last_error_msg() . "\n";
echo 'верхний уровень: ' . (is_array($j) ? implode(', ', array_keys($j)) : gettype($j)) . "\n";
if (is_array($j)) {
    $a = isset($j['articles']) ? $j['articles'] : $j;
    echo 'записей: ' . count($a) . "\n";
    $first = (array)reset($a);
    echo 'поля записи: ' . implode(', ', array_keys($first)) . "\n";
    echo 'все url:' . "\n";
    foreach ($a as $r) { echo '  ' . (string)($r['url'] ?? '?') . ' | image=' . (string)($r['fields']['image'] ?? '') . "\n"; }
}
