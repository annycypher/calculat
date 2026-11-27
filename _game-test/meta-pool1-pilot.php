<?php
/* meta-pool1-pilot.php — Пул 1, пилот: description юнит-страницы kilogrammy-v-funty
   (meta + og:description + JSON-LD, 3 вхождения одной строки).
   Title, H1, canonical, разметку и ссылки не трогает.
   Второй шаг — шаблон pgen_description() в admin-panel-x7k2/inc/pgen.php.
   Запуск: php _game-test/meta-pool1-pilot.php [--dry]
   Бэкап: _backup/meta-20261020/<относительный путь>. */

declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);

function pilot_backup($root, $rel) {
    $backup = $root . '/_backup/meta-20261020/' . $rel;
    if (!is_dir(dirname($backup))) { mkdir(dirname($backup), 0775, true); }
    if (!is_file($backup) && !copy($root . '/' . $rel, $backup)) {
        fwrite(STDERR, "STOP: backup failed: $rel\n"); exit(1);
    }
}

function pilot_write($root, $rel, $new) {
    $file = $root . '/' . $rel;
    $old  = (string)file_get_contents($file);
    if (strncmp($old, "\xEF\xBB\xBF", 3) === 0) { fwrite(STDERR, "STOP: BOM $rel\n"); exit(1); }
    $eolOld = substr_count($old, "\r\n") . '/' . substr_count($old, "\n");
    $eolNew = substr_count($new, "\r\n") . '/' . substr_count($new, "\n");
    if ($eolOld !== $eolNew) { $allCrlf = (substr_count($old, "\r\n") > 0 && substr_count($old, "\r\n") === substr_count($old, "\n")); if (!$allCrlf || preg_match('/(?<!\r)\n/', $new)) { fwrite(STDERR, "STOP: EOL changed $rel\n"); exit(1); } }
    if (file_put_contents($file, $new) === false) { fwrite(STDERR, "STOP: write failed $rel\n"); exit(1); }
    if ((string)file_get_contents($file) !== $new) { fwrite(STDERR, "STOP: verify failed $rel\n"); exit(1); }
}
/* ── 1. страница ── */
$rel  = 'converters/unit-converter/kilogrammy-v-funty/index.html';
$file = $root . '/' . $rel;
$old  = 'Килограммы в фунты: онлайн-конвертер и таблица перевода килограммы в фунты на 1, 5, 10, 50 и 100, формула расчёта и ответы на частые вопросы. Бесплатно, в';
$new  = 'Переведите килограммы в фунты — введите число и получите точный результат. Таблица на 1, 5, 10, 50 и 100 единиц, формула, частые вопросы. Бесплатно.';
$html = (string)file_get_contents($file);
$cnt  = substr_count($html, $old);
echo "page: $rel\n  old description occurrences: $cnt (expect 3)\n";
if ($cnt !== 3) { fwrite(STDERR, "STOP: expected 3 occurrences\n"); exit(1); }
if (strpos($html, $new) !== false) { fwrite(STDERR, "STOP: new description already present\n"); exit(1); }
$len = mb_strlen($new);
if ($len < 100 || $len > 160) { fwrite(STDERR, "STOP: bad length $len\n"); exit(1); }
echo "  new length: $len\n";
$out = str_replace($old, $new, $html);
if (!$dry) {
    pilot_backup($root, $rel);
    pilot_write($root, $rel, $out);
    echo "  written: $rel\n";
}
/* ── 2. шаблон генератора ── */
$phpRel  = 'admin-panel-x7k2/inc/pgen.php';
$phpFile = $root . '/' . $phpRel;
$php     = (string)file_get_contents($phpFile);
$start   = strpos($php, 'function pgen_description(array $pair): string {');
$endMk   = 'return pgen_clamp_len($text, 140, 160);';
$end     = ($start === false) ? false : strpos($php, $endMk, $start);
if ($start === false || $end === false) { fwrite(STDERR, "STOP: pgen_description not found\n"); exit(1); }
$end = strpos($php, "\n}", (int)$end);
if ($end === false) { fwrite(STDERR, "STOP: function end not found\n"); exit(1); }
$oldFunc = substr($php, $start, $end + 2 - $start);
if (mb_strlen($oldFunc) > 700 || strpos($oldFunc, 'онлайн-конвертер и таблица перевода') === false) { fwrite(STDERR, "STOP: unexpected function block\n"); exit(1); }
$eol = (strpos($php, "\r\n") !== false) ? "\r\n" : "\n";
$newFunc = 'function pgen_description(array $pair): string {' . $eol
         . "    \$names = pgen_names();" . $eol
         . "    \$ft = \$names[\$pair['from']]['title'];" . $eol
         . "    \$tt = \$names[\$pair['to']]['title'];" . $eol
         . "    return 'Переведите ' . \$ft . ' в ' . \$tt" . $eol
         . "         . ' — введите число и получите точный результат. Таблица на 1, 5, 10, 50 и 100 единиц, формула, частые вопросы. Бесплатно.';" . $eol
         . "}";
$newPhp = str_replace($oldFunc, $newFunc, $php);
$oldDoc = '/** description — 140–160 знаков. */';
$newDoc = '/** description — фиксированный шаблон ТЗ 5.9 (142–154 знака), без обрезки. */';
if (substr_count($newPhp, $oldDoc) === 1) { $newPhp = str_replace($oldDoc, $newDoc, $newPhp); }
echo "generator: $phpRel\n  pgen_description(): " . ($newPhp !== $php ? 'replaced' : 'already replaced') . "\n";
if (!$dry && $newPhp !== $php) {
    pilot_backup($root, $phpRel);
    pilot_write($root, $phpRel, $newPhp);
    echo "  written: $phpRel\n";
}
/* ── 3. самопроверка генератора ── */
if (!$dry) {
    require_once $root . '/admin-panel-x7k2/inc/config.php';
    require_once $root . '/admin-panel-x7k2/inc/pgen.php';
    $pair = pgen_pair('kg-lb');
    $got  = $pair === null ? '' : pgen_description($pair);
    echo "generator check: " . ($got === $new ? 'OK' : 'MISMATCH: ' . $got) . "\n";
    if ($got !== $new) { exit(1); }
}
exit(0);