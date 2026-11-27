<?php
/* meta-pool4-nav.php — Пул 4 (6.4): якоря «Генераторы»→«Документы» по всем страницам сайта;
   (6.3): dateModified в SoftwareApplication страниц инструментов (значение = видимый «Обновлено»).
   Запуск: php _game-test/meta-pool4-nav.php [--dry] */
declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$fail = 0;

$skipTop = array('_backup','backups','_archive','admin-panel-x7k2','content','orig-texts','sweb-migration','shots','img','js','css','fonts','media','icons','libs','_game-test','Инженерные','Досрочное погашение','вордстат кальк');

function save_file(string $file, string $new, string $label): bool {
    global $fail;
    $old = (string)file_get_contents($file);
    if (strncmp($old, "\xEF\xBB\xBF", 3) === 0) { echo "FAIL $label: BOM\n"; $fail++; return false; }
    $oCrlf = substr_count($old, "\r\n"); $oLf = substr_count($old, "\n");
    $nCrlf = substr_count($new, "\r\n"); $nLf = substr_count($new, "\n");
    $ok = ($nCrlf >= $oCrlf && $nLf >= $oLf && substr_count($new, "\r") === $nCrlf);
    if (!$ok) { echo "FAIL $label: EOL $oCrlf/$oLf -> $nCrlf/$nLf\n"; $fail++; return false; }
    if (file_put_contents($file, $new) === false) { echo "FAIL $label: write\n"; $fail++; return false; }
    if ((string)file_get_contents($file) !== $new) { echo "FAIL $label: verify\n"; $fail++; return false; }
    return true;
}

$months = array('января'=>'01','февраля'=>'02','марта'=>'03','апреля'=>'04','мая'=>'05','июня'=>'06','июля'=>'07','августа'=>'08','сентября'=>'09','октября'=>'10','ноября'=>'11','декабря'=>'12');

/* ── 6.4: переименование якорей ── */
$navRenames = array(
    '>Генераторы</a>' => '>Документы</a>',
    'aria-label="Развернуть «Генераторы»"' => 'aria-label="Развернуть «Документы»"',
    '>Все генераторы</a>' => '>Все документы</a>',
);
$navFiles = 0; $navTotal = 0; $dmFiles = 0; $dmSkip = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!$f->isFile() || !preg_match('/\.html$/i', $f->getFilename())) { continue; }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (in_array(explode('/', $rel)[0], $skipTop, true)) { continue; }
    $html = (string)file_get_contents($f->getPathname());
    $new  = $html;
    $cnt  = 0;
    foreach ($navRenames as $from => $to) { $n = substr_count($new, $from); if ($n > 0) { $new = str_replace($from, $to, $new); $cnt += $n; } }
    if ($cnt > 0) { echo 'NAV ' . $rel . ': ' . $cnt . "\n"; if (!$dry) { save_file($f->getPathname(), $new, $rel); } $navFiles++; $navTotal += $cnt; }

    /* 6.3 — только инструменты + игры */
    if (strpos($rel, 'calculators/') === 0 || strpos($rel, 'generators/') === 0 || strpos($rel, 'converters/') === 0 || strpos($rel, 'games/') === 0) {
        if (strpos($new, 'SoftwareApplication') !== false && strpos($new, '"dateModified"') === false) {
            if (preg_match('/Обновлено:\s*(\d{1,2})\s+([а-яё]+)\s+(\d{4})/u', $new, $m)) {
                $iso = $m[3] . '-' . $months[$m[2]] . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
                $eol = (strpos($new, "\r\n") !== false) ? "\r\n" : "\n";
                $c1 = 0; $c2 = 0;
                $new = str_replace('    "operatingSystem": "Web",', '    "operatingSystem": "Web",' . $eol . '    "dateModified": "' . $iso . '",', $new, $c1);
                $new = str_replace('"operatingSystem":"Web",', '"operatingSystem":"Web","dateModified":"' . $iso . '",', $new, $c2);
                if ($c1 + $c2 === 1) { echo '  DM ' . $rel . ' = ' . $iso . "\n"; if (!$dry) { save_file($f->getPathname(), $new, $rel . ':dm'); } $dmFiles++; }
                else { echo "  DM FAIL $rel: вхождений operatingSystem " . ($c1 + $c2) . "\n"; $fail++; }
            } else { $dmSkip[] = $rel; }
        }
    }
}
echo "\n6.4: файлов $navFiles, замен $navTotal\n";
echo '6.3: dateModified вставлено в ' . $dmFiles . " файлов\n";
echo '6.3 SKIP (нет видимого «Обновлено»): ' . (count($dmSkip) ? implode(', ', $dmSkip) : 'нет') . "\n";
echo ($dry ? 'DRY: файлы не изменены' : 'готово') . ', ошибок: ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);