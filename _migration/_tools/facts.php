<?php
/**
 * Выжимка фактов для отчётов Фазы 0. Только чтение.
 * Запуск: php _migration\_tools\facts.php
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
$inv  = json_decode(file_get_contents($OUT . '/public-inventory.json'), true);
$s = array();
$s[] = 'ФАКТЫ ' . date('Y-m-d H:i:s');

// ---- страницы: без Метрики, с share, без слотов, дубли title/description
$noMet = array(); $share = array(); $zero = array(); $titles = array(); $descs = array(); $noDesc = array();
foreach ($inv['pages'] as $p) {
    if (empty($p['exists'])) continue;
    if (empty($p['metrika'])) $noMet[] = $p['url'];
    if (!empty($p['share'])) $share[] = $p['url'];
    if (isset($p['slots']) && $p['slots'] == 0) $zero[] = $p['url'];
    $t = isset($p['title']) ? $p['title'] : '';
    $titles[$t][] = $p['url'];
    $d = isset($p['description']) ? $p['description'] : '';
    if ($d === '' || $d === null) $noDesc[] = $p['url'];
    else $descs[$d][] = $p['url'];
}
$s[] = 'Страниц без Метрики (' . count($noMet) . '): ' . implode(' ', array_slice($noMet, 0, 30));
$s[] = ' Страниц с share (' . count($share) . '): ' . implode(' ', $share);
$s[] = ' Страниц без слотов РСЯ (' . count($zero) . '): ' . implode(' ', array_slice($zero, 0, 15));
$s[] = 'Страниц без description: ' . count($noDesc) . ' ' . implode(' ', array_slice($noDesc, 0, 10));
$dt = 0; $dd = 0;
foreach ($titles as $t => $u) if (count($u) > 1) { $dt++; $s[] = '  ДУБЛЬ title: ' . $u[0] . ' / ' . $u[1]; }
foreach ($descs as $d => $u) if (count($u) > 1) { $dd++; $s[] = '  ДУБЛЬ description: ' . $u[0] . ' / ' . $u[1]; }
$s[] = 'Итого дублей: title ' . $dt . ', description ' . $dd;

// ---- список страниц по группам (url + title)
$s[] = '';
$s[] = 'СТРАНИЦЫ ПО ГРУППАМ:';
$byg = array();
foreach ($inv['pages'] as $p) $byg[$p['group']][] = $p;
ksort($byg);
foreach ($byg as $g => $list) {
    $s[] = '== ' . $g . ' (' . count($list) . ') ==';
    foreach ($list as $p) {
        $s[] = sprintf('  %-64s | %s', str_replace('https://calc-doc.ru', '', $p['url']), mb_substr((string)(isset($p['title']) ? $p['title'] : ''), 0, 70, 'UTF-8'));
    }
}
file_put_contents($OUT . '/facts.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo 'ok ' . count($s) . PHP_EOL;
