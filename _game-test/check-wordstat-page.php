<?php
/* _game-test/check-wordstat-page.php — живой HTTP-тест раздела «Спрос (Вордстат)».
   Запускается только через _game-test\check-wordstat-page.ps1 (сервер 127.0.0.1:8097).
   Аргумент №1 — путь к отчёту. */
declare(strict_types=1);

const BASE = 'http://127.0.0.1:8097/admin-panel-x7k2';
define('SITE', dirname(__DIR__));

$lines = array(); $ok = 0; $n = 0; $jar = '';
$report = isset($argv[1]) ? (string)$argv[1] : '';
function say(string $s = ''): void { global $lines; $lines[] = $s; echo $s . "\n"; }
function check(string $name, bool $pass, string $extra = ''): void {
    global $ok, $n;
    $n++;
    if ($pass) { $ok++; say(sprintf('  [%02d] OK     %s', $n, $name)); }
    else       { say(sprintf('  [%02d] ПРОВАЛ %s%s', $n, $name, $extra !== '' ? ' → ' . $extra : '')); }
}
function http_raw(string $url, string $method = 'GET', string $ctype = '', string $body = ''): array {
    global $jar;
    $head = array(); if ($ctype !== '') { $head[] = 'Content-Type: ' . $ctype; }
    if ($jar !== '') { $head[] = 'Cookie: ' . $jar; }
    $ctx = stream_context_create(array('http' => array(
        'method' => $method, 'header' => implode("\r\n", $head), 'content' => $body,
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 120,
    )));
    $b = @file_get_contents($url, false, $ctx);
    $status = 0; $loc = '';
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Location:') === 0) { $loc = trim(substr($line, 9)); }
        if (stripos($line, 'Set-Cookie:') === 0) { jar_set(trim(substr($line, 11))); }
    }
    return array('s' => $status, 'l' => $loc, 'b' => (string)$b);
}
function http(string $url, ?array $post = null): array {
    return $post === null ? http_raw($url) : http_raw($url, 'POST', 'application/x-www-form-urlencoded', http_build_query($post));
}
function jar_set(string $setCookie): void {
    global $jar;
    $pair = explode(';', $setCookie, 2);
    if (strpos($pair[0], '=') === false) { return; }
    list($name, $value) = explode('=', $pair[0], 2);
    $keep = array();
    foreach (array_filter(explode(';', $jar)) as $item) {
        $kv = explode('=', trim($item), 2);
        if (trim($kv[0]) !== trim($name)) { $keep[] = trim($item); }
    }
    if (trim($value) !== '') { $keep[] = trim($name) . '=' . trim($value); }
    $jar = implode('; ', $keep);
}
function csrf(string $html): string { return preg_match('/name="csrf"\s+value="([^"]+)"/', $html, $m) ? $m[1] : ''; }
function plain(string $html): string { return (string)preg_replace('/\s+/u', ' ', strip_tags($html)); }
function has(string $html, string $needle): bool { return strpos(plain($html), $needle) !== false; }

/* Вход по install-ключу (как в живых тестах панели). */
$config = (string)@file_get_contents(SITE . '/admin-panel-x7k2/inc/config.php');
$key = preg_match("/INSTALL_KEY\s*=\s*'([^']+)'/", $config, $m) ? $m[1] : '';
@unlink(SITE . '/content/users.json');
$r = http(BASE . '/login.php');
check('login.php открылся (200)', $r['s'] === 200, 'код ' . $r['s']);

/* A. Ссылка на страницу панели в ПОДПАПКЕ сохраняет путь в next (после входа откроется верно). */
$j0 = $jar; $jar = '';
$sub = http(BASE . '/seo/wordstat.php');
$jar = $j0;
check('A: next сохраняет подпапку (seo/wordstat.php)', strpos((string)$sub['l'], 'next=seo%2Fwordstat.php') !== false, 'Location=' . (string)$sub['l']);
$r = http(BASE . '/login.php', array('csrf' => csrf($r['b']), 'action' => 'install', 'install_key' => $key,
    'login' => 'wsadmin', 'name' => 'Тест Вордстат', 'password' => 'WsAdmin123', 'password2' => 'WsAdmin123'));
check('вход по install-ключу (302)', $r['s'] === 302, 'код ' . $r['s']);

/* Страница и меню. */
$page = http(BASE . '/seo/wordstat.php');
check('seo/wordstat.php открылся (200)', $page['s'] === 200, 'код ' . $page['s']);
check('зона перетаскивания есть', has($page['b'], 'Перетащите файлы сюда'));
check('поле «Метка кластера» есть', has($page['b'], 'Метка кластера'));
check('вкладки есть', has($page['b'], 'Выгрузки') && has($page['b'], 'Покрытие') && has($page['b'], 'Экспорт'));
check('пункт меню «Спрос (Вордстат)» есть', has($page['b'], 'Спрос (Вордстат)'));

/* Загрузка двух реальных образцов (multipart). */
$dir = SITE . '/shots/wordstat-samples';
$samples = is_dir($dir) ? glob($dir . '/*.csv') : array();
$b = '----ws' . bin2hex(random_bytes(8));
$body = "--$b\r\nContent-Disposition: form-data; name=\"csrf\"\r\n\r\n" . csrf($page['b']) . "\r\n"
      . "--$b\r\nContent-Disposition: form-data; name=\"op\"\r\n\r\nupload\r\n"
      . "--$b\r\nContent-Disposition: form-data; name=\"cluster\"\r\n\r\n\r\n";
foreach ($samples as $f) {
    $body .= "--$b\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"" . basename($f) . "\"\r\nContent-Type: text/csv\r\n\r\n"
           . (string)file_get_contents($f) . "\r\n";
}
$body .= "--$b--\r\n";
$up = http_raw(BASE . '/seo/wordstat.php', 'POST', 'multipart/form-data; boundary=' . $b, $body);
check('загрузка принята (302)', $up['s'] === 302, 'код ' . $up['s']);
$loads = http(BASE . '/seo/wordstat.php?tab=loads');
check('флеш «Принято файлов: ' . count($samples) . '»', has($loads['b'], 'Принято файлов: ' . count($samples)));
check('в «Выгрузках» видны имена файлов', has($loads['b'], 'wordstat_top_queries'));

/* Кластер и покрытие. */
$cl = http(BASE . '/seo/wordstat.php?tab=cluster&cluster=' . rawurlencode('пеня по ставке ЦБ'));
check('кластер: фраза «пени по ставке цб» видна', has($cl['b'], 'пени по ставке цб'));
$cov = http(BASE . '/seo/wordstat.php?tab=coverage&cluster=' . rawurlencode('пеня по ставке ЦБ'));
check('покрытие: есть бейдж «есть страница»', has($cov['b'], 'есть страница'));
check('покрытие: ведёт на страницу пеней', strpos($cov['b'], '/calculators/finance/penalty/') !== false);

/* Экспорт CSV. */
$exp = http(BASE . '/seo/wordstat.php?op=export&cluster=' . rawurlencode('пеня по ставке ЦБ'));
check('экспорт CSV: шапка', strpos($exp['b'], 'фраза;показы;покрытие;страница') !== false);

/* Регресс: соседние разделы панели открываются (общий chrome ui.php с новым пунктом меню). */
foreach (array('seo/index.php' => 'GSC-дашборд', 'seo-center.php' => 'SEO-центр (Quick Wins)', 'links.php' => 'Перелинковка (сироты)') as $path => $label) {
    $pg = http(BASE . '/' . $path);
    check('регресс: ' . $label . ' открывается (200)', $pg['s'] === 200, 'код ' . $pg['s']);
}

say();
say('Итог: проверок ' . $n . ', OK ' . $ok . ', провалов ' . ($n - $ok));
if ($report !== '') { @file_put_contents($report, implode("\r\n", $lines) . "\r\n"); }
exit($ok === $n ? 0 : 1);
