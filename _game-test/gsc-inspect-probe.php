<?php
/* _game-test/gsc-inspect-probe.php — проба URL Inspection API (Search Console) напрямую.

   Зачем: трекер партий должен опираться на настоящий ответ Google «страница в индексе?»,
   а не на показы в searchanalytics. Пробник проверяет сам метод на 4 URL:
     главная (точно в индексе), заведомый 404, опубликованная страница units, milligrammy (404).
   Запуск:  php -d extension=pdo_sqlite _game-test/gsc-inspect-probe.php [https://calc-doc.ru/]
   Ключ берётся из content/seo/gsc-key-*.json (локальная копия сервисного аккаунта).
   Ничего не пишет: только читает ключ и печатает ответы API.
*/
declare(strict_types=1);

$site = isset($argv[1]) ? (string)$argv[1] : 'https://calc-doc.ru/';
/* Режим --maps: что сервисный аккаунт видит в GSC (ресурсы + карты сайта) и как они обработаны. */
$mapsOnly = ($site === '--maps');
if ($mapsOnly) { $site = 'https://calc-doc.ru/'; }
$root = dirname(__DIR__);
$files = glob($root . '/content/seo/gsc-key-*.json');
if (!$files || count($files) === 0) {
    fwrite(STDERR, "не найден ключ content/seo/gsc-key-*.json\n");
    exit(1);
}
$key = json_decode((string)file_get_contents($files[0]), true);
if (!is_array($key) || !isset($key['client_email'], $key['private_key'])) {
    fwrite(STDERR, "ключ не читается: " . $files[0] . "\n");
    exit(1);
}
echo "Ключ: " . basename($files[0]) . " / " . $key['client_email'] . "\n";
echo "Свойство (siteUrl): " . $site . "\n\n";

function b64u(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function http(string $url, string $method, array $headers, string $body = ''): array {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 40);
    if ($body !== '') { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
    $res  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($res === false) { $err = curl_error($ch); curl_close($ch); throw new RuntimeException('curl: ' . $err); }
    curl_close($ch);
    return array('code' => $code, 'body' => (string)$res);
}

function token(array $key): string {
    $now = time();
    $header = array('alg' => 'RS256', 'typ' => 'JWT');
    $claims = array(
        'iss'   => (string)$key['client_email'],
        'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    );
    $input = b64u((string)json_encode($header)) . '.' . b64u((string)json_encode($claims));
    $sig = '';
    openssl_sign($input, $sig, (string)$key['private_key'], 'sha256WithRSAEncryption');
    $jwt = $input . '.' . b64u($sig);
    $resp = http('https://oauth2.googleapis.com/token', 'POST',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array('grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt)));
    $data = json_decode($resp['body'], true);
    if (!is_array($data) || !isset($data['access_token'])) {
        throw new RuntimeException('нет access_token: HTTP ' . $resp['code'] . ' ' . substr($resp['body'], 0, 300));
    }
    return (string)$data['access_token'];
}

$tok = token($key);
echo "access_token получен\n\n";

if ($mapsOnly) {
    /* Что видит сервисный аккаунт: ресурсы */ 
    $resp = http('https://searchconsole.googleapis.com/webmasters/v3/sites', 'GET',
        array('Authorization: Bearer ' . $tok));
    $data = json_decode($resp['body'], true);
    $sites = (is_array($data) && isset($data['siteEntry'])) ? $data['siteEntry'] : array();
    echo "Ресурсы, доступные сервисному аккаунту: " . count($sites) . "\n";
    foreach ($sites as $s) {
        echo "  " . (isset($s['siteUrl']) ? $s['siteUrl'] : '?')
            . "  (" . (isset($s['permissionLevel']) ? $s['permissionLevel'] : '?') . ")\n";
    }
    /* Карты сайта каждого ресурса */
    foreach ($sites as $s) {
        $su = (string)$s['siteUrl'];
        $url = 'https://searchconsole.googleapis.com/webmasters/v3/sites/' . rawurlencode($su) . '/sitemaps';
        $r2 = http($url, 'GET', array('Authorization: Bearer ' . $tok));
        $d2 = json_decode($r2['body'], true);
        $maps = (is_array($d2) && isset($d2['sitemap'])) ? $d2['sitemap'] : array();
        echo "\n  Карты ресурса " . $su . " (HTTP " . $r2['code'] . "): " . count($maps) . "\n";
        foreach ($maps as $m) {
            echo "    " . (isset($m['path']) ? $m['path'] : '?') . "\n";
            echo "      тип=" . (isset($m['type']) ? $m['type'] : '—')
                . " последнее скачивание=" . (isset($m['lastDownloaded']) ? $m['lastDownloaded'] : '—') . "\n";
            $er = 0; $wr = 0; $sub = 0;
            if (isset($m['contents']) && is_array($m['contents'])) {
                foreach ($m['contents'] as $c) {
                    $sub += isset($c['submitted']) ? (int)$c['submitted'] : 0;
                    $er  += isset($c['errors']) ? (int)$c['errors'] : 0;
                    $wr  += isset($c['warnings']) ? (int)$c['warnings'] : 0;
                }
            }
            echo "      URL заявлено=" . $sub . " ошибок=" . $er . " предупреждений=" . $wr . "\n";
            if (isset($m['lastSubmitted'])) { echo "      отправлена=" . $m['lastSubmitted'] . "\n"; }
            if (!empty($m['isPending'])) { echo "      статус: в обработке\n"; }
            if (!empty($m['isSitemapsIndex'])) { echo "      это индексная карта\n"; }
        }
    }
    echo "\n";
    exit(0);
}

echo "\n";

$urls = array(
    'главная (точно в индексе)'              => 'https://calc-doc.ru/',
    'заведомый 404'                          => 'https://calc-doc.ru/converters/unit-converter/test-404-xyz/',
    'опубликованная units'                   => 'https://calc-doc.ru/converters/unit-converter/farengeyt-v-celsiy/',
    'milligrammy (на проде 404)'             => 'https://calc-doc.ru/converters/unit-converter/milligrammy-v-grammy/',
);

foreach ($urls as $label => $url) {
    $body = (string)json_encode(array('inspectionUrl' => $url, 'siteUrl' => $site, 'languageCode' => 'ru-RU'));
    $resp = http('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', 'POST',
        array('Authorization: Bearer ' . $tok, 'Content-Type: application/json'), $body);
    echo "── " . $label . "\n   " . $url . "\n   HTTP " . $resp['code'] . "\n";
    $data = json_decode($resp['body'], true);
    if (is_array($data) && isset($data['inspectionResult']['indexStatusResult'])) {
        $st = $data['inspectionResult']['indexStatusResult'];
        echo "   verdict       = " . (isset($st['verdict']) ? $st['verdict'] : '—') . "\n";
        echo "   coverageState = " . (isset($st['coverageState']) ? $st['coverageState'] : '—') . "\n";
        echo "   robotsTxtState= " . (isset($st['robotsTxtState']) ? $st['robotsTxtState'] : '—') . "\n";
        echo "   indexingState = " . (isset($st['indexingState']) ? $st['indexingState'] : '—') . "\n";
        echo "   lastCrawlTime = " . (isset($st['lastCrawlTime']) ? $st['lastCrawlTime'] : '—') . "\n";
    } else {
        echo "   ответ без indexStatusResult: " . substr((string)$resp['body'], 0, 400) . "\n";
    }
    echo "\n";
}
