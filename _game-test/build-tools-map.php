<?php
/* build-tools-map.php — единая карта инструментов сайта (Пул 1 ТЗ внедрения плана v2, v1.1).

   Что делает:
     • обходит calculators/<категория>/<инструмент>/index.html (глубина 2) и
       converters|generators|games/<инструмент>/index.html (глубина 1) — ровно как counts.php,
       поэтому числа карты совпадают с числами на сайте (47 = 29 + 8 + 7 + 3);
     • добавляет опубликованные pgen-юниты из content/pgen-items.json (status = published);
     • пишет content/tools-map.json: {group, slug, url, file, h1, title, mtime}.

   Режимы:
     php _game-test/build-tools-map.php                     — собрать карту
     php _game-test/build-tools-map.php --dry-run           — показать, ничего не писать
     php _game-test/build-tools-map.php --rebuild-catalog   — карта + merge в content/catalog.json

   Про --rebuild-catalog (ТЗ, пул 1, шаг 3): это merge, а не пересборка с нуля.
     существующие карточки не меняются ни по одному полю, порядок групп и карточек сохраняется;
     добавляются только отсутствующие статические инструменты (игры и pgen в каталог не идут);
     новая группа «Инженерные расчёты» создаётся последней, id — по схеме catalog_key();
     карточки, чьего URL нет в карте (хабы разделов), не удаляются и попадают в отчёт.

   Повторный запуск идемпотентен: если данные не изменились, файл не перезаписывается.
   PHP 8.2 (ничего новее не используем). Запуск из корня проекта.
*/

declare(strict_types=1);

$tmRoot = dirname(__DIR__);
require_once $tmRoot . '/counts.php';                          /* calcdoc_counts() — те же правила обхода */

/* Панель в архиве (Э6А 27.11.2026): библиотека осталась в _archive/panel-x7k2/inc. */
$tmPanelInc = is_dir($tmRoot . '/admin-panel-x7k2/inc')
    ? $tmRoot . '/admin-panel-x7k2/inc'
    : $tmRoot . '/_archive/panel-x7k2/inc';
require_once $tmPanelInc . '/config.php';                      /* json_read(), json_write(), CONTENT_DIR */
require_once $tmPanelInc . '/catalog-lib.php';                 /* catalog_key(), catalog_default_icon() */

/* Для сборки ошибки должны быть видны: config.php их прячет (он для веба). */
ini_set('display_errors', '1');
error_reporting(E_ALL);

$tmRebuild = in_array('--rebuild-catalog', tmArgs(), true);
$tmDry     = in_array('--dry-run', tmArgs(), true);

/* ─────────────────────────── помощники ─────────────────────────── */

function tmArgs(): array
{
    global $argv;
    return isset($argv) && is_array($argv) ? $argv : array();
}

/** Текст первого тега (title/h1) без разметки и лишних пробелов. */
function tm_tag(string $html, string $tag): string
{
    if (!preg_match('~<' . $tag . '\b[^>]*>(.*?)</' . $tag . '>~isu', $html, $m)) {
        return '';
    }
    $text = strip_tags((string)$m[1]);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string)preg_replace('~\s+~u', ' ', $text));
}

/** Первый абзац после H1 — запасной источник описания карточки. */
function tm_intro(string $html): string
{
    $pos = mb_stripos($html, '</h1>');
    if ($pos === false) { return ''; }
    $tail = substr($html, $pos + 5);
    if (!preg_match('~<p\b[^>]*>(.*?)</p>~isu', $tail, $m)) { return ''; }
    $text = html_entity_decode(strip_tags((string)$m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string)preg_replace('~\s+~u', ' ', $text));
}

/** Обрезать описание по границе слова. */
function tm_cut(string $text, int $max = 110): string
{
    $text = trim($text);
    if ($text === '' || mb_strlen($text) <= $max) { return $text; }
    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > 40) { $cut = mb_substr($cut, 0, $space); }
    return rtrim($cut, " \t,.;:—–-") . '…';
}

/** Подпапки первого уровня: имена без «_» (как в counts.php). */
function tm_dirs(string $dir): array
{
    if (!is_dir($dir)) { return array(); }
    $out = array();
    foreach ((array)scandir($dir) as $e) {
        if ($e === '.' || $e === '..' || $e === '' || $e[0] === '_') { continue; }
        if (is_dir($dir . '/' . $e)) { $out[] = (string)$e; }
    }
    sort($out);
    return $out;
}

/** Один инструмент → одна запись карты. */
function tm_item(string $root, string $rel, string $group, string $slug, string $source, array $extra = array()): array
{
    $abs  = $root . '/' . $rel;
    $html = is_file($abs) ? (string)file_get_contents($abs) : '';
    $dir  = str_replace('\\', '/', dirname($rel));
    $item = array(
        'group'  => $group,
        'slug'   => $slug,
        'url'    => '/' . ($dir === '.' ? '' : $dir . '/'),
        'file'   => $rel,
        'h1'     => tm_tag($html, 'h1'),
        'title'  => tm_tag($html, 'title'),
        'mtime'  => is_file($abs) ? date('Y-m-d H:i:s', (int)filemtime($abs)) : '',
        'source' => $source,
    );
    return array_merge($item, $extra);
}

/* ─────────────────────────── сборка карты ─────────────────────────── */

echo "== build-tools-map ==\n";

$tmItems = array();

/* calc/conv/gen/games — те же глубина и отбор, что в counts.php. */
$tmSections = array('calculators' => 2, 'converters' => 1, 'generators' => 1, 'games' => 1);
foreach ($tmSections as $tmSec => $tmDepth) {
    if ($tmDepth === 2) {
        foreach (tm_dirs($tmRoot . '/' . $tmSec) as $tmCat) {
            foreach (tm_dirs($tmRoot . '/' . $tmSec . '/' . $tmCat) as $tmSlug) {
                $tmRel = $tmSec . '/' . $tmCat . '/' . $tmSlug . '/index.html';
                if (!is_file($tmRoot . '/' . $tmRel)) { continue; }
                $tmItems[] = tm_item($tmRoot, $tmRel, $tmSec . '/' . $tmCat, $tmSlug, 'static');
            }
        }
        continue;
    }
    foreach (tm_dirs($tmRoot . '/' . $tmSec) as $tmSlug) {
        $tmRel = $tmSec . '/' . $tmSlug . '/index.html';
        if (!is_file($tmRoot . '/' . $tmRel)) { continue; }
        $tmItems[] = tm_item($tmRoot, $tmRel, $tmSec, $tmSlug, 'static');
    }
}

/* pgen-юниты: только опубликованные. Источник правды — WP (сюда попадает экспортом
   _tools/wp/dump-pgen-items.php), поэтому локальный статический файл не обязателен:
   при его отсутствии запись собирается из полей JSON. */
$tmPgenMissing = array();
$tmPgen = json_read(CONTENT_DIR . '/pgen-items.json', array());
foreach ((array)$tmPgen as $tmRow) {
    if (!is_array($tmRow) || (string)($tmRow['status'] ?? '') !== 'published') { continue; }
    $tmSlug = (string)($tmRow['slug'] ?? '');
    if ($tmSlug === '') { continue; }
    $tmRel = 'converters/unit-converter/' . $tmSlug . '/index.html';
    $tmExtra = array('pgen_id' => (string)($tmRow['id'] ?? ''));
    if (!empty($tmRow['published_at'])) { $tmExtra['published_at'] = (string)$tmRow['published_at']; }

    if (is_file($tmRoot . '/' . $tmRel)) {
        $tmItems[] = tm_item($tmRoot, $tmRel, 'converters/unit-converter', $tmSlug, 'pgen', $tmExtra);
        continue;
    }

    $tmPgenMissing[] = $tmSlug;
    $tmUrl = (string)($tmRow['url'] ?? '');
    if ($tmUrl === '') { $tmUrl = '/converters/unit-converter/' . $tmSlug . '/'; }
    $tmTitle = (string)($tmRow['title'] ?? '');
    $tmItems[] = array_merge(array(
        'group'  => 'converters/unit-converter',
        'slug'   => $tmSlug,
        'url'    => $tmUrl,
        'file'   => '',
        'h1'     => $tmTitle,
        'title'  => $tmTitle,
        'mtime'  => '',
        'source' => 'pgen',
    ), $tmExtra);
}

/* Порядок записей детерминированный: статика по URL, затем pgen по URL. */
usort($tmItems, function (array $a, array $b): int {
    if ($a['source'] !== $b['source']) { return $a['source'] === 'static' ? -1 : 1; }
    return strcmp($a['url'], $b['url']);
});

$tmCounts = calcdoc_counts();
$tmStatic = 0;
$tmPgenCount = 0;
$tmByGroup = array();
foreach ($tmItems as $tmOne) {
    if ($tmOne['source'] === 'pgen') { $tmPgenCount++; } else { $tmStatic++; }
    $tmByGroup[$tmOne['group']] = (int)($tmByGroup[$tmOne['group']] ?? 0) + 1;
}
ksort($tmByGroup);

$tmData = array(
    'version' => 1,
    'counts'  => array(
        'calculators'    => (int)$tmCounts['calculators'],
        'converters'     => (int)$tmCounts['converters'],
        'generators'     => (int)$tmCounts['generators'],
        'games'          => (int)$tmCounts['games'],
        'tools'          => (int)$tmCounts['tools'],
        'total'          => (int)$tmCounts['total'],
        'pgen_published' => $tmPgenCount,
        'static_pages'   => $tmStatic,
        'map_items'      => count($tmItems),
    ),
    'items'   => $tmItems,
);

$tmFile = CONTENT_DIR . '/tools-map.json';
$tmJson = (string)json_encode($tmData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$tmOld  = is_file($tmFile) ? (string)file_get_contents($tmFile) : '';

echo 'статических страниц: ' . $tmStatic . ' (calc=' . $tmCounts['calculators']
   . ', conv=' . $tmCounts['converters'] . ', gen=' . $tmCounts['generators']
   . ', games=' . $tmCounts['games'] . ")\n";
echo 'pgen-юнитов: ' . $tmPgenCount . "\n";
echo 'записей в карте: ' . count($tmItems) . ' (ожидается ' . (int)$tmCounts['total'] . " + pgen)\n";
foreach ($tmByGroup as $tmG => $tmN) { echo '  ' . $tmG . ': ' . $tmN . "\n"; }
if ($tmStatic !== (int)$tmCounts['total']) {
    echo "ВНИМАНИЕ: статических записей " . $tmStatic . ', а counts.php видит ' . $tmCounts['total'] . "\n";
}
if ($tmPgenMissing) {
    echo 'pgen без локального файла (записи собраны из JSON): ' . count($tmPgenMissing) . "\n";
}

if ($tmDry) {
    echo "dry-run: content/tools-map.json не записан\n";
} elseif ($tmJson === $tmOld) {
    echo "content/tools-map.json: без изменений\n";
} else {
    $tmOk = json_write($tmFile, $tmData, true);
    echo 'content/tools-map.json: ' . ($tmOk ? 'записан' : 'ОШИБКА записи') . "\n";
    if (!$tmOk) { exit(1); }
}

/* ─────────────────────── merge в content/catalog.json ─────────────────────── */

if (!$tmRebuild) {
    echo "подсказка: --rebuild-catalog — merge карточек в content/catalog.json\n";
    exit(0);
}

$tmCatFile = CONTENT_DIR . '/catalog.json';
$tmCat     = json_read($tmCatFile, array());
if (!is_array($tmCat) || empty($tmCat['groups']) || !is_array($tmCat['groups'])) {
    echo "ОШИБКА: content/catalog.json не прочитан или пуст\n";
    exit(1);
}
$tmMeta   = json_read(CONTENT_DIR . '/meta.json', array());
$tmGroups = $tmCat['groups'];

/* Индекс существующих карточек: url (без завершающего «/») → позиция. */
$tmHave = array();
foreach ($tmGroups as $tmGi => $tmG) {
    foreach ((array)($tmG['cards'] ?? array()) as $tmCi => $tmCard) {
        $tmU = rtrim((string)($tmCard['url'] ?? ''), '/');
        if ($tmU !== '') { $tmHave[$tmU] = array((int)$tmGi, (int)$tmCi); }
    }
}

/* Ключ группы ищем по факту (панель могла переименовать), и только потом — по известным. */
function tm_key_by_prefix(array $groups, string $prefix): string
{
    foreach ($groups as $g) {
        foreach ((array)($g['cards'] ?? array()) as $c) {
            if (strpos((string)($c['url'] ?? ''), $prefix) === 0) { return (string)($g['key'] ?? ''); }
        }
    }
    return '';
}

function tm_group_key(array $groups, string $url, string $engineeringKey): string
{
    $known = array(
        '/calculators/construction/' => 'remont-i-stroitelstvo-1',
        '/calculators/finance/'      => 'finansy-i-nalogi-2',
        '/calculators/auto/'         => 'avto-3',
        '/calculators/engineering/'  => $engineeringKey,
        '/generators/'               => 'generatory-dokumentov-1',
        '/converters/'               => 'konvertery-1',
    );
    $keys = array();
    foreach ($groups as $g) { $keys[(string)($g['key'] ?? '')] = true; }
    foreach ($known as $prefix => $key) {
        if (strpos($url, $prefix) !== 0) { continue; }
        if ($key !== '' && isset($keys[$key])) { return $key; }
        $found = tm_key_by_prefix($groups, $prefix);
        return $found !== '' ? $found : $key;
    }
    return '';
}

/* Есть ли уже группа инженерных расчётов — по её хабовой карточке. */
$tmEngineeringKey = '';
foreach ($tmGroups as $tmG) {
    foreach ((array)($tmG['cards'] ?? array()) as $tmCard) {
        if (rtrim((string)($tmCard['url'] ?? ''), '/') === '/calculators/engineering') {
            $tmEngineeringKey = (string)($tmG['key'] ?? '');
        }
    }
}
$tmEngineeringIsNew = false;
if ($tmEngineeringKey === '') {
    $tmEngineeringKey = catalog_key('Инженерные расчёты', 'калькуляторы', count($tmGroups));
    $tmEngineeringIsNew = true;
}

/** Карточка в формате панели: id — та же формула, что в catalog_cards_from_grid(). */
function tm_card(string $url, string $title, string $desc): array
{
    return array(
        'id'     => 'c' . substr(md5($url . $title), 0, 8),
        'url'    => $url,
        'title'  => $title,
        'desc'   => $desc,
        'icon'   => catalog_default_icon(),
        'hidden' => 0,
    );
}

/** Описание карточки: из meta.json, иначе — первый абзац страницы (пометка в отчёт). */
function tm_desc_of(string $url, string $fileRel): array
{
    global $tmRoot, $tmMeta;
    if (isset($tmMeta[$url]) && is_array($tmMeta[$url]) && trim((string)($tmMeta[$url]['description'] ?? '')) !== '') {
        return array(tm_cut((string)$tmMeta[$url]['description']), false);
    }
    $abs  = $tmRoot . '/' . $fileRel;
    $html = is_file($abs) ? (string)file_get_contents($abs) : '';
    return array(tm_cut(tm_intro($html)), true);
}

$tmAdded   = array();
$tmNoMeta  = array();
$tmSkipped = array();
$tmCardsBefore  = count($tmHave);
$tmGroupsBefore = count($tmGroups);
$tmHaveBefore   = $tmHave;

foreach ($tmItems as $tmOne) {
    if ($tmOne['source'] !== 'static' || $tmOne['group'] === 'games') { continue; }
    $tmUrlRaw = (string)$tmOne['url'];
    $tmKey    = rtrim($tmUrlRaw, '/');
    if (isset($tmHave[$tmKey])) { continue; }

    $tmKeyGroup = tm_group_key($tmGroups, $tmUrlRaw, $tmEngineeringKey);
    if ($tmKeyGroup === '') { $tmSkipped[] = $tmUrlRaw; continue; }

    $tmGi = -1;
    foreach ($tmGroups as $tmI => $tmG) {
        if ((string)($tmG['key'] ?? '') === $tmKeyGroup) { $tmGi = (int)$tmI; break; }
    }
    if ($tmGi < 0) {
        if (!$tmEngineeringIsNew || $tmKeyGroup !== $tmEngineeringKey) {
            $tmSkipped[] = $tmUrlRaw;
            continue;
        }
        /* Новая группа «Инженерные расчёты» — последней; хабовая карточка первой. */
        $tmGroups[] = array('key' => $tmEngineeringKey, 'category' => 'калькуляторы',
                            'title' => 'Инженерные расчёты', 'cards' => array());
        $tmGi = count($tmGroups) - 1;
        $tmHubUrl = '/calculators/engineering/';
        if (!isset($tmHave[rtrim($tmHubUrl, '/')])) {
            list($tmHubDesc) = tm_desc_of($tmHubUrl, 'calculators/engineering/index.html');
            $tmGroups[$tmGi]['cards'][] = tm_card($tmHubUrl, 'Инженерные расчёты', $tmHubDesc);
            $tmHave[rtrim($tmHubUrl, '/')] = array($tmGi, 0);
            $tmAdded[$tmKeyGroup][] = $tmHubUrl;
        }
    }

    list($tmDesc, $tmFromIntro) = tm_desc_of($tmUrlRaw, (string)$tmOne['file']);
    if ($tmFromIntro) { $tmNoMeta[] = $tmUrlRaw; }
    $tmTitle = (string)$tmOne['h1'] !== '' ? (string)$tmOne['h1'] : (string)$tmOne['title'];
    $tmGroups[$tmGi]['cards'][] = tm_card($tmUrlRaw, $tmTitle, $tmDesc);
    $tmAdded[$tmKeyGroup][] = $tmUrlRaw;
}

/* «Лишние» карточки: их URL нет в карте (это хабы разделов) — не трогаем, показываем в отчёте. */
$tmMapUrls = array();
foreach ($tmItems as $tmOne) { $tmMapUrls[rtrim((string)$tmOne['url'], '/')] = true; }
$tmExtras = array();
foreach ($tmHaveBefore as $tmU => $tmPos) {
    if (!isset($tmMapUrls[$tmU])) { $tmExtras[] = $tmU . '/'; }
}
sort($tmExtras);

$tmCards = 0;
foreach ($tmGroups as $tmG) { $tmCards += count((array)($tmG['cards'] ?? array())); }

echo "\n== rebuild-catalog ==\n";
echo 'групп: ' . $tmGroupsBefore . ' → ' . count($tmGroups)
   . ', карточек: ' . $tmCardsBefore . ' → ' . $tmCards . "\n";
ksort($tmAdded);
foreach ($tmAdded as $tmGKey => $tmUrls) {
    echo '  + ' . $tmGKey . ': ' . count($tmUrls) . ' — ' . implode(', ', $tmUrls) . "\n";
}
if ($tmEngineeringIsNew) { echo '  новая группа: ' . $tmEngineeringKey . " (добавлена последней)\n"; }
if (!$tmAdded) { echo "  добавлений нет\n"; }
if ($tmNoMeta) { echo '  desc из интро страницы (в meta.json записи нет): ' . implode(', ', $tmNoMeta) . "\n"; }
if ($tmSkipped) { echo '  ПРОПУЩЕНО (нет группы под URL): ' . implode(', ', $tmSkipped) . "\n"; }
echo '  карточки без пары в tools-map (хабы, не трогаем): ' . ($tmExtras ? implode(', ', $tmExtras) : 'нет') . "\n";

$tmNewCat = array(
    '_note'       => 'генерируется _game-test/build-tools-map.php --rebuild-catalog; руками не править',
    'version'     => (int)($tmCat['version'] ?? 1),
    'imported_at' => (string)($tmCat['imported_at'] ?? ''),
    'groups'      => $tmGroups,
);
$tmCatJson = (string)json_encode($tmNewCat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
$tmCatOld  = (string)file_get_contents($tmCatFile);

if ($tmCatJson === $tmCatOld) {
    echo "content/catalog.json: без изменений\n";
} elseif ($tmDry) {
    echo "dry-run: content/catalog.json не записан\n";
} else {
    $tmCatOk = json_write($tmCatFile, $tmNewCat, true);
    echo 'content/catalog.json: ' . ($tmCatOk ? 'записан' : 'ОШИБКА записи') . "\n";
    if (!$tmCatOk) { exit(1); }
}

exit(0);



