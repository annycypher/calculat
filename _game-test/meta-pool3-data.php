<?php
/* meta-pool3-data.php — Пул 3: данные и генераторы.
   glossary.json: description ×10 + title ПСК; glossary-lib.php: clean + publish;
   articles.json (прод-копия): seo_title ×16. Запуск: php _game-test/meta-pool3-data.php [--dry] */
declare(strict_types=1);

$root = dirname(__DIR__);
$dry  = in_array('--dry', (array)$argv, true);
$fail = 0;

/* ── тексты из ТЗ ── */
$gloss = array(); $pskTitle = ''; $blog = array();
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
        $slug = preg_replace('/\.html$/', '', basename($u));
        $gloss[$slug] = $cells[4];
        if (strpos($cells[3], 'Title оставить') === false) { $pskTitle = $cells[3]; }
    } elseif (strpos($u, '/blog/') === 0) {
        $blog[trim($u, '/') !== '' ? basename(rtrim($u, '/')) : ''] = $cells[3];
    }
}
echo 'глоссарий (desc): ' . count($gloss) . ', блог (title): ' . count($blog) . ', ПСК title: ' . $pskTitle . "\n";
/* ── 1. glossary.json ── */
$gj = $root . '/content/glossary.json';
$orig = (string)file_get_contents($gj);
$data = json_decode($orig, true);
if (!is_array($data) || !isset($data['terms'])) { fwrite(STDERR, "STOP: glossary.json не разобран\n"); exit(1); }
$descCount = 0;
foreach ($data['terms'] as $idx => $t) {
    $slug = (string)($t['slug'] ?? '');
    if (isset($gloss[$slug])) { $data['terms'][$idx]['description'] = $gloss[$slug]; $descCount++; }
    if ($slug === 'psk-polnaya-stoimost-kredita') { $data['terms'][$idx]['title'] = $pskTitle; }
}
echo 'glossary.json: description добавлено ' . $descCount . "\n";
if ($descCount !== 10) { fwrite(STDERR, "STOP: ожидалось 10 description\n"); exit(1); }
$new = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (substr($orig, -1) === "\n") { $new .= "\n"; }
if (!$dry) {
    file_put_contents($gj, $new);
    copy($gj, $root . '/_backup/meta-20261020-pool3/prod/content/glossary.json');
    echo 'glossary.json: записан (локально и в прод-копию)' . "\n";
}
/* ── 2. articles.json (прод-копия → правим → в локаль) ── */
$aj = $root . '/_backup/meta-20261020-pool3/prod/content/articles.json';
$raw = (string)file_get_contents($aj);
$ok = 0; $miss = array();
foreach ($blog as $slug => $titleNew) {
    $pos = strpos($raw, '"slug": "' . $slug . '"');
    if ($pos === false) { $miss[] = $slug; continue; }
    $s = strpos($raw, '"seo_title"', $pos);
    if ($s === false) { $miss[] = $slug . '(нет seo_title)'; continue; }
    $colon = strpos($raw, ':', $s);
    $q1 = strpos($raw, '"', $colon);
    $q2 = strpos($raw, '"', $q1 + 1);
    if ($q1 === false || $q2 === false) { $miss[] = $slug . '(bad)'; continue; }
    $old = substr($raw, $q1 + 1, $q2 - $q1 - 1);
    $raw = substr_replace($raw, $titleNew, $q1 + 1, $q2 - $q1 - 1);
    echo '  seo_title ' . $slug . ': [' . $old . '] → [' . $titleNew . ']' . "\n";
    $ok++;
}
echo 'articles.json: seo_title обновлено ' . $ok . ", промахов: " . count($miss) . "\n";
if (count($miss)) { foreach ($miss as $m) { echo '  MISS ' . $m . "\n"; } }
if ($ok !== 16) { fwrite(STDERR, "STOP: ожидалось 16\n"); exit(1); }
if (!$dry) {
    file_put_contents($aj, $raw);
    copy($aj, $root . '/content/articles.json');
    echo 'articles.json: записан (прод-копия) и синхронизирован в локаль' . "\n";
}
/* ── 3. glossary-lib.php: clean + publish ── */
function patch_glossary_lib(string $file): bool {
    global $dry, $fail;
    $php = (string)file_get_contents($file);
    if (strpos($php, "\$t['description']") !== false) { echo 'SKIP lib (уже): ' . $file . "\n"; return true; }
    $eol = (strpos($php, "\r\n") !== false) ? "\r\n" : "\n";

    /* clean: добавить поля */
    $a = "        'letter'     => glossary_letter(\$term)," . $eol;
    $b = "        'letter'     => glossary_letter(\$term)," . $eol
       . "        'title'       => trim((string)(\$t['title'] ?? ''))," . $eol
       . "        'description' => trim((string)(\$t['description'] ?? ''))," . $eol;
    if (substr_count($php, $a) !== 1) { echo "FAIL lib clean в $file\n"; $fail++; return false; }
    $php = str_replace($a, $b, $php);

    /* term title */
    $php = str_replace("        'title'       => \$t['term'] . ' — что это простыми словами | CalcDoc',",
        "        'title'       => (isset(\$t['title']) && (string)\$t['title'] !== '') ? (string)\$t['title'] : (\$t['term'] . ' — что это простыми словами | CalcDoc'),",
        $php, $c1);
    if ($c1 !== 1) { echo "FAIL lib term title в $file ($c1)\n"; $fail++; return false; }

    /* term description */
    $php = str_replace("        'description' => mb_substr(trim((string)\$t['short']), 0, 200),",
        "        'description' => (isset(\$t['description']) && (string)\$t['description'] !== '') ? (string)\$t['description'] : mb_substr(trim((string)\$t['short']), 0, 200),",
        $php, $c2);
    if ($c2 !== 1) { echo "FAIL lib term desc в $file ($c2)\n"; $fail++; return false; }

    /* hub title */
    $php = str_replace('Глоссарий CalcDoc — денежные термины простыми словами', 'Глоссарий — финансовые термины простыми словами | CalcDoc', $php, $c3);
    if ($c3 !== 1) { echo "FAIL lib hub title в $file ($c3)\n"; $fail++; return false; }

    /* hub description */
    $oldBlock = "        'description' => 'Глоссарий CalcDoc: аннуитетный и дифференцированный платёж, капитализация процентов, '" . $eol
              . "            . 'эффективная ставка, ПСК, первоначальный взнос, налоговый вычет, НДФЛ и другие термины — простыми словами, '" . $eol
              . "            . 'с примерами и ссылками на калькуляторы.',";
    $newBlock = "        'description' => 'Аннуитет и дифференцированный платёж, капитализация, эффективная ставка, ПСК, НДФЛ, вычеты — простыми словами, с примерами и ссылками на калькуляторы.',";
    if (substr_count($php, $oldBlock) !== 1) { echo "FAIL lib hub desc в $file (" . substr_count($php, $oldBlock) . ")\n"; $fail++; return false; }
    $php = str_replace($oldBlock, $newBlock, $php);

    echo 'OK glossary-lib: ' . $file . "\n";
    if (!$dry) { file_put_contents($file, $php); }
    return true;
}

patch_glossary_lib($root . '/admin-panel-x7k2/inc/glossary-lib.php');
patch_glossary_lib($root . '/_backup/meta-20261020-pool3/prod/panel/inc/glossary-lib.php');

echo ($dry ? 'DRY: данные не изменены' : 'готово') . ", ошибок: $fail\n";
exit($fail === 0 ? 0 : 1);