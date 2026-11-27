<?php
/**
 * Структура и объёмы JSON-данных панели. Только чтение.
 * Запуск: php _migration\_tools\facts-data.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$s = array();
$s[] = 'ДАННЫЕ content/ ' . date('Y-m-d H:i:s');

function keys_of($arr) {
    if (!is_array($arr)) return gettype($arr);
    $k = array_keys($arr);
    return implode(', ', array_slice($k, 0, 40));
}
function blocks($file, $j) {
    $o = array();
    if (!is_array($j)) return array('тип: ' . gettype($j));
    if (array_keys($j) === range(0, count($j) - 1)) {
        $o[] = 'список, записей: ' . count($j);
        if ($j) $o[] = '   поля записи: ' . keys_of($j[0]);
        return $o;
    }
    $o[] = 'объект, ключи: ' . keys_of($j);
    foreach ($j as $k => $v) {
        if (is_array($v) && array_keys($v) === range(0, count($v) - 1)) {
            $o[] = '   [' . $k . '] список: ' . count($v) . ($v ? ' | поля: ' . keys_of($v[0]) : '');
            if ($v && isset($v[0]['status'])) {
                $st = array();
                foreach ($v as $x) { $st[$x['status']] = (isset($st[$x['status']]) ? $st[$x['status']] : 0) + 1; }
                $o[] = '      статусы: ' . json_encode($st, JSON_UNESCAPED_UNICODE);
            }
        } elseif (is_array($v)) {
            $o[] = '   [' . $k . '] объект: ' . keys_of($v);
        } else {
            $o[] = '   [' . $k . '] ' . gettype($v) . (is_scalar($v) ? ' = ' . mb_substr((string)$v, 0, 60, 'UTF-8') : '');
        }
    }
    return $o;
}

foreach (glob($ROOT . '/content/*.json') as $p) {
    $name = basename($p);
    if ($name === 'secrets.json') continue; // не читаем вовсе
    $j = json_decode(file_get_contents($p), true);
    $s[] = '';
    $s[] = '### ' . $name . ' (' . filesize($p) . ' Б)';
    foreach (blocks($name, $j) as $line) $s[] = $line;
}

file_put_contents($OUT . '/facts-data.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok' . PHP_EOL;
