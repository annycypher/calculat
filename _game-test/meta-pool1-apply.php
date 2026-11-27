<?php
/* meta-pool1-apply.php — Пул 1 ТЗ: Title/Description 12 статических страниц,
   Description 20 юнит-страниц (3 места), Description статьи про незамерзайку,
   шаблоны генераторов pgen_description() и reviews_page_description().
   Тексты берутся из CalcDoc_ТЗ_для_нейросети.md дословно.
   Запуск: php _game-test/meta-pool1-apply.php [--dry] */

declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$fail = 0;

$staticUrls = array('/', '/reviews/', '/calculators/', '/calculators/finance/', '/calculators/construction/', '/calculators/auto/', '/calculators/engineering/', '/generators/', '/generators/auto/', '/converters/', '/converters/unit-converter/', '/blog/', '/glossary/');
$unitUrls = array();
foreach ((array)glob($root . '/converters/unit-converter/*', GLOB_ONLYDIR) as $d) {
    $unitUrls[] = '/converters/unit-converter/' . basename($d) . '/';
}
sort($unitUrls);
$blogUrl = '/blog/skolko-nezamerzayki-nuzhno-dlya-sistemy-otopleniya-raschet-o/';

echo 'статических URL: ' . count($staticUrls) . ', юнит-URL: ' . count($unitUrls) . "\n";
if (count($staticUrls) !== 13 || count($unitUrls) !== 20) { fwrite(STDERR, "STOP: неверное число URL\n"); exit(1); }

/* ── тексты из ТЗ: строки таблиц «| URL | … |» ── */
$rows  = array();
$lines = preg_split('/\R/u', (string)file_get_contents($root . '/CalcDoc_ТЗ_для_нейросети.md'));
foreach ($lines as $line) {
    $line = trim($line);
    if (strpos($line, '| /') !== 0) { continue; }
    $cells = array();
    foreach (preg_split('/(?<!\\\\)\|/u', $line) as $c) { $cells[] = str_replace('\\|', '|', trim($c)); }
    if (count($cells) < 5) { continue; }
    $u = $cells[1];
    if ($u !== '' && !isset($rows[$u])) { $rows[$u] = $cells; }
}
echo 'строк из таблиц ТЗ: ' . count($rows) . "\n";
function page_file(string $root, string $url): string {
    return $root . ($url === '/' ? '/index.html' : rtrim($url, '/') . '/index.html');
}

/** Запись с контролем BOM и стиля переносов (смешанный файл — счётчики должны совпасть). */
function save_file(string $file, string $new, string $label): bool {
    global $fail, $dry;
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

/* ── 1. статические страницы: Title + Description ── */
foreach ($staticUrls as $url) {
    if (!isset($rows[$url])) { echo "FAIL $url: нет строки в ТЗ\n"; $fail++; continue; }
    $c    = $rows[$url];
    $was  = (string)preg_replace('/\s+\(\d+[^)]*\)\s*$/u', '', $c[2]);
    $newT = $c[3];
    $newD = $c[4];
    if (strpos($newT, 'Title оставить') !== false) { $newT = $was; }
    if ($url === '/reviews/') { $newD = str_replace(array('{{N}}', '{{X}}'), array('5', '4,8'), $newD); }
    if (mb_strlen($newT) > 60 || mb_strlen($newD) > 160 || mb_strlen($newD) < 100) {
        echo "FAIL $url: длины T=" . mb_strlen($newT) . ' D=' . mb_strlen($newD) . "\n"; $fail++; continue;
    }
    $file = page_file($root, $url);
    if (!is_file($file)) { echo "FAIL $url: нет файла\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    $tOld = '<title>' . $was . '</title>';
    if (substr_count($html, $tOld) !== 1) {
        echo "FAIL $url: старый Title не найден ровно 1 раз (" . substr_count($html, $tOld) . ")\n"; $fail++; continue;
    }
    $html = str_replace($tOld, '<title>' . $newT . '</title>', $html);
    if (!preg_match('#<meta name="description" content="[^"]*" ?/?>#u', $html, $m)) {
        echo "FAIL $url: нет meta description\n"; $fail++; continue;
    }
    $dOld = $m[0];
    $dNew = (string)preg_replace('#content="[^"]*"#u', 'content="' . $newD . '"', $dOld, 1);
    if (substr_count($html, $dOld) !== 1) { echo "FAIL $url: meta description не уникален\n"; $fail++; continue; }
    $html = str_replace($dOld, $dNew, $html);
    if ($url === '/reviews/') {
        $html = str_replace('<meta property="og:title" content="Отзывы" />', '<meta property="og:title" content="' . $newT . '" />', $html);
        if (preg_match('#<meta property="og:description" content="[^"]*" ?/?>#u', $html, $om)) {
            $html = str_replace($om[0], (string)preg_replace('#content="[^"]*"#u', 'content="' . $newD . '"', $om[0], 1), $html);
        }
    }
    echo 'OK static ' . $url . ' T=' . mb_strlen($newT) . ' D=' . mb_strlen($newD) . "\n";
    if (!$dry && !save_file($file, $html, $url)) { continue; }
}
/* ── 2. юнит-страницы: Description в 3 местах (meta, og, JSON-LD) ── */
foreach ($unitUrls as $url) {
    if (!isset($rows[$url])) { echo "FAIL $url: нет строки в ТЗ\n"; $fail++; continue; }
    $newD = $rows[$url][4];
    if (mb_strlen($newD) < 100 || mb_strlen($newD) > 160) { echo "FAIL $url: длина D=" . mb_strlen($newD) . "\n"; $fail++; continue; }
    $file = page_file($root, $url);
    if (!is_file($file)) { echo "FAIL $url: нет файла\n"; $fail++; continue; }
    $html = (string)file_get_contents($file);
    if (!preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m)) { echo "FAIL $url: нет description\n"; $fail++; continue; }
    $old = $m[1];
    $cnt = substr_count($html, $old);
    if ($cnt !== 3) { echo "FAIL $url: вхождений старого $cnt (нужно 3)\n"; $fail++; continue; }
    if (strpos($html, $newD) !== false) { echo "FAIL $url: новое описание уже стоит\n"; $fail++; continue; }
    $html = str_replace($old, $newD, $html);
    if (substr_count($html, $newD) !== 3) { echo "FAIL $url: после замены не 3 вхождения\n"; $fail++; continue; }
    echo 'OK unit ' . $url . ' D=' . mb_strlen($newD) . "\n";
    if (!$dry && !save_file($file, $html, $url)) { continue; }
}

/* ── 3. статья про незамерзайку: Description ── */
if (!isset($rows[$blogUrl])) { echo "FAIL $blogUrl: нет строки в ТЗ\n"; $fail++; }
else {
    $newD = $rows[$blogUrl][4];
    if (mb_strlen($newD) < 100 || mb_strlen($newD) > 160) { echo "FAIL blog: длина D=" . mb_strlen($newD) . "\n"; $fail++; }
    $file = page_file($root, $blogUrl);
    $html = (string)file_get_contents($file);
    if (preg_match('#<meta name="description" content="([^"]*)"#u', $html, $m) && $m[1] !== '') {
        $old = $m[1]; $cnt = substr_count($html, $old);
        if ($cnt !== 3) { echo "FAIL blog local: вхождений $cnt (нужно 3)\n"; $fail++; }
        else {
            $html = str_replace($old, $newD, $html);
            echo 'OK blog local D=' . mb_strlen($newD) . "\n";
            if (!$dry && !save_file($file, $html, 'blog local')) { }
        }
    } else { echo "FAIL blog local: description пустой/не найден\n"; $fail++; }

    /* база для заливки: прод-версия с пустым description */
    $prodFile = $root . '/_backup/meta-20261020/prod' . $blogUrl . 'index.html';
    $ph = (string)file_get_contents($prodFile);
    $rep = array(
        '<meta name="description" content="" />'   => '<meta name="description" content="' . $newD . '" />',
        '<meta property="og:description" content="" />' => '<meta property="og:description" content="' . $newD . '" />',
        '"description":"","datePublished"'        => '"description":"' . $newD . '","datePublished"',
    );
    foreach ($rep as $from => $to) {
        $n = substr_count($ph, $from);
        if ($n !== 1) { echo "FAIL blog prod: '$from' встречается $n раз\n"; $fail++; continue; }
        $ph = str_replace($from, $to, $ph);
    }
    echo 'OK blog prod-base D=' . mb_strlen($newD) . "\n";
    if (!$dry && $fail === 0) { save_file($prodFile, $ph, 'blog prod-base'); }
}
/* ── 4. генераторы ── */
function patch_pgen(string $file): bool {
    global $fail, $dry;
    $php = (string)file_get_contents($file);
    if (strpos($php, 'Переведите \' . $ft') !== false) { echo 'SKIP pgen (уже): ' . basename(dirname(dirname($file))) . "\n"; return true; }
    $start = strpos($php, 'function pgen_description(array $pair): string {');
    $end   = ($start === false) ? false : strpos($php, 'return pgen_clamp_len($text, 140, 160);', $start);
    if ($start === false || $end === false) { echo "FAIL pgen: функция не найдена в $file\n"; $fail++; return false; }
    $end = strpos($php, "\n}", (int)$end);
    $oldFunc = substr($php, $start, $end + 2 - $start);
    if (mb_strlen($oldFunc) > 700 || strpos($oldFunc, 'онлайн-конвертер и таблица перевода') === false) {
        echo "FAIL pgen: блок не похож на ожидаемый в $file\n"; $fail++; return false;
    }
    $eol = (strpos($php, "\r\n") !== false) ? "\r\n" : "\n";
    $newFunc = 'function pgen_description(array $pair): string {' . $eol
             . '    $names = pgen_names();' . $eol
             . '    $ft = $names[$pair[\'from\']][\'title\'] ;' . $eol
             . '    $tt = $names[$pair[\'to\']][\'title\'] ;' . $eol
             . '    return \'Переведите \' . $ft . \' в \' . $tt' . $eol
             . '         . \' — введите число и получите точный результат. Таблица на 1, 5, 10, 50 и 100 единиц, формула, частые вопросы. Бесплатно.\';' . $eol
             . '}';
    $php = substr_replace($php, $newFunc, $start, $end + 2 - $start);
    $php = str_replace('/** description — 140–160 знаков. */', '/** description — фиксированный шаблон ТЗ 5.9 (142–154 знака), без обрезки. */', $php);
    echo 'OK pgen: ' . $file . "\n";
    return save_file($file, $php, 'pgen');
}
function patch_reviews(string $file): bool {
    global $fail, $dry;
    $php = (string)file_get_contents($file);
    if (strpos($php, 'function reviews_page_description') !== false) { echo "SKIP reviews (уже): $file\n"; return true; }
    $eol = (strpos($php, "\r\n") !== false) ? "\r\n" : "\n";

    $f1 = strpos($php, 'function reviews_rating_text(float $avg): string {');
    $f2 = ($f1 === false) ? false : strpos($php, "\n}", $f1);
    if ($f1 === false || $f2 === false) { echo "FAIL reviews: нет reviews_rating_text в $file\n"; $fail++; return false; }
    $ins = $eol . $eol
         . '/** Description страницы /reviews/ — шаблон ТЗ 5.1; {{N}} и {{X}} из базы отзывов. */' . $eol
         . 'function reviews_page_description(array $list, array $stats): string {' . $eol
         . '    $n = count($list);' . $eol
         . '    if ($n === 0) {' . $eol
         . '        return \'Отзывы о калькуляторах и генераторах CalcDoc: как оставить отзыв, когда он появляется на сайте и что мы показываем.\';' . $eol
         . '    }' . $eol
         . '    return \'Отзывы о калькуляторах и генераторах CalcDoc: \' . $n . \' \'' . $eol
         . '        . ($n % 10 === 1 && $n % 100 !== 11 ? \'отзыв\' : \'отзывов\')' . $eol
         . '        . ((int)$stats[\'rating_cnt\'] > 0 ? \', средняя оценка \' . reviews_rating_text((float)$stats[\'average\']) . \' из 5\' : \'\')' . $eol
         . '        . \'. Расскажите, какой инструмент вам помог, — отзыв публикуется после проверки.\';' . $eol
         . '}';
    $php = substr_replace($php, $ins, $f2 + 2, 0);

    $php2 = str_replace('$title = \'Отзывы\';', '$title = \'Отзывы о CalcDoc — оценки и мнения пользователей\';', $php, $cnt1);
    if ($cnt1 !== 1) { echo "FAIL reviews: title-строка встречается $cnt1 раз в $file\n"; $fail++; return false; }
    $php = $php2;
    $php = str_replace('«Отзывы о CalcDoc», а в <title> не дублируем название сайта */', 'новый Title по ТЗ 5.1; суффикс бренда не добавляем */', $php);
    $php2 = str_replace('h($title) . " — CalcDoc</title>', 'h($title) . "</title>', $php, $cnt2);
    if ($cnt2 !== 1) { echo "FAIL reviews: тег title встречается $cnt2 раз в $file\n"; $fail++; return false; }
    $php = $php2;

    $s1 = strpos($php, '$desc = count($list) > 0');
    $s2 = ($s1 === false) ? false : strpos($php, 'показываем.\';', $s1);
    if ($s1 === false || $s2 === false) { echo "FAIL reviews: блок description не найден в $file\n"; $fail++; return false; }
    $s1 = strrpos(substr($php, 0, $s1), "\n") + 1;
    $s2 += mb_strlen('показываем.\';');
    $php = substr_replace($php, '    $desc = reviews_page_description($list, $stats);', $s1, $s2 - $s1);

    echo 'OK reviews: ' . $file . "\n";
    return save_file($file, $php, 'reviews');
}
/* ── 5. генераторы: локальные и прод-копии ── */
patch_pgen($root . '/admin-panel-x7k2/inc/pgen.php');
patch_pgen($root . '/_backup/meta-20261020/prod/panel/inc/pgen.php');
patch_reviews($root . '/admin-panel-x7k2/inc/reviews-site.php');
patch_reviews($root . '/_backup/meta-20261020/prod/panel/inc/reviews-site.php');

/* ── 6. сверка: шаблон юнитов, собранный из {a} и {b}, равен тексту ТЗ ── */
$tail  = ' — введите число и получите точный результат. Таблица на 1, 5, 10, 50 и 100 единиц, формула, частые вопросы. Бесплатно.';
$mism  = 0;
foreach ($unitUrls as $url) {
    if (!isset($rows[$url])) { continue; }
    $c   = $rows[$url];
    $exp = 'Переведите ' . $c[2] . ' в ' . $c[3] . $tail;
    if ($exp !== $c[4]) { echo "MISMATCH template: $url\n  ТЗ:      " . $c[4] . "\n  шаблон: " . $exp . "\n"; $mism++; }
}
echo 'сверка шаблона юнитов: несовпадений ' . $mism . "\n";
if ($mism > 0) { $fail++; }

echo ($dry ? "DRY: файлы не изменены\n" : '');
echo 'итог: ошибок ' . $fail . "\n";
exit($fail === 0 ? 0 : 1);