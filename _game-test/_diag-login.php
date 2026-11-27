<?php
/* _diag-login.php — почему в тесте не проходит вход в панель: печатает форму входа и ответ на POST.
   Запуск: php _game-test\_diag-login.php [порт]           (по умолчанию 8099) */

declare(strict_types=1);

$port = isset($argv[1]) ? (int)$argv[1] : 8099;
$base = 'http://127.0.0.1:' . $port . '/admin-panel-x7k2';

$jar = '';
function http(string $url, ?array $post = null): array
{
    global $jar;
    $head = array();
    if ($post !== null) { $head[] = 'Content-Type: application/x-www-form-urlencoded'; }
    if ($jar !== '') { $head[] = 'Cookie: ' . $jar; }
    $ctx = stream_context_create(array('http' => array(
        'method' => $post === null ? 'GET' : 'POST',
        'header' => implode("\r\n", $head),
        'content' => $post === null ? '' : http_build_query($post),
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30,
    )));
    $body = @file_get_contents($url, false, $ctx);
    $status = 0; $setCookie = '';
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Set-Cookie:') === 0) {
            $setCookie .= ($setCookie !== '' ? ' | ' : '') . trim(substr($line, 11));
            $c = trim(substr($line, 11)); $sp = strpos($c, ';');
            $jar = $sp === false ? $c : substr($c, 0, $sp);
        }
    }
    return array('s' => $status, 'b' => (string)$body, 'cookie' => $setCookie);
}

$r = http($base . '/login.php');
echo "GET $base/login.php → HTTP {$r['s']}, " . strlen($r['b']) . " байт\n";
echo "Set-Cookie: " . ($r['cookie'] === '' ? '(нет)' : $r['cookie']) . "\n";
if (preg_match('#<form[^>]*>.*?</form>#s', $r['b'], $m)) {
    echo "--- форма входа ---\n" . preg_replace('/\s+/', ' ', substr($m[0], 0, 700)) . "\n";
} else {
    echo "!!! формы <form> на странице входа нет — вот начало ответа:\n" . substr($r['b'], 0, 500) . "\n";
}
preg_match_all('/name="([^"]+)"/', $r['b'], $names);
echo "поля формы: " . implode(', ', array_unique($names[1])) . "\n";
$csrf = preg_match('/name="csrf"\s+value="([^"]+)"/', $r['b'], $cm) ? $cm[1] : '';
echo 'csrf найден по шаблону name="csrf" value="…": ' . ($csrf === '' ? 'НЕТ' : 'да (' . substr($csrf, 0, 12) . '…)') . "\n";

if ($csrf !== '') {
    $p = http($base . '/login.php', array('csrf' => $csrf, 'action' => 'login', 'login' => 'x-diag-user', 'password' => 'diag-nope-2026'));
    echo "POST вход (заведомо неверный) → HTTP {$p['s']}\n";
    if (preg_match('#<div class="flash[^"]*">(.*?)</div>#s', $p['b'], $fm)) {
        echo 'сообщение панели: ' . trim(strip_tags($fm[1])) . "\n";
    }
}
