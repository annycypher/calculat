<?php
/* check-blog-cards.php — сквозная проверка кнопки «Обновить карточки блога» в разделе «Статьи»
   (30.09.2026). Проверяем на ЖИВОЙ панели (локальный сервер): кнопка есть, действие работает,
   карточка статьи получает обложку из данных панели, чужие карточки и текст вне карточек
   не трогаются, повторное нажатие ничего не переписывает.

   Работает через локальный сервер (корень сайта). Запуск:
      php _game-test\check-blog-cards.php [порт]        (по умолчанию 8096)

   Тест возвращает за собой: content\articles.json, content\users.json, blog\index.html,
   rss.xml и копии в backups/files\ (новые удаляются). */

declare(strict_types=1);

define('SITE', dirname(__DIR__));
require SITE . '/admin-panel-x7k2/inc/config.php';
/* Те же файлы движка, что тянет страница «Статьи»: нужны article_plain() и blog_card_html(). */
require SITE . '/admin-panel-x7k2/inc/media.php';
require SITE . '/admin-panel-x7k2/inc/article-template.php';
require SITE . '/admin-panel-x7k2/inc/publish.php';

$port = isset($argv[1]) ? (int)$argv[1] : 8096;
define('BASE', 'http://127.0.0.1:' . $port . '/admin-panel-x7k2');
const LOGIN = 'blog-cards-admin';
const PASS  = 'Blog-Cards-2026!';
const SLUG  = 'dosrochno-ili-na-vklad';        /* статья без обложки — на ней и проверяем */
const COVER = 'compressed-e7ae.jpg';           /* картинка, которая точно есть в media/uploads */

$ok = 0; $fail = array();
function ck(string $name, bool $pass, string $extra = ''): void
{
    global $ok, $fail;
    if ($pass) { $ok++; echo "  ок    $name\n"; }
    else { $fail[] = $name . ($extra !== '' ? ' — ' . $extra : ''); echo "  ПЛОХО $name" . ($extra !== '' ? ' — ' . $extra : '') . "\n"; }
}
function csrf_from(string $html): string
{
    return preg_match('/name="csrf"\s+value="([^"]+)"/', $html, $m) ? (string)$m[1] : '';
}
function hub_file(): string { return SITE . '/blog/index.html'; }
function json_file(string $rel): string { return SITE . '/' . $rel; }
function card_by_slug(string $html, string $slug): string
{
    return preg_match('#<a class="card" href="/blog/' . preg_quote($slug, '#') . '/">.*?</a>#s', $html, $m) ? (string)$m[0] : '';
}
function cards_count(string $html): int { return preg_match_all('#<a class="card" href="/blog/[^"]+/"#', $html); }
function text_outside_cards(string $html): string
{
    return implode('|', (array)preg_split('#<a class="card" href="[^"]*">.*?</a>#s', $html));
}
function backups_now(): array
{
    $out = array();
    foreach ((array)glob(SITE . '/backups/files/*') as $f) { if (is_file($f)) { $out[] = basename($f); } }
    sort($out);
    return $out;
}
/** Первое расхождение двух строк: позиция и кусочки вокруг неё (для понятного отчёта теста). */
function first_diff(string $a, string $b): array
{
    $i = 0; $lim = min(strlen($a), strlen($b));
    while ($i < $lim && $a[$i] === $b[$i]) { $i++; }
    return array($i, substr($a, max(0, $i - 60), 400), substr($b, max(0, $i - 60), 400));
}

/* ── Что тест меняет — то и возвращает ─────────────────────────────────────── */
$files = array('content/articles.json', 'content/users.json', 'content/changes.json', 'blog/index.html', 'rss.xml');
$keep  = array();
foreach ($files as $rel) { $p = json_file($rel); $keep[$rel] = is_file($p) ? (string)file_get_contents($p) : null; }
$backupsBefore = backups_now();
register_shutdown_function(static function () use ($keep, $backupsBefore): void {
    foreach ($keep as $rel => $was) {
        $p = json_file((string)$rel);
        if ($was === null) { @unlink($p); } else { @file_put_contents($p, (string)$was); }
    }
    foreach (array_diff(backups_now(), $backupsBefore) as $gone) { @unlink(SITE . '/backups/files/' . $gone); }
});

/* ── Временный пользователь теста ──────────────────────────────────────────── */
$usersFile = json_file('content/users.json');
$users = json_decode((string)@file_get_contents($usersFile), true);
$users = is_array($users) ? $users : array('version' => 1, 'users' => array());
$users['users'][] = array('login' => LOGIN, 'name' => 'Тест карточек', 'role' => 'admin',
    'pass_hash' => password_hash(PASS, PASSWORD_BCRYPT),
    'created' => date('Y-m-d H:i'), 'last_login' => '', 'active' => true);
@file_put_contents($usersFile, (string)json_encode($users, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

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
        'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 45,
    )));
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ((array)($http_response_header ?? array()) as $i => $line) {
        if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; }
        if (stripos($line, 'Set-Cookie:') === 0) {
            $c = trim(substr($line, 11)); $sp = strpos($c, ';');
            $jar = $sp === false ? $c : substr($c, 0, $sp);
        }
    }
    return array('s' => $status, 'b' => (string)$body);
}

echo "Проверка кнопки «Обновить карточки блога» (порт $port)\n";

$r = http(BASE . '/login.php');
$csrf = csrf_from($r['b']);
ck('страница входа отдаётся', $r['s'] === 200 && $csrf !== '', 'HTTP ' . $r['s']);
ck('сервер выполняет PHP, а не отдаёт исходники', strpos($r['b'], '<?php') === false);
$r = http(BASE . '/login.php', array('csrf' => $csrf, 'action' => 'login', 'login' => LOGIN, 'password' => PASS));
ck('вход выполнен', $r['s'] === 302, 'HTTP ' . $r['s']);

/* ── 1. Кнопка есть в разделе «Статьи» ─────────────────────────────────────── */
$r = http(BASE . '/articles.php');
ck('раздел «Статьи» открывается', $r['s'] === 200, 'HTTP ' . $r['s']);
ck('карточка «Карточки в списке /blog/» есть', strpos($r['b'], 'Карточки в списке /blog/') !== false);
ck('кнопка «Обновить карточки блога» есть', strpos($r['b'], 'Обновить карточки блога') !== false);
ck('действие blog_cards подключено', strpos($r['b'], 'name="op" value="blog_cards"') !== false);
ck('перед нажатием спрашивается подтверждение', strpos($r['b'], 'Пересобрать карточки всех статей') !== false);
ck('на кнопке есть токен csrf', csrf_from($r['b']) !== '');

/* ── 2. Обложка появляется у статьи, опубликованной раньше ──────────────────── */
$artFile = json_file('content/articles.json');
$data = json_decode((string)file_get_contents($artFile), true);
ck('данные панели читаются', is_array($data) && isset($data['articles']));
$idx = -1;
foreach ((array)$data['articles'] as $i => $rec) {
    if ((string)($rec['fields']['slug'] ?? '') === SLUG) { $idx = (int)$i; }
}
ck('в панели есть статья ' . SLUG, $idx >= 0);
ck('у неё ещё нет обложки', $idx >= 0 && trim((string)($data['articles'][$idx]['fields']['image'] ?? '')) === '');
if ($idx >= 0) {
    $data['articles'][$idx]['fields']['image'] = COVER;      /* «выбрала обложку позже публикации» */
    file_put_contents($artFile, (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

$before      = (string)file_get_contents(hub_file());
$cardsBefore = cards_count($before);
$textBefore  = text_outside_cards($before);
$backupsB    = backups_now();
preg_match_all('#<a class="card" href="(/blog/[^"]+/)"#', $before, $hm);
$orderBefore = $hm[1];

$r = http(BASE . '/articles.php', array('csrf' => csrf_from($r['b']), 'op' => 'blog_cards'));
ck('запрос пересборки принят (переадресация)', $r['s'] === 302, 'HTTP ' . $r['s']);

$after = (string)file_get_contents(hub_file());
$card  = card_by_slug($after, SLUG);
ck('карточка статьи есть в списке', $card !== '');
ck('в карточке появилась обложка', strpos($card, '<span class="card-cover">') !== false);
ck('в обложке — та же картинка и копия под телефон',
    strpos($card, '/media/uploads/' . COVER) !== false && strpos($card, '-768.webp') !== false);
$other = card_by_slug($after, 'otpusknye');
ck('у статьи без обложки остался значок раздела',
    $other !== '' && strpos($other, '<span class="card-icon"') !== false && strpos($other, 'card-cover') === false);
ck('число карточек не изменилось', cards_count($after) === $cardsBefore,
    'было ' . $cardsBefore . ', стало ' . cards_count($after));
preg_match_all('#<a class="card" href="(/blog/[^"]+/)"#', $after, $hm2);
ck('порядок карточек не изменился', $hm2[1] === $orderBefore);
$outsideNow = text_outside_cards($after);
if ($outsideNow === $textBefore) {
    ck('текст вне карточек не тронут', true);
} else {
    list($pos, $was, $now) = first_diff($textBefore, $outsideNow);
    ck('текст вне карточек не тронут', false, 'первое расхождение на ' . $pos . ': было «' . $was . '», стало «' . $now . '»');
}
$after1 = $after;                                   /* файл после первого нажатия — им проверим повтор */
$newBackups = array_values(array_diff(backups_now(), $backupsB));
$hubBackups = array_values(array_filter($newBackups, static function ($n): bool {
    return strpos((string)$n, 'blog__index') !== false;
}));
ck('перед записью сделана копия списка', count($hubBackups) === 1, implode(', ', $newBackups));

/* анонс: показанный текст — начало исходного, обрыв только по границе слова */
$src = trim((string)($data['articles'][$idx]['fields']['excerpt'] ?? ''));
if ($src === '') { $src = trim((string)($data['articles'][$idx]['fields']['description'] ?? '')); }
$src   = (string)article_plain($src);
$shown = preg_match('#</h3>\s*<p>(.*?)</p>#s', $card, $mm) ? htmlspecialchars_decode((string)$mm[1], ENT_QUOTES) : '';
ck('анонс в карточке не пустой', $shown !== '');
if ($shown !== '' && mb_substr($shown, -1) === '…') {
    $base = mb_substr($shown, 0, -1);
    $next = mb_substr($src, mb_strlen($base), 1);
    ck('анонс обрезан по границе слова',
        mb_strpos($src, $base) === 0 && ($next === '' || preg_match('/[\p{L}\p{N}]/u', $next) === 0),
        'дальше идёт «' . $next . '»');
} elseif ($shown !== '') {
    ck('анонс помещается целиком', mb_strpos($src, $shown) === 0);
}

/* ── 3. Отчёт панели и лента ───────────────────────────────────────────────── */
$r2 = http(BASE . '/articles.php');
ck('панель отчиталась о пересборке', strpos($r2['b'], 'Карточки блога пересобраны') !== false);
ck('в отчёте есть число карточек с фотографией', strpos($r2['b'], 'с фотографией') !== false);
$rss = is_file(json_file('rss.xml')) ? (string)file_get_contents(json_file('rss.xml')) : '';
ck('лента rss.xml пересобрана и содержит статью', strpos($rss, '/blog/' . SLUG . '/') !== false);

/* ── 4. Повторное нажатие ничего не переписывает ───────────────────────────── */
$hashBefore = (string)hash_file('sha256', hub_file());
$backupsB2  = backups_now();
$r3 = http(BASE . '/articles.php', array('csrf' => csrf_from($r2['b']), 'op' => 'blog_cards'));
ck('повторный запрос принят', $r3['s'] === 302, 'HTTP ' . $r3['s']);
$hubNow = (string)file_get_contents(hub_file());
if (hash_file('sha256', hub_file()) === $hashBefore) {
    ck('файл списка не переписан', true);
} else {
    list($pos, $was, $now) = first_diff($after1, $hubNow);
    ck('файл списка не переписан', false, 'первое расхождение на ' . $pos . ': было «' . $was . '», стало «' . $now . '»');
}
ck('новая копия не появилась', backups_now() === $backupsB2);
$r4 = http(BASE . '/articles.php');
ck('панель сказала, что менять нечего', strpos($r4['b'], 'уже совпадают с данными панели') !== false);

echo "\nИтог: проверок $ok, провалов " . count($fail) . "\n";
if ($fail) { echo "Провалились:\n"; foreach ($fail as $f) { echo '  ! ' . $f . "\n"; } exit(1); }
exit(0);
