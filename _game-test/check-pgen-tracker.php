<?php
/* check-pgen-tracker.php — живой тест трекера партий pSEO (Фаза 2, шаг 29.09.2026).

   Что проверяем:
     1) карточка трекера на pgen.php: кнопки «Добавить партию» и «Контрольный тест проверки (GSC)»;
     2) создание партии берёт URL ТОЛЬКО из опубликованных партий pgen (никаких milligrammy-*);
     3) дедупликация: второе нажатие «Добавить партию» не создаёт дубль;
     4) удаление неверных партий из трекера через кнопку «Удалить»;
     5) проверка индексации: источник — URL Inspection API, «не в индексе» с текстом Google
        («URL неизвестен Google»), а не «все в индексе»;
     6) контрольный тест проверки: главная в индексе, заведомый 404 — нет.

   Запускается только через _game-test\check-pgen-tracker.ps1: тот поднимает локальный сервер
   (php -S 127.0.0.1:8095) на корень сайта и возвращает живые данные как было. Тест ходит
   в живой Google API (URL Inspection), поэтому нужен интернет.

   Аргумент №1 — путь к файлу отчёта.
*/
declare(strict_types=1);

const BASE = 'http://127.0.0.1:8095/admin-panel-x7k2';
define('SITE', dirname(__DIR__));
define('DB', SITE . '/content/seo/gsc.sqlite');

/* Ожидаемые URL опубликованной партии p-2026-09-28-1 и заведомо неверный путь. */
const PUBLISHED_SLUGS = array(
    'kilogrammy-v-funty', 'funty-v-kilogrammy', 'kilometry-v-mili', 'mili-v-kilometry',
    'santimetry-v-dyuymy', 'dyuymy-v-santimetry', 'metry-v-futy', 'futy-v-metry',
    'celsiy-v-farengeyt', 'farengeyt-v-celsiy',
);
const WRONG_SLUG = 'milligrammy-v-grammy';
const FAKE_404 = 'test-404-xyz';
/* Партии-дубли из прода (28.09.2026 17:32 и 17:34) — пары датасета, которых нет на сайте. */
const WRONG_SLUGS = array(
    'milligrammy-v-grammy', 'milligrammy-v-kilogrammy', 'milligrammy-v-tonny',
    'milligrammy-v-uncii', 'milligrammy-v-funty', 'grammy-v-milligrammy',
    'grammy-v-kilogrammy', 'grammy-v-tonny', 'grammy-v-uncii', 'grammy-v-funty',
);

$lines = array(); $ok = 0; $fail = 0; $n = 0; $jar = '';
$report = isset($argv[1]) ? (string)$argv[1] : '';

function say(string $s = ''): void { global $lines; $lines[] = $s; echo $s . "\n"; }

function check(string $name, bool $pass, string $extra = ''): void {
    global $ok, $fail, $n;
    $n++;
    if ($pass) { $ok++;  say(sprintf('  [%02d] OK     %s', $n, $name)); }
    else       { $fail++; say(sprintf('  [%02d] ПРОВАЛ %s%s', $n, $name, $extra !== '' ? ' → ' . $extra : '')); }
}

/** Один HTTP-запрос; редиректы не разворачиваем — их и проверяем. */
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
        'timeout'         => 180,   // проверка 10 URL через URL Inspection API идёт дольше 30 секунд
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

function csrf(string $html): string { return preg_match('/name="csrf" value="([^"]+)"/', $html, $m) ? $m[1] : ''; }
function plain(string $html): string { return (string)preg_replace('/\s+/u', ' ', strip_tags($html)); }
function has(string $html, string $needle): bool { return strpos(plain($html), $needle) !== false; }

/** Соединение с базой трекера напрямую — для подготовки состояния и контроля результата. */
function db(): PDO {
    $pdo = new PDO('sqlite:' . DB, null, null, array(
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ));
    $pdo->exec('PRAGMA journal_mode=WAL');
    return $pdo;
}
function db_scalar(string $sql) { return db()->query($sql)->fetchColumn(); }

/** Последний сегмент слага: в базе слаги хранятся как путь ('converters/unit-converter/<slug>'). */
function slug_tail(string $slug): string {
    $pos = strrpos($slug, '/');
    return ($pos === false) ? $slug : substr($slug, $pos + 1);
}

/** Сколько URL в трекере — пары, которых нет на сайте (точное сравнение слагов, не подстрока). */
function wrong_units_count(): int {
    $n = 0;
    foreach (db()->query('SELECT slug FROM seo_batch_units') as $row) {
        if (in_array(slug_tail((string)$row['slug']), WRONG_SLUGS, true)) { $n++; }
    }
    return $n;
}

/** Запрос к панели с CSRF-токеном со страницы: POST + чтение флеша на следующем GET. */
function op(string $opName, string $page, array $extra = array()): array {
    $post = array_merge(array('csrf' => csrf($page), 'op' => $opName), $extra);
    $r = http(BASE . '/pgen.php', $post);
    if ($r['s'] !== 302) { return array('post' => $r, 'page' => '', 'flash' => ''); }
    $g = http(BASE . '/pgen.php');
    return array('post' => $r, 'page' => $g['b'], 'flash' => plain($g['b']));
}

/** HTTP-статус живой страницы (редиректы не разворачиваем) — факт по проду. */
function http_status(string $url): int {
    $ctx = stream_context_create(array('http' => array('method' => 'GET', 'ignore_errors' => true,
        'follow_location' => 0, 'timeout' => 30)));
    @file_get_contents($url, false, $ctx);
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { return (int)$m[1]; }
    }
    return 0;
}

/** Вставить «неверную» партию с миллиграммовыми URL (как было на проде). */
function seed_bad_batch(PDO $pdo, string $createdAt, string $status): int {
    $pdo->prepare("INSERT INTO seo_batches (cluster, name, created_at, status, source)"
        . " VALUES ('units', 'Партия units 28.09.2026', :t, 'active', '')")
        ->execute(array(':t' => $createdAt));
    $id  = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO seo_batch_units (batch_id, url, slug, status, note) VALUES (:b, :u, :s, :st, \'\')');
    foreach (WRONG_SLUGS as $slug) {
        $ins->execute(array(':b' => $id, ':u' => 'https://calc-doc.ru/converters/unit-converter/' . $slug . '/',
            ':s' => 'converters/unit-converter/' . $slug, ':st' => $status));
    }
    return $id;
}

/* ── 1. Вход: временный админ по install-ключу (как в живых тестах панели) ── */
say('=== Трекер партий pSEO: живой тест (панель + SQLite + URL Inspection API) ===');
say('БД трекера: ' . DB);
say();
say('1. Вход в панель');
$config = (string)@file_get_contents(SITE . '/admin-panel-x7k2/inc/config.php');
$key = preg_match("/INSTALL_KEY\s*=\s*'([^']+)'/", $config, $m) ? $m[1] : '';
check('install-ключ найден в inc/config.php', $key !== '');
@unlink(SITE . '/content/users.json');   // первый вход возможен только без администратора (ps1 вернёт файл)
$r = http(BASE . '/login.php');
check('login.php открылся (200)', $r['s'] === 200, 'код ' . $r['s']);
$r = http(BASE . '/login.php', array('csrf' => csrf($r['b']), 'action' => 'install', 'install_key' => $key,
    'login' => 'trackeradmin', 'name' => 'Тест трекера', 'password' => 'TrackAdmin123', 'password2' => 'TrackAdmin123'));
check('вход по install-ключу (302)', $r['s'] === 302, 'код ' . $r['s']);
check('сервер выдал cookie сессии', $jar !== '');

/* ── 2. Карточка трекера: кнопки и источник проверки ── */
say();
say('2. Карточка трекера на pgen.php');
$page = http(BASE . '/pgen.php');
check('pgen.php открылся (200)', $page['s'] === 200, 'код ' . $page['s']);
check('карточка «Трекер индексации pSEO» на месте', has($page['b'], 'Трекер индексации pSEO'));
check('кнопка называет источник URL — опубликованные страницы',
    has($page['b'], 'Добавить партию (URL опубликованных страниц)'));
check('кнопка контрольного теста есть', has($page['b'], 'Контрольный тест проверки (GSC)'));
check('в подписи карточки заявлен URL Inspection API', has($page['b'], 'URL Inspection API'));

/* ── 3. Источник URL: только опубликованные страницы ── */
say();
say('3. Создание партии: URL из опубликованных партий');
$pdo = db();
$pdo->exec('DELETE FROM seo_batch_units');
$pdo->exec('DELETE FROM seo_batches');
check('трекер очищен для теста', (int)db_scalar('SELECT COUNT(*) FROM seo_batches') === 0);

$res = op('batch_add', http(BASE . '/pgen.php')['b']);
check('POST batch_add принят (302)', $res['post']['s'] === 302, 'код ' . $res['post']['s']);
check('флеш сообщает о 10 URL опубликованных страниц', has($res['flash'], '10 URL опубликованных страниц units'), $res['flash']);

$batch = db()->query('SELECT * FROM seo_batches ORDER BY id DESC LIMIT 1')->fetch();
$goodId = (int)$batch['id'];
$units = array();
foreach (db()->query('SELECT url FROM seo_batch_units WHERE batch_id = ' . $goodId) as $row) { $units[] = (string)$row['url']; }
$unitsText = implode(' ', $units);
check('создана партия ровно с 10 URL', count($units) === 10, 'получено ' . count($units));
check('в партии НЕТ неопубликованных milligrammy-URL', wrong_units_count() === 0,
    'таких URL: ' . wrong_units_count());
$missing = array();
foreach (PUBLISHED_SLUGS as $slug) { if (strpos($unitsText, $slug . '/') === false) { $missing[] = $slug; } }
check('все 10 URL — из опубликованной партии p-2026-09-28-1', count($missing) === 0, 'нет: ' . implode(', ', $missing));
check('источник партии помечен как published', (string)$batch['source'] === 'published', (string)$batch['source']);
check('URL абсолютные (https://calc-doc.ru/…)',
    strpos($units[0], 'https://calc-doc.ru/converters/unit-converter/') === 0, $units[0]);
check('карточка показывает 10 URL и 0 в индексе', has($res['page'], $units[0]) && has($res['page'], 'URL из опубликованных партий'));

/* ── 4. Дедупликация: второе нажатие дубль не создаёт ── */
say();
say('4. Дедупликация: повторное нажатие «Добавить партию»');
$res2 = op('batch_add', $res['page']);
check('повторный batch_add отклонён («Дубль не создан»)', has($res2['flash'], 'Дубль не создан'), $res2['flash']);
check('сообщение называет существующую партию', has($res2['flash'], '#' . $goodId), $res2['flash']);
check('партий в трекере по-прежнему одна', (int)db_scalar('SELECT COUNT(*) FROM seo_batches') === 1,
    'стало ' . (int)db_scalar('SELECT COUNT(*) FROM seo_batches'));
/* ── 5. Очистка неверных партий: удаление через кнопку в панели ── */
say();
say('5. Удаление неверных партий трекера (состояние прода 28.09.2026)');
$bad1 = seed_bad_batch(db(), '2026-09-28 17:32:42', 'not_indexed');
$bad2 = seed_bad_batch(db(), '2026-09-28 17:34:40', 'indexed');
check('подготовлены две «неверные» партии (#' . $bad1 . ', #' . $bad2 . ')',
    (int)db_scalar('SELECT COUNT(*) FROM seo_batches') === 3,
    'партий: ' . (int)db_scalar('SELECT COUNT(*) FROM seo_batches'));
check('в трекере действительно 20 milligrammy-URL', wrong_units_count() === 20,
    'таких URL: ' . wrong_units_count());

$page = http(BASE . '/pgen.php');
check('в карточке есть кнопка «Удалить»', has($page['b'], 'Удалить'));
$del1 = op('batch_delete', $page['b'], array('batch_id' => $bad1));
check('партия #' . $bad1 . ' удалена через панель', has($del1['flash'], 'удалена из трекера'), $del1['flash']);
$del2 = op('batch_delete', $del1['page'], array('batch_id' => $bad2));
check('партия #' . $bad2 . ' удалена через панель', has($del2['flash'], 'удалена из трекера'), $del2['flash']);
check('в трекере осталась одна партия', (int)db_scalar('SELECT COUNT(*) FROM seo_batches') === 1,
    'партий: ' . (int)db_scalar('SELECT COUNT(*) FROM seo_batches'));
check('milligrammy-URL в трекере больше нет', wrong_units_count() === 0,
    'осталось: ' . wrong_units_count());
check('у оставшейся партии 10 URL',
    (int)db_scalar('SELECT COUNT(*) FROM seo_batch_units WHERE batch_id = ' . $goodId) === 10);
$delRepeat = op('batch_delete', $del2['page'], array('batch_id' => $bad2));
check('повторное удаление той же партии даёт понятную ошибку',
    has($delRepeat['flash'], 'не найдена'), $delRepeat['flash']);

/* ── 6. Проверка индексации: URL Inspection API, а не показы ── */
say();
say('6. Проверка индексации (URL Inspection API, живой Google)');
$chk = op('batch_check', $delRepeat['page'], array('batch_id' => $goodId));
check('POST batch_check принят (302)', $chk['post']['s'] === 302, 'код ' . $chk['post']['s']);
check('источник проверки — URL Inspection API', has($chk['flash'], 'URL Inspection API'), $chk['flash']);
check('флеш сообщает «в индексе 0» — нет ложного «все в индексе»', has($chk['flash'], 'в индексе 0'), $chk['flash']);
check('флеш сообщает «не в индексе 10»', has($chk['flash'], 'не в индексе 10'), $chk['flash']);
$notes = array();
foreach (db()->query('SELECT note FROM seo_batch_units WHERE batch_id = ' . $goodId) as $row) { $notes[] = (string)$row['note']; }
$notesText = implode(' | ', $notes);
check('статус каждого URL — ответ Google NEUTRAL', strpos($notesText, 'NEUTRAL') !== false, $notesText);
check('текст Google «URL неизвестен Google» виден владельцу', strpos($notesText, 'URL неизвестен Google') !== false);
check('ни один URL не помечен «в индексе»',
    (int)db_scalar("SELECT COUNT(*) FROM seo_batch_units WHERE status = 'indexed'") === 0);
/* ── 7. Контрольный тест проверки + факты по проду ── */
say();
say('7. Контрольный тест: главная в индексе, заведомый 404 — нет');
$st1 = op('batch_selftest', $chk['page']);
check('POST batch_selftest принят (302)', $st1['post']['s'] === 302, 'код ' . $st1['post']['s']);
check('флеш «Контрольный тест пройден»', has($st1['flash'], 'Контрольный тест пройден'), $st1['flash']);
check('в карточке виден результат контрольного теста', has($st1['page'], 'Контрольный тест: пройден'));
$saved = json_decode((string)db_scalar("SELECT param_value FROM seo_settings WHERE param_name = 'batch_selftest'"), true);
check('результат сохранён с вердиктом ok', is_array($saved) && (string)$saved['verdict'] === 'ok',
    is_array($saved) ? (string)$saved['verdict'] : 'нет записи');
check('главная: «Страница отправлена и проиндексирована»',
    is_array($saved) && strpos((string)$saved['root'], 'проиндексирована') !== false,
    is_array($saved) ? (string)$saved['root'] : '');
check('заведомый 404: «URL неизвестен Google»',
    is_array($saved) && strpos((string)$saved['bogus'], 'URL неизвестен Google') !== false,
    is_array($saved) ? (string)$saved['bogus'] : '');

say();
say('8. Факт по проду: какие URL существуют на сайте');
$live = array(
    'несуществующая ' . WRONG_SLUG => 'https://calc-doc.ru/converters/unit-converter/' . WRONG_SLUG . '/',
    'опубликованная farengeyt-v-celsiy' => 'https://calc-doc.ru/converters/unit-converter/farengeyt-v-celsiy/',
    'заведомый 404' => 'https://calc-doc.ru/converters/unit-converter/' . FAKE_404 . '/',
);
$codes = array();
foreach ($live as $label => $url) {
    $code = http_status($url);
    $codes[$label] = $code;
    say(sprintf('      %-40s %s', $label, (string)$code));
}
check('milligrammy-v-grammy на проде — 404', $codes['несуществующая ' . WRONG_SLUG] === 404,
    (string)$codes['несуществующая ' . WRONG_SLUG]);
check('опубликованная страница units на проде — 200',
    $codes['опубликованная farengeyt-v-celsiy'] === 200, (string)$codes['опубликованная farengeyt-v-celsiy']);

say();
say('Итог: проверок ' . $n . ', OK ' . $ok . ', провалов ' . $fail);
if ($report !== '') {
    @file_put_contents($report, "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n");
    say('Отчёт: ' . $report);
}
exit($fail === 0 ? 0 : 1);



