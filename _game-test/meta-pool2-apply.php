<?php
/* meta-pool2-apply.php — Пул 2 (ТЗ 5.3–5.8): Title + Description 43 страниц.
   Тексты берутся из CalcDoc_ТЗ_для_нейросети.md дословно.
   Запуск: php _game-test/meta-pool2-apply.php [--dry] [--only=/url/] */

declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$only = '';
foreach ((array)$argv as $a) { if (strpos((string)$a, '--only=') === 0) { $only = substr((string)$a, 7); } }
$fail = 0;

$skipUrls = array('/calculators/', '/generators/', '/generators/auto/', '/converters/', '/converters/unit-converter/');
$rows = array();
$lines = preg_split('/\R/u', (string)file_get_contents($root . '/CalcDoc_ТЗ_для_нейросети.md'));
foreach ($lines as $i => $line) {
    $n = $i + 1;
    if ($n < 110 || $n > 199) { continue; }
    $line = trim($line);
    if (strpos($line, '| /') !== 0) { continue; }
    $cells = array();
    foreach (preg_split('/(?<!\\\\)\|/u', $line) as $c) { $cells[] = str_replace('\\|', '|', trim($c)); }
    if (count($cells) < 5) { continue; }
    $u = $cells[1];
    if ($u === '' || strpos($u, '/converters/unit-converter/') === 0 || in_array($u, $skipUrls, true)) { continue; }
    $old = (string)preg_replace('/\s+\(\d+[^)]*\)\s*$/u', '', $cells[2]);
    $rows[$u] = array('old' => $old, 'title' => $cells[3], 'desc' => $cells[4]);
}
echo 'строк Пула 2: ' . count($rows) . "\n";
if (count($rows) !== 43) { fwrite(STDERR, "STOP: ожидалось 43 строки\n"); exit(1); }
function page_file(string $root, string $url): string {
    return $root . rtrim($url, '/') . '/index.html';
}

function save_file(string $file, string $new, string $label): bool {
    global $fail;
    $old = (string)file_get_contents($file);
    if (strncmp($old, "\xEF\xBB\xBF", 3) === 0) { echo "FAIL $label: BOM\n"; $fail++; return false; }
    $oCrlf = substr_count($old, "\r\n"); $oLf = substr_count($old, "\n");
    $nCrlf = substr_count($new, "\r\n"); $nLf = substr_count($new, "\n");
    $ok = ($oCrlf > 0 && $oCrlf === $oLf) ? ($nCrlf === $nLf) : ($nCrlf === $oCrlf && $nLf === $oLf);
    if (!$ok) { echo "FAIL $label: EOL $oCrlf/$oLf -> $nCrlf/$nLf\n"; $fail++; return false; }
    if (file_put_contents($file, $new) === false) { echo "FAIL $label: write\n"; $fail++; return false; }
    if ((string)file_get_contents($file) !== $new) { echo "FAIL $label: verify\n"; $fail++; return false; }
    return true;
}

$done = 0;
if ($only !== '' && !isset($rows[$only])) { fwrite(STDERR, "STOP: URL $only нет в ТЗ\n"); exit(1); }
foreach ($rows as $url => $r) {
    if ($only !== '' && $url !== $only) { continue; }
    $tNew = $r['title']; $dNew = $r['desc'];
    if (mb_strlen($tNew) > 60 || mb_strlen($dNew) < 100 || mb_strlen($dNew) > 160) {
        echo "FAIL $url: длины T=" . mb_strlen($tNew) . ' D=' . mb_strlen($dNew) . "\n"; $fail++; continue;
    }
    $file = page_file($root, $url);
    if (!is_file($file)) { echo "FAIL $url: нет файла\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $tOld = '<title>' . $r['old'] . '</title>';
    $tNewTag = '<title>' . $tNew . '</title>';
    if (substr_count($html, $tOld) !== 1) {
        if (substr_count($html, $tNewTag) === 1) { echo "SKIP (уже) $url\n"; $done++; continue; }
        echo "FAIL $url: старый Title не найден ровно 1 раз (" . substr_count($html, $tOld) . ")\n"; $fail++; continue;
    }
    $html = str_replace($tOld, $tNewTag, $html);
    if (!preg_match('#<meta name="description" content="[^"]*" ?/?>#u', $html, $m)) {
        echo "FAIL $url: нет meta description\n"; $fail++; continue;
    }
    $tagOld = $m[0];
    $tagNew = (string)preg_replace('#content="[^"]*"#u', 'content="' . $dNew . '"', $tagOld, 1);
    if (substr_count($html, $tagOld) !== 1) { echo "FAIL $url: тег description не уникален\n"; $fail++; continue; }
    $html = str_replace($tagOld, $tagNew, $html);
    if (strpos($html, $tNewTag) === false || strpos($html, 'content="' . $dNew . '"') === false) {
        echo "FAIL $url: после замены нет новых значений\n"; $fail++; continue;
    }
    echo 'OK ' . $url . ' T=' . mb_strlen($tNew) . ' D=' . mb_strlen($dNew) . "\n";
    if (!$dry) { save_file($file, $html, $url); }
    $done++;
}
echo ($dry ? 'DRY: файлы не изменены' : 'обработано') . ': ' . $done . ', ошибок: ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);