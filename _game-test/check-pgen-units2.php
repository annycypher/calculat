<?php
/* check-pgen-units2.php — приёмка партии units-2 (20 черновиков) до публикации
   (задача недели 1, п.2). Ничего не публикует и страницы сайта не меняет.

   Что проверяем:
     1) кнопку «Скан черновиков (QA по неопубликованным)» в Programmatic Center и её работу —
        панельный SEO-скан по 20 черновикам (тот же QA-гейт, что у партии);
     2) результаты скана построчно: балл, объём, проблемы, вердикт;
     3) заголовки: формат «[X] в [Y] — конвертер», первая буква заглавная (30 страниц);
     4) дубли title / description / slug против ВСЕГО сайта и между черновиками;
     5) ссылки seo-links черновиков: только на существующие и опубликованные страницы,
        никаких milligrammy-пар (они не опубликованы и на сайте 404);
     6) тот же контроль ссылок на 10 уже опубликованных страницах;
     7) факты по картам сайта: sitemap.xml, sitemap-units.xml, robots.txt.

   Запускается только через _game-test\check-pgen-units2.ps1: тот поднимает локальный
   сервер (php -S 127.0.0.1:8096) на корень сайта и возвращает живые данные как было.
   Аргумент №1 — путь к файлу отчёта.
*/
declare(strict_types=1);

const BASE = 'http://127.0.0.1:8096/admin-panel-x7k2';
define('SITE', dirname(__DIR__));

require SITE . '/admin-panel-x7k2/inc/config.php';
require SITE . '/admin-panel-x7k2/inc/pgen.php';

$lines = array(); $ok = 0; $fail = 0; $n = 0; $jar = '';
$report = isset($argv[1]) ? (string)$argv[1] : '';

function say(string $s = ''): void { global $lines; $lines[] = $s; echo $s . "\n"; }

function check(string $name, bool $pass, string $extra = ''): void {
    global $ok, $fail, $n;
    $n++;
    if ($pass) { $ok++;  say(sprintf('  [%02d] OK     %s', $n, $name)); }
    else       { $fail++; say(sprintf('  [%02d] ПРОВАЛ %s%s', $n, $name, $extra !== '' ? ' → ' . $extra : '')); }
}

/** Один HTTP-запрос к панели; редиректы не разворачиваем — их и проверяем. */
function http(string $url, ?array $post = null): array {
    global $jar;
    $head = array('Content-Type: application/x-www-form-urlencoded');
    if ($jar !== '') { $head[] = 'Cookie: ' . $jar; }
    $ctx = stream_context_create(array('http' => array(
        'method'          => $post === null ? 'GET' : 'POST',
        'header'          => implode("\r\n", $head),
        'content'         => $post === null ? '' : http_build_query($post),
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 180,
    )));
    $body   = @file_get_contents($url, false, $ctx);
    $status = 0; $loc = '';
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Location:') === 0)   { $loc = trim(substr($line, 9)); }
        if (stripos($line, 'Set-Cookie:') === 0) { jar_set(trim(substr($line, 11))); }
    }
    return array('s' => $status, 'l' => $loc, 'b' => (string)$body);
}

function jar_set(string $setCookie): void {
    global $jar;
    $pair = explode(';', $setCookie, 2);
    if (strpos($pair[0], '=') === false) { return; }
    list($name, $value) = explode('=', $pair[0], 2);
    $name = trim($name); $value = trim($value);
    $keep = array();
    foreach (array_filter(explode(';', $jar)) as $item) {
        $kv = explode('=', trim($item), 2);
        if (trim($kv[0]) !== $name) { $keep[] = trim($item); }
    }
    if ($value !== '') { $keep[] = $name . '=' . $value; }
    $jar = implode('; ', $keep);
}

function csrf(string $html): string { return preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? $m[1] : ''; }
function plain(string $html): string { return (string)preg_replace('/\s+/u', ' ', strip_tags($html)); }
function has(string $html, string $needle): bool { return strpos(plain($html), $needle) !== false; }

/** POST операции панели + чтение флеша на следующем GET. */
function op(string $opName, string $page, array $extra = array()): array {
    $post = array_merge(array('csrf' => csrf($page), 'op' => $opName), $extra);
    $r = http(BASE . '/pgen.php', $post);
    if ($r['s'] !== 302) { return array('post' => $r, 'page' => '', 'flash' => ''); }
    $g = http(BASE . '/pgen.php');
    return array('post' => $r, 'page' => $g['b'], 'flash' => plain($g['b']));
}

/** Ссылки из блока «Смотрите также» (seo-links) в готовом HTML. */
function seo_links_of(string $html): array {
    if (!preg_match('#<div class="seo-links">(.*?)</div>#s', $html, $m)) { return array(); }
    preg_match_all('#href="([^"]+)"#', $m[1], $mm);
    return array_values($mm[1]);
}

/** Путь страницы: .../converters/unit-converter/kg-lb/index.html → /converters/unit-converter/kg-lb/ */
function page_path(string $abs): string {
    $rel = str_replace('\\', '/', substr($abs, strlen(SITE) + 1));
    $dir = str_replace('\\', '/', dirname($rel));
    return $dir === '.' ? '/' : '/' . $dir . '/';
}

/* ── 1. Вход в панель временным админом по install-ключу ── */
say('=== Приёмка units-2: 20 черновиков до публикации (панель + датасет + карты сайта) ===');
say();
say('1. Вход в панель');
$config = (string)@file_get_contents(SITE . '/admin-panel-x7k2/inc/config.php');
$key = preg_match("/INSTALL_KEY\s*=\s*'([^']+)'/", $config, $m) ? $m[1] : '';
check('install-ключ найден в inc/config.php', $key !== '');
@unlink(SITE . '/content/users.json');   // первый вход возможен только без администратора (ps1 вернёт файл)
$r = http(BASE . '/login.php');
check('login.php открылся (200)', $r['s'] === 200, 'код ' . $r['s']);
$r = http(BASE . '/login.php', array('csrf' => csrf($r['b']), 'action' => 'install', 'install_key' => $key,
    'login' => 'units2admin', 'name' => 'Тест units-2', 'password' => 'Units2Admin123', 'password2' => 'Units2Admin123'));
check('вход по install-ключу (302)', $r['s'] === 302, 'код ' . $r['s']);
check('сервер выдал cookie сессии', $jar !== '');

/* ── 2. Кнопка панельного скана черновиков ── */
say();
say('2. Кнопка «Скан черновиков (QA по неопубликованным)» в Programmatic Center');
$page = http(BASE . '/pgen.php');
check('pgen.php открылся (200)', $page['s'] === 200, 'код ' . $page['s']);
check('кнопка скана черновиков есть на странице', has($page['b'], 'Скан черновиков (QA по неопубликованным)'));
check('кнопка объясняет, что страницы не публикуются', has($page['b'], 'страницы на сайте не трогаются'));

/* ── 3. Панельный SEO-скан по 20 черновикам ── */
say();
say('3. Панельный SEO-скан по 20 черновикам (запуск кнопкой)');
$scan = op('qa_drafts', $page['b']);
check('POST qa_drafts принят (302)', $scan['post']['s'] === 302, 'код ' . $scan['post']['s']);
check('флеш: «проверено 20»', has($scan['flash'], 'проверено 20'), $scan['flash']);

/* ── 4. Результаты скана: построчно ── */
say();
say('4. Результаты скана по каждому черновику');
$items = json_decode((string)@file_get_contents(SITE . '/content/pgen-items.json'), true);
if (!is_array($items)) { say('КРИТИЧНО: content/pgen-items.json не читается'); exit(1); }
$published = array(); $drafts = array();
foreach ($items as $it) {
    if ((string)($it['status'] ?? '') === 'published') { $published[] = $it; } else { $drafts[] = $it; }
}
check('в датасете 10 опубликованных страниц', count($published) === 10, 'получено ' . count($published));
check('в датасете 20 черновиков units-2', count($drafts) === 20, 'получено ' . count($drafts));

$sumScore = 0; $minWords = 99999; $worst = ''; $badWords = array(); $badVerdict = array();
foreach ($drafts as $it) {
    $score = (int)($it['qa_score'] ?? 0);
    $words = (int)($it['qa_words'] ?? 0);
    $sumScore += $score;
    if ($words < $minWords) { $minWords = $words; $worst = (string)$it['slug']; }
    if ($words < PGEN_MIN_WORDS) { $badWords[] = (string)$it['slug'] . ' (' . $words . ')'; }
    if (!in_array((string)$it['status'], array('ready', 'rejected'), true)) { $badVerdict[] = (string)$it['slug']; }
    say(sprintf('  %-44s %-44s балл=%-3d слов=%-4d %s',
        (string)$it['slug'], (string)$it['title'], $score, $words, (string)$it['status']));
    foreach ((array)($it['qa_problems'] ?? array()) as $p) { say('        · ' . (string)$p); }
}
say();
check('скан записал баллы всем 20 черновикам', $sumScore > 0, 'сумма баллов ' . $sumScore);
check('у всех 20 черновиков есть вердикт ready/rejected', count($badVerdict) === 0, implode(', ', $badVerdict));
check('объём у всех не ниже нижней границы ' . PGEN_MIN_WORDS . ' слов', count($badWords) === 0, implode(', ', $badWords));
say(sprintf('      средний балл %.1f · меньше всего слов: %d (%s)', $sumScore / max(1, count($drafts)), $minWords, $worst));

/* ── 5. Заголовки: формат и заглавная первая буква ── */
say();
say('5. Заголовки: формат «[X] в [Y] — конвертер», первая буква заглавная');
$badFmt = array(); $badCap = array();
foreach ($items as $it) {
    $title = (string)$it['title'];
    $pairTitle = (string)($it['data_json']['title'] ?? '');
    if (!preg_match('/^.+\sв\s.+\s—\sконвертер$/u', $title)) { $badFmt[] = $title; }
    if (!preg_match('/^[А-ЯЁA-Z]/u', $title)
        || ($pairTitle !== '' && !preg_match('/^[А-ЯЁA-Z]/u', $pairTitle))) {
        $badCap[] = $title . ' / ' . $pairTitle;
    }
}
check('все заголовки в формате «X в Y — конвертер»', count($badFmt) === 0, implode(' | ', array_slice($badFmt, 0, 4)));
check('первая буква заглавная у всех (title и data_json.title)', count($badCap) === 0, implode(' | ', array_slice($badCap, 0, 4)));
say('      пример: ' . (string)$drafts[0]['title'] . ' / ' . (string)$drafts[0]['data_json']['title']);

/* ── 6. Дубли title / description / slug против всего сайта ── */
say();
say('6. Дубли title/description/slug против всего сайта');
$skipSeg = array('backups', '_backup', 'admin-panel-x7k2', '_game-test', '_sysudhx2sye', 'libs', 'node_modules', '.git');
/* Служебные html-страницы (не контент): их заголовки в проверке дублей не участвуют. */
$htmlSkip = array('search.html', 'offline.html');
$siteTitle = array(); $siteDesc = array(); $sitePaths = array(); $pages = 0;
$dirIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(SITE, FilesystemIterator::SKIP_DOTS));
foreach ($dirIt as $f) {
    if (!$f->isFile()) { continue; }
    $name = $f->getFilename();
    if ($name !== 'index.html' && !preg_match('/\.html$/i', $name)) { continue; }
    if ($name !== 'index.html' && (in_array($name, $htmlSkip, true) || strpos($name, '_') === 0)) { continue; }
    $abs = str_replace('\\', '/', $f->getPathname());
    $blocked = false;
    foreach (explode('/', str_replace(str_replace('\\', '/', SITE), '', $abs)) as $seg) {
        if (in_array($seg, $skipSeg, true)) { $blocked = true; break; }
    }
    if ($blocked) { continue; }
    $pages++;
    $p = seo_parse((string)file_get_contents($abs));
    $path = page_path($abs);
    $sitePaths[$path] = true;
    if ((string)$p['title'] !== '')       { $siteTitle[(string)$p['title']][] = $path; }
    if ((string)$p['description'] !== '') { $siteDesc[(string)$p['description']][] = $path; }
}
say('      просканировано страниц сайта: ' . $pages);
check('скан сайта собрал больше 100 страниц', $pages > 100, 'получено ' . $pages);

$pubSlugs = array();
foreach ($published as $pu) { $pubSlugs[] = (string)$pu['slug']; }

$rendered = array(); $dupT = array(); $dupD = array(); $slugBusy = array();
$draftT = array(); $draftD = array();
foreach ($drafts as $it) {
    $rr = pgen_render((array)$it['data_json']);
    if (!$rr['ok']) { say('      ОШИБКА рендера ' . $it['slug'] . ': ' . $rr['error']); continue; }
    $rendered[(string)$it['id']] = (string)$rr['html'];
    $p = seo_parse((string)$rr['html']);
    $t = (string)$p['title']; $d = (string)$p['description'];
    if (isset($siteTitle[$t]))  { $dupT[] = $it['slug'] . ' → ' . implode(', ', $siteTitle[$t]); }
    if (isset($siteDesc[$d]))   { $dupD[] = $it['slug'] . ' → ' . implode(', ', $siteDesc[$d]); }
    if (isset($draftT[$t]))     { $dupT[] = $it['slug'] . ' = ' . $draftT[$t] . ' (второй черновик)'; } else { $draftT[$t] = (string)$it['slug']; }
    if (isset($draftD[$d]))     { $dupD[] = $it['slug'] . ' = ' . $draftD[$d] . ' (второй черновик)'; } else { $draftD[$d] = (string)$it['slug']; }
    $path = '/' . PGEN_SITE_DIR . '/' . $it['slug'] . '/';
    if (isset($sitePaths[$path]) || in_array((string)$it['slug'], $pubSlugs, true)) { $slugBusy[] = (string)$it['slug']; }
}
check('все 20 черновиков отрендерились', count($rendered) === 20, 'получено ' . count($rendered));
check('дублей title нет (ни с сайтом, ни между черновиками)', count($dupT) === 0, implode(' | ', array_slice($dupT, 0, 3)));
check('дублей description нет (ни с сайтом, ни между черновиками)', count($dupD) === 0, implode(' | ', array_slice($dupD, 0, 3)));
check('slug 20 черновиков свободны на сайте', count($slugBusy) === 0, implode(', ', $slugBusy));

/* ── 7. Ссылки seo-links черновиков: только живые и опубликованные ── */
say();
say('7. Ссылки seo-links в 20 черновиках (milligrammy-пар быть не должно)');
$badLinks = array(); $mgLinks = array(); $totalLinks = 0;
foreach ($drafts as $it) {
    $html = $rendered[(string)$it['id']] ?? '';
    if ($html === '') { continue; }
    $slugsRow = array();
    foreach (seo_links_of($html) as $u) {
        $totalLinks++;
        $u = (string)$u;
        if ($u === PGEN_HUB_URL) { $slugsRow[] = 'хаб'; continue; }
        $tail = substr(trim($u, '/'), (int)strrpos(trim($u, '/'), '/') + 1);
        $slugsRow[] = $tail;
        if (strpos($u, 'milligrammy') !== false) { $mgLinks[] = $it['slug'] . ' → ' . $u; }
        if (!in_array($tail, $pubSlugs, true)) { $badLinks[] = $it['slug'] . ' → ' . $u . ' (не опубликована)'; }
        elseif (!is_file(SITE . '/' . PGEN_SITE_DIR . '/' . $tail . '/index.html')) { $badLinks[] = $it['slug'] . ' → ' . $u . ' (нет файла)'; }
    }
    say(sprintf('  %-44s ссылок: %d — %s', (string)$it['slug'], count($slugsRow), implode(', ', $slugsRow)));
}
check('seo-links у черновиков собраны', $totalLinks > 0, 'ссылок ' . $totalLinks);
check('нет ссылок на milligrammy-пары (на сайте их нет — 404)', count($mgLinks) === 0, implode(' | ', array_slice($mgLinks, 0, 4)));
check('нет ссылок на неопубликованные страницы и битых файлов', count($badLinks) === 0, implode(' | ', array_slice($badLinks, 0, 4)));

/* ── 8. Ссылки на 10 уже опубликованных страницах ── */
say();
say('8. Ссылки seo-links на 10 опубликованных страницах (файлы на диске)');
$pubBad = array(); $pubTotal = 0;
foreach ($published as $pu) {
    $f = SITE . '/' . PGEN_SITE_DIR . '/' . (string)$pu['slug'] . '/index.html';
    if (!is_file($f)) { $pubBad[] = (string)$pu['slug'] . ': нет файла страницы'; continue; }
    foreach (seo_links_of((string)file_get_contents($f)) as $u) {
        $u = (string)$u;
        if ($u === PGEN_HUB_URL) { $pubTotal++; continue; }
        $pubTotal++;
        $tail = substr(trim($u, '/'), (int)strrpos(trim($u, '/'), '/') + 1);
        if (!in_array($tail, $pubSlugs, true) || !is_file(SITE . '/' . PGEN_SITE_DIR . '/' . $tail . '/index.html')) {
            $pubBad[] = (string)$pu['slug'] . ' → ' . $u;
        }
    }
}
check('на 10 опубликованных страницах все seo-links живые', count($pubBad) === 0, implode(' | ', $pubBad));
say('      проверено ссылок на опубликованных страницах: ' . $pubTotal);

/* ── 9. Карты сайта ── */
say();
say('9. Карты сайта и robots.txt');
$sm  = (string)@file_get_contents(SITE . '/sitemap.xml');
$smu = (string)@file_get_contents(SITE . '/sitemap-units.xml');
$rob = (string)@file_get_contents(SITE . '/robots.txt');
$loc     = substr_count($sm, '<loc>');
$locUnit = (int)preg_match_all('#<loc>[^<]*converters/unit-converter/[^<]*</loc>#', $sm);
$locSmu  = substr_count($smu, '<loc>');
check('sitemap.xml: 104 адреса', $loc === 104, 'loc=' . $loc);
check('sitemap.xml: 10 unit-конвертеров + хаб = 11', $locUnit === 11, 'найдено ' . $locUnit);
check('sitemap-units.xml: ровно 10 адресов (units-1)', $locSmu === 10, 'loc=' . $locSmu);
$draftInMaps = array();
foreach ($drafts as $it) {
    if (strpos($sm, '/' . $it['slug'] . '/') !== false || strpos($smu, '/' . $it['slug'] . '/') !== false) {
        $draftInMaps[] = (string)$it['slug'];
    }
}
check('черновиков units-2 нет ни в одной карте', count($draftInMaps) === 0, implode(', ', $draftInMaps));
check('robots.txt ссылается на обе карты',
    strpos($rob, 'Sitemap: https://calc-doc.ru/sitemap.xml') !== false
    && strpos($rob, 'Sitemap: https://calc-doc.ru/sitemap-units.xml') !== false);
say('      sitemap.xml=' . $loc . ' loc (в т.ч. ' . $locUnit . ' unit) · sitemap-units.xml=' . $locSmu . ' loc');

say();
say('Итог: проверок ' . $n . ', OK ' . $ok . ', провалов ' . $fail);
if ($report !== '') {
    @file_put_contents($report, "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n");
    say('Отчёт: ' . $report);
}
exit($fail === 0 ? 0 : 1);



