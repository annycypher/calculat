<?php
/**
 * set-home-head.php — положить в локальный WP голову главной, собранную в варианте A
 * (кандидат v3), сохранив дамп «до».
 *
 * Зачем: голова главной в WP лежит НЕ в записи, а в опции cd_raw_pages['home']['head'].
 * Проверено пробой 27.10.2026 (_migration\_tools\_probe-home-head.php): у главной нет
 * поста с мета-полем _cd_head_html (116 записей с головой — все остальные адреса),
 * а в опции ключи: title, description, main, hash, canonical, og_image, head, body,
 * body_attrs, html_attrs; home.head — 39 008 б внутренностей <head> (без самого тега).
 * Тема печатает эту голову байт-в-байт, поэтому после переезда главной на home.css
 * голову надо обновить и здесь — иначе локальный сайт останется со старым блоком.
 *
 * Что делает:
 *   1) берёт <head>…</head> из кандидата (по умолчанию candidates\v4\index.html — шаг 4-Б,
 *      Manrope на главной; до него был v3);
 *   2) проверяет состав: нет ссылки на home-inline.css, есть ровно один
 *      <style id="home-critical"> с содержимым home.css, bundle.css подключён ДО блока
 *      (два вхождения: media="print" onload + <noscript>);
 *   3) кладёт дампы в _migration\deploy\home-css-a\backup\:
 *      home-head.before.html, cd_raw_pages.before.txt, home-head.v3.html;
 *   4) печатает размеры и счётчики; БЕЗ --apply в БД ничего не пишет;
 *   5) с --apply пишет опцию, перечитывает и сверяет байт-в-байт (sha1).
 *
 * Запуск (PHP Local и PATH — как в _migration\_tools\wp.cmd):
 *   php.exe _migration\_tools\set-home-head.php
 *   php.exe _migration\_tools\set-home-head.php --apply
 *   php.exe _migration\_tools\set-home-head.php --from=<путь к index.html>
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$root = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs';
$bk   = $root . '\_migration\deploy\home-css-a\backup';
$from = $root . '\_migration\deploy\home-css-a\candidates\v4\index.html';

$apply = false;

foreach ((array) $argv as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif (strpos($arg, '--from=') === 0) {
        $from = substr($arg, 7);
    }
}

function fail(string $msg): void
{
    fwrite(STDERR, 'ОШИБКА: ' . $msg . "\n");
    exit(1);
}

/* ── 1. голова кандидата ── */

if (!is_file($from)) {
    fail('нет файла кандидата: ' . $from);
}

$html = (string) file_get_contents($from);

if (!preg_match('#<head\b[^>]*>(.*?)</head>#is', $html, $m)) {
    fail('в кандидате не найден <head>…</head>: ' . $from);
}

$new = $m[1];
$old = null;

/* ── 2. инварианты головы варианта A ── */

$linkInline = preg_match_all('#<link[^>]+href="[^"]*home-inline\.css#i', $new);
$styleCrit  = substr_count($new, '<style id="home-critical">');
$linkBundle = preg_match_all('#<link[^>]+href="/bundle\.css#i', $new);
/* закрывающий </head> во внутренностях означал бы, что разбор захватил лишнее;
   упоминания «<head>» в комментариях CSS — норма, поэтому ищем только закрывающий тег */
$hasHeadTag = (stripos($new, '</head') !== false);

echo 'кандидат: ' . $from . "\n";
echo '  файл ' . strlen($html) . ' б, внутренности <head> ' . strlen($new) . " б\n";
echo '  ссылок на home-inline.css: ' . $linkInline . " (ожидаем 0)\n";
echo '  <style id="home-critical">: ' . $styleCrit . " (ожидаем 1)\n";
echo '  подключений /bundle.css: ' . $linkBundle . " (ожидаем 2: link + noscript)\n";

if ($linkInline !== 0) {
    fail('в голове осталась ссылка на home-inline.css — это не вариант A');
}

if ($styleCrit !== 1) {
    fail('ожидали ровно один <style id="home-critical">, нашли ' . $styleCrit);
}

if ($linkBundle !== 2) {
    fail('ожидали 2 подключения /bundle.css, нашли ' . $linkBundle);
}

if ($hasHeadTag) {
    fail('во внутренностях головы оказался тег <head> — разбор неверный');
}

/* bundle.css должен идти ДО блока home-critical, иначе каскад как на проде */
$posBundle = strpos($new, '/bundle.css');
$posCrit   = strpos($new, '<style id="home-critical">');

if ($posBundle === false || $posCrit === false || $posBundle > $posCrit) {
    fail('bundle.css не стоит выше блока home-critical (порядок каскада нарушен)');
}

echo '  порядок: bundle.css @' . $posBundle . ' < home-critical @' . $posCrit . " — ок\n";


/* ── 3. дампы ── */

if (!is_dir($bk)) {
    mkdir($bk, 0777, true);
}

$o = get_option('cd_raw_pages');

if (!is_array($o) || !isset($o['home']['head'])) {
    fail("опция cd_raw_pages или ключ ['home']['head'] не найдены");
}

$old = (string) $o['home']['head'];

file_put_contents($bk . '\home-head.before.html', $old);
file_put_contents($bk . '\cd_raw_pages.before.txt', serialize($o));
file_put_contents($bk . '\home-head.v3.html', $new);

echo "\nдампы:\n";
echo '  ' . $bk . '\home-head.before.html (' . strlen($old) . " б)\n";
echo '  ' . $bk . '\cd_raw_pages.before.txt (' . filesize($bk . '\cd_raw_pages.before.txt') . " б)\n";
echo '  ' . $bk . '\home-head.v3.html (' . strlen($new) . " б)\n";

/* ── 4. что меняется ── */

echo "\nбыло → станет:\n";
echo '  голова: ' . strlen($old) . ' б → ' . strlen($new) . ' б ('
    . (strlen($new) - strlen($old)) . ")\n";
echo '  упоминаний home-inline.css (ссылки + комментарии): ' . substr_count($old, 'home-inline.css')
    . ' → ' . substr_count($new, 'home-inline.css') . " (ссылок 0, остаётся только текст комментария)\n";
echo '  /bundle.css (ссылки): ' . preg_match_all('#<link[^>]+href="/bundle\.css#i', $old)
    . ' → ' . $linkBundle . "\n";
echo '  home-critical: ' . substr_count($old, 'id="home-critical"') . ' → '
    . substr_count($new, 'id="home-critical"') . "\n";
echo '  sha1 было:   ' . sha1($old) . "\n";
echo '  sha1 станет: ' . sha1($new) . "\n";

if ($old === $new) {
    echo "\nголова уже совпадает с кандидатом — писать нечего.\n";
    exit(0);
}

if (!$apply) {
    echo "\nDryRun: БД не менялась. Записать: --apply\n";
    exit(0);
}

/* ── 5. запись и проверка ── */

$o['home']['head'] = $new;
update_option('cd_raw_pages', $o, true);

$check = get_option('cd_raw_pages');
$h2    = (string) ($check['home']['head'] ?? '');

echo "\nпосле записи: голова " . strlen($h2) . ' б, sha1 ' . sha1($h2) . "\n";
echo ($h2 === $new ? "перечитано из БД: совпадает\n" : "ОШИБКА: перечитанное не совпадает\n");

if ($h2 !== $new) {
    exit(1);
}

/* остальные ключи опции не должны были измениться */
$same = true;

foreach (array('title', 'description', 'main', 'hash', 'canonical', 'og_image', 'body', 'body_attrs', 'html_attrs') as $k) {
    if (($check['home'][$k] ?? null) !== ($o['home'][$k] ?? null)) {
        $same = false;
        echo 'ВНИМАНИЕ: ключ ' . $k . " изменился\n";
    }
}

echo ($same ? "остальные ключи home не тронуты\n" : "ОШИБКА: посторонние изменения\n");
echo "дальше: php _migration\\_tools\\head-parity.php и crawl-parity.php\n";
