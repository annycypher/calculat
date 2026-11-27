<?php
/**
 * bump-home-inline-v2.php — поднять версию css/home-inline.css в опции cd_raw_pages.
 *
 * Зачем: файл отдаётся с Cache-Control: max-age=31536000, поэтому после правки
 * содержимого нужно сменить ?v=1 → ?v=2 и в проде (index.html), и здесь — иначе
 * голова страницы в базе разойдётся с продом и head-parity перестанет сходиться.
 *
 * Что делает:
 *   1) дамп опции «до» в _backup\2026-10-27-home-inline-v2\cd_raw_pages.before.txt;
 *   2) заменяет home-inline.css?v=1 → ?v=2 ТОЛЬКО в $o['home']['head'];
 *   3) пишет опцию обратно и печатает счётчики до/после.
 *
 * Запуск: php.exe bump-home-inline-v2.php (PHPRC и PATH — как в wp.cmd).
 */

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$bkDir = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_backup\2026-10-27-home-inline-v2';
if (!is_dir($bkDir)) { mkdir($bkDir, 0777, true); }

$o = get_option('cd_raw_pages');
if (!is_array($o) || !isset($o['home']['head'])) {
    fwrite(STDERR, "ОШИБКА: опция cd_raw_pages или ключ ['home']['head'] не найдены\n");
    exit(1);
}

file_put_contents($bkDir . '\cd_raw_pages.before.txt', serialize($o));
echo 'дамп до: ' . $bkDir . '\cd_raw_pages.before.txt (' . filesize($bkDir . '\cd_raw_pages.before.txt') . " б)\n";

$head  = $o['home']['head'];
$needle = 'home-inline.css?v=1';
$before = substr_count($head, $needle);
$all    = substr_count($head, 'home-inline.css');
echo 'до: head=' . strlen($head) . ' б, «' . $needle . '» — ' . $before . ', всего home-inline.css — ' . $all . "\n";

if ($before === 0) {
    echo "заменять нечего\n";
    exit(0);
}

$o['home']['head'] = str_replace($needle, 'home-inline.css?v=2', $head);
update_option('cd_raw_pages', $o, true);

$check = get_option('cd_raw_pages');
$h2 = $check['home']['head'];
echo 'после: head=' . strlen($h2) . ' б, v=1 — ' . substr_count($h2, $needle)
   . ', v=2 — ' . substr_count($h2, 'home-inline.css?v=2')
   . ', всего — ' . substr_count($h2, 'home-inline.css') . "\n";
echo ($h2 === $o['home']['head'] ? "перечитано из БД: совпадает\n" : "ОШИБКА: перечитанное не совпадает\n");
