<?php
/* wp-static-build.php — Э5: сборка статического снимка сайта из WordPress (прод — единственный источник).

   Что делает:
     1) читает список адресов из `sitemap.xml` и `sitemap-units.xml` прода;
     2) скачивает каждую страницу и кладёт по тому же пути в `--out` (по умолчанию `_build/site`):
        `/` → `index.html`, `/calculators/` → `calculators/index.html`, `/glossary/ndfl.html` → как есть;
     3) копирует статические ассеты из корня проекта (bundle.css, js, img, icons, fonts, …),
        чтобы снимок открывался без прода;
     4) пишет `_build/site/_build-meta.json` (дата, число страниц, размер).

   Запуск (локально, PHP 8.2+):
     php _game-test/wp-static-build.php
     php _game-test/wp-static-build.php --out=_build/site --limit=10 --concurrency=4

   Прод не меняется: только чтение HTTP.
*/

declare(strict_types=1);

$bsRoot = dirname(__DIR__);
$bsSite = 'https://calc-doc.ru';
$bsOut  = $bsRoot . '/_build/site';
$bsLimit = 0;
$bsConc  = 6;
$bsInsecure = false;

foreach ((isset($argv) ? $argv : array()) as $bsArg) {
    if (strpos($bsArg, '--site=') === 0)        { $bsSite = rtrim(substr($bsArg, 7), '/'); }
    if (strpos($bsArg, '--out=') === 0)         { $bsOut = substr($bsArg, 6); }
    if (strpos($bsArg, '--limit=') === 0)       { $bsLimit = (int)substr($bsArg, 8); }
    if (strpos($bsArg, '--concurrency=') === 0) { $bsConc = max(1, (int)substr($bsArg, 14)); }
    if ($bsArg === '--insecure')                { $bsInsecure = true; }
}

if (!preg_match('~^([a-z]:)?[\\\\/]~i', $bsOut)) { $bsOut = $bsRoot . '/' . ltrim($bsOut, '/'); }

/* Локальный PHP на Windows часто без CA-бандла: берём `_tools/cacert.pem`, иначе — только с --insecure. */
$bsCa = is_file($bsRoot . '/_tools/cacert.pem') ? $bsRoot . '/_tools/cacert.pem' : '';
$bsOpts = array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_USERAGENT      => 'CalcdocStaticBuild/1.0 (+local preview)',
);
if ($bsCa !== '') { $bsOpts[CURLOPT_CAINFO] = $bsCa; }
if ($bsInsecure) {
    $bsOpts[CURLOPT_SSL_VERIFYPEER] = false;
    $bsOpts[CURLOPT_SSL_VERIFYHOST] = 0;
}

/** GET с таймаутом; возвращает [код, тело] или [0, ошибка]. */
function bs_get(string $url, array $opts): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = (string)curl_error($ch);
    curl_close($ch);
    return array($code, $body === false ? $err : (string)$body);
}

/** Адрес → относительный путь файла в снимке. */
function bs_path(string $path): string
{
    $path = '/' . ltrim($path, '/');
    if ($path === '/') { return 'index.html'; }
    if (substr($path, -1) === '/') { return ltrim($path, '/') . 'index.html'; }
    if (preg_match('~\.(html?|xml|txt|json)$~i', $path)) { return ltrim($path, '/'); }
    return ltrim($path, '/') . '/index.html';
}

function bs_mkdir(string $file): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) { mkdir($dir, 0777, true); }
}

/* 1. Список адресов из карт. */
$bsUrls = array();
foreach (array('/sitemap.xml', '/sitemap-units.xml') as $bsMap) {
    list($bsCode, $bsXml) = bs_get($bsSite . $bsMap, $bsOpts);
    if ($bsCode !== 200) { fwrite(STDERR, 'не прочитал ' . $bsMap . ' (код ' . $bsCode . ")\n"); continue; }
    if (preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~u', $bsXml, $bsM)) {
        foreach ($bsM[1] as $bsU) {
            $bsU = html_entity_decode(trim($bsU), ENT_QUOTES, 'UTF-8');
            if (strpos($bsU, $bsSite) === 0) { $bsUrls[$bsU] = true; }
        }
    }
}
$bsUrls = array_keys($bsUrls);
sort($bsUrls);
if ($bsLimit > 0) { $bsUrls = array_slice($bsUrls, 0, $bsLimit); }
if (!$bsUrls) { fwrite(STDERR, "список адресов пуст\n"); exit(1); }

echo 'адресов к сборке: ' . count($bsUrls) . '; папка: ' . $bsOut . "\n";

/* 2. Скачивание пачками (curl_multi). */
$bsOk = 0; $bsFail = array(); $bsBytes = 0; $bsQueue = $bsUrls; $bsStep = 0;
while ($bsQueue) {
    $bsBatch = array_splice($bsQueue, 0, $bsConc);
    $bsMh = curl_multi_init();
    $bsHandles = array();
    foreach ($bsBatch as $bsUrl) {
        $bsCh = curl_init($bsUrl);
        curl_setopt_array($bsCh, $bsOpts);
        curl_multi_add_handle($bsMh, $bsCh);
        $bsHandles[] = array($bsCh, $bsUrl);
    }
    $bsRunning = null;
    do {
        curl_multi_exec($bsMh, $bsRunning);
        if ($bsRunning > 0) { curl_multi_select($bsMh, 1.0); }
    } while ($bsRunning > 0);

    foreach ($bsHandles as $bsPair) {
        list($bsCh, $bsUrl) = $bsPair;
        $bsCode = (int)curl_getinfo($bsCh, CURLINFO_RESPONSE_CODE);
        $bsBody = (string)curl_multi_getcontent($bsCh);
        $bsStep++;
        if ($bsCode === 200 && $bsBody !== '') {
            $bsRel  = bs_path((string)parse_url($bsUrl, PHP_URL_PATH));
            $bsFile = $bsOut . '/' . $bsRel;
            bs_mkdir($bsFile);
            file_put_contents($bsFile, $bsBody);
            $bsOk++;
            $bsBytes += strlen($bsBody);
            if ($bsStep % 25 === 0 || $bsStep === count($bsUrls)) { echo '  … ' . $bsStep . '/' . count($bsUrls) . "\n"; }
        } else {
            $bsFail[] = $bsUrl . ' (код ' . $bsCode . ')';
        }
        curl_multi_remove_handle($bsMh, $bsCh);
        curl_close($bsCh);
    }
    curl_multi_close($bsMh);
}

/* 3. Статические ассеты из корня проекта (только для предпросмотра). */
$bsAssets = array('bundle.css', 'manifest.webmanifest', 'favicon.ico', 'favicon-32x32.png', 'favicon-16x16.png', 'apple-touch-icon.png', 'robots.txt');
$bsCopied = 0;
$bsCopy = static function (string $src, string $dst) use (&$bsCopied): void {
    if (is_file($src)) {
        bs_mkdir($dst);
        if (@copy($src, $dst)) { $bsCopied++; }
    }
};
foreach ($bsAssets as $bsA) { $bsCopy($bsRoot . '/' . $bsA, $bsOut . '/' . $bsA); }
foreach (array('js', 'css', 'img', 'icons', 'fonts') as $bsDir) {
    $bsSrcDir = $bsRoot . '/' . $bsDir;
    if (!is_dir($bsSrcDir)) { continue; }
    $bsIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($bsSrcDir, FilesystemIterator::SKIP_DOTS));
    foreach ($bsIt as $bsF) {
        if (!$bsF->isFile()) { continue; }
        $bsRel = str_replace('\\', '/', substr($bsF->getPathname(), strlen($bsRoot) + 1));
        $bsCopy($bsF->getPathname(), $bsOut . '/' . $bsRel);
    }
}

/* 4. Метаданные сборки. */
$bsMeta = array(
    'built_at'   => date('c'),
    'site'       => $bsSite,
    'pages_ok'   => $bsOk,
    'pages_fail' => count($bsFail),
    'bytes'      => $bsBytes,
    'assets'     => $bsCopied,
    'failed'     => $bsFail,
);
@file_put_contents($bsOut . '/_build-meta.json', json_encode($bsMeta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo 'страниц сохранено: ' . $bsOk . ' из ' . count($bsUrls) . ' (' . $bsBytes . " Б)\n";
echo 'ассетов скопировано: ' . $bsCopied . "\n";
if ($bsFail) {
    echo 'НЕ скачаны (' . count($bsFail) . "):\n  " . implode("\n  ", array_slice($bsFail, 0, 10)) . "\n";
}
echo 'предпросмотр: php -S 127.0.0.1:8099 -t ' . str_replace('\\', '/', $bsOut) . "\n";
exit($bsFail ? 2 : 0);
