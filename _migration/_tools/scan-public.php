<?php
/**
 * Инвентаризация ПУБЛИЧНОЙ части calc_docs. Только чтение, ничего не меняет.
 * Запуск: php _migration\_tools\scan-public.php
 * Результат: _migration\_tools\out\public-inventory.json + summary-public.txt
 */
$ROOT = dirname(__DIR__, 2);
$OUT  = __DIR__ . '/out';
if (!is_dir($OUT)) { mkdir($OUT, 0777, true); }

function group_of($path) {
    $p = rtrim($path, '/') . '/';
    if ($p === '/') return 'main';
    if (preg_match('#^/blog/[^/]+/$#', $p)) return 'blog-article';
    if ($p === '/blog/') return 'blog-list';
    if (preg_match('#^/calculators/(finance|auto|engineering|health|study|household|work|other)/$#', $p)) return 'calc-category';
    if ($p === '/calculators/') return 'calc-index';
    if (preg_match('#^/calculators/[^/]+/[^/]+/$#', $p)) return 'calc-tool';
    if ($p === '/converters/') return 'conv-index';
    if (preg_match('#^/converters/[^/]+/$#', $p)) return 'conv-tool';
    if ($p === '/generators/') return 'gen-index';
    if (preg_match('#^/generators/[^/]+/$#', $p)) return 'gen-tool';
    if (preg_match('#^/glossary/[^/]+/$#', $p)) return 'glossary-term';
    if ($p === '/glossary/') return 'glossary-index';
    return 'static';
}

function page_path($ROOT, $url) {
    $path = parse_url($url, PHP_URL_PATH);
    if ($path === null || $path === '' || $path === false) return null;
    $path = rawurldecode($path);
    if (substr($path, -1) === '/') $path .= 'index.html';
    return $ROOT . '/' . ltrim($path, '/');
}

function one($re, $html) { return preg_match($re, $html, $m) ? trim($m[1]) : null; }

// ---------- 1. sitemap: локальные и прод ----------
$sm = array('local' => array(), 'prod' => array());
foreach (array('sitemap.xml', 'sitemap-units.xml') as $f) {
    $p = $ROOT . '/' . $f;
    if (!is_file($p)) continue;
    preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', file_get_contents($p), $m);
    foreach ($m[1] as $u) $sm['local'][$f][] = trim($u);
    $pp = $OUT . '/prod-' . $f;
    if (is_file($pp)) {
        preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#', file_get_contents($pp), $m2);
        foreach ($m2[1] as $u) $sm['prod'][$f][] = trim($u);
    }
}
// ---------- 2. обход страниц ----------
$pages = array();
$jsUse = array(); $jsVer = array(); $cssUse = array();
$slots = array('total' => 0, 'by_page' => array());
$metrika = array(); $flags = array();
$allUrls = array();
foreach ($sm['local'] as $f => $list) { foreach ($list as $u) $allUrls[$u] = $f; }

foreach ($allUrls as $url => $src) {
    $file = page_path($ROOT, $url);
    $path = parse_url($url, PHP_URL_PATH);
    $row = array('url' => $url, 'group' => group_of($path), 'sitemap' => $src,
                 'file' => $file ? str_replace($ROOT . '/', '', str_replace('\\', '/', $file)) : null,
                 'exists' => $file ? is_file($file) : false, 'bytes' => ($file && is_file($file)) ? filesize($file) : 0);
    if ($row['exists']) {
        $html = file_get_contents($file);
        $row['title'] = one('#<title[^>]*>(.*?)</title>#is', $html);
        $row['h1'] = one('#<h1[^>]*>(.*?)</h1>#is', $html);
        $row['description'] = one('#<meta[^>]+name="description"[^>]+content="([^"]*)"#i', $html);
        if (!$row['description']) $row['description'] = one('#<meta[^>]+content="([^"]*)"[^>]+name="description"#i', $html);
        $row['canonical'] = one('#<link[^>]+rel="canonical"[^>]+href="([^"]*)"#i', $html);
        $row['og_image'] = one('#<meta[^>]+property="og:image"[^>]+content="([^"]*)"#i', $html);
        $n = preg_match_all('#<!--SLOT:[A-Za-z0-9_\-]+-->#', $html);
        $slots['total'] += $n;
        $slots['by_page'][$url] = $n;
        $row['slots'] = $n;
        $row['metrika'] = preg_match('#mc\.yandex|ym\(\s*\d+#', $html) ? 1 : 0;
        if ($row['metrika'] && preg_match('#ym\(\s*(\d{6,9})#', $html, $mm)) $metrika[$mm[1]] = (isset($metrika[$mm[1]]) ? $metrika[$mm[1]] : 0) + 1;
        $row['dark'] = strpos($html, 'data-theme') !== false ? 1 : 0;
        $row['action_bar'] = strpos($html, 'action-bar') !== false ? 1 : 0;
        $row['share'] = preg_match('#share\.js|social-widget\.js|data-share#', $html) ? 1 : 0;
        $row['search'] = strpos($html, 'search-index.js') !== false ? 1 : 0;
        $row['pwa'] = preg_match('#manifest\.(webmanifest|json)|service-worker#', $html) ? 1 : 0;
        $row['ads'] = strpos($html, 'ads.js') !== false ? 1 : 0;
        foreach (array('dark', 'action_bar', 'share', 'search', 'pwa', 'ads', 'metrika') as $k) {
            $flags[$k] = (isset($flags[$k]) ? $flags[$k] : 0) + $row[$k];
        }
        if (preg_match_all('#<script[^>]+src="([^"]+)"#i', $html, $mm)) {
            foreach ($mm[1] as $srv) {
                if (preg_match('#^(https?:)?//#', $srv)) continue;
                $bs = basename(preg_replace('#\?.*$#', '', $srv));
                $ver = preg_match('#[?&]v=([^&"]+)#', $srv, $vv) ? $vv[1] : '';
                $jsUse[$bs] = (isset($jsUse[$bs]) ? $jsUse[$bs] : 0) + 1;
                if ($ver !== '') $jsVer[$bs][$ver] = true;
            }
        }
        if (preg_match_all('#<link[^>]+rel="stylesheet"[^>]+href="([^"]+)"#i', $html, $mm)) {
            foreach ($mm[1] as $href) {
                if (preg_match('#^(https?:)?//#', $href)) continue;
                $bs = basename(preg_replace('#\?.*$#', '', $href));
                $cssUse[$bs] = (isset($cssUse[$bs]) ? $cssUse[$bs] : 0) + 1;
                if (preg_match('#[?&]v=([^&"]+)#', $href, $vv)) $jsVer[$bs][$vv[1]] = true;
            }
        }
        $row['inline_css'] = preg_match_all('#<style[^>]*>#i', $html);
    }
    $pages[] = $row;
}
$out = array(
    'generated_at' => date('Y-m-d H:i:s'),
    'sitemap' => array(
        'local_counts' => array_map('count', $sm['local']),
        'prod_counts' => array_map('count', $sm['prod']),
    ),
    'js_usage' => $jsUse,
    'js_versions' => array_map(function ($a) { return array_keys($a); }, $jsVer),
    'css_usage' => $cssUse,
    'slots' => $slots,
    'metrika_ids' => $metrika,
    'flags' => $flags,
    'pages' => $pages,
);

$g = array();
foreach ($pages as $r) {
    $k = $r['group'];
    if (!isset($g[$k])) $g[$k] = array('count' => 0, 'exists' => 0, 'missing' => array(), 'bytes' => 0, 'sample' => array());
    $g[$k]['count']++;
    if ($r['exists']) { $g[$k]['exists']++; $g[$k]['bytes'] += $r['bytes']; }
    else $g[$k]['missing'][] = $r['url'];
    if (count($g[$k]['sample']) < 3) $g[$k]['sample'][] = array('url' => $r['url'], 'file' => $r['file']);
}
$out['groups'] = $g;

// ---------- 3. объёмы папок ----------
$skip = array('backups', '_backup', '_migration', '_game-test', '.git', '.vscode', 'orig-texts');
$dirs = array();
foreach (scandir($ROOT) as $e) {
    if ($e === '.' || $e === '..') continue;
    $p = $ROOT . '/' . $e;
    if (!is_dir($p)) continue;
    if (in_array($e, $skip, true)) continue;
    $files = 0; $bytes = 0; $html = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fi) {
        if (!$fi->isFile()) continue;
        $files++; $bytes += $fi->getSize();
        if (strtolower($fi->getExtension()) === 'html') $html++;
    }
    $dirs[$e] = array('files' => $files, 'bytes' => $bytes, 'html' => $html);
}
$out['dirs'] = $dirs;

// ---------- 4. схемы JSON в content ----------
$schemas = array();
function schema_of($v, $depth = 0) {
    if ($depth > 2) return gettype($v);
    if (is_array($v)) {
        if ($v === array()) return 'array(empty)';
        if (array_keys($v) !== range(0, count($v) - 1)) {
            $o = array();
            foreach ($v as $k => $x) $o[$k] = schema_of($x, $depth + 1);
            return $o;
        }
        return array('list', schema_of($v[0], $depth + 1), 'count' => count($v));
    }
    if (is_string($v)) return 'string(' . strlen($v) . ')';
    if (is_int($v)) return 'int';
    if (is_bool($v)) return 'bool';
    if ($v === null) return 'null';
    return gettype($v);
}
$cd = $ROOT . '/content';
if (is_dir($cd)) {
    foreach (scandir($cd) as $f) {
        if (!preg_match('#\.json$#', $f)) continue;
        $raw = file_get_contents($cd . '/' . $f);
        $j = json_decode($raw, true);
        $schemas[$f] = array(
            'bytes' => filesize($cd . '/' . $f),
            'valid_json' => ($j !== null),
            'type' => substr(trim($raw), 0, 1) === '[' ? 'list' : 'object',
            'schema' => $j === null ? 'JSON ERROR' : schema_of($j),
        );
    }
}
$out['content_json'] = $schemas;

file_put_contents($OUT . '/public-inventory.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

// ---------- 5. краткая сводка ----------
$s = array();
$s[] = 'ПУБЛИЧНАЯ ЧАСТЬ — сводка ' . $out['generated_at'];
$s[] = 'sitemap локально: ' . json_encode($out['sitemap']['local_counts']);
$s[] = 'sitemap прод:     ' . json_encode($out['sitemap']['prod_counts']);
$s[] = '';
$s[] = 'ГРУППЫ (URL / есть файл / КБ):';
foreach ($g as $k => $v) $s[] = sprintf('  %-14s %3d / %3d / %7d', $k, $v['count'], $v['exists'], (int)round($v['bytes'] / 1024));
$s[] = '';
$s[] = 'JS (страниц, версии):';
arsort($jsUse);
foreach ($jsUse as $k => $n) $s[] = sprintf('  %-28s %3d  v=%s', $k, $n, implode(',', isset($out['js_versions'][$k]) ? $out['js_versions'][$k] : array()));
$s[] = '';
$s[] = 'CSS: ' . json_encode($cssUse);
$s[] = 'Слоты РСЯ: всего ' . $slots['total'] . ' на ' . count($slots['by_page']) . ' страницах';
$s[] = 'Метрика ID: ' . json_encode($metrika);
$s[] = 'Флаги (страниц из ' . count($pages) . '): ' . json_encode($flags);
$s[] = '';
$s[] = 'ПАПКИ (файлов / МБ / html):';
ksort($dirs);
foreach ($dirs as $k => $v) $s[] = sprintf('  %-24s %5d / %6.1f / %5d', $k, $v['files'], $v['bytes'] / 1048576, $v['html']);
$s[] = '';
$s[] = 'CONTENT JSON:';
foreach ($schemas as $k => $v) $s[] = sprintf('  %-28s %9d Б  valid=%s', $k, $v['bytes'], $v['valid_json'] ? 'yes' : 'NO');
$s[] = '';
$s[] = 'Отсутствующие файлы по sitemap: ' . count(array_filter($pages, function ($r) { return !$r['exists']; }));
file_put_contents($OUT . '/summary-public.txt', implode(PHP_EOL, $s) . PHP_EOL);
echo implode(PHP_EOL, $s) . PHP_EOL;
