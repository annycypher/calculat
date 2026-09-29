<?php
/* check-pgen-doubleclick.php — защита от двойного клика на публикации (задача недели 1, п.1).

   Проверяем без публикации и без записи на сайт:
     1) замок публикации партии (pgen_lock_try): первый запрос проходит, двойной — нет,
        замок старше 2 минут не блокирует;
     2) повторная публикация уже опубликованной партии отклоняется сервером,
        датасет при этом не меняется;
     3) в разметке обеих кнопок («Опубликовать партию», «Да, опубликовать») стоит
        гашение кнопки после нажатия;
     4) правило «статья опубликована меньше минуты назад — повтор пропущен»
        не мешает нормальной переопубликации (даты старых публикаций старше минуты).

   Запуск: php _game-test/check-pgen-doubleclick.php [путь-к-отчёту]
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/pgen.php';
require $root . '/admin-panel-x7k2/inc/articles.php';

$lines = array(); $ok = 0; $fail = 0; $n = 0;
function say(string $s = ''): void { global $lines; $lines[] = $s; echo $s . "\n"; }
function check(string $name, bool $pass, string $extra = ''): void {
    global $ok, $fail, $n;
    $n++;
    if ($pass) { $ok++;  say(sprintf('  [%02d] OK     %s', $n, $name)); }
    else       { $fail++; say(sprintf('  [%02d] ПРОВАЛ %s%s', $n, $name, $extra !== '' ? ' → ' . $extra : '')); }
}

say('=== Защита от двойного клика: «Опубликовать партию» и «Опубликовать статью» ===');
say();
say('1. Замок публикации партии (pgen_lock_try)');
$key  = 'party-selftest-' . getmypid();
$lock = rtrim(sys_get_temp_dir(), '/\\') . '/calcdoc-pgen-' . $key . '.lock';
@unlink($lock);
check('первый запрос замок получает', pgen_lock_try($key) === true);
check('второй запрос (двойной клик) получает отказ', pgen_lock_try($key) === false);
@file_put_contents($lock, (string)(time() - 600));
check('замок старше 2 минут не блокирует новую попытку', pgen_lock_try($key) === true);
@unlink($lock);
check('после снятия замка публикация снова возможна', pgen_lock_try($key) === true);
@unlink($lock);

say();
say('2. Повторная публикация той же партии (серверный отказ)');
$pubId = '';
foreach (pgen_parties() as $p) { if ((string)$p['status'] === 'published') { $pubId = (string)$p['id']; break; } }
if ($pubId === '') {
    check('в датасете есть опубликованная партия для проверки', false, 'не найдено ни одной');
} else {
    $before = count(pgen_items());
    $res = pgen_publish_party($pubId);
    check('повторная публикация партии ' . $pubId . ' отклонена',
        $res['ok'] === false && strpos((string)$res['error'], 'уже опубликована') !== false, (string)$res['error']);
    check('датасет не изменился (страниц столько же)', count(pgen_items()) === $before);
}
$res2 = pgen_publish_party('нет-такой-партии');
check('несуществующая партия даёт понятную ошибку',
    $res2['ok'] === false && strpos((string)$res2['error'], 'не найдена') !== false, (string)$res2['error']);

say();
say('3. Разметка кнопок: гашение после нажатия');
$pg = (string)file_get_contents($root . '/admin-panel-x7k2/pgen.php');
$ar = (string)file_get_contents($root . '/admin-panel-x7k2/articles.php');
check('форма «Опубликовать партию» гасит кнопку после нажатия',
    strpos($pg, "var b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; } return true;") !== false);
check('форма «Да, опубликовать» гасит кнопку после нажатия',
    strpos($ar, "var b = this.querySelector('button[type=submit]'); if (b) { b.disabled = true; } return true;") !== false);
check('обработчик публикации статьи проверяет «опубликовано секунду назад»',
    strpos($ar, '(time() - $prevTs) < 60') !== false);

say();
say('4. Правило «минута после публикации» не мешает живым данным');
$art = null;
foreach (articles_all()['articles'] as $a) { if (articles_is_published($a)) { $art = $a; break; } }
if ($art === null) {
    check('есть опубликованная статья для проверки правила', false, 'не найдено');
} else {
    $ts = (int)strtotime((string)($art['published_at'] ?? ''));
    check('у опубликованной статьи есть дата публикации', $ts > 0, (string)($art['published_at'] ?? ''));
    check('дата старше 60 секунд — переопубликация не блокируется', $ts > 0 && (time() - $ts) >= 60,
        'возраст ' . max(0, time() - $ts) . ' с');
}

say();
say('Итог: проверок ' . $n . ', OK ' . $ok . ', провалов ' . $fail);
$report = isset($argv[1]) ? (string)$argv[1] : '';
if ($report !== '') {
    @file_put_contents($report, "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n");
    say('Отчёт: ' . $report);
}
exit($fail === 0 ? 0 : 1);
