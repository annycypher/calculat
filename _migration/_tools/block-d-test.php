<?php
/**
 * _migration/_tools/block-d-test.php — проверка блока D (бот @CalcDoc_bot).
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-d-test.php
 *
 * Сеть не трогается: все вызовы Bot API подменяет фильтр calcdoc_tg_fake_api.
 * Опции бота (состояние, белый список, напоминания, журнал, настройки)
 * сохраняются в начале и возвращаются в конце: прогон не ломает рабочую настройку.
 */

/** Печать проверки. */
function cdd_check(string $label, bool $ok, string $extra = ''): void
{
    echo ($ok ? '  OK   ' : '  FAIL ') . $label . ($extra !== '' ? ' — ' . $extra : '') . PHP_EOL;
}

/* ── исходные значения: вернём в конце ── */
$opts = array(
    'state'     => CALCDOC_TG_STATE_OPTION,
    'users'     => CALCDOC_TG_USERS_OPTION,
    'reminders' => CALCDOC_TG_REMINDERS_OPTION,
    'log'       => CALCDOC_TG_LOG_OPTION,
    'settings'  => CALCDOC_TG_SETTINGS_OPTION,
    'bot'       => CALCDOC_SOCIAL_BOT_OPTION,
);
$backup = array();

foreach ($opts as $k => $name) {
    $backup[$k] = get_option($name, null);
}

/* Чистое состояние для проверок. */
delete_option(CALCDOC_TG_STATE_OPTION);
delete_option(CALCDOC_TG_USERS_OPTION);
delete_option(CALCDOC_TG_REMINDERS_OPTION);
delete_option(CALCDOC_TG_LOG_OPTION);
delete_option(CALCDOC_TG_SETTINGS_OPTION);
calcdoc_tg_unschedule();

$token = calcdoc_social_token();

/* Токена на локальном сайте может не быть: для проверок подставляем заведомо
   нерабочий (сеть всё равно подменена фильтром) и возвращаем опцию в конце. */
if ($token === '') {
    $bot = calcdoc_social_bot();
    $bot['token'] = '1234567890:' . str_repeat('A', 35);
    update_option(CALCDOC_SOCIAL_BOT_OPTION, $bot, false);
    $token = (string) $bot['token'];
    echo 'Токен на сайте не задан — на время проверки подставлен тестовый.' . PHP_EOL;
}

echo 'Токен бота: ' . ($token === '' ? 'не задан' : 'маска ' . calcdoc_social_token_mask($token)) . PHP_EOL;

/* ── подмена сети ── */
$GLOBALS['cdd_sent']  = array();
$GLOBALS['cdd_calls'] = array();
$GLOBALS['cdd_next']  = array();   // очередь ответов getUpdates
$GLOBALS['cdd_fail']  = '';

add_filter('calcdoc_tg_fake_api', function ($fake, $method, $params) {
    $GLOBALS['cdd_calls'][] = $method;

    if ($GLOBALS['cdd_fail'] !== '' && $method === 'getUpdates') {
        return array('ok' => false, 'data' => array(), 'error' => $GLOBALS['cdd_fail']);
    }

    if ($method === 'sendMessage') {
        $GLOBALS['cdd_sent'][] = array(
            'chat_id' => (int) ($params['chat_id'] ?? 0),
            'text'    => (string) ($params['text'] ?? ''),
            'markup'  => (string) ($params['reply_markup'] ?? ''),
        );

        return array('ok' => true, 'data' => array('result' => array('message_id' => count($GLOBALS['cdd_sent']))), 'error' => '');
    }

    if ($method === 'getUpdates') {
        $next = array_shift($GLOBALS['cdd_next']);

        return array('ok' => true, 'data' => array('result' => is_array($next) ? $next : array()), 'error' => '');
    }

    return array('ok' => true, 'data' => array('result' => true), 'error' => '');
}, 10, 3);

/* ─────────────────────────── 1. настройки ─────────────────────────── */
echo PHP_EOL . '1. настройки приёма сообщений' . PHP_EOL;

$s0 = calcdoc_tg_settings();
cdd_check('по умолчанию выключено', $s0['enabled'] === false);
cdd_check('по умолчанию 40 секунд', (int) $s0['seconds'] === 40, (string) $s0['seconds']);

calcdoc_tg_settings_save(array('enabled' => true, 'seconds' => 999));
$s1 = calcdoc_tg_settings();
cdd_check('включение сохраняется', $s1['enabled'] === true);
cdd_check('секунды ограничены потолком 50', (int) $s1['seconds'] === CALCDOC_TG_MAX_SECONDS, (string) $s1['seconds']);

calcdoc_tg_settings_save(array('enabled' => true, 'seconds' => 0));
$s2 = calcdoc_tg_settings();
cdd_check('ноль секунд не затирает прежнее', (int) $s2['seconds'] === CALCDOC_TG_MAX_SECONDS, (string) $s2['seconds']);

calcdoc_tg_settings_save(array('enabled' => false));
cdd_check('выключение сохраняется', calcdoc_tg_enabled() === false);

/* ─────────────────────────── 2. белый список ─────────────────────────── */
echo PHP_EOL . '2. белый список' . PHP_EOL;

cdd_check('пустой список — доступа нет', calcdoc_tg_allowed(1046781335) === false);

$r = calcdoc_tg_user_add(1046781335, '@AnnyCypher');
cdd_check('добавление проходит', $r['ok'] === true, $r['error']);
cdd_check('доступ появился', calcdoc_tg_allowed(1046781335) === true);

calcdoc_tg_user_add(1046781335, '@AnnyCypher');
calcdoc_tg_user_add(1046781335, '@Owner');
$u = calcdoc_tg_users();
cdd_check('повторное добавление не дублирует', count($u) === 1, 'записей ' . count($u));
cdd_check('имя обновляется', (string) $u[0]['name'] === '@Owner', (string) $u[0]['name']);

calcdoc_tg_touch(1046781335);
$u = calcdoc_tg_users();
cdd_check('last_seen пишется', (string) $u[0]['last_seen'] !== '');

$bad = calcdoc_tg_user_add(0, '');
cdd_check('ID 0 отклоняется', $bad['ok'] === false);
cdd_check('чужой ID не пропускается', calcdoc_tg_allowed(777000111) === false);

calcdoc_tg_user_add(777000111, '@Second');
cdd_check('второй человек добавлен', count(calcdoc_tg_users()) === 2);
cdd_check('отзыв доступа работает', calcdoc_tg_user_remove(777000111) === true && calcdoc_tg_allowed(777000111) === false);
cdd_check('остался один', count(calcdoc_tg_users()) === 1);

/* ─────────────────────────── 3. журнал ─────────────────────────── */
echo PHP_EOL . '3. журнал' . PHP_EOL;

calcdoc_tg_log('проверка журнала');

if ($token !== '') {
    calcdoc_tg_log('утечка ' . $token . ' в строке');
    $lines = implode("\n", calcdoc_tg_log_lines(10));
    cdd_check('токен в журнале вырезан', strpos($lines, $token) === false && strpos($lines, '[токен]') !== false);
}

for ($i = 0; $i < CALCDOC_TG_LOG_SIZE + 20; $i++) {
    calcdoc_tg_log('строка ' . $i);
}

cdd_check('журнал ограничен по размеру', count(calcdoc_tg_log_lines(1000)) <= CALCDOC_TG_LOG_SIZE,
    (string) count(calcdoc_tg_log_lines(1000)));

/* ─────────────────────────── 4. состояние ─────────────────────────── */
echo PHP_EOL . '4. состояние long polling' . PHP_EOL;

$st = calcdoc_tg_state();
cdd_check('пустое состояние — нули', (int) $st['offset'] === 0 && (int) $st['updates'] === 0);

calcdoc_tg_state_save(array('offset' => 2504714, 'updates' => 5, 'replies' => 5, 'last_poll' => '2026-10-26 05:03:07'));
$st = calcdoc_tg_state();
cdd_check('offset сохраняется', (int) $st['offset'] === 2504714, (string) $st['offset']);
cdd_check('счётчики сохраняются', (int) $st['updates'] === 5 && (int) $st['replies'] === 5);

/* ─────────────────────────── 5. тексты ─────────────────────────── */
echo PHP_EOL . '5. тексты команд' . PHP_EOL;

$statsText = calcdoc_tg_stats_text(CALCDOC_SOCIAL_DELTA_DAYS);
cdd_check('/stats: заголовок', strpos($statsText, 'Соцсети — сводка') !== false);
cdd_check('/stats: итог Σ', strpos($statsText, 'Σ ') !== false);
cdd_check('/stats: блок сайта', strpos($statsText, 'Сайт') !== false);
cdd_check('/stats: каналы с эмодзи', preg_match('/📢|🟦|🟣|📸|⚡|🟩|🌐/u', $statsText) === 1);
cdd_check('/stats: длина в лимит Telegram', mb_strlen($statsText) < 4096, (string) mb_strlen($statsText));

$queueText = calcdoc_tg_queue_text();
cdd_check('/queue: заголовок', strpos($queueText, 'Очередь статей') !== false);
cdd_check('/queue: про созревшие', strpos($queueText, 'Созревших статей нет') !== false
    || strpos($queueText, 'Опубликовать созревшие') !== false);

$postsText = calcdoc_tg_posts_text(CALCDOC_SOCIAL_SUMMARY_DAYS);
cdd_check('/posts: заголовок', strpos($postsText, 'Отправки статей') !== false);

$helpText = calcdoc_tg_help_text();
cdd_check('/help: перечисляет команды', strpos($helpText, '/stats') !== false && strpos($helpText, '/queue') !== false);

$menu = calcdoc_tg_menu_keyboard();
cdd_check('меню: первая строка — две команды', count($menu[0]) === 2 && $menu[0][0]['callback_data'] === '/stats');
cdd_check('меню: последняя кнопка — панель', strpos((string) end($menu)[0]['url'], 'page=calcdoc-social') !== false);

$withUrl = 0;

foreach (calcdoc_social_channels_enabled() as $c) {
    if ((string) $c['url'] !== '' || (string) $c['handle'] !== '') {
        $withUrl++;
    }
}

cdd_check('меню: кнопка на каждый канал с адресом + панель',
    count($menu) === $withUrl + 2, 'строк ' . count($menu) . ', каналов с адресом ' . $withUrl);

$allRowsOk = true;

foreach ($menu as $row) {
    foreach ($row as $btn) {
        if ((string) $btn['text'] === '' || ((string) $btn['url'] === '' && (string) ($btn['callback_data'] ?? '') === '')) {
            $allRowsOk = false;
        }
    }
}

cdd_check('меню: у каждой кнопки есть текст и действие', $allRowsOk);

/* ─────────────────────────── 6. обработка сообщений ─────────────────────────── */
echo PHP_EOL . '6. обработка сообщений' . PHP_EOL;

$owner  = (int) calcdoc_tg_users()[0]['id'];
$msg    = function (int $from, string $text, int $update = 1): array {
    return array(
        'update_id' => $update,
        'message'   => array(
            'message_id' => 10 + $update,
            'chat'       => array('id' => $from),
            'from'       => array('id' => $from),
            'text'       => $text,
        ),
    );
};

$one = calcdoc_tg_handle_update($msg($owner, '/start'));
cdd_check('владелец: /start отвечает', (string) $one['reply'] !== '' && (int) $one['chat_id'] === $owner);
cdd_check('владелец: /start даёт меню', count($one['keyboard']) > 0);

$one = calcdoc_tg_handle_update($msg(999888777, '/start'));
cdd_check('незнакомец: /start показывает ID', strpos((string) $one['reply'], '999888777') !== false);
cdd_check('незнакомец: меню не выдаётся', count($one['keyboard']) === 0);

$one = calcdoc_tg_handle_update($msg(999888777, '/stats'));
cdd_check('незнакомец: /stats закрыт', strpos((string) $one['reply'], 'Нет доступа') !== false);

$one = calcdoc_tg_handle_update($msg($owner, '/stats'));
cdd_check('владелец: /stats отвечает цифрами', strpos((string) $one['reply'], 'Соцсети — сводка') !== false);

$one = calcdoc_tg_handle_update($msg($owner, '/stats@CalcDoc_bot'));
cdd_check('команда с @ботом разбирается', (string) $one['command'] === '/stats');

$one = calcdoc_tg_handle_update($msg($owner, '/queue'));
cdd_check('владелец: /queue', strpos((string) $one['reply'], 'Очередь статей') !== false);

$one = calcdoc_tg_handle_update($msg($owner, '/menu'));
cdd_check('владелец: /menu с кнопками', strpos((string) $one['reply'], 'Меню CalcDoc') !== false && count($one['keyboard']) > 0);

$one = calcdoc_tg_handle_update($msg($owner, 'привет'));
cdd_check('неизвестный текст — подсказка', strpos((string) $one['reply'], 'Такой команды не знаю') !== false);

$one = calcdoc_tg_handle_update(array(
    'update_id'      => 50,
    'callback_query' => array(
        'id'      => 'cb-1',
        'from'    => array('id' => $owner),
        'data'    => '/stats',
        'message' => array('message_id' => 99, 'chat' => array('id' => $owner)),
    ),
));
cdd_check('нажатие кнопки = команда', (string) $one['command'] === '/stats' && (string) $one['callback_id'] === 'cb-1');
cdd_check('нажатие кнопки: chat_id из сообщения', (int) $one['chat_id'] === $owner);

cdd_check('пустое обновление не падает', calcdoc_tg_handle_update(array())['chat_id'] === 0);

/* ─────────────────────────── 7. long polling ─────────────────────────── */
echo PHP_EOL . '7. long polling (сеть подменена)' . PHP_EOL;

if ($token === '') {
    $p = calcdoc_tg_poll(1);
    cdd_check('без токена опрос не идёт', $p['ok'] === false && strpos((string) $p['error'], 'токен') !== false);
} else {
    /* offset начинаем с нуля, чтобы проверить его рост. */
    calcdoc_tg_state_save(array());
    $GLOBALS['cdd_sent']  = array();
    $GLOBALS['cdd_calls'] = array();
    $GLOBALS['cdd_next']  = array(
        array($msg($owner, '/menu', 2504714), $msg(999888777, '/start', 2504715)),
        array(),
    );

    $p = calcdoc_tg_poll(1);
    cdd_check('опрос: два обновления', (int) $p['updates'] === 2, (string) $p['updates']);
    cdd_check('опрос: два ответа', (int) $p['replies'] === 2, (string) $p['replies']);
    cdd_check('опрос: ответы отправлены в чат', count($GLOBALS['cdd_sent']) === 2, 'отправок ' . count($GLOBALS['cdd_sent']));

    $st = calcdoc_tg_state();
    cdd_check('offset сдвинут за последнее сообщение', (int) $st['offset'] === 2504716, (string) $st['offset']);
    cdd_check('last_poll записан', (string) $st['last_poll'] !== '');

    /* Ошибка сети: состояние должно сохранить текст ошибки, а не потерять offset. */
    $GLOBALS['cdd_fail'] = 'сеть недоступна: тест';
    $p2 = calcdoc_tg_poll(1);
    cdd_check('ошибка getUpdates ловится', $p2['ok'] === false && strpos((string) $p2['error'], 'тест') !== false);
    $st = calcdoc_tg_state();
    cdd_check('offset не сбрасывается после ошибки', (int) $st['offset'] === 2504716, (string) $st['offset']);
    cdd_check('last_error записан', strpos((string) $st['last_error'], 'тест') !== false);
    $GLOBALS['cdd_fail'] = '';
}

/* ─────────────────────────── 8. напоминания ─────────────────────────── */
echo PHP_EOL . '8. напоминания' . PHP_EOL;

$rows = calcdoc_tg_reminder_rows();
cdd_check('набор напоминаний — массив', is_array($rows));
cdd_check('ключи только известные', count(array_diff(array_keys($rows), array('ready', 'published', 'cover', 'digest'))) === 0,
    implode(',', array_keys($rows)));

$today = current_time('Y-m-d');
calcdoc_tg_reminders_save(array('sent' => array()));

$GLOBALS['cdd_sent'] = array();
$send1 = calcdoc_tg_reminders_send(array('ready' => 'тест: созрела статья'), $today);
cdd_check('напоминание отправлено', (int) $send1['sent'] === 1, 'sent ' . $send1['sent']);
cdd_check('сообщение ушло в белый список', count($GLOBALS['cdd_sent']) === 1);

$send2 = calcdoc_tg_reminders_send(array('ready' => 'тест: созрела статья'), $today);
cdd_check('повтор в тот же день не дублируется', (int) $send2['sent'] === 0 && (int) $send2['skipped'] === 1,
    'sent ' . $send2['sent'] . ', skipped ' . $send2['skipped']);

$mem = calcdoc_tg_reminders();
cdd_check('факт отправки записан по дате', in_array('ready', $mem['sent'][$today], true));

/* Пустой белый список: отправлять некому, но и падать нельзя. */
$usersBackup = calcdoc_tg_users();
calcdoc_tg_users_save(array());
$send3 = calcdoc_tg_reminders_send(array('digest' => 'тест: дайджест'), $today);
cdd_check('пустой белый список — пропуск с пояснением', (int) $send3['sent'] === 0 && (string) $send3['note'] !== '');
calcdoc_tg_users_save($usersBackup);

/* Старые дни чистятся. */
$old = calcdoc_social_add_days($today, -(CALCDOC_TG_REMIND_KEEP + 10));
$mem = calcdoc_tg_reminders();
$mem['sent'][$old] = array('ready');
calcdoc_tg_reminders_save($mem);
calcdoc_tg_reminders_send(array('digest' => 'тест: чистка'), $today);
$mem = calcdoc_tg_reminders();
cdd_check('история старше 60 дней чистится', !isset($mem['sent'][$old]));

/* ─────────────────────────── 9. запуск и расписание ─────────────────────────── */
echo PHP_EOL . '9. запуск и расписание' . PHP_EOL;

$sch = calcdoc_tg_cron_schedules(array());
cdd_check('свой интервал 5 минут зарегистрирован', isset($sch[CALCDOC_TG_CRON_SCHEDULE])
    && (int) $sch[CALCDOC_TG_CRON_SCHEDULE]['interval'] === 300);

calcdoc_tg_settings_save(array('enabled' => false));
calcdoc_tg_unschedule();
calcdoc_tg_schedule();
cdd_check('выключено — событие не ставится', wp_next_scheduled(CALCDOC_TG_CRON_HOOK) === false);

$callsBefore = count($GLOBALS['cdd_calls']);
$runOff      = calcdoc_tg_run(1);
cdd_check('выключено — проход пропущен', $runOff['skipped'] === true);
cdd_check('выключено — ни одного запроса в сеть', count($GLOBALS['cdd_calls']) === $callsBefore);

$runOff2 = calcdoc_tg_run(1);
cdd_check('повторно выключено — снова пропуск', $runOff2['skipped'] === true);
cdd_check('пока выключено, сеть не трогается', count($GLOBALS['cdd_calls']) === $callsBefore);

calcdoc_tg_settings_save(array('enabled' => true, 'seconds' => 1));
calcdoc_tg_schedule();
cdd_check('включено — событие поставлено', wp_next_scheduled(CALCDOC_TG_CRON_HOOK) !== false);

$cron = calcdoc_tg_cron_state();
cdd_check('экран видит расписание', $cron['scheduled'] === true && $cron['next'] !== '');

if ($token !== '') {
    $GLOBALS['cdd_next'] = array(array(), array());
    $runOn = calcdoc_tg_run(1);
    cdd_check('включено — проход выполняется', $runOn['skipped'] === false);
    cdd_check('включено — напоминания отработали', isset($runOn['reminders']) && (int) $runOn['reminders'] >= 0);
}

calcdoc_tg_unschedule();

/* ─────────────────────────── 10. доступ ─────────────────────────── */
echo PHP_EOL . '10. экран и права' . PHP_EOL;

$src = (string) file_get_contents(CALCDOC_CORE_DIR . '/inc/admin.php');
cdd_check('экран: карточка «Белый список бота»', strpos($src, 'Белый список бота') !== false);
cdd_check('экран: кнопка включения приёма', strpos($src, 'Включить приём сообщений') !== false);
cdd_check('экран: nonce у каждого действия',
    substr_count($src, "wp_nonce_field('calcdoc_tg_") >= 3, 'найдено ' . substr_count($src, "wp_nonce_field('calcdoc_tg_"));
cdd_check('экран: действия под admin_post', substr_count($src, "add_action('admin_post_calcdoc_tg_") === 3,
    'найдено ' . substr_count($src, "add_action('admin_post_calcdoc_tg_"));

$bot = (string) file_get_contents(CALCDOC_CORE_DIR . '/inc/bot.php');
cdd_check('бот: вебхук не используется', strpos($bot, 'setWebhook') === false);
cdd_check('бот: токен нигде не печатается целиком', strpos($bot, "echo \$token") === false);
cdd_check('бот: long polling с offset', strpos($bot, "'offset'") !== false && strpos($bot, "'timeout'") !== false);

/* ─────────────────────────── очистка ─────────────────────────── */
echo PHP_EOL . 'очистка' . PHP_EOL;

foreach ($backup as $k => $value) {
    $name = $opts[$k];

    if ($value === null) {
        delete_option($name);
        continue;
    }

    update_option($name, $value, false);
}

calcdoc_tg_unschedule();

if (is_int($hadCron) && $hadCron > 0) {
    wp_schedule_event($hadCron, CALCDOC_TG_CRON_SCHEDULE, CALCDOC_TG_CRON_HOOK);
}

echo '  OK   опции бота возвращены к исходным' . PHP_EOL;
echo '  OK   расписание возвращено: ' . (wp_next_scheduled(CALCDOC_TG_CRON_HOOK) ? 'событие есть' : 'события нет') . PHP_EOL;
