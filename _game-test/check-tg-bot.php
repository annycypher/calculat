<?php
/* _game-test/check-tg-bot.php — самопроверка бота @CalcDoc_bot без сети (промпт 14, фаза 2).

   Запуск:  php _game-test\check-tg-bot.php
   Что делает: подменяет Telegram функцией tg_bot_test_api() (ни одного запроса в интернет),
   прогоняет команды, long polling с offset, белый список, напоминания с дедупликацией,
   разбивку длинных сообщений и защиту токена. В конце возвращает файлы как было.

   Код возврата: 0 — все проверки прошли, 1 — есть провалы.
 */
declare(strict_types=1);

/* ── подмена сети: объявлена ДО inc/tg-bot.php, поэтому tg_bot_api() берёт её ── */
$GLOBALS['tg_test_calls'] = array();
$GLOBALS['tg_test_feed']  = array();
$GLOBALS['tg_test_fail']  = '';

function tg_bot_test_api(string $method, array $params = array(), int $timeout = 15): array
{
    $GLOBALS['tg_test_calls'][] = array('method' => $method, 'params' => $params);
    if ($GLOBALS['tg_test_fail'] === $method) {
        return array('ok' => false, 'result' => null, 'error' => 'тестовая ошибка сети (' . $method . ')');
    }
    if ($method === 'getUpdates') {
        $feed = $GLOBALS['tg_test_feed'];
        $GLOBALS['tg_test_feed'] = array();       // как настоящий offset: отдали — больше не повторяем
        return array('ok' => true, 'result' => $feed, 'error' => '');
    }
    return array('ok' => true, 'result' => array('message_id' => count($GLOBALS['tg_test_calls'])), 'error' => '');
}

$root = dirname(__DIR__);
require $root . '/admin-panel-x7k2/inc/config.php';
require $root . '/admin-panel-x7k2/inc/social.php';
require $root . '/admin-panel-x7k2/inc/social-telegram.php';
require $root . '/admin-panel-x7k2/inc/articles.php';
require $root . '/admin-panel-x7k2/inc/articles-queue.php';
require $root . '/admin-panel-x7k2/inc/tg-bot.php';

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
$files = array(
    social_channels_file(), social_history_file(), social_posts_file(), social_secrets_file(),
    tg_bot_state_file(), tg_bot_allow_file(), tg_bot_reminders_file(), LOG_DIR . '/tg-bot.log',
);
$saved = array();
foreach ($files as $f) { $saved[$f] = is_file($f) ? (string)file_get_contents($f) : null; }

register_shutdown_function(function () use ($saved) {
    foreach ($saved as $f => $raw) {
        if ($raw === null) { @unlink($f); } else { @file_put_contents($f, $raw); }
    }
});

/* ── тестовые данные: фальшивый токен, один канал, история ── */
$fakeToken = '999000111:TESTTOKENvalue_for_offline_checks_01';
social_secrets_save($fakeToken, 'https://calc-doc.ru/_sysudh2xsyk/', 'https://calc-doc.ru');

$all = social_channels();
$all['channels'][] = array(
    'id' => 'test-tg', 'platform' => 'telegram', 'title' => 'Тест-канал', 'url' => 'https://t.me/calc_doc_test',
    'handle' => '@calc_doc_test', 'mode' => 'manual', 'enabled' => true, 'note' => 'тест бота',
    'created' => date('Y-m-d H:i:s'), 'updated' => date('Y-m-d H:i:s'),
    'last_checked' => '', 'last_ok' => '', 'last_error' => '',
);
social_channels_save($all['channels']);
social_history_put('test-tg', date('Y-m-d', strtotime('-8 days')), array('subscribers' => 100, 'views' => 1000), 'manual');
social_history_put('test-tg', date('Y-m-d'), array('subscribers' => 120, 'views' => 1500), 'manual');

tg_bot_allow_save(array());
tg_bot_reminders_save(array('version' => 1, 'updated' => '', 'sent' => array()));
tg_bot_state_save(array('offset' => 0, 'updates' => 0, 'replies' => 0));

echo "== 1. файлы состояния и журнал ==\n";
check('content/social существует', is_dir(social_dir()));
check('tg-allowlist.json пишется', is_file(tg_bot_allow_file()));
check('tg-state.json пишется', is_file(tg_bot_state_file()));
check('tg-reminders.json пишется', is_file(tg_bot_reminders_file()));
tg_bot_log('проверка журнала с токеном ' . $fakeToken);
$logRaw = (string)@file_get_contents(LOG_DIR . '/tg-bot.log');
check('журнал создан', $logRaw !== '');
check('токен в журнал не попал', strpos($logRaw, $fakeToken) === false);
check('вместо токена — метка', strpos($logRaw, '[токен]') !== false);

echo "== 2. белый список ==\n";
$bad = tg_bot_allow_add(0);
check('id = 0 отклонён с понятной причиной', empty($bad['ok']) && strpos((string)$bad['error'], 'число больше нуля') !== false);
check('выдача доступа 555', !empty(tg_bot_allow_add(555, 'Владелец')['ok']));
check('повторный id не дублируется', count(tg_bot_allow()['users']) === 1);
check('555 в списке', tg_bot_allowed(555));
check('777 не в списке', !tg_bot_allowed(777));
check('удаление несуществующего не ломает файл', tg_bot_allow_remove(777) && count(tg_bot_allow()['users']) === 1);
tg_bot_allow_save(array());
check('пустой список — доступа нет', !tg_bot_allowed(555));

/** Обновление Telegram от пользователя $userId с текстом $text. */
function tg_upd(int $updateId, int $userId, string $text): array
{
    return array('update_id' => $updateId, 'message' => array(
        'message_id' => $updateId,
        'from'       => array('id' => $userId, 'first_name' => 'Тест'),
        'chat'       => array('id' => $userId, 'type' => 'private'),
        'date'       => time(),
        'text'       => $text,
    ));
}

echo "== 3. доступ: /start, /id, запрет ==\n";
$guest = tg_bot_handle_update(tg_upd(1, 777, '/start'));
check('незнакомцу показан его id', strpos((string)$guest['reply'], '777') !== false);
check('незнакомцу сказано про отсутствие доступа', strpos((string)$guest['reply'], 'Доступа к цифрам пока нет') !== false);
check('/id работает без доступа', strpos((string)tg_bot_handle_update(tg_upd(2, 777, '/id'))['reply'], '777') !== false);
$denied = tg_bot_handle_update(tg_upd(3, 777, '/stats'));
check('/stats без доступа запрещён', strpos((string)$denied['reply'], 'Нет доступа') !== false);
check('белый список не пополнился сам', count(tg_bot_allow()['users']) === 0);

tg_bot_allow_add(555, 'Владелец');
$start = tg_bot_handle_update(tg_upd(4, 555, '/start'));
check('после выдачи доступа — приветствие', strpos((string)$start['reply'], 'Привет') !== false);
check('кнопки меню собраны', count((array)$start['keyboard']) >= 1, 'рядов: ' . count((array)$start['keyboard']));
check('в меню есть ссылка на канал', strpos((string)json_encode((array)$start['keyboard'], JSON_UNESCAPED_UNICODE), 'calc_doc_test') !== false);
$seen = tg_bot_allow()['users'];
check('last_seen записан', (string)($seen[0]['last_seen'] ?? '') !== '');

echo "== 4. команды: /stats, /queue, /posts, /menu, /help ==\n";
$stats = tg_bot_handle_update(tg_upd(5, 555, '/stats'));
check('/stats отвечает', strpos((string)$stats['reply'], 'Соцсети') !== false);
check('/stats показывает тестовый канал', strpos((string)$stats['reply'], 'Тест-канал') !== false);
check('/stats показывает подписчиков', strpos((string)$stats['reply'], '120') !== false);
check('/stats показывает период 7 дн.', strpos((string)$stats['reply'], 'за 7 дн.') !== false);
check('/stats 30 меняет период', strpos((string)tg_bot_handle_update(tg_upd(6, 555, '/stats 30'))['reply'], 'период: 30') !== false);
check('команда с @username бота разбирается', strpos((string)tg_bot_handle_update(tg_upd(7, 555, '/stats@CalcDoc_bot'))['reply'], 'Соцсети') !== false);

$queue = tg_bot_handle_update(tg_upd(8, 555, '/queue'));
check('/queue отвечает', strpos((string)$queue['reply'], 'Очередь статей') !== false);
check('/queue говорит про готовые', strpos((string)$queue['reply'], 'Готовых к публикации') !== false);
check('/queue говорит про запланированные', strpos((string)$queue['reply'], 'Запланированы') !== false);

check('/posts отвечает', strpos((string)tg_bot_handle_update(tg_upd(9, 555, '/posts'))['reply'], 'Отправки статей') !== false);
$menu = tg_bot_handle_update(tg_upd(10, 555, '/menu'));
check('/menu даёт кнопки', count((array)$menu['keyboard']) >= 1);
check('/menu ведёт в панель', strpos((string)json_encode((array)$menu['keyboard']), 'social.php') !== false);
check('/help перечисляет команды', strpos((string)tg_bot_handle_update(tg_upd(11, 555, '/help'))['reply'], '/queue') !== false);
check('неизвестная команда → подсказка', strpos((string)tg_bot_handle_update(tg_upd(12, 555, '/nonsense'))['reply'], 'Такой команды не знаю') !== false);
check('обновление без message игнорируется', (int)tg_bot_handle_update(array('update_id' => 13))['chat_id'] === 0);

echo "== 5. long polling и offset ==\n";
tg_bot_state_save(array('offset' => 0, 'updates' => 0, 'replies' => 0));
$GLOBALS['tg_test_calls'] = array();
$GLOBALS['tg_test_feed']  = array(tg_upd(100, 555, '/stats'), tg_upd(101, 555, '/queue'));
$poll = tg_bot_poll(2);
check('poll разобрал 2 сообщения', (int)$poll['updates'] === 2, 'обновлений: ' . $poll['updates']);
check('poll ответил 2 раза', (int)$poll['replies'] === 2, 'ответов: ' . $poll['replies']);
check('offset сохранён = 102', (int)tg_bot_state()['offset'] === 102, 'offset: ' . tg_bot_state()['offset']);
check('last_poll записан', (string)tg_bot_state()['last_poll'] !== '');

$firstOffset = null;
foreach ($GLOBALS['tg_test_calls'] as $c) {
    if ($c['method'] === 'getUpdates' && isset($c['params']['offset'])) { $firstOffset = (int)$c['params']['offset']; }
}
check('первый getUpdates ушёл без offset', $firstOffset === null, var_export($firstOffset, true));

$GLOBALS['tg_test_calls'] = array();
$poll2 = tg_bot_poll(2);
check('повторный poll ничего не отвечает', (int)$poll2['replies'] === 0);
$sentOffset = null;
foreach ($GLOBALS['tg_test_calls'] as $c) {
    if ($c['method'] === 'getUpdates') { $sentOffset = isset($c['params']['offset']) ? (int)$c['params']['offset'] : null; }
}
check('повторный getUpdates просит offset 102', $sentOffset === 102, var_export($sentOffset, true));

$GLOBALS['tg_test_fail'] = 'getUpdates';
$badPoll = tg_bot_poll(1);
check('ошибка сети попадает в отчёт', empty($badPoll['ok']) && strpos((string)$badPoll['error'], 'тестовая ошибка сети') !== false);
check('ошибка сети видна в состоянии', strpos((string)tg_bot_state()['last_error'], 'тестовая ошибка сети') !== false);
$GLOBALS['tg_test_fail'] = '';

echo "== 6. отправка и разбивка длинных сообщений ==\n";
$GLOBALS['tg_test_calls'] = array();
$longRes = tg_bot_send(555, str_repeat("строка текста\n", 800));
check('длинный текст разрезан на части', (int)$longRes['sent'] >= 2, 'частей: ' . $longRes['sent']);
$tooLong = 0;
$withMarkup = 0;
foreach ($GLOBALS['tg_test_calls'] as $c) {
    if ($c['method'] !== 'sendMessage') { continue; }
    if (strlen((string)$c['params']['text']) > 4096) { $tooLong++; }
    if ((string)($c['params']['parse_mode'] ?? '') === 'HTML') { $withMarkup++; }
}
check('ни одна часть не длиннее лимита Telegram', $tooLong === 0, 'слишком длинных: ' . $tooLong);
check('разметка HTML включена', $withMarkup === (int)$longRes['sent']);
check('пустой текст не отправляется', empty(tg_bot_send(555, '   ')['ok']));
check('нулевой chat_id отклонён', empty(tg_bot_send(0, 'x')['ok']));

echo "== 7. напоминания и дедупликация ==\n";
tg_bot_reminders_save(array('version' => 1, 'updated' => '', 'sent' => array()));
tg_bot_allow_save(array());
tg_bot_allow_add(555, 'Владелец');
$rows = array('ready' => 'тест: статья готова', 'stats' => 'тест: цифры не заполнены');
$r1 = tg_bot_reminders_send($rows);
check('первый прогон отправил оба напоминания', (int)$r1['sent'] === 2, 'отправлено: ' . $r1['sent']);
check('день отмечен в tg-reminders.json', isset(tg_bot_reminders()['sent'][date('Y-m-d')]));
$r2 = tg_bot_reminders_send($rows);
check('второй прогон в тот же день ничего не шлёт', (int)$r2['sent'] === 0);
check('второй прогон пропустил оба', (int)$r2['skipped'] === 2);

$oldDay = date('Y-m-d', strtotime('-90 days'));
$d = tg_bot_reminders();
$d['sent'][$oldDay] = array('ready');
tg_bot_reminders_save($d);
tg_bot_reminders_send(array('ready' => 'x'), date('Y-m-d', strtotime('+1 day')));
check('старые дни чистятся', !isset(tg_bot_reminders()['sent'][$oldDay]));

tg_bot_allow_save(array());
$r3 = tg_bot_reminders_send(array('ready' => 'x'), date('Y-m-d', strtotime('+2 days')));
check('без получателей — не ошибка, но и не отправка', !empty($r3['ok']) && (int)$r3['sent'] === 0);
check('причина записана понятным текстом', strpos((string)$r3['note'], 'белом списке') !== false, (string)$r3['note']);
check('напоминания собираются из данных', is_array(tg_bot_reminder_rows()));

echo "== 8. поведение без токена ==\n";
json_write(social_secrets_file(), array('version' => 1, 'updated' => date('Y-m-d H:i:s'), 'token' => '', 'bot_username' => '@CalcDoc_bot'));
$noTokenPoll = tg_bot_poll(1);
check('poll без токена не идёт в сеть', empty($noTokenPoll['ok']) && strpos((string)$noTokenPoll['error'], 'токен') !== false);
$noTokenRun = tg_bot_run(1);
check('run без токена объясняет причину', empty($noTokenRun['ok']) && strpos((string)$noTokenRun['error'], 'токен') !== false);
$direct = social_telegram_call('getMe');
check('social_telegram_call без токена — понятная ошибка', empty($direct['ok']) && strpos((string)$direct['error'], 'токен бота не задан') !== false);

echo "== 9. экранирование и чужие данные ==\n";
social_secrets_save($fakeToken, 'https://calc-doc.ru/_sysudh2xsyk/', 'https://calc-doc.ru');
$all = social_channels();
$all['channels'][] = array(
    'id' => 'test-tg-html', 'platform' => 'telegram', 'title' => '<b>Опасный</b>', 'url' => 'https://t.me/xss_test',
    'handle' => '@xss_test', 'mode' => 'manual', 'enabled' => true, 'note' => '',
    'created' => date('Y-m-d H:i:s'), 'updated' => date('Y-m-d H:i:s'),
    'last_checked' => '', 'last_ok' => '', 'last_error' => '',
);
social_channels_save($all['channels']);
tg_bot_allow_save(array());
tg_bot_allow_add(555);
$esc = tg_bot_handle_update(tg_upd(200, 555, '/stats'));
check('HTML в названии канала экранирован', strpos((string)$esc['reply'], '&lt;b&gt;') !== false);

echo "\nитог: OK " . $pass . ", FAIL " . $fail . "\n";
exit($fail === 0 ? 0 : 1);


