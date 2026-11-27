<?php
/* Сухой прогон генератора статьи (без записи на сайт).
   Берём НАСТОЯЩИЕ серверные inc/media.php + inc/article-template.php и настоящие данные
   панели (content/articles.json, content/media.json), собираем страницу в out/ и смотрим,
   попадает ли в неё обложка. Ничего никуда не заливает.
   Запуск: php run.php  (из папки render-test)                                     */

$siteRoot = realpath(__DIR__ . '/site');
define('SITE_ROOT',   $siteRoot);
define('CONTENT_DIR', SITE_ROOT . '/content');
define('MEDIA_DIR',   SITE_ROOT . '/media/uploads');
define('BACKUP_DIR',  SITE_ROOT . '/backups');
define('LOG_DIR',     CONTENT_DIR . '/logs');
define('PANEL_DIR',   SITE_ROOT . '/_panel');
define('PANEL_URL',   '/_sysudh2xsye');

/* Мини-ядро панели: только то, что нужно media.php и article-template.php. */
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

require __DIR__ . '/inc/media.php';
require __DIR__ . '/inc/article-template.php';

/* --- запись статьи из данных панели ------------------------------------- */
$all   = json_read(__DIR__ . '/../articles.json', array());
$list  = isset($all['articles']) ? (array)$all['articles'] : array();
$want  = 'nalogovy-vychet-i-dosrochnoe';
$rec   = null;
foreach ($list as $r) {
    if (strpos((string)($r['url'] ?? ''), $want) !== false) { $rec = (array)$r; break; }
}
if ($rec === null) { fwrite(STDERR, "В данных панели нет статьи $want\n"); exit(2); }

$f     = (array)$rec['fields'];
$cover = article_cover_file($f);

echo "Проверка входа:\n";
echo '  title              : ' . (string)($f['title'] ?? '') . "\n";
echo '  fields[image]      : ' . (string)($f['image'] ?? '') . "\n";
echo '  article_cover_file : ' . ($cover === '' ? 'ПУСТО (обложка не найдена)' : $cover) . "\n";
echo '  MEDIA_DIR          : ' . MEDIA_DIR . "\n";
echo '  is_file(media)     : ' . (is_file(MEDIA_DIR . '/' . $cover) ? 'да' : 'нет') . "\n";

$res = article_render($f);
if (empty($res['ok'])) {
    echo "Генерация не удалась: " . (string)$res['error'] . "\n";
    exit(3);
}

if (!is_dir(__DIR__ . '/out')) { @mkdir(__DIR__ . '/out', 0777, true); }
file_put_contents(__DIR__ . '/out/dry-article.html', $res['html']);

echo "\nСобранная страница:\n";
echo '  образец (donor)    : ' . $res['donor'] . "\n";
echo '  canonical/url      : ' . $res['url'] . "\n";
echo '  размер HTML        : ' . strlen($res['html']) . " байт\n";
foreach (array('figure class="post-cover"', 'compressed-e7ae', 'srcset=', 'og:image', 'reviews.js') as $pat) {
    echo '  ' . str_pad($pat, 24) . ' -> ' . substr_count($res['html'], $pat) . "\n";
}

if (preg_match('#<figure class="post-cover".*?</figure>#s', $res['html'], $m)) {
    echo "\nБлок обложки в собранной странице:\n" . $m[0] . "\n";
} else {
    echo "\n!!! Блока обложки в собранной странице НЕТ\n";
    exit(4);
}
