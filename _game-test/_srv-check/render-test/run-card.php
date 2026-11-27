<?php
/* Сухой прогон карточки статьи в списке /blog/ — тем же серверным кодом
   (inc/publish.php: blog_card_html + blog_hub_update), но файлы пишутся только
   в песочницу. Запуск: php run-card.php                                        */

$siteRoot = realpath(__DIR__ . '/site');
define('SITE_ROOT',   $siteRoot);
define('CONTENT_DIR', SITE_ROOT . '/content');
define('MEDIA_DIR',   SITE_ROOT . '/media/uploads');
define('BACKUP_DIR',  SITE_ROOT . '/backups');
define('LOG_DIR',     CONTENT_DIR . '/logs');
define('PANEL_DIR',   SITE_ROOT . '/_panel');
define('PANEL_URL',   '/_sysudh2xsye');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function json_read(string $file, $default = array()) {
    if (!is_file($file)) { return $default; }
    $raw = @file_get_contents($file);
    if ($raw === false || trim($raw) === '') { return $default; }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}
function json_write(string $file, $data): bool {
    $dir = dirname($file);
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    return (bool)@file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}
function path_within(string $path, string $dir): bool {
    $p = str_replace('\\', '/', $path);
    $d = rtrim(str_replace('\\', '/', $dir), '/');
    return strpos($p, $d . '/') === 0;
}
function log_action(string $action, string $details = ''): void {
    fwrite(STDERR, '[журнал] ' . $action . ($details !== '' ? ' — ' . $details : '') . "\n");
}
function ensure_dir(string $dir): bool { return is_dir($dir) || @mkdir($dir, 0777, true); }

require __DIR__ . '/inc/media.php';
require __DIR__ . '/inc/article-template.php';
require __DIR__ . '/inc/publish.php';

$all  = json_read(__DIR__ . '/../articles.json', array());
$list = isset($all['articles']) ? (array)$all['articles'] : array();
$want = 'nalogovy-vychet-i-dosrochnoe';
$rec  = null;
foreach ($list as $r) { if (strpos((string)($r['url'] ?? ''), $want) !== false) { $rec = (array)$r; break; } }
if ($rec === null) { fwrite(STDERR, "нет статьи $want\n"); exit(2); }
$f = (array)$rec['fields'];

echo "Карточка (blog_card_html):\n";
echo blog_card_html($f, '<span class="card-icon" aria-hidden="true">🧮</span>') . "\n\n";

echo "Обновление списка /blog/ (blog_hub_update, пишем в песочницу):\n";
$res = blog_hub_update($f);
echo '  ok       : ' . (empty($res['ok']) ? 'нет' : 'да') . "\n";
echo '  ошибка   : ' . (string)($res['error'] ?? '') . "\n";
echo '  changed  : ' . (string)($res['changed'] ?? '') . "\n";
echo '  копия    : ' . (string)($res['backup'] ?? '') . "\n";

$hub = (string)@file_get_contents(SITE_ROOT . '/blog/index.html');
echo "\nИтог в /blog/index.html:\n";
foreach (array('card-cover', 'compressed-e7ae', 'nalogovy-vychet-i-dosrochnoe') as $pat) {
    echo '  ' . str_pad($pat, 28) . ' -> ' . substr_count($hub, $pat) . "\n";
}
if (preg_match('#<a class="card" href="/blog/nalogovy-vychet-i-dosrochnoe/">.*?</a>#s', $hub, $m)) {
    echo "\nКарточка в списке:\n" . $m[0] . "\n";
} else {
    echo "\n!!! Карточки статьи в списке нет\n";
    exit(4);
}
