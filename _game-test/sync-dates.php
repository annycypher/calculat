<?php
/* sync-dates.php — единая дата «Обновлено» и dateModified на страницах (Пул 2 ТЗ внедрения v1.1, шаг 3).

   Источник даты (решение владельца, вариант A — реальные даты, правило 16 .clinerules):
     1) content/updated-dates.json — явная дата по адресу (главный источник, если запись есть);
     2) блог: content/articles.json → modified (или published_at);
     3) pgen-юниты: content/pgen-items.json → published_at;
     4) последняя копия страницы в backups/files — реальный момент правки панелью;
     5) mtime файла.
   Любая дата клампится «не позже сегодня» (МСК).

   Что правит:
     • видимую строку «Обновлено: …» (внутри <!--EDIT:updated-->, а если маркера нет — первый текст);
     • все "dateModified" в JSON-LD — тем же днём;
     формат видимой даты сохраняется: «16 сентября 2026».

   Зеркала WordPress (страницы блога, скачанные с прода) не переписываются по общим правилам: их дата
   берётся из их же JSON-LD (dateModified, иначе datePublished) — иначе копия разойдётся с источником.

   Запуск из корня проекта:
     php _game-test\sync-dates.php            — dry-run: показать «файл → было/стало», ничего не писать
     php _game-test\sync-dates.php --apply    — записать (копии в backups/files/), обновить updated-dates.json

   Повторный --apply идемпотентен: если даты совпали, файл не перезаписывается. EOL и UTF-8 не меняются
   (правим только подстроки дат). PHP 8.2.
*/

declare(strict_types=1);

$sdRoot = dirname(__DIR__);
require_once $sdRoot . '/admin-panel-x7k2/inc/config.php';    /* json_read(), CONTENT_DIR, BACKUP_DIR */
require_once $sdRoot . '/admin-panel-x7k2/inc/log-lib.php';
require_once $sdRoot . '/admin-panel-x7k2/inc/publish.php';   /* file_write_safe() */

ini_set('display_errors', '1');
error_reporting(E_ALL);

$sdArgv  = isset($argv) && is_array($argv) ? $argv : array();
$sdApply = in_array('--apply', $sdArgv, true);
$sdToday = date('Y-m-d');

const SD_MONTHS = array(
    1 => 'января', 2 => 'февраля', 3 => 'марта', 4 => 'апреля', 5 => 'мая', 6 => 'июня',
    7 => 'июля', 8 => 'августа', 9 => 'сентября', 10 => 'октября', 11 => 'ноября', 12 => 'декабря',
);

/** Дата по-русски: 2026-09-16 → «16 сентября 2026». */
function sd_ru(string $iso): string
{
    $p = explode('-', $iso);
    if (count($p) !== 3) { return $iso; }
    $m = (int)$p[1];
    $d = (int)$p[2];
    return $d . ' ' . (SD_MONTHS[$m] ?? '') . ' ' . $p[0];
}

/** Нормализовать любую дату источника к YYYY-MM-DD ('' — если не разобрать). */
function sd_iso(string $raw): string
{
    $raw = trim(str_replace('T', ' ', $raw));
    if ($raw === '') { return ''; }
    if (preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $raw, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? ($m[1] . '-' . $m[2] . '-' . $m[3]) : '';
    }
    $ts = strtotime($raw);
    return $ts === false ? '' : date('Y-m-d', $ts);
}

/** Дата из видимого текста «18 ноября 2026» → YYYY-MM-DD (для зеркал WP без schema-даты). */
function sd_parse_ru(string $html): string
{
    if (!preg_match('~Обновлено:\s*(\d{1,2})\s+([а-яё]+)\s+(\d{4})~u', $html, $m)) { return ''; }
    $month = 0;
    foreach (SD_MONTHS as $num => $name) {
        if (mb_strtolower($m[2], 'UTF-8') === $name) { $month = (int)$num; break; }
    }
    if ($month === 0) { return ''; }
    $iso = sprintf('%04d-%02d-%02d', (int)$m[3], $month, (int)$m[1]);
    return checkdate($month, (int)$m[1], (int)$m[3]) ? $iso : '';
}

/** Не в будущем: дата позже сегодняшней → сегодня. */
function sd_clamp(string $iso): string
{
    global $sdToday;
    if ($iso === '') { return ''; }
    return $iso > $sdToday ? $sdToday : $iso;
}

/** Относительный путь файла → адрес страницы. */
function sd_url(string $rel): string
{
    $rel = str_replace('\\', '/', $rel);
    if (substr($rel, -11) === '/index.html') { return '/' . substr($rel, 0, -11) . '/'; }
    if ($rel === 'index.html') { return '/'; }
    return '/' . $rel;
}

/** Все страницы в зоне пула: инструменты, блог, словарь. */
function sd_scope(string $root): array
{
    $out = array();
    foreach (array('calculators', 'converters', 'generators', 'games') as $sec) {
        $dir = $root . '/' . $sec;
        if (!is_dir($dir)) { continue; }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && $f->getFilename() === 'index.html') {
                $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            }
        }
    }
    foreach (array('blog', 'glossary') as $sec) {
        $dir = $root . '/' . $sec;
        if (!is_dir($dir)) { continue; }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && substr($f->getFilename(), -5) === '.html') {
                $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            }
        }
    }
    sort($out);
    return array_values(array_unique($out));
}

/* ─────────────────────────── источники дат ─────────────────────────── */

$sdUpd = json_read(CONTENT_DIR . '/updated-dates.json', array());
if (!is_array($sdUpd)) { $sdUpd = array(); }

/* Блог: articles.json → адрес → modified (или published_at). */
$sdBlog = array();
$sdArt  = json_read(CONTENT_DIR . '/articles.json', array());
foreach ((array)($sdArt['articles'] ?? array()) as $sdA) {
    if (!is_array($sdA)) { continue; }
    $sdU = (string)($sdA['url'] ?? '');
    if ($sdU === '') { continue; }
    $sdD = sd_iso((string)($sdA['modified'] ?? ''));
    if ($sdD === '') { $sdD = sd_iso((string)($sdA['published_at'] ?? '')); }
    if ($sdD !== '') { $sdBlog[rtrim($sdU, '/') . '/'] = $sdD; }
}

/* pgen-юниты: published_at. */
$sdPgen = array();
foreach ((array)json_read(CONTENT_DIR . '/pgen-items.json', array()) as $sdP) {
    if (!is_array($sdP)) { continue; }
    $sdSlug = (string)($sdP['slug'] ?? '');
    $sdD    = sd_iso((string)($sdP['published_at'] ?? ''));
    if ($sdSlug !== '' && $sdD !== '') { $sdPgen[$sdSlug] = $sdD; }
}

/* backups/files: реальный момент правки панелью — по имени копии. */
$sdBackup = array();
$sdBdir   = BACKUP_DIR . '/files';
if (is_dir($sdBdir)) {
    foreach ((array)scandir($sdBdir) as $sdName) {
        if (!preg_match('~^(\d{4}-\d{2}-\d{2})_(\d{2})-(\d{2})-(\d{2})__(.+)$~', (string)$sdName, $sdM)) { continue; }
        $sdRel = str_replace('__', '/', $sdM[5]);
        $sdD   = $sdM[1];
        if (!isset($sdBackup[$sdRel]) || $sdD > $sdBackup[$sdRel]) { $sdBackup[$sdRel] = $sdD; }
    }
}

/**
 * Целевая дата страницы: [Y-m-d, источник].
 * Зеркала WordPress — из их собственного JSON-LD, иначе пропуск (не выдумываем дату).
 */
function sd_target(string $root, string $rel, string $url, string $html, array $ctx): array
{
    $wp = (strpos($html, 'wp-content') !== false) || (strpos($html, 'wp-json') !== false);
    if ($wp) {
        $d = '';
        if (preg_match('~"dateModified"\s*:\s*"([^"]+)"~u', $html, $m)) { $d = sd_iso($m[1]); }
        if ($d === '' && preg_match('~"datePublished"\s*:\s*"([^"]+)"~u', $html, $m)) { $d = sd_iso($m[1]); }
        if ($d !== '') { return array(sd_clamp($d), 'wp-schema'); }
        $d = sd_parse_ru($html);
        return array($d === '' ? '' : sd_clamp($d), $d === '' ? 'wp-none' : 'wp-visible');
    }
    if (isset($ctx['upd'][$url]) && sd_iso((string)$ctx['upd'][$url]) !== '') {
        return array(sd_clamp(sd_iso((string)$ctx['upd'][$url])), 'updated-dates.json');
    }
    if (isset($ctx['blog'][$url])) {
        return array(sd_clamp($ctx['blog'][$url]), 'articles.json');
    }
    if (preg_match('~^/converters/unit-converter/([^/]+)/$~', $url, $m) && isset($ctx['pgen'][$m[1]])) {
        return array(sd_clamp($ctx['pgen'][$m[1]]), 'pgen-items.json');
    }
    if (isset($ctx['backup'][$rel])) {
        return array(sd_clamp($ctx['backup'][$rel]), 'backups/files');
    }
    $abs = $root . '/' . $rel;
    $mt  = is_file($abs) ? (int)filemtime($abs) : 0;
    return array($mt > 0 ? sd_clamp(date('Y-m-d', $mt)) : '', 'mtime');
}

/* ─────────────────────────── режим --sitemap ─────────────────────────── */

/** Карта сайта: вставить недостающие адреса (готовые блоки из прод-карты) и обновить lastmod. */
function sd_sitemap_run(string $root, array $upd, bool $apply): void
{
    $file = $root . '/sitemap.xml';
    $xml  = (string)file_get_contents($file);
    if ($xml === '') { echo "ОШИБКА: sitemap.xml пустой\n"; exit(1); }

    $want = array();
    foreach ($upd as $u => $d) {
        /* pgen-юниты живут в sitemap-units.xml (правило 12) — в основную карту их не добавляем. */
        if (preg_match('~^/converters/unit-converter/[^/]+/$~', (string)$u)) { continue; }
        $want['https://calc-doc.ru' . $u] = (string)$d;
    }

    $cntLast = 0;
    $xml = (string)preg_replace_callback(
        '~  <url>\s*<loc>([^<]+)</loc>\s*<lastmod>([^<]*)</lastmod>(.*?)</url>\s*~s',
        function (array $m) use ($want, &$cntLast): string {
            $loc = $m[1];
            $new = $want[$loc] ?? '';
            if ($new === '' || $new === $m[2]) { return $m[0]; }
            $cntLast++;
            return "  <url>\n    <loc>" . $loc . "</loc>\n    <lastmod>" . $new . "</lastmod>" . $m[3] . "</url>\n";
        },
        $xml
    );

    $have = array();
    if (preg_match_all('~<loc>([^<]+)</loc>~', $xml, $hm)) { foreach ($hm[1] as $sdL) { $have[$sdL] = true; } }
    $missing = array();
    foreach ($want as $abs => $sdD) { if (!isset($have[$abs])) { $missing[$abs] = $sdD; } }

    $added = array();
    if ($missing) {
        $live = @file_get_contents('https://calc-doc.ru/sitemap.xml');
        $liveBlocks = array();
        if ($live !== false && $live !== '') {
            if (preg_match_all('~  <url>\s*<loc>([^<]+)</loc>.*?</url>\s*~s', (string)$live, $lm, PREG_SET_ORDER)) {
                foreach ($lm as $sdB) { $liveBlocks[$sdB[1]] = $sdB[0]; }
            }
        }
        foreach ($missing as $abs => $sdD) {
            $block = $liveBlocks[$abs] ?? '';
            if ($block === '') {
                $block = "  <url>\n    <loc>" . $abs . "</loc>\n    <lastmod>" . $sdD . "</lastmod>\n"
                       . "    <changefreq>monthly</changefreq>\n    <priority>0.7</priority>\n  </url>\n";
            } else {
                $block = (string)preg_replace('~(<lastmod>)[^<]*(</lastmod>)~u', '${1}' . $sdD . '${2}', $block, 1);
            }
            $pos = strpos($xml, '</urlset>');
            if ($pos === false) { echo "ОШИБКА: нет </urlset>\n"; exit(1); }
            if (preg_match_all('~  <url>\s*<loc>[^<]*/blog/[^<]*</loc>.*?</url>\s*~s', $xml, $bm, PREG_OFFSET_CAPTURE)) {
                $last = end($bm[0]);
                $pos  = (int)$last[1] + strlen((string)$last[0]);
            }
            $xml = substr($xml, 0, $pos) . $block . substr($xml, $pos);
            $added[] = $abs . ' (' . $sdD . ')';
        }
    }

    $total = preg_match_all('~<loc>~', $xml);
    echo "== sitemap ==\n";
    echo 'lastmod обновлён у ' . $cntLast . " адресов\n";
    echo 'добавлено: ' . (count($added) ? implode(', ', $added) : 'ничего') . "\n";
    echo 'адресов в карте: ' . $total . "\n";

    $old = (string)file_get_contents($file);
    if ($xml === $old) { echo "sitemap.xml: без изменений\n"; return; }
    if (!$apply) { echo "dry-run: sitemap.xml не записан\n"; return; }
    $w = file_write_safe($file, $xml);
    echo 'sitemap.xml: ' . ($w['ok'] ? 'записан' : 'ОШИБКА: ' . $w['error']) . "\n";
    if (!$w['ok']) { exit(1); }
}

if (in_array('--sitemap', $sdArgv, true)) {
    sd_sitemap_run($sdRoot, $sdUpd, $sdApply);
    exit(0);
}

/* ─────────────────────────── обход страниц ─────────────────────────── */

$sdCtx = array('upd' => $sdUpd, 'blog' => $sdBlog, 'pgen' => $sdPgen, 'backup' => $sdBackup, 'root' => $sdRoot);
$sdFiles = sd_scope($sdRoot);

$sdRows    = array();
$sdChanged = 0;
$sdWritten = array();
$sdSkipped = array();
$sdWarn    = array();
$sdResolved = array();

echo "== sync-dates ==\n";
echo 'сегодня (МСК): ' . $sdToday . ' · режим: ' . ($sdApply ? "apply\n" : "dry-run (ничего не пишем)\n");
echo 'страниц в зоне пула: ' . count($sdFiles) . "\n";
/* ─────────────────────────── обход и правка ─────────────────────────── */

foreach ($sdFiles as $sdRel) {
    $sdAbs = $sdRoot . '/' . $sdRel;
    if (!is_file($sdAbs)) { continue; }

    $sdHtml     = (string)file_get_contents($sdAbs);
    $sdUrl      = sd_url($sdRel);
    $sdHasVis   = (bool)preg_match('~Обновлено:\s*[^<]+~u', $sdHtml);
    $sdDmCount  = preg_match_all('~"dateModified"\s*:\s*"[^"]*"~u', $sdHtml);
    if (!$sdHasVis && $sdDmCount === 0) { continue; }

    list($sdDate, $sdSrc) = sd_target($sdRoot, $sdRel, $sdUrl, $sdHtml, $sdCtx);
    if ($sdDate === '') {
        $sdSkipped[] = $sdRel . ' — нет даты (' . $sdSrc . ')';
        continue;
    }
    $sdResolved[$sdUrl] = $sdDate;
    $sdRu  = sd_ru($sdDate);
    $sdIso = $sdDate;

    $sdOldVis = '';
    if (preg_match('~Обновлено:\s*([^<]+)~u', $sdHtml, $sdM)) { $sdOldVis = trim($sdM[1]); }
    $sdOldDm = array();
    if (preg_match_all('~"dateModified"\s*:\s*"([^"]*)"~u', $sdHtml, $sdMm)) { $sdOldDm = array_values(array_unique($sdMm[1])); }

    $sdHasMarker = strpos($sdHtml, '<!--EDIT:updated-->') !== false;
    $sdNew = $sdHtml;

    if ($sdHasVis) {
        if ($sdHasMarker) {
            $sdNew = (string)preg_replace_callback(
                '~(<!--EDIT:updated-->)(.*?)(<!--/EDIT:updated-->)~su',
                function (array $m) use ($sdRu): string {
                    $inner = (string)preg_replace('~(Обновлено:\s*)[^<]+~u', '${1}' . $sdRu, (string)$m[2], 1);
                    return (string)$m[1] . $inner . (string)$m[3];
                },
                $sdNew
            );
        } else {
            $sdNew = (string)preg_replace('~(Обновлено:\s*)[^<]+~u', '${1}' . $sdRu, $sdNew, 1);
        }
    }
    if ($sdDmCount > 0) {
        $sdNew = (string)preg_replace('~("dateModified"\s*:\s*")[^"]*(")~u', '${1}' . $sdIso . '${2}', $sdNew);
    }

    $sdDiff = ($sdNew !== $sdHtml);
    if ($sdDiff) {
        $sdChanged++;
        if ($sdApply) {
            $sdW = file_write_safe($sdAbs, $sdNew);
            if ($sdW['ok']) { $sdWritten[] = $sdRel; }
            else { $sdWarn[] = $sdRel . ': запись не удалась (' . $sdW['error'] . ')'; }
        }
    }

    $sdRows[] = array(
        'rel'     => $sdRel,
        'url'     => $sdUrl,
        'date'    => $sdDate,
        'src'     => $sdSrc,
        'old_vis' => $sdOldVis,
        'old_dm'  => implode('; ', $sdOldDm),
        'new_vis' => $sdHasVis ? $sdRu : '—',
        'new_dm'  => $sdDmCount > 0 ? $sdIso : '—',
        'changed' => $sdDiff,
        'marker'  => $sdHasVis ? ($sdHasMarker ? 'маркер' : 'без маркера') : '—',
    );
}

/* ─────────────────── content/updated-dates.json ─────────────────── */

$sdDatesFile = CONTENT_DIR . '/updated-dates.json';
$sdMerged    = $sdUpd;
foreach ($sdResolved as $sdU => $sdD) { $sdMerged[$sdU] = $sdD; }
ksort($sdMerged);
$sdDatesJson = (string)json_encode($sdMerged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
$sdDatesOld  = is_file($sdDatesFile) ? (string)file_get_contents($sdDatesFile) : '';
$sdDatesNew  = ($sdDatesJson !== $sdDatesOld);

/* ─────────────────────────── вывод ─────────────────────────── */

$sdBySrc = array();
foreach ($sdRows as $sdR) { $sdBySrc[$sdR['src']] = (int)($sdBySrc[$sdR['src']] ?? 0) + 1; }
ksort($sdBySrc);

echo "\nисточник даты по страницам:\n";
foreach ($sdBySrc as $sdS => $sdN) { echo '  ' . $sdS . ': ' . $sdN . "\n"; }

$sdShown = 0;
echo "\nизменения (" . $sdChanged . " из " . count($sdRows) . " страниц с датами):\n";
foreach ($sdRows as $sdR) {
    if (!$sdR['changed']) { continue; }
    if ($sdShown >= 60) { continue; }
    $sdShown++;
    echo '  ' . $sdR['url'] . ' [' . $sdR['src'] . '] «' . $sdR['old_vis'] . '"/' . ($sdR['old_dm'] !== '' ? $sdR['old_dm'] : '—')
       . ' → «' . $sdR['new_vis'] . '"/' . $sdR['new_dm'] . '» (' . $sdR['marker'] . ")\n";
}
if ($sdChanged > $sdShown) { echo '  … ещё ' . ($sdChanged - $sdShown) . " страниц (полный список — в updated-dates.json)\n"; }

$sdSame = count($sdRows) - $sdChanged;
echo "\nбез изменений: " . $sdSame . "\n";
if ($sdSkipped) {
    echo "пропущено (" . count($sdSkipped) . "):\n";
    foreach ($sdSkipped as $sdS) { echo '  ' . $sdS . "\n"; }
}
if ($sdDatesNew) {
    echo 'content/updated-dates.json: ' . count($sdMerged) . ' записей, ' . ($sdApply ? 'обновлён' : 'будет обновлён') . "\n";
} else {
    echo "content/updated-dates.json: без изменений\n";
}

if ($sdApply) {
    if ($sdDatesNew) {
        $sdW = file_write_safe($sdDatesFile, $sdDatesJson);
        if (!$sdW['ok']) { $sdWarn[] = 'updated-dates.json: запись не удалась (' . $sdW['error'] . ')'; }
    }
    echo 'записано страниц: ' . count($sdWritten) . "\n";
} else {
    echo "dry-run: файлы не изменены. Для записи: php _game-test\\sync-dates.php --apply\n";
}

if ($sdWarn) {
    echo "ВНИМАНИЕ:\n";
    foreach ($sdWarn as $sdW) { echo '  ' . $sdW . "\n"; }
    exit(1);
}
echo "OK\n";
exit(0);


