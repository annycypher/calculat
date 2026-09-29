<?php
/* check-seo-cron-line.php — проверки блока «Cron-строка для планировщика sweb»: страница настройки
   seo/setup.php + карточка того же блока на GSC-дашборде seo/index.php + пункт меню «Настройка GSC».

   Запускается только через _game-test\check-seo-cron-line.ps1: тот поднимает локальный сервер
   `php -S 127.0.0.1:8097` на корень сайта, а после прогона возвращает живые данные как было.
   Дашборд seo/index.php читается только на просмотр: пишет он лишь в content/seo/gsc.sqlite,
   а этот файл под охраной (см. ps1).

   Чек-лист: заголовок блока и его место на странице, readonly-textarea с готовой строкой вида
   curl -s 'https://calc-doc.ru/<панель>/seo/cron-gsc.php?token=<40 hex>' >/dev/null 2>&1,
   совпадение токена с настройкой cron_token (и что открытие страницы токен не перевыпускает),
   кнопка «Скопировать строку» + обработчик копирования, cron-gsc.php: верный токен принят, неверный → 404.
   Аргумент №1 — путь к файлу отчёта.
*/

declare(strict_types=1);

const BASE = 'http://127.0.0.1:8097/admin-panel-x7k2';
const PANEL_SLUG_OK = '(?:admin-panel-x7k2|_sysudh2xsye)';   // локально папка одна, на проде — другая
define('SITE',  dirname(__DIR__));
define('PANEL', SITE . '/admin-panel-x7k2');

$lines = array(); $ok = 0; $fail = 0; $n = 0; $jar = '';
$report = isset($argv[1]) ? (string)$argv[1] : '';

function say(string $s = ''): void { global $lines; $lines[] = $s; echo $s . "\n"; }

function check(string $name, bool $pass, string $extra = ''): void {
    global $ok, $fail, $n;
    $n++;
    if ($pass) { $ok++;  say(sprintf('  [%02d] OK     %s', $n, $name)); }
    else       { $fail++; say(sprintf('  [%02d] ПРОВАЛ %s%s', $n, $name, $extra !== '' ? ' → ' . $extra : '')); }
}

/** Один HTTP-запрос. Редиректы не разворачиваем — их и проверяем. */
function http(string $url, ?array $post = null): array {
    global $jar;
    $head = array('Content-Type: application/x-www-form-urlencoded');
    if ($jar !== '') { $head[] = 'Cookie: ' . $jar; }
    $ctx = stream_context_create(array('http' => array(
        'method'          => $post === null ? 'GET' : 'POST',
        'header'          => implode("\r\n", $head),
        'content'         => $post === null ? '' : http_build_query($post),
        'ignore_errors'   => true,
        'follow_location' => 0,
        'timeout'         => 30,
    )));
    $body   = @file_get_contents($url, false, $ctx);
    $status = 0; $loc = '';
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Location:') === 0)   { $loc = trim(substr($line, 9)); }
        if (stripos($line, 'Set-Cookie:') === 0) { jar_set(trim(substr($line, 11))); }
    }
    return array('s' => $status, 'l' => $loc, 'b' => (string)$body);
}

/** Обновляем cookie посетителя (пустое значение = сервер удалил cookie). */
function jar_set(string $setCookie): void {
    global $jar;
    $pair = explode(';', $setCookie, 2);
    if (strpos($pair[0], '=') === false) { return; }
    list($name, $value) = explode('=', $pair[0], 2);
    $name = trim($name); $value = trim($value);
    $keep = array();
    foreach (array_filter(explode(';', $jar)) as $item) {
        $kv = explode('=', trim($item), 2);
        if (trim($kv[0]) !== $name) { $keep[] = trim($item); }
    }
    if ($value !== '') { $keep[] = $name . '=' . $value; }
    $jar = implode('; ', $keep);
}

function reset_jar(): void { global $jar; $jar = ''; }
function csrf(string $html): string { return preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? $m[1] : ''; }
function plain(string $html): string { return (string)preg_replace('/\s+/u', ' ', strip_tags($html)); }
function has(string $html, string $needle): bool { return strpos(plain($html), $needle) !== false; }

/** Текущее значение настройки cron_token в SQLite-хранилище модуля (content/seo/gsc.sqlite). */
function seo_token(): string {
    $file = SITE . '/content/seo/gsc.sqlite';
    if (!is_file($file)) { return ''; }
    try {
        $pdo = new PDO('sqlite:' . $file, null, null, array(PDO::ATTR_TIMEOUT => 5));
        $st  = $pdo->query("SELECT param_value FROM seo_settings WHERE param_name = 'cron_token'");
        return $st ? (string)$st->fetchColumn() : '';
    } catch (Exception $e) { return ''; }
}

say('Тест блока «Cron-строка для планировщика sweb» — страница seo/setup.php');
say('Дата: ' . date('d.m.Y H:i') . '   Адрес: ' . BASE);
say('');
say('0. Подготовка: временный администратор по install-ключу');
$config = (string)file_get_contents(PANEL . '/inc/config.php');
$KEY = preg_match("/INSTALL_KEY\s*=\s*'([^']+)'/", $config, $m) ? $m[1] : '';
@unlink(SITE . '/content/users.json');
reset_jar();
$r = http(BASE . '/login.php');
check('login.php отвечает 200', $r['s'] === 200, 'код ' . $r['s']);
$form = array('csrf' => csrf($r['b']), 'action' => 'install', 'install_key' => $KEY,
              'login' => 'croncheck', 'name' => 'Проверка cron',
              'password' => 'CronCheck123', 'password2' => 'CronCheck123');
$r = http(BASE . '/login.php', $form);
check('временный админ создан, панель пустила (302 → dashboard.php)',
      $r['s'] === 302 && strpos((string)$r['l'], 'dashboard.php') !== false, 'код ' . $r['s'] . ' → ' . $r['l']);

say('');
say('1. Страница seo/setup.php');
$tokenBefore = seo_token();
$r = http(BASE . '/seo/setup.php');
check('seo/setup.php отвечает 200 (без фаталов)',
      $r['s'] === 200 && strpos($r['b'], 'Fatal error') === false, 'код ' . $r['s']);
$page = $r['b'];
$tokenAfter = seo_token();

say('');
say('2. Блок «Cron-строка для планировщика sweb»');
check('заголовок «Cron-строка для планировщика sweb» есть на странице', has($page, 'Cron-строка для планировщика sweb'));
check('старого заголовка «Cron: автосбор за последние 3 дня» больше нет', !has($page, 'Cron: автосбор за последние 3 дня'));
$posBlock = strpos($page, "id='cron-sweb'");
$posIntro = strpos($page, 'Как подключить (1 раз');
check('блок виден сразу — стоит выше карточки «Как подключить»',
      $posBlock !== false && $posIntro !== false && $posBlock < $posIntro);

$got = preg_match("#<textarea id='cron-gsc-cmd'[^>]*readonly[^>]*>(.*?)</textarea>#s", $page, $m) === 1;
check('готовая строка лежит в readonly-textarea (id=cron-gsc-cmd)', $got);
$cmd = $got ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : '';
say('      строка: ' . $cmd);

$rx = "#^curl -s 'https://calc-doc\.ru/" . PANEL_SLUG_OK . "/seo/cron-gsc\.php\?token=([0-9a-f]{40})' >/dev/null 2>&1$#";
$matched = preg_match($rx, $cmd, $mm) === 1;
check('строка — команда curl с токеном и гашением вывода (>/dev/null 2>&1)', $matched, 'получено: ' . $cmd);
$tokenInLine = isset($mm[1]) ? (string)$mm[1] : '';
check('в строке 40 hex-символов токена', $tokenInLine !== '');
check('хост в строке — рабочий домен calc-doc.ru (не адрес предпросмотра)',
      strpos($cmd, "'https://calc-doc.ru/") !== false && strpos($cmd, '127.0.0.1') === false);
check('токен в строке совпадает с настройкой cron_token модуля',
      $tokenInLine !== '' && $tokenInLine === $tokenAfter,
      'в строке ' . substr($tokenInLine, 0, 8) . '…, в настройке ' . substr($tokenAfter, 0, 8) . '…');
check('открытие страницы токен не перевыпускает', $tokenBefore === '' || $tokenBefore === $tokenAfter);
check('под строкой виден сам токен (подпись «из настроек модуля»)',
      preg_match('#Токен \(текущий, из настроек модуля\): <code[^>]*>([0-9a-f]{40})</code>#u', $page, $mt) === 1
      && $mt[1] === $tokenInLine);
check('кнопка «Скопировать строку» с data-for=cron-gsc-cmd',
      preg_match("#<button class='btn primary copy-btn' type='button' data-for='cron-gsc-cmd'>Скопировать строку</button>#u", $page) === 1);
check('обработчик копирования на месте (navigator.clipboard + запасной execCommand)',
      strpos($page, 'navigator.clipboard') !== false && strpos($page, "execCommand('copy')") !== false
      && strpos($page, 'Скопировано') !== false);
check('кнопка перевыпуска токена осталась, с предупреждением',
      strpos($page, '>Перевыпустить токен</button>') !== false
      && strpos($page, 'Строку в планировщике придётся заменить') !== false);

say('');
say('3. То же на GSC-дашборде (seo/index.php): карточка и пункт меню');
$r = http(BASE . '/seo/index.php');
check('seo/index.php отвечает 200 (без фаталов)',
      $r['s'] === 200 && strpos($r['b'], 'Fatal error') === false, 'код ' . $r['s']);
$dash = $r['b'];
check('на дашборде есть карточка id=cron-sweb с тем же заголовком',
      strpos($dash, "id='cron-sweb'") !== false && has($dash, 'Cron-строка для планировщика sweb'));
$gotD = preg_match("#<textarea id='cron-gsc-cmd'[^>]*readonly[^>]*>(.*?)</textarea>#s", $dash, $md) === 1;
$cmdD = $gotD ? trim(html_entity_decode($md[1], ENT_QUOTES, 'UTF-8')) : '';
say('      строка с дашборда: ' . $cmdD);
check('строка на дашборде — та же, что на странице настройки', $gotD && $cmdD === $cmd, 'дашборд: ' . $cmdD);
check('на дашборде есть кнопка «Скопировать строку» и обработчик копирования',
      preg_match("#<button class='btn primary copy-btn' type='button' data-for='cron-gsc-cmd'>Скопировать строку</button>#u", $dash) === 1
      && strpos($dash, 'navigator.clipboard') !== false && strpos($dash, 'Скопировано') !== false);
check('с дашборда есть ссылка на инструкцию: seo/setup.php#cron-sweb',
      strpos($dash, 'seo/setup.php#cron-sweb') !== false);
check('в меню панели появился пункт «Настройка GSC» → seo/setup.php',
      preg_match('#<a class="nav-item[^"]*" href="[^"]*/seo/setup\.php"[^>]*>[^<]*<span[^>]*>[^<]*</span>Настройка GSC</a>#u', $dash) === 1);
check('на самой странице настройки пункт меню подсвечен активным',
      preg_match('#<a class="nav-item active" href="[^"]*/seo/setup\.php"#u', $page) === 1);

say('');
say('4. Тот же токен действительно открывает cron-gsc.php');
reset_jar();
$r = http('http://127.0.0.1:8097/admin-panel-x7k2/seo/cron-gsc.php?token=' . $tokenInLine);
say('      HTTP ' . $r['s'] . ', ответ: ' . substr($r['b'], 0, 200));
$json = json_decode($r['b'], true);
check('с верным токеном скрипт отвечает 200 и валидным JSON', $r['s'] === 200 && is_array($json), 'код ' . $r['s']);
check('в ответе есть поле ok', is_array($json) && array_key_exists('ok', $json));
$r = http('http://127.0.0.1:8097/admin-panel-x7k2/seo/cron-gsc.php?token=deadbeefdeadbeef');
check('с неверным токеном скрипт отдаёт 404 с пустым телом', $r['s'] === 404 && trim($r['b']) === '', 'код ' . $r['s']);

say('');
if ($fail > 0) { say('ИТОГ: провалов ' . $fail . ' из ' . $n); }
else { say('ИТОГ: все проверки прошли (' . $n . ' из ' . $n . ')'); }

if ($report !== '') {
    $head = 'check-seo-cron-line  —  ' . date('d.m.Y H:i') . '  (сервер ' . BASE . ')';
    @file_put_contents($report, $head . "\r\n\r\n" . implode("\r\n", $lines) . "\r\n");
}
exit($fail > 0 ? 1 : 0);
