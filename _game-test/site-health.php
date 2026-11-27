<?php
/* site-health.php — сквозная проверка страниц из карт: коды, SEO-теги, JSON-LD, H1 и внутренние ссылки.
 *
 * Ничего не меняет: только чтение сайта. Годится для регулярного прогона (вручную или cron).
 *
 * Запуск: php _game-test/site-health.php [--out=%TEMP%\health.txt] [--limit=N]
 */

declare(strict_types=1);

$shRoot  = dirname(__DIR__);
$shSite  = 'https://calc-doc.ru';
$shOut   = '';
$shLimit = 0;
foreach ($argv ?? array() as $shArg) {
    if (strpos($shArg, '--out=') === 0)   { $shOut = substr($shArg, 6); }
    if (strpos($shArg, '--limit=') === 0) { $shLimit = max(1, (int) substr($shArg, 8)); }
}

$shCa = is_file($shRoot . '/_tools/cacert.pem') ? $shRoot . '/_tools/cacert.pem' : '';
$shOpts = array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_USERAGENT      => 'CalcdocHealth/1.0',
);
if ($shCa !== '') { $shOpts[CURLOPT_CAINFO] = $shCa; }

/** Пакетная загрузка URL: [url => [code, body]]. */
function sh_fetch(array $urls, array $opts, int $conc = 6): array
{
    $out = array();
    while ($urls) {
        $batch = array_splice($urls, 0, $conc);
        $mh = curl_multi_init();
        $hs = array();
        foreach ($batch as $u) {
            $ch = curl_init($u);
            curl_setopt_array($ch, $opts);
            curl_multi_add_handle($mh, $ch);
            $hs[] = array($ch, $u);
        }
        $run = null;
        do {
            curl_multi_exec($mh, $run);
            if ($run > 0) { curl_multi_select($mh, 1.0); }
        } while ($run > 0);
        foreach ($hs as $pair) {
            list($ch, $u) = $pair;
            $out[$u] = array((int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), (string) curl_multi_getcontent($ch));
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }
    return $out;
}

$shMaps = sh_fetch(array($shSite . '/sitemap.xml', $shSite . '/sitemap-units.xml'), $shOpts, 2);
$shUrls = array();
foreach ($shMaps as $shRes) {
    if (preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~u', $shRes[1], $m)) {
        foreach ($m[1] as $u) { $shUrls[html_entity_decode(trim($u))] = true; }
    }
}
$shUrls = array_keys($shUrls);
sort($shUrls);
if ($shLimit > 0) { $shUrls = array_slice($shUrls, 0, $shLimit); }
$shPages = sh_fetch($shUrls, $shOpts, 6);

$shBad = array(); $shNoTitle = array(); $shLongTitle = array(); $shNoDesc = array();
$shLongDesc = array(); $shNoCanon = array(); $shBadJson = array(); $shH1 = array();
$shLinks = array(); $shNoAlt = 0;

foreach ($shPages as $shUrl => $shPage) {
    list($shCode, $shHtml) = $shPage;
    if ($shCode !== 200 || $shHtml === '') { $shBad[] = $shUrl . ' = ' . $shCode; continue; }

    $shTitle = preg_match('~<title>(.*?)</title>~su', $shHtml, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : '';
    if ($shTitle === '') { $shNoTitle[] = $shUrl; }
    elseif (mb_strlen($shTitle) > 65) { $shLongTitle[] = $shUrl . ' (' . mb_strlen($shTitle) . ')'; }

    $shDesc = preg_match('~<meta name="description" content="([^"]*)"~', $shHtml, $m2) ? trim($m2[1]) : '';
    if ($shDesc === '') { $shNoDesc[] = $shUrl; }
    elseif (mb_strlen($shDesc) > 170) { $shLongDesc[] = $shUrl . ' (' . mb_strlen($shDesc) . ')'; }

    if (!preg_match('~<link rel="canonical" href="[^"]+"~', $shHtml)) { $shNoCanon[] = $shUrl; }

    if (preg_match_all('~<script type="application/ld\+json">(.*?)</script>~su', $shHtml, $jm)) {
        foreach ($jm[1] as $j) { if (json_decode(trim($j), true) === null) { $shBadJson[] = $shUrl; break; } }
    }

    $shH1Count = preg_match_all('~<h1[^>]*>~', $shHtml);
    if ($shH1Count !== 1) { $shH1[] = $shUrl . ' (h1=' . $shH1Count . ')'; }

    if (preg_match_all('~<img\s[^>]*>~u', $shHtml, $im)) {
        foreach ($im[0] as $img) { if (stripos($img, 'alt=') === false) { $shNoAlt++; } }
    }

    if (preg_match_all('~href="(/[^"#?]*)"~', $shHtml, $lm)) {
        foreach ($lm[1] as $l) {
            if (preg_match('~\.(css|js|png|jpg|jpeg|webp|svg|ico|woff2?|xml|txt|json)$~i', $l)) { continue; }
            $shLinks[$l] = true;
        }
    }
}

$shLinks = array_keys($shLinks);
sort($shLinks);
$shLinkRows = sh_fetch(array_map(static function ($p) use ($shSite) { return $shSite . $p; }, $shLinks), $shOpts, 8);
$shBroken = array();
foreach ($shLinkRows as $full => $row) {
    if ($row[0] !== 200) { $shBroken[] = $full . ' = ' . $row[0]; }
}

$shLines = array();
$shLines[] = '=== Здоровье сайта: ' . date('Y-m-d H:i') . ' ===';
$shLines[] = 'страниц в картах: ' . count($shUrls) . ' | проверено: ' . count($shPages);
$shLines[] = 'не 200: ' . count($shBad) . ($shBad ? ' → ' . implode(', ', array_slice($shBad, 0, 10)) : '');
$shLines[] = 'внутренних ссылок уникальных: ' . count($shLinks) . ' | битых: ' . count($shBroken) . ($shBroken ? ' → ' . implode(', ', array_slice($shBroken, 0, 15)) : '');
$shLines[] = 'без <title>: ' . count($shNoTitle) . ' | title > 65: ' . count($shLongTitle) . ($shLongTitle ? ' → ' . implode(', ', array_slice($shLongTitle, 0, 8)) : '');
$shLines[] = 'без description: ' . count($shNoDesc) . ' | desc > 170: ' . count($shLongDesc) . ($shLongDesc ? ' → ' . implode(', ', array_slice($shLongDesc, 0, 8)) : '');
$shLines[] = 'без canonical: ' . count($shNoCanon) . ($shNoCanon ? ' → ' . implode(', ', array_slice($shNoCanon, 0, 8)) : '');
$shLines[] = 'JSON-LD с ошибками: ' . count($shBadJson) . ($shBadJson ? ' → ' . implode(', ', array_slice($shBadJson, 0, 8)) : '');
$shLines[] = 'H1 не один: ' . count($shH1) . ($shH1 ? ' → ' . implode(', ', array_slice($shH1, 0, 8)) : '');
$shLines[] = 'картинок без alt: ' . $shNoAlt;

$shText = implode("\n", $shLines) . "\n";
echo $shText;
if ($shOut !== '') { @file_put_contents($shOut, $shText); }
