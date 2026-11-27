<?php
/* _game-test/check-social.php — самопроверка раздела «Соцсети» без браузера (промпт 14, фаза 1).

   Запуск:  php _game-test\check-social.php
   Что делает: прогоняет движок раздела (inc/social.php + адаптеры) на настоящих файлах
   content/social/*.json, проверяет арифметику истории, отсутствие дублей, маску токена,
   разбор @handle, SVG-графики и отметки отправок. В конце возвращает файлы как было.

   Важно: тест ничего не отправляет в сеть (настоящий токен на время проверок «без токена»
   временно прячется и возвращается обратно).
   Код возврата: 0 — все проверки прошли, 1 — есть провалы.
*/
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/social.php';
require $root . '/admin-panel-x7k2/inc/social-telegram.php';
require $root . '/admin-panel-x7k2/inc/social-vk.php';

$fail = 0;
$pass = 0;

function check(string $name, bool $ok, string $extra = ''): void
{
    global $fail, $pass;
    if ($ok) { $pass++; echo "  OK   " . $name . "\n"; return; }
    $fail++;
    echo "  FAIL " . $name . ($extra !== '' ? ' — ' . $extra : '') . "\n";
}

/* ── снимок файлов, чтобы вернуть как было ── */
$files = array(social_channels_file(), social_history_file(), social_posts_file(), social_secrets_file());
$saved = array();
foreach ($files as $f) { $saved[$f] = is_file($f) ? (string)file_get_contents($f) : null; }

register_shutdown_function(function () use ($saved) {
    foreach ($saved as $f => $raw) {
        if ($raw === null) { @unlink($f); } else { @file_put_contents($f, $raw); }
    }
});

echo "== 1. папка данных и защита ==\n";
check('content/social существует', is_dir(social_dir()), social_dir());
check('.htaccess-заглушка на месте', is_file(social_dir() . '/.htaccess'));

echo "== 2. токен бота не светится ==\n";
$mask = social_token_mask('8905573604:AAHtestTOKENvalue1234567890Ilg');
check('маска содержит …', strpos($mask, '…') !== false, $mask);
check('маска не содержит полный токен', strpos($mask, 'AAHtest') === false, $mask);
check('пустой токен → «не задан»', social_token_mask('') === 'не задан');

echo "== 3. разбор @handle ==\n";
check('из ссылки t.me', social_telegram_handle('https://t.me/calc_doc') === '@calc_doc');
check('из @username', social_telegram_handle('@CalcDoc_bot') === '@CalcDoc_bot');
check('пустое поле → пусто', social_telegram_handle('') === '');
check('мусор → пусто', social_telegram_handle('канал-с-дефисами') === '', social_telegram_handle('канал-с-дефисами'));

echo "== 4. реестр каналов ==\n";
$all = social_channels();
$now = date('Y-m-d H:i:s');
$testId = social_channel_new_id('vk', 'Тестовый ВК');
$all['channels'][] = array(
    'id' => $testId, 'platform' => 'vk', 'title' => 'Тестовый ВК', 'url' => 'https://vk.com/calc',
    'handle' => '', 'mode' => 'manual', 'enabled' => true, 'note' => 'тест',
    'created' => $now, 'updated' => $now, 'last_checked' => '', 'last_ok' => '', 'last_error' => '',
);
check('канал добавлен', social_channels_save($all['channels']));
check('канал находится по id', social_channel($testId) !== null);
check('id уникален', social_channel_new_id('vk', 'Тестовый ВК') !== $testId);
check('канал попал в «включённые»', count(social_channels_enabled()) >= 1);

echo "== 5. история: прирост и заполнение дней ==\n";
$d8 = date('Y-m-d', strtotime('-8 days'));
$d7 = date('Y-m-d', strtotime('-7 days'));
check('снимок 8 дней назад', social_history_put($testId, $d8, array('subscribers' => 100, 'views' => 1000), 'manual'));
check('снимок сегодня', social_history_put($testId, date('Y-m-d'), array('subscribers' => 130, 'views' => 1500), 'manual'));
check('значение на дату D-7 тянется вперёд', social_value_at($testId, $d7, 'subscribers') === 100, var_export(social_value_at($testId, $d7, 'subscribers'), true));
check('прирост подписчиков за 7 дней = 30', social_delta($testId, 'subscribers', 7) === 30, var_export(social_delta($testId, 'subscribers', 7), true));
check('прирост просмотров за 7 дней = 500', social_delta($testId, 'views', 7) === 500, var_export(social_delta($testId, 'views', 7), true));

echo "== 6. один снимок на канал в сутки ==\n";
social_history_put($testId, date('Y-m-d'), array('subscribers' => 140, 'views' => null), 'manual');
$rowsToday = 0;
$viewsToday = null;
foreach (social_history()['snapshots'] as $s) {
    if ((string)$s['channel_id'] === $testId && (string)$s['date'] === date('Y-m-d')) { $rowsToday++; $viewsToday = $s['views']; }
}
check('на сегодня ровно одна запись', $rowsToday === 1, 'записей: ' . $rowsToday);
check('подписчики обновлены', social_value_at($testId, date('Y-m-d'), 'subscribers') === 140);
check('просмотры не затёрты пустым значением', $viewsToday === 1500, var_export($viewsToday, true));

echo "== 7. ряд для графика ==\n";
$series = social_series($testId, 30, 'subscribers');
check('в ряду 30 дней', count($series) === 30, 'дней: ' . count($series));
check('последний день = 140', end($series) === 140, var_export(end($series), true));
$svg = social_svg_line($series, 600, 130);
check('SVG-график собран', strpos($svg, '<polyline') !== false);
$spark = social_text_spark($series);
check('спарклайн собран', $spark !== '—' && mb_strlen($spark) >= 2, $spark);

echo "== 8. сводка ==\n";
$tot = social_totals(7);
check('каналов в сводке ≥ 1', (int)$tot['channels'] >= 1);
check('подписчиков в сумме ≥ 140', (int)$tot['subscribers'] >= 140, (string)$tot['subscribers']);
check('формат чисел с пробелом', social_num(12345) === '12 345', social_num(12345));
check('прирост со знаком', social_num_delta(-45) === '−45', social_num_delta(-45));

echo "== 9. отметки отправок ==\n";
$cnt0 = count(social_posts()['posts']);
check('отметка добавлена', social_post_add($testId, 2, date('Y-m-d')));
check('дубль не создаётся', social_post_add($testId, 2, date('Y-m-d')) === false);
check('отметка видна в списке', social_post_marked(2, $testId, social_posts_recent(30)));
check('отметка снята', social_post_remove($testId, 2, date('Y-m-d')));
check('отметок столько же, сколько было', count(social_posts()['posts']) === $cnt0);

echo "== 10. отказы без сети и без токена ==\n";
/* В рабочем telegram.json токен уже может быть задан (прод/локальная настройка),
   поэтому на время проверки отказа временно прячем его и возвращаем как было. */
$tgFile = social_secrets_file();
$tgRaw  = is_file($tgFile) ? (string)file_get_contents($tgFile) : null;
$tgCfg  = json_read($tgFile, array());
$tgCfg['token'] = '';
json_write($tgFile, $tgCfg);
$tg = social_telegram_call('getMe');
if ($tgRaw === null) { @unlink($tgFile); } else { file_put_contents($tgFile, $tgRaw); }
check('без токена — понятная ошибка', empty($tg['ok']) && strpos((string)$tg['error'], 'токен бота не задан') !== false, (string)$tg['error']);
$sub = social_telegram_subscribers('');
check('пустой handle — пропуск, не ошибка', empty($sub['ok']) && strpos((string)$sub['error'], 'handle не задан') !== false, (string)$sub['error']);
$vk = social_vk_subscribers('calc');
check('ВК без ключа — «внесите вручную»', empty($vk['ok']) && strpos((string)$vk['error'], 'вручную') !== false, (string)$vk['error']);

echo "== 10б. адрес Bot API (прокси для заблокированных хостингов) ==\n";
$baseCfg  = json_read($tgFile, array());
$baseWas  = isset($baseCfg['api_base']) ? (string)$baseCfg['api_base'] : null;
unset($baseCfg['api_base']);
json_write($tgFile, $baseCfg);
check('без api_base — прямой api.telegram.org', social_api_base() === '');
$baseCfg['api_base'] = 'https://tg-proxy.example/';
json_write($tgFile, $baseCfg);
check('api_base читается и слэш в конце срезан', social_api_base() === 'https://tg-proxy.example', social_api_base());
if ($baseWas === null) { unset($baseCfg['api_base']); } else { $baseCfg['api_base'] = $baseWas; }
json_write($tgFile, $baseCfg);

echo "== 11. сборщик: ручной канал пропускается ==\n";

$res = social_collect_all();
check('сборщик не падает', isset($res['checked']) && isset($res['saved']));
$skippedTest = false;
foreach ($res['skipped'] as $s) { if ($s['channel'] === 'Тестовый ВК') { $skippedTest = true; } }
check('ручной канал пропущен с причиной', $skippedTest);
check('лог сборщика создан', is_file(LOG_DIR . '/social-stats.log'));

echo "\nитог: OK " . $pass . ", FAIL " . $fail . "\n";
exit($fail === 0 ? 0 : 1);

