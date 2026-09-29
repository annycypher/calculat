<?php
/* panel-session-cookie.php — cookie сессии панели для браузерных проверок (скриншоты, DOM).

   Что делает: по install-ключу из `inc/config.php` создаёт временного администратора — тем же
   путём, что и живые тесты панели (`action=install` на login.php) — и печатает в stdout cookie
   сессии в виде «имя=значение; имя2=значение2». Локальный PHP-сервер должен быть уже поднят.

   Живые данные панели НЕ восстанавливает: это делает вызывающий скрипт
   `_game-test\shot-panel-cron.ps1` (он держит копию данных до прогона и возвращает после).

   Аргумент №1 — базовый адрес панели (по умолчанию http://127.0.0.1:8098/admin-panel-x7k2).
   Код возврата: 0 — cookie получена, 1 — не удалось (причина печатается в stderr).
*/

declare(strict_types=1);

$site = dirname(__DIR__);
$base = isset($argv[1]) ? rtrim((string)$argv[1], '/') : 'http://127.0.0.1:8098/admin-panel-x7k2';
$jar  = array();

/** Один HTTP-запрос с накоплением cookie. Редиректы не разворачиваем — их и проверяем. */
function fetch(string $url, ?array $post = null): array {
    global $jar;
    $head = array('Content-Type: application/x-www-form-urlencoded');
    if (count($jar) > 0) {
        $pairs = array();
        foreach ($jar as $n => $v) { $pairs[] = $n . '=' . $v; }
        $head[] = 'Cookie: ' . implode('; ', $pairs);
    }
    $ctx = stream_context_create(array('http' => array(
        'method'          => $post === null ? 'GET' : 'POST',
        'header'          => implode("\r\n", $head),
        'content'         => $post === null ? '' : http_build_query($post),
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 30,
    )));
    $body   = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Set-Cookie:') === 0) {
            $pair = explode(';', trim(substr($line, 11)), 2);
            if (strpos($pair[0], '=') === false) { continue; }
            list($n, $v) = explode('=', $pair[0], 2);
            $n = trim($n); $v = trim($v);
            if ($v === '') { unset($jar[$n]); } else { $jar[$n] = $v; }
        }
    }
    return array('s' => $status, 'b' => (string)$body);
}

$config = (string)@file_get_contents($site . '/admin-panel-x7k2/inc/config.php');
$key = preg_match("/INSTALL_KEY\s*=\s*'([^']+)'/", $config, $m) ? $m[1] : '';
if ($key === '') { fwrite(STDERR, "install-ключ не найден в admin-panel-x7k2/inc/config.php\n"); exit(1); }

/* Первый вход в панель возможен только когда администратора ещё нет — как в живых тестах. */
@unlink($site . '/content/users.json');

$r = fetch($base . '/login.php');
if ($r['s'] !== 200) { fwrite(STDERR, 'login.php не открылся, код ' . $r['s'] . "\n"); exit(1); }
$csrf = preg_match('/name="csrf" value="([^"]+)"/', $r['b'], $c) ? $c[1] : '';
$r = fetch($base . '/login.php', array(
    'csrf' => $csrf, 'action' => 'install', 'install_key' => $key,
    'login' => 'shotadmin', 'name' => 'Скриншот панели',
    'password' => 'ShotAdmin123', 'password2' => 'ShotAdmin123',
));
if ($r['s'] !== 302) { fwrite(STDERR, 'вход по install-ключу не удался, код ' . $r['s'] . "\n"); exit(1); }
if (count($jar) === 0) { fwrite(STDERR, "сервер не выдал cookie сессии\n"); exit(1); }

$out = array();
foreach ($jar as $n => $v) { $out[] = $n . '=' . $v; }
echo implode('; ', $out);
exit(0);
