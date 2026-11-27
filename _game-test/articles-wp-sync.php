<?php
/* articles-wp-sync.php — привести content/articles.json к факту WordPress (разовая правка, 26.11.2026).

   Зачем (пул 2, §5 отчёта ОТЧЁТ-103): в карте сайта 27 статей блога, а в панели:
     • 4 статьи опубликованы на WP, но записи в articles.json нет вовсе;
     • 4 статьи опубликованы на WP, а в панели стоят в статусе scheduled.

   Что делает:
     1) находит записи по URL;
     2) недостающие — создаёт в формате панели (id/status/created/modified/url/published_at/
        article_no/publish_at/keys/links/cover/fields), данные берёт со страницы WP
        (title/h1, description, даты из JSON-LD, обложка) и прогоняет fields через articles_clean();
     3) у «scheduled, но опубликованных» — статус published и published_at по дате публикации WP;
     4) ключи/даты существующих записей не переписывает.

   Запуск из корня проекта:
     php _game-test\articles-wp-sync.php            — dry-run: что изменится
     php _game-test\articles-wp-sync.php --apply    — записать (копия файла в backups/files/)

   Повторный запуск идемпотентен. PHP 8.2.
*/

declare(strict_types=1);

$awRoot = dirname(__DIR__);
require_once $awRoot . '/_archive/panel-x7k2/inc/config.php';      /* json_read(), CONTENT_DIR */
require_once $awRoot . '/_archive/panel-x7k2/inc/log-lib.php';
require_once $awRoot . '/_archive/panel-x7k2/inc/publish.php';     /* file_write_safe() */
require_once $awRoot . '/_archive/panel-x7k2/inc/articles.php';    /* articles_blank(), articles_clean(), articles_all() */

ini_set('display_errors', '1');
error_reporting(E_ALL);

$awArgv  = isset($argv) && is_array($argv) ? $argv : array();
$awApply = in_array('--apply', $awArgv, true);

/* Опубликованы на WP, записи в articles.json нет. Категория — по теме статьи. */
$awMissing = array(
    'avto-osago-kbm'             => 'Авто',
    'avto-rashod-topliva'        => 'Авто',
    'avto-vladenie'              => 'Авто',
    'peni-za-prosrochku-nalogov' => 'Налоги и взносы',
);

/* Опубликованы на WP, а в панели scheduled. */
$awFixStatus = array(
    'kak-oplachivaetsya-bolnichnyy',
    'kak-vydelit-nds',
    'nalog-samozanyatogo-2026',
    'vychet-lechenie-obuchenie',
);

/* ─────────────────────────── помощники ─────────────────────────── */

function aw_fetch(string $url): string
{
    $ctx = stream_context_create(array('http' => array(
        'timeout' => 30,
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) CalcDocArticlesSync/1.0',
        'ignore_errors' => true,
    )));
    $raw = @file_get_contents($url, false, $ctx);
    return is_string($raw) ? $raw : '';
}

function aw_text(string $html): string
{
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string)preg_replace('~\s+~u', ' ', $t));
}

/** Данные статьи со страницы WP: заголовок, описание, даты, обложка, первый абзац. */
function aw_scrape(string $url): array
{
    $html = aw_fetch($url);
    $out  = array('ok' => false, 'title' => '', 'description' => '', 'published' => '', 'modified' => '',
                  'image' => '', 'intro' => '', 'h1' => '', 'visible' => '');
    if ($html === '') { return $out; }
    $out['ok'] = true;

    if (preg_match('~<h1[^>]*>(.*?)</h1>~isu', $html, $m)) { $out['h1'] = aw_text($m[1]); }
    if (preg_match('~<meta[^>]+name="description"[^>]+content="([^"]*)"~iu', $html, $m)
        || preg_match('~<meta[^>]+content="([^"]*)"[^>]+name="description"~iu', $html, $m)) {
        $out['description'] = aw_text($m[1]);
    }
    if (preg_match('~<meta[^>]+property="og:title"[^>]+content="([^"]*)"~iu', $html, $m)) { $out['title'] = aw_text($m[1]); }
    if ($out['title'] === '') { $out['title'] = $out['h1']; }
    if (preg_match('~<meta[^>]+property="og:image"[^>]+content="([^"]*)"~iu', $html, $m)) { $out['image'] = trim($m[1]); }
    if (preg_match('~"datePublished"\s*:\s*"([^"]+)"~u', $html, $m)) { $out['published'] = trim($m[1]); }
    if (preg_match('~"dateModified"\s*:\s*"([^"]+)"~u', $html, $m)) { $out['modified'] = trim($m[1]); }
    /* Видимое «Обновлено: 18 ноября 2026» — запасной источник, если в schema дат нет. */
    if (preg_match('~Обновлено:\s*(\d{1,2})\s+([а-яё]+)\s+(\d{4})~u', $html, $m)) {
        $months = array('января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6,
                        'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12);
        $mn = $months[mb_strtolower($m[2], 'UTF-8')] ?? 0;
        if ($mn > 0 && checkdate($mn, (int)$m[1], (int)$m[3])) {
            $out['visible'] = sprintf('%04d-%02d-%02d', (int)$m[3], $mn, (int)$m[1]);
        }
    }
    /* Первый абзац после H1 — как «вводка» для панели. */
    $pos = mb_stripos($html, '</h1>');
    if ($pos !== false) {
        $tail = substr($html, $pos + 5);
        if (preg_match('~<p\b[^>]*>(.*?)</p>~isu', $tail, $m)) { $out['intro'] = aw_text($m[1]); }
    }
    return $out;
}

/** Дата-время для полей записи: '2026-10-27T10:00:00+03:00' → '2026-10-27 10:00:00'. */
function aw_dt(string $iso, string $fallbackDate = ''): string
{
    $iso = trim($iso);
    if ($iso !== '') {
        $ts = strtotime($iso);
        if ($ts !== false) { return date('Y-m-d H:i:s', $ts); }
    }
    return $fallbackDate !== '' ? $fallbackDate . ' 12:00:00' : date('Y-m-d H:i:s');
}

/** Дата без времени: '2026-10-27T…' → '2026-10-27'. */
function aw_date(string $iso): string
{
    $ts = $iso !== '' ? strtotime($iso) : false;
    return $ts === false ? '' : date('Y-m-d', $ts);
}

/* ─────────────────────────── основная работа ─────────────────────────── */

$awFile = CONTENT_DIR . '/articles.json';
$awData = json_read($awFile, array());
if (!is_array($awData) || !isset($awData['articles']) || !is_array($awData['articles'])) {
    echo "ОШИБКА: content/articles.json не прочитан или пуст\n";
    exit(1);
}
$awList = $awData['articles'];

$awByUrl = array();
$awMaxNo = 0;
foreach ($awList as $awI => $awA) {
    $awU = (string)($awA['url'] ?? '');
    if ($awU !== '') { $awByUrl[rtrim($awU, '/') . '/'] = (int)$awI; }
    $awN = (int)($awA['article_no'] ?? 0);
    if ($awN > $awMaxNo) { $awMaxNo = $awN; }
}

$awChanges = array();
$awWarn    = array();

echo "== articles-wp-sync ==\n";
echo 'записей в articles.json: ' . count($awList) . ', максимальный article_no: ' . $awMaxNo
   . ' · режим: ' . ($awApply ? "apply\n" : "dry-run\n");

/* 1) «scheduled», хотя на WP уже опубликовано. */
foreach ($awFixStatus as $awSlug) {
    $awUrl = '/blog/' . $awSlug . '/';
    if (!isset($awByUrl[$awUrl])) { $awWarn[] = 'нет записи: ' . $awUrl; continue; }
    $awI   = $awByUrl[$awUrl];
    $awOld = (string)($awList[$awI]['status'] ?? '');
    if ($awOld === 'published' && (string)($awList[$awI]['published_at'] ?? '') !== '') { continue; }

    $awSc  = aw_scrape('https://calc-doc.ru' . $awUrl);
    $awFb  = $awSc['visible'] !== '' ? $awSc['visible'] : aw_date($awSc['modified']);
    $awPub = aw_dt($awSc['published'], $awFb);
    $awList[$awI]['status'] = 'published';
    if ((string)($awList[$awI]['published_at'] ?? '') === '') { $awList[$awI]['published_at'] = $awPub; }
    if ((string)($awList[$awI]['publish_at'] ?? '') === '') { $awList[$awI]['publish_at'] = substr($awPub, 0, 10); }
    $awChanges[] = $awUrl . ': статус ' . ($awOld === '' ? '—' : $awOld) . ' → published, published_at=' . $awList[$awI]['published_at'];
}

/* 2) Опубликовано на WP, записи в панели нет. */
foreach ($awMissing as $awSlug => $awCat) {
    $awUrl = '/blog/' . $awSlug . '/';
    if (isset($awByUrl[$awUrl])) { continue; }

    $awSc = aw_scrape('https://calc-doc.ru' . $awUrl);
    if (!$awSc['ok']) { $awWarn[] = 'не скачалась страница ' . $awUrl; continue; }

    $awFb    = $awSc['visible'] !== '' ? $awSc['visible'] : aw_date($awSc['modified']);
    $awPub   = aw_dt($awSc['published'], $awFb);
    $awMod   = aw_dt($awSc['modified'], $awFb !== '' ? $awFb : substr($awPub, 0, 10));
    $awTitle = $awSc['h1'] !== '' ? $awSc['h1'] : $awSc['title'];
    $awCover = '';
    if ($awSc['image'] !== '') {
        $awPath  = (string)parse_url($awSc['image'], PHP_URL_PATH);
        $awCover = $awPath !== '' ? basename($awPath) : '';
    }

    $awFields = articles_blank();
    $awFields['title']          = $awTitle;
    $awFields['slug']           = $awSlug;
    $awFields['breadcrumb']     = $awTitle;
    $awFields['category']       = $awCat;
    $awFields['description']    = $awSc['description'];
    $awFields['seo_title']      = $awSc['title'] !== '' ? $awSc['title'] : $awTitle;
    $awFields['excerpt']        = $awSc['description'];
    $awFields['date_published'] = aw_date($awPub);
    $awFields['date_modified']  = aw_date($awMod);
    $awFields['cover']          = $awCover;
    $awFields['blocks']         = array(array('type' => 'p', 'text' => mb_substr($awSc['intro'], 0, 400)));
    $awFields['related']        = array();
    $awFields['faq']            = array();

    $awClean = articles_clean($awFields);
    if ($awClean['error'] !== '') { $awWarn[] = $awUrl . ': ' . $awClean['error']; continue; }

    $awMaxNo++;
    $awList[] = array(
        'id'           => 'art-' . $awSlug,
        'status'       => 'published',
        'created'      => $awPub,
        'modified'     => $awMod,
        'url'          => $awUrl,
        'published_at' => $awPub,
        'article_no'   => $awMaxNo,
        'publish_at'   => substr($awPub, 0, 10),
        'keys'         => array(),
        'links'        => array(),
        'cover'        => $awCover,
        'fields'       => $awClean['fields'],
    );
    $awByUrl[$awUrl] = count($awList) - 1;
    $awChanges[] = $awUrl . ': добавлена (article_no=' . $awMaxNo . ', published_at=' . $awPub . ')';
}

/* ─────────────────────────── вывод и запись ─────────────────────────── */

if (!$awChanges) {
    echo "изменений нет\n";
    if ($awWarn) { foreach ($awWarn as $awW) { echo 'ВНИМАНИЕ: ' . $awW . "\n"; } exit(1); }
    exit(0);
}
foreach ($awChanges as $awC) { echo '  ' . $awC . "\n"; }
foreach ($awWarn as $awW) { echo 'ВНИМАНИЕ: ' . $awW . "\n"; }

$awData['articles'] = $awList;
$awJson = (string)json_encode($awData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$awOld  = (string)file_get_contents($awFile);

if ($awJson === $awOld) {
    echo "content/articles.json: уже актуален\n";
    exit(0);
}
if (!$awApply) {
    echo "dry-run: content/articles.json не записан (для записи: --apply)\n";
    exit(0);
}
$awW = file_write_safe($awFile, $awJson);
echo 'content/articles.json: ' . ($awW['ok'] ? 'записан (копия: backups/files/' . $awW['backup'] . ')' : 'ОШИБКА: ' . $awW['error']) . "\n";
if (!$awW['ok'] || $awWarn) { exit(1); }
echo "OK: записей стало " . count($awList) . "\n";
exit(0);

