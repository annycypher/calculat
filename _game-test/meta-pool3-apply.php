<?php
/* meta-pool3-apply.php — Пул 3 (ТЗ 5.10–5.11):
   глоссарий — Description у 10 терминов + Title у ПСК; блог — только Title у 16 статей.
   Тексты из CalcDoc_ТЗ_для_нейросети.md дословно. Запуск: php _game-test/meta-pool3-apply.php [--dry] [--only=/url/] */

declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$only = '';
foreach ((array)$argv as $a) { if (strpos((string)$a, '--only=') === 0) { $only = substr((string)$a, 7); } }
$fail = 0;

$gloss = array();
$blog  = array();
$lines = preg_split('/\R/u', (string)file_get_contents($root . '/CalcDoc_ТЗ_для_нейросети.md'));
foreach ($lines as $i => $line) {
    $n = $i + 1;
    if ($n < 243 || $n > 276) { continue; }
    $line = trim($line);
    if (strpos($line, '| /') !== 0) { continue; }
    $cells = array();
    foreach (preg_split('/(?<!\\\\)\|/u', $line) as $c) { $cells[] = str_replace('\\|', '|', trim($c)); }
    if (count($cells) < 5) { continue; }
    $u = $cells[1];
    if (strpos($u, '/glossary/') === 0) {
        $gloss[$u] = array('old' => (string)preg_replace('/\s+\([^)]*\)\s*$/u', '', $cells[2]), 'title' => $cells[3], 'desc' => $cells[4]);
    } elseif (strpos($u, '/blog/') === 0) {
        $blog[$u] = array('old' => (string)preg_replace('/\s+\([^)]*\)\s*$/u', '', $cells[2]), 'title' => $cells[3]);
    }
}
echo 'глоссарий: ' . count($gloss) . ', блог: ' . count($blog) . "\n";
if (count($gloss) !== 10 || count($blog) !== 16) { fwrite(STDERR, "STOP: ожидалось 10 и 16 строк\n"); exit(1); }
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
if ($only !== '' && !isset($gloss[$only]) && !isset($blog[$only])) { fwrite(STDERR, "STOP: URL $only нет в ТЗ\n"); exit(1); }

/* глоссарий */
foreach ($gloss as $url => $r) {
    if ($only !== '' && $url !== $only) { continue; }
    $file = $root . $url;
    if (!is_file($file)) { echo "FAIL $url: нет файла\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $changeTitle = (strpos($r['title'], 'Title оставить') === false);
    if ($changeTitle) {
        if (mb_strlen($r['title']) > 60) { echo "FAIL $url: Title длинный " . mb_strlen($r['title']) . "\n"; $fail++; continue; }
        $tOld = '<title>' . $r['old'] . '</title>';
        if (substr_count($html, $tOld) !== 1) { echo "FAIL $url: старый Title не найден (" . substr_count($html, $tOld) . ")\n"; $fail++; continue; }
        $html = str_replace($tOld, '<title>' . $r['title'] . '</title>', $html);
    }
    $dNew = $r['desc'];
    if (mb_strlen($dNew) < 100 || mb_strlen($dNew) > 160) { echo "FAIL $url: D длина " . mb_strlen($dNew) . "\n"; $fail++; continue; }
    if (strpos($html, 'content="' . $dNew . '"') === false) {
        if (!preg_match('#<meta name="description" content="[^"]*" ?/?>#u', $html, $m)) { echo "FAIL $url: нет meta description\n"; $fail++; continue; }
        $tagOld = $m[0];
        $tagNew = (string)preg_replace('#content="[^"]*"#u', 'content="' . $dNew . '"', $tagOld, 1);
        if (substr_count($html, $tagOld) !== 1) { echo "FAIL $url: тег description не уникален\n"; $fail++; continue; }
        $html = str_replace($tagOld, $tagNew, $html);
    }
    echo 'OK glossary ' . $url . ($changeTitle ? ' T+' : '') . ' D=' . mb_strlen($dNew) . "\n";
    if (!$dry) { save_file($file, $html, $url); }
    $done++;
}

/* блог */
foreach ($blog as $url => $r) {
    if ($only !== '' && $url !== $only) { continue; }
    $file = $root . rtrim($url, '/') . '/index.html';
    if (!is_file($file)) { echo "FAIL $url: нет файла\n"; $fail++; continue; }
    if (mb_strlen($r['title']) > 60) { echo "FAIL $url: Title длинный " . mb_strlen($r['title']) . "\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $tOld = '<title>' . $r['old'] . '</title>';
    $tNew = '<title>' . $r['title'] . '</title>';
    if (substr_count($html, $tOld) !== 1) {
        if (substr_count($html, $tNew) === 1) { echo "SKIP (уже) $url\n"; $done++; continue; }
        echo "FAIL $url: старый Title не найден (" . substr_count($html, $tOld) . ")\n"; $fail++; continue;
    }
    $html = str_replace($tOld, $tNew, $html);
    echo 'OK blog ' . $url . ' T=' . mb_strlen($r['title']) . "\n";
    if (!$dry) { save_file($file, $html, $url); }
    $done++;
}

echo ($dry ? 'DRY: файлы не изменены' : 'обработано') . ': ' . $done . ', ошибок: ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);