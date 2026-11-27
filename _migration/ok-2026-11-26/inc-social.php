<?php
/**
 * Соцсети и каналы (БЛОК C карты переноса, map-transfer.md §1 строка 26 —
 * раздел 26 «Соцсети» старой панели, файл social.php + inc/social.php).
 *
 * Что здесь живёт:
 *   — реестр каналов (Telegram, ВК, MAX, WhatsApp, Instagram, Дзен, vc.ru, YouTube,
 *     «Другая площадка») в опции calcdoc_social_channels — замена channels.json;
 *   — история цифр: таблица wp_cd_social_snapshots, один снимок на канал в сутки,
 *     просмотры накопительные, хранение 365 дней (было stats-history.json);
 *   — отметки «статья отправлена в канал»: таблица wp_cd_social_marks
 *     (было posts-log.json);
 *   — сбор подписчиков Telegram через Bot API: только по cron и по кнопке
 *     «Обновить цифры сейчас», обычный показ экрана сеть не трогает;
 *   — токен бота: опция calcdoc_social_bot, на экран попадает только маской.
 *
 * Чего здесь нет: бот @CalcDoc_bot (long polling, белый список, напоминания) —
 * это блок D; перенос старых JSON-файлов — блок E. Но calcdoc_social_import()
 * уже принимает их содержимое: без него блок C нечем проверить на данных.
 *
 * Почему автоматически собирается только Telegram: getChatMemberCount доступен
 * боту без ключей. ВК/MAX/Instagram/Дзен закрыты своими ключами и согласованиями,
 * у сообществ WhatsApp открытого API нет вовсе — для них режим manual, зато
 * история, дельты и графики считаются одинаково.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const CALCDOC_SOCIAL_CHANNELS_OPTION = 'calcdoc_social_channels';
const CALCDOC_SOCIAL_BOT_OPTION      = 'calcdoc_social_bot';
const CALCDOC_SOCIAL_LOG_OPTION      = 'calcdoc_social_log';
const CALCDOC_SOCIAL_LOG_SIZE        = 40;
const CALCDOC_SOCIAL_CRON_HOOK       = 'calcdoc_social_daily';

/** Сколько дней истории храним (было «храним 365 дней» в inc/social.php панели). */
const CALCDOC_SOCIAL_HISTORY_DAYS = 365;
/** Окно прироста в карточке канала. */
const CALCDOC_SOCIAL_DELTA_DAYS = 7;
/** Окно сводки и большого графика. */
const CALCDOC_SOCIAL_SUMMARY_DAYS = 30;

/* ── журнал ── */

/**
 * Строка в журнал соцсетей (опция, свежие сверху). Токен сюда не попадает:
 * вызывающий код передаёт уже очищенный текст.
 */
function calcdoc_social_log(string $line): void
{
    $lines = get_option(CALCDOC_SOCIAL_LOG_OPTION, array());

    if (!is_array($lines)) {
        $lines = array();
    }

    array_unshift($lines, current_time('Y-m-d H:i:s') . ' ' . $line);

    update_option(CALCDOC_SOCIAL_LOG_OPTION, array_slice($lines, 0, CALCDOC_SOCIAL_LOG_SIZE), false);
}

/**
 * Последние строки журнала (свежие сверху).
 *
 * @return string[]
 */
function calcdoc_social_log_lines(int $limit = 10): array
{
    $lines = get_option(CALCDOC_SOCIAL_LOG_OPTION, array());

    if (!is_array($lines)) {
        return array();
    }

    return array_slice(array_map('strval', $lines), 0, $limit);
}

/* ── площадки ── */

/**
 * Каталог площадок. auto=true — умеем собирать цифры сами (сейчас только Telegram).
 *
 * @return array<string, array{title: string, color: string, short: string, auto: bool, hint: string}>
 */
function calcdoc_social_platforms(): array
{
    return array(
        'telegram'  => array('title' => 'Telegram',  'color' => '#2aabee', 'short' => 'TG',  'auto' => true,  'hint' => 'подписчиков берём из API бота, просмотры — вручную'),
        'vk'        => array('title' => 'ВКонтакте', 'color' => '#0077ff', 'short' => 'VK',  'auto' => false, 'hint' => 'нужен ключ сообщества — пока вносим цифры вручную'),
        'ok'        => array('title' => 'Одноклассники', 'color' => '#ee8208', 'short' => 'ОК', 'auto' => false, 'hint' => 'группа в ОК: подписчиков и просмотры вносим вручную, посты публикуем руками'),
        'max'       => array('title' => 'MAX',       'color' => '#7b4dff', 'short' => 'MAX', 'auto' => false, 'hint' => 'мессенджер MAX — цифры вручную'),
        'whatsapp'  => array('title' => 'WhatsApp',  'color' => '#25d366', 'short' => 'WA',  'auto' => false, 'hint' => 'у сообществ WhatsApp открытого API нет — участников вносим вручную'),
        'instagram' => array('title' => 'Instagram', 'color' => '#e1306c', 'short' => 'IG',  'auto' => false, 'hint' => 'цифры вручную'),
        'dzen'      => array('title' => 'Дзен',      'color' => '#1c1c1c', 'short' => 'Д',   'auto' => false, 'hint' => 'цифры вручную'),
        'vc'        => array('title' => 'vc.ru',     'color' => '#ff5a5f', 'short' => 'VC',  'auto' => false, 'hint' => 'цифры вручную'),
        'youtube'   => array('title' => 'YouTube',   'color' => '#ff0000', 'short' => 'YT',  'auto' => false, 'hint' => 'цифры вручную'),
        'other'     => array('title' => 'Другая площадка', 'color' => '#6b6480', 'short' => '•', 'auto' => false, 'hint' => 'цифры вручную'),
    );
}

/**
 * Площадка по ключу: неизвестный ключ → «Другая площадка».
 *
 * @return array{key: string, title: string, color: string, short: string, auto: bool, hint: string}
 */
function calcdoc_social_platform(string $key): array
{
    $all = calcdoc_social_platforms();
    $use = isset($all[$key]) ? $key : 'other';

    return array_merge(array('key' => $use), $all[$use]);
}

/**
 * Цветной круг с коротким обозначением — та же иконка, что в старой панели,
 * только без внешних картинок и шрифтов.
 */
function calcdoc_social_icon(string $platform, int $size = 34): string
{
    $p  = calcdoc_social_platform($platform);
    $fs = mb_strlen($p['short']) > 2 ? 11 : 14;

    return '<svg class="cd-soc-ico" width="' . (int) $size . '" height="' . (int) $size
        . '" viewBox="0 0 40 40" aria-hidden="true">'
        . '<circle cx="20" cy="20" r="20" fill="' . esc_attr($p['color']) . '"/>'
        . '<text x="20" y="' . (20 + (int) round($fs * 0.36)) . '" text-anchor="middle" font-size="' . $fs . '"'
        . ' font-family="Arial,sans-serif" font-weight="700" fill="#ffffff">' . esc_html($p['short']) . '</text></svg>';
}

/**
 * Плашка состояния канала: АВТО / РУЧНОЙ / ОШИБКА / выключен.
 * Живёт рядом с данными, а не на экране: это состояние реестра, а не вёрстка.
 *
 * @param array<string, mixed> $c
 */
function calcdoc_social_badge(array $c): string
{
    if (empty($c['enabled'])) {
        return '<span class="cd-badge cd-badge-mut">выключен</span>';
    }

    if ((string) $c['last_error'] !== '') {
        return '<span class="cd-badge cd-badge-bad">ОШИБКА</span>';
    }

    if ((string) $c['mode'] === 'auto') {
        return '<span class="cd-badge cd-badge-ok">АВТО</span>';
    }

    return '<span class="cd-badge cd-badge-vio">РУЧНОЙ</span>';
}

/* ── служебное: даты ── */

/**
 * Дата + N дней (Y-m-d). Считается в UTC, чтобы пояс сервера не съедал сутки.
 */
function calcdoc_social_add_days(string $date, int $days): string
{
    $tz = new DateTimeZone('UTC');
    $d  = new DateTimeImmutable(substr($date, 0, 10) . ' 00:00:00', $tz);

    return $d->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
}

/**
 * Сегодня по времени сайта (Y-m-d).
 */
function calcdoc_social_today(): string
{
    return (string) current_time('Y-m-d');
}

/**
 * Русский слаг для id канала: у старой панели id был «ch-tele-telegram-kanal-calcdoc».
 * Транслитерация своя: sanitize_title() кириллицу не переводит.
 */
function calcdoc_social_slug(string $text): string
{
    $map = array(
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    );

    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = strtr($text, $map);
    $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');

    return $text !== '' ? substr($text, 0, 48) : 'channel';
}

/**
 * Новый id канала: «ch-» + первые 4 буквы площадки + слаг названия.
 * Совпадение с существующим — добавляем номер, чтобы не потерять историю.
 */
function calcdoc_social_new_id(string $platform, string $title, array $existing = array()): string
{
    $platform = calcdoc_social_platform($platform)['key'];
    $base     = 'ch-' . substr($platform, 0, 4) . '-' . calcdoc_social_slug($title);
    $id       = $base;
    $n        = 2;

    while (in_array($id, $existing, true)) {
        $id = $base . '-' . $n;
        $n++;
    }

    return $id;
}

/* ── реестр каналов ── */

/**
 * Пустая запись канала: один набор полей и после импорта, и после создания.
 *
 * @return array<string, mixed>
 */
function calcdoc_social_channel_defaults(string $id): array
{
    return array(
        'id'           => $id,
        'platform'     => 'other',
        'title'        => $id,
        'url'          => '',
        'handle'       => '',
        'mode'         => 'manual',
        'enabled'      => true,
        'note'         => '',
        'created'      => '',
        'updated'      => '',
        'last_checked' => '',
        'last_ok'      => '',
        'last_error'   => '',
    );
}

/**
 * Все каналы реестра (порядок — как добавлены).
 *
 * @return array<int, array<string, mixed>>
 */
function calcdoc_social_channels(): array
{
    $raw = get_option(CALCDOC_SOCIAL_CHANNELS_OPTION, array());

    if (!is_array($raw)) {
        return array();
    }

    $out = array();

    foreach ($raw as $row) {
        if (!is_array($row) || (string) ($row['id'] ?? '') === '') {
            continue;
        }

        $out[] = array_merge(calcdoc_social_channel_defaults((string) $row['id']), $row);
    }

    return $out;
}

/**
 * Сохранить реестр целиком.
 *
 * @param array<int, array<string, mixed>> $channels
 */
function calcdoc_social_channels_save(array $channels): bool
{
    return (bool) update_option(CALCDOC_SOCIAL_CHANNELS_OPTION, array_values($channels), false);
}

/**
 * Один канал или null.
 *
 * @return array<string, mixed>|null
 */
function calcdoc_social_channel(string $id): ?array
{
    foreach (calcdoc_social_channels() as $row) {
        if ((string) $row['id'] === $id) {
            return $row;
        }
    }

    return null;
}

/**
 * Только включённые каналы — по ним считаются сводки и графики.
 *
 * @return array<int, array<string, mixed>>
 */
function calcdoc_social_channels_enabled(): array
{
    $out = array();

    foreach (calcdoc_social_channels() as $row) {
        if (!empty($row['enabled'])) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Handle Telegram из ссылки или @username: '@calc_doc' либо ''.
 */
function calcdoc_social_telegram_handle(string $raw): string
{
    $raw = trim($raw);

    if ($raw === '') {
        return '';
    }

    if (preg_match('#t\.me/([A-Za-z0-9_]{4,})#i', $raw, $m)) {
        return '@' . $m[1];
    }

    $raw = ltrim($raw, '@');

    if (preg_match('#^[A-Za-z0-9_]{4,}$#', $raw)) {
        return '@' . $raw;
    }

    return '';
}

/**
 * Добавить или обновить канал. Один вход для формы «+ Добавить канал»
 * и для формы «Настроить».
 *
 * @param array<string, mixed> $in
 * @return array{ok: bool, id: string, error: string}
 */
function calcdoc_social_channel_save(array $in): array
{
    $id       = isset($in['id']) ? sanitize_text_field((string) $in['id']) : '';
    $title    = isset($in['title']) ? sanitize_text_field((string) $in['title']) : '';
    $platform = isset($in['platform']) ? (string) $in['platform'] : 'other';
    $platform = calcdoc_social_platform($platform)['key'];
    $url      = isset($in['url']) ? esc_url_raw(trim((string) $in['url'])) : '';
    $handleIn = isset($in['handle']) ? trim((string) $in['handle']) : '';
    $note     = isset($in['note']) ? sanitize_text_field((string) $in['note']) : '';
    $mode     = (isset($in['mode']) && (string) $in['mode'] === 'auto') ? 'auto' : 'manual';

    if ($title === '') {
        return array('ok' => false, 'id' => $id, 'error' => 'У канала должно быть название — иначе его не узнать в меню и отчётах.');
    }

    if (!calcdoc_social_platform($platform)['auto']) {
        $mode = 'manual';
    }

    $handle = $platform === 'telegram'
        ? calcdoc_social_telegram_handle($handleIn !== '' ? $handleIn : $url)
        : sanitize_text_field($handleIn);

    if ($platform === 'telegram' && $handle !== '' && $url === '') {
        $url = 'https://t.me/' . ltrim($handle, '@');
    }

    $all      = calcdoc_social_channels();
    $existing = null;

    foreach ($all as $row) {
        if ((string) $row['id'] === $id && $id !== '') {
            $existing = $row;
            break;
        }
    }

    if ($existing === null && isset($in['create']) && $in['create']) {
        $ids = array();

        foreach ($all as $row) {
            $ids[] = (string) $row['id'];
        }

        $id = calcdoc_social_new_id($platform, $title, $ids);

        if ($id === '') {
            return array('ok' => false, 'id' => '', 'error' => 'Не удалось собрать id канала.');
        }
    }

    $now  = current_time('mysql');
    $base = $existing !== null ? $existing : calcdoc_social_channel_defaults($id);

    $row = array_merge($base, array(
        'id'       => $id,
        'platform' => $existing !== null ? (string) $base['platform'] : $platform,
        'title'    => $title,
        'url'      => $url,
        'handle'   => $handle,
        'mode'     => $mode,
        'note'     => $note,
        'enabled'  => isset($in['enabled']) ? (bool) $in['enabled'] : (bool) $base['enabled'],
        'updated'  => $now,
    ));

    if ($existing === null) {
        $row['created'] = $now;
        $row['mode']    = $mode;
    } elseif ($mode === 'auto') {
        $row['last_error'] = '';
    }

    $saved = false;

    foreach ($all as $i => $old) {
        if ((string) $old['id'] === $id) {
            $all[$i] = $row;
            $saved   = true;
            break;
        }
    }

    if (!$saved) {
        $all[] = $row;
    }

    if (!calcdoc_social_channels_save($all)) {
        return array('ok' => false, 'id' => $id, 'error' => 'Не удалось сохранить реестр каналов.');
    }

    calcdoc_social_log(($existing === null ? 'добавлен канал' : 'канал изменён') . ': «' . $title . '» (' . $id . ')');

    return array('ok' => true, 'id' => $id, 'error' => '');
}

/**
 * Удалить канал из реестра. Авто-канал не удаляем: у него есть собранная история.
 *
 * @return array{ok: bool, error: string}
 */
function calcdoc_social_channel_delete(string $id): array
{
    $row = calcdoc_social_channel($id);

    if ($row === null) {
        return array('ok' => false, 'error' => 'Канал не найден.');
    }

    if ((string) $row['mode'] === 'auto') {
        return array('ok' => false, 'error' => 'Авто-канал не удаляем: у него есть собранная история. Выключите его — цифры останутся, шум уйдёт.');
    }

    $keep = array();

    foreach (calcdoc_social_channels() as $old) {
        if ((string) $old['id'] !== $id) {
            $keep[] = $old;
        }
    }

    if (!calcdoc_social_channels_save($keep)) {
        return array('ok' => false, 'error' => 'Не удалось сохранить реестр каналов.');
    }

    calcdoc_social_log('канал удалён из реестра: «' . (string) $row['title'] . '» (' . $id . ')');

    return array('ok' => true, 'error' => '');
}

/* ── история цифр ── */

/**
 * Записать снимок канала за дату. Один снимок на канал в сутки: цифры того же
 * дня обновляются, а не дублируются. null = «это поле не трогать».
 *
 * @param int|null $subs
 * @param int|null $views
 */
function calcdoc_social_snapshot_put(string $channel_id, string $date, $subs, $views, string $source = 'manual'): bool
{
    global $wpdb;

    $channel_id = sanitize_text_field($channel_id);

    if ($channel_id === '') {
        return false;
    }

    $date = preg_match('#^\d{4}-\d{2}-\d{2}$#', $date) ? $date : calcdoc_social_today();

    if ($subs === null && $views === null) {
        return false;
    }

    $table = calcdoc_core_table('social_snapshots');
    $now   = current_time('mysql');
    $row   = $wpdb->get_row($wpdb->prepare(
        "SELECT id FROM {$table} WHERE channel_id = %s AND snap_date = %s",
        $channel_id,
        $date
    ), ARRAY_A);

    if (is_array($row)) {
        $data    = array('source' => $source, 'updated_at' => $now);
        $formats = array('%s', '%s');

        if ($subs !== null) {
            $data['subscribers'] = (int) $subs;
            $formats[]           = '%d';
        }

        if ($views !== null) {
            $data['views'] = (int) $views;
            $formats[]     = '%d';
        }

        $ok = $wpdb->update($table, $data, array('id' => (int) $row['id']), $formats, array('%d'));
    } else {
        $ok = $wpdb->insert($table, array(
            'channel_id'  => $channel_id,
            'snap_date'   => $date,
            'subscribers' => $subs === null ? null : (int) $subs,
            'views'       => $views === null ? null : (int) $views,
            'source'      => $source,
            'updated_at'  => $now,
        ), array('%s', '%s', '%d', '%d', '%s', '%s'));
    }

    $edge = calcdoc_social_add_days(calcdoc_social_today(), -CALCDOC_SOCIAL_HISTORY_DAYS);
    $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE snap_date < %s", $edge));

    return $ok !== false;
}

/**
 * История одного канала: date => снимок.
 *
 * @return array<string, array<string, mixed>>
 */
function calcdoc_social_history(string $channel_id): array
{
    global $wpdb;

    if ($channel_id === '') {
        return array();
    }

    $table = calcdoc_core_table('social_snapshots');
    $rows  = $wpdb->get_results($wpdb->prepare(
        "SELECT snap_date, subscribers, views, source, updated_at FROM {$table}"
        . ' WHERE channel_id = %s ORDER BY snap_date ASC',
        $channel_id
    ), ARRAY_A);

    $out = array();

    foreach ((array) $rows as $row) {
        $date         = (string) $row['snap_date'];
        $out[$date]   = array(
            'date'        => $date,
            'subscribers' => $row['subscribers'] === null ? null : (int) $row['subscribers'],
            'views'       => $row['views'] === null ? null : (int) $row['views'],
            'source'      => (string) $row['source'],
            'updated'     => (string) $row['updated_at'],
        );
    }

    return $out;
}

/**
 * Последнее известное значение метрики на дату или раньше (null — данных нет).
 *
 * @return int|null
 */
function calcdoc_social_value_at(string $channel_id, string $date, string $metric = 'subscribers')
{
    $best = null;

    foreach (calcdoc_social_history($channel_id) as $d => $row) {
        if ($d > $date || !isset($row[$metric]) || $row[$metric] === null) {
            continue;
        }

        $best = (int) $row[$metric];
    }

    return $best;
}

/**
 * Свежий снимок канала (последний по дате) или null.
 *
 * @return array<string, mixed>|null
 */
function calcdoc_social_latest(string $channel_id): ?array
{
    $days = calcdoc_social_history($channel_id);

    if (count($days) === 0) {
        return null;
    }

    $dates = array_keys($days);
    sort($dates);

    return $days[(string) end($dates)];
}

/**
 * Прирост метрики за N дней (сегодня минус значение на дату N дней назад).
 * null — данных мало: без прошлого снимка прирост не выдумываем.
 *
 * @return int|null
 */
function calcdoc_social_delta(string $channel_id, string $metric = 'subscribers', int $days = CALCDOC_SOCIAL_DELTA_DAYS)
{
    $today = calcdoc_social_today();
    $now   = calcdoc_social_value_at($channel_id, $today, $metric);
    $was   = calcdoc_social_value_at($channel_id, calcdoc_social_add_days($today, -$days), $metric);

    if ($now === null || $was === null) {
        return null;
    }

    return (int) $now - (int) $was;
}

/**
 * Ряд за N дней: date => значение|null. Дни без записи тянем вперёд последним
 * известным — иначе график рвётся на каждом пропуске.
 *
 * @return array<string, int|null>
 */
function calcdoc_social_series(string $channel_id, int $days = CALCDOC_SOCIAL_SUMMARY_DAYS, string $metric = 'subscribers'): array
{
    $days = max(2, min(CALCDOC_SOCIAL_HISTORY_DAYS, $days));
    $map  = calcdoc_social_history($channel_id);
    $out  = array();
    $last = null;

    for ($i = $days - 1; $i >= 0; $i--) {
        $d = calcdoc_social_add_days(calcdoc_social_today(), -$i);

        if (isset($map[$d][$metric]) && $map[$d][$metric] !== null) {
            $last = (int) $map[$d][$metric];
        }

        $out[$d] = $last;
    }

    return $out;
}

/**
 * Итоги по включённым каналам: сумма подписчиков и прирост просмотров за N дней.
 *
 * @return array{channels: int, subscribers: int, views_now: int, views_delta: int|null, days: int}
 */
function calcdoc_social_totals(int $days = CALCDOC_SOCIAL_DELTA_DAYS): array
{
    $subs     = 0;
    $viewsNow = 0;
    $viewsWas = 0;
    $viewsOk  = false;
    $channels = calcdoc_social_channels_enabled();
    $today    = calcdoc_social_today();
    $wasDate  = calcdoc_social_add_days($today, -$days);

    foreach ($channels as $c) {
        $id = (string) $c['id'];

        $v = calcdoc_social_value_at($id, $today, 'subscribers');

        if ($v !== null) {
            $subs += (int) $v;
        }

        $now = calcdoc_social_value_at($id, $today, 'views');
        $was = calcdoc_social_value_at($id, $wasDate, 'views');

        if ($now !== null) {
            $viewsNow += (int) $now;
        }

        if ($was !== null) {
            $viewsWas += (int) $was;
            $viewsOk   = true;
        }
    }

    return array(
        'channels'    => count($channels),
        'subscribers' => $subs,
        'views_now'   => $viewsNow,
        'views_delta' => $viewsOk ? ($viewsNow - $viewsWas) : null,
        'days'        => $days,
    );
}

/**
 * Общий ряд подписчиков (сумма по включённым каналам) за N дней.
 *
 * @return array<string, int|null>
 */
function calcdoc_social_total_series(int $days = CALCDOC_SOCIAL_SUMMARY_DAYS): array
{
    $sum = array();

    foreach (calcdoc_social_channels_enabled() as $c) {
        foreach (calcdoc_social_series((string) $c['id'], $days, 'subscribers') as $d => $v) {
            if ($v === null) {
                continue;
            }

            $sum[$d] = (isset($sum[$d]) ? (int) $sum[$d] : 0) + (int) $v;
        }
    }

    $out = array();

    for ($i = $days - 1; $i >= 0; $i--) {
        $d       = calcdoc_social_add_days(calcdoc_social_today(), -$i);
        $out[$d] = isset($sum[$d]) ? (int) $sum[$d] : null;
    }

    return $out;
}

/* ── формат чисел и графики ── */

/**
 * Число «по-русски»: 12 345. null → «—».
 *
 * @param int|null $n
 */
function calcdoc_social_num($n): string
{
    if ($n === null) {
        return '—';
    }

    return number_format((int) $n, 0, ',', ' ');
}

/**
 * Прирост со знаком: +123 / −45 / 0 / —.
 *
 * @param int|null $n
 */
function calcdoc_social_num_delta($n): string
{
    if ($n === null) {
        return '—';
    }

    $n = (int) $n;

    if ($n > 0) {
        return '+' . number_format($n, 0, ',', ' ');
    }

    if ($n < 0) {
        return '−' . number_format(abs($n), 0, ',', ' ');
    }

    return '0';
}

/**
 * Линия (и заливка) по ряду «дата => значение|null». Своя SVG-строка,
 * без библиотек: график рисуется на сервере, JS на экране не нужен.
 *
 * @param array<string, int|null> $series
 */
function calcdoc_social_svg(array $series, int $w = 600, int $h = 130, string $color = '#8b7cf6', bool $area = true): string
{
    $vals = array();

    foreach ($series as $v) {
        if ($v !== null) {
            $vals[] = (int) $v;
        }
    }

    $empty = '<svg class="cd-soc-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true">'
        . '<text x="' . (int) ($w / 2) . '" y="' . (int) ($h / 2) . '" text-anchor="middle" fill="#9a92b0"'
        . ' font-size="12">мало данных — нужен хотя бы один прирост</text></svg>';

    if (count($vals) < 2) {
        return $empty;
    }

    $min    = min($vals);
    $max    = max($vals);
    $span   = max(1, $max - $min);
    $rows   = array_values($series);
    $n      = count($rows);
    $step   = $n > 1 ? $w / ($n - 1) : $w;
    $pts    = array();
    $firstX = null;
    $lastX  = 0;

    for ($i = 0; $i < $n; $i++) {
        if ($rows[$i] === null) {
            continue;
        }

        $x = round($i * $step, 1);
        $y = round($h - 6 - ((int) $rows[$i] - $min) / $span * ($h - 16), 1);

        if ($firstX === null) {
            $firstX = $x;
        }

        $lastX = $x;
        $pts[] = $x . ',' . $y;
    }

    if (count($pts) < 2) {
        return $empty;
    }

    $svg = '<svg class="cd-soc-chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true">';

    if ($area) {
        $svg .= '<path d="M' . $firstX . ',' . ($h - 6) . ' L' . implode(' L', $pts) . ' L' . $lastX . ',' . ($h - 6)
            . ' Z" fill="' . esc_attr($color) . '" opacity="0.16"/>';
    }

    $svg .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . esc_attr($color)
        . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg>';

    return $svg;
}

/* ── бот: токен и Bot API ── */

/**
 * Настройки бота (токен, имя бота, адрес API). Токен на экран не выводится:
 * только calcdoc_social_token_mask().
 *
 * @return array<string, mixed>
 */
function calcdoc_social_bot(): array
{
    $raw = get_option(CALCDOC_SOCIAL_BOT_OPTION, array());

    if (!is_array($raw)) {
        $raw = array();
    }

    return array_merge(array(
        'token'        => '',
        'bot_username' => '@CalcDoc_bot',
        'api_base'     => '',
        'updated'      => '',
    ), $raw);
}

/**
 * Сохранить токен бота. Пустой токен = «не менять», чтобы форма его не стирала.
 *
 * @return array{ok: bool, error: string}
 */
function calcdoc_social_bot_save(string $token, string $botUsername = ''): array
{
    $token = trim($token);

    if ($token !== '' && !preg_match('#^\d{6,12}:[A-Za-z0-9_-]{30,}$#', $token)) {
        return array('ok' => false, 'error' => 'Формат не похож на телеграмный: ожидается «1234567890:AA…» — две части через двоеточие.');
    }

    $bot = calcdoc_social_bot();

    if ($token === '' && (string) $bot['token'] === '') {
        return array('ok' => false, 'error' => 'Токен пустой — вставьте значение, которое выдал @BotFather.');
    }

    if ($token !== '') {
        $bot['token'] = $token;
    }

    if ($botUsername !== '') {
        $bot['bot_username'] = $botUsername;
    }

    $bot['updated'] = current_time('mysql');

    update_option(CALCDOC_SOCIAL_BOT_OPTION, $bot, false);
    calcdoc_social_log($token !== '' ? 'токен бота сохранён' : 'настройки бота сохранены (токен не менялся)');

    return array('ok' => true, 'error' => '');
}

/**
 * Токен бота (полное значение — только для запросов к API).
 */
function calcdoc_social_token(): string
{
    $bot = calcdoc_social_bot();

    return trim((string) $bot['token']);
}

/**
 * Маска токена для экрана и отчётов: 8905573604:…0Ilg.
 */
function calcdoc_social_token_mask(string $token): string
{
    $token = trim($token);

    if ($token === '') {
        return 'не задан';
    }

    $head = substr($token, 0, 10);
    $tail = strlen($token) > 14 ? substr($token, -4) : '';

    return $head . ':…' . $tail;
}

/**
 * Адрес Bot API. Пусто — стандартный https://api.telegram.org. Свой адрес
 * прописывается в опции вручную: часть хостингов блокирует сеть Telegram.
 */
function calcdoc_social_api_base(): string
{
    $bot = calcdoc_social_bot();
    $b   = trim((string) $bot['api_base']);

    return $b === '' ? '' : rtrim($b, '/');
}

/**
 * Запрос к Bot API. Сеть трогаем только отсюда (cron и кнопка «Обновить»).
 * Токен из текста ошибки вырезаем: журнал и экран секрет не показывают.
 *
 * @param array<string, scalar> $params
 * @param int                   $timeout секунды ожидания: getUpdates держит соединение
 * @return array{ok: bool, data: array<string, mixed>, error: string}
 */
function calcdoc_social_telegram_call(string $method, array $params = array(), int $timeout = 10): array
{
    $token = calcdoc_social_token();

    if ($token === '') {
        return array('ok' => false, 'data' => array(), 'error' => 'токен бота не задан');
    }

    $base = calcdoc_social_api_base();

    if ($base === '') {
        $base = 'https://api.telegram.org';
    }

    $url = $base . '/bot' . $token . '/' . $method;
    $res = wp_remote_post($url, array('timeout' => max(1, $timeout), 'body' => $params));

    if (is_wp_error($res)) {
        $msg = str_replace($token, '[токен]', (string) $res->get_error_message());

        return array('ok' => false, 'data' => array(), 'error' => 'сеть недоступна: ' . $msg);
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $body = json_decode((string) wp_remote_retrieve_body($res), true);
    $desc = is_array($body) && isset($body['description']) ? (string) $body['description'] : '';
    $desc = str_replace($token, '[токен]', $desc);

    if ($code === 401) {
        return array('ok' => false, 'data' => array(), 'error' => 'Telegram не принял токен (401) — проверьте токен в карточке бота');
    }

    if ($code === 403) {
        return array('ok' => false, 'data' => array(), 'error' => 'бот не администратор канала или канал закрыт (403)');
    }

    if ($code === 404) {
        return array('ok' => false, 'data' => array(), 'error' => 'чат не найден — проверьте @handle канала (404)');
    }

    if ($code === 429) {
        return array('ok' => false, 'data' => array(), 'error' => 'Telegram просит подождать: слишком много запросов (429)');
    }

    if ($code < 200 || $code >= 300 || !is_array($body) || empty($body['ok'])) {
        return array('ok' => false, 'data' => is_array($body) ? $body : array(),
            'error' => $desc !== '' ? $desc : ('Telegram ответил кодом ' . $code));
    }

    return array('ok' => true, 'data' => $body, 'error' => '');
}

/**
 * Проверка токена: getMe. Возвращает имя бота или ошибку.
 *
 * @return array{ok: bool, username: string, error: string}
 */
function calcdoc_social_telegram_me(): array
{
    $r = calcdoc_social_telegram_call('getMe');

    if (empty($r['ok'])) {
        return array('ok' => false, 'username' => '', 'error' => (string) $r['error']);
    }

    $name = isset($r['data']['result']['username']) ? (string) $r['data']['result']['username'] : '';

    return array('ok' => true, 'username' => $name !== '' ? '@' . $name : '', 'error' => '');
}

/**
 * Подписчики Telegram-канала (getChatMemberCount). Без @handle не зовём сеть.
 *
 * @return array{ok: bool, count: int|null, error: string}
 */
function calcdoc_social_telegram_subscribers(string $handle): array
{
    $handle = calcdoc_social_telegram_handle($handle);

    if ($handle === '') {
        return array('ok' => false, 'count' => null, 'error' => 'handle не задан');
    }

    $r = calcdoc_social_telegram_call('getChatMemberCount', array('chat_id' => $handle));

    if (empty($r['ok'])) {
        return array('ok' => false, 'count' => null, 'error' => (string) $r['error']);
    }

    if (!isset($r['data']['result'])) {
        return array('ok' => false, 'count' => null, 'error' => 'Telegram не вернул число подписчиков');
    }

    return array('ok' => true, 'count' => (int) $r['data']['result'], 'error' => '');
}

/**
 * Собрать цифры по всем включённым каналам, где это возможно без ключей.
 * Telegram — подписчики из API; остальные площадки — честный пропуск (manual).
 *
 * @return array{ok: bool, date: string, checked: int, saved: int, skipped: array<int, array<string, string>>, errors: array<int, array<string, string>>, rows: array<int, array<string, mixed>>}
 */
function calcdoc_social_collect_all(): array
{
    $res = array(
        'ok'      => true,
        'date'    => calcdoc_social_today(),
        'checked' => 0,
        'saved'   => 0,
        'skipped' => array(),
        'errors'  => array(),
        'rows'    => array(),
    );

    $list     = calcdoc_social_channels();
    $now      = current_time('mysql');
    $hasToken = calcdoc_social_token() !== '';

    foreach ($list as $i => $c) {
        $cid  = (string) $c['id'];
        $name = (string) $c['title'];

        if ($cid === '' || empty($c['enabled'])) {
            continue;
        }

        $res['checked']++;
        $list[$i]['last_checked'] = $now;

        if ((string) $c['mode'] !== 'auto') {
            $res['skipped'][] = array('channel' => $name, 'reason' => 'ручной режим — цифры вносит владелец');
            continue;
        }

        if ((string) $c['platform'] !== 'telegram') {
            $res['skipped'][] = array('channel' => $name, 'reason' => 'для этой площадки нет API без ключа');
            continue;
        }

        $handle = calcdoc_social_telegram_handle((string) $c['handle']);

        if ($handle === '') {
            $handle = calcdoc_social_telegram_handle((string) $c['url']);
        }

        if ($handle === '') {
            $list[$i]['last_error'] = 'handle не задан';
            $res['skipped'][]       = array('channel' => $name, 'reason' => 'handle не задан — пропуск');
            calcdoc_social_log('пропуск: ' . $name . ' — handle не задан');
            continue;
        }

        if (!$hasToken) {
            $res['skipped'][] = array('channel' => $name, 'reason' => 'токен бота не задан — вставьте его в карточке бота');
            continue;
        }

        $one = calcdoc_social_telegram_subscribers($handle);

        if (empty($one['ok'])) {
            $err = (string) $one['error'];

            $list[$i]['last_error'] = $err;
            $res['errors'][]        = array('channel' => $name, 'error' => $err);
            $res['ok']              = false;
            calcdoc_social_log('ошибка: ' . $name . ' (' . $handle . ') — ' . $err);
            continue;
        }

        $saved = calcdoc_social_snapshot_put($cid, $res['date'], (int) $one['count'], null, 'api');

        if ($saved) {
            $list[$i]['last_error'] = '';
            $list[$i]['last_ok']    = $now;
            $res['saved']++;
            $res['rows'][] = array('channel' => $name, 'subscribers' => (int) $one['count']);
            calcdoc_social_log('записано: ' . $name . ' (' . $handle . ') — подписчиков ' . (int) $one['count']);
        } else {
            $res['ok']       = false;
            $res['errors'][] = array('channel' => $name, 'error' => 'не удалось записать снимок в таблицу');
            calcdoc_social_log('ошибка записи: ' . $name);
        }
    }

    calcdoc_social_channels_save($list);
    calcdoc_social_log('итог сбора: проверено ' . $res['checked'] . ', записано ' . $res['saved']
        . ', пропущено ' . count($res['skipped']) . ', ошибок ' . count($res['errors']));

    return $res;
}

/* ── отметки отправок ── */

/**
 * Дата последней отметки «статья ушла в канал» ('' — не отмечено).
 */
function calcdoc_social_mark(int $post_id, string $channel_id): string
{
    global $wpdb;

    if ($post_id <= 0 || $channel_id === '') {
        return '';
    }

    $table = calcdoc_core_table('social_marks');
    $date  = $wpdb->get_var($wpdb->prepare(
        "SELECT sent_date FROM {$table} WHERE post_id = %d AND channel_id = %s"
        . ' ORDER BY sent_date DESC LIMIT 1',
        $post_id,
        $channel_id
    ));

    return $date === null ? '' : (string) $date;
}

/**
 * Поставить или снять отметку. Повтор той же пары не дублируется:
 * таблица держит UNIQUE(post_id, channel_id, sent_date).
 */
function calcdoc_social_mark_set(int $post_id, string $channel_id, string $date, bool $on = true): bool
{
    global $wpdb;

    if ($post_id <= 0 || $channel_id === '') {
        return false;
    }

    $date = preg_match('#^\d{4}-\d{2}-\d{2}$#', $date) ? $date : calcdoc_social_today();
    $table = calcdoc_core_table('social_marks');

    if (!$on) {
        $wpdb->delete($table, array('post_id' => $post_id, 'channel_id' => $channel_id, 'sent_date' => $date),
            array('%d', '%s', '%s'));

        calcdoc_social_log('снята отметка: статья #' . $post_id . ' → ' . $channel_id . ' (' . $date . ')');

        return true;
    }

    $exists = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE post_id = %d AND channel_id = %s AND sent_date = %s",
        $post_id,
        $channel_id,
        $date
    ));

    if ($exists > 0) {
        return true;
    }

    $ok = $wpdb->insert($table, array(
        'post_id'    => $post_id,
        'channel_id' => $channel_id,
        'sent_date'  => $date,
        'added_at'   => current_time('mysql'),
    ), array('%d', '%s', '%s', '%s'));

    if ($ok !== false) {
        calcdoc_social_log('отмечена отправка: статья #' . $post_id . ' → ' . $channel_id . ' (' . $date . ')');
    }

    return $ok !== false;
}

/**
 * Отметки за N дней, свежие сверху.
 *
 * @return array<int, array<string, mixed>>
 */
function calcdoc_social_marks_recent(int $days = CALCDOC_SOCIAL_SUMMARY_DAYS): array
{
    global $wpdb;

    $table = calcdoc_core_table('social_marks');
    $edge  = calcdoc_social_add_days(calcdoc_social_today(), -$days);

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT post_id, channel_id, sent_date FROM {$table} WHERE sent_date >= %s"
        . ' ORDER BY sent_date DESC, post_id DESC',
        $edge
    ), ARRAY_A);

    return is_array($rows) ? $rows : array();
}

/**
 * Опубликованные статьи для матрицы отправок (свежие сверху).
 *
 * @return array<int, array{id: int, title: string, link: string, date: string}>
 */
function calcdoc_social_published_posts(int $limit = 40): array
{
    $ids = get_posts(array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'date',
        'order'          => 'DESC',
        'no_found_rows'  => true,
    ));

    $out = array();

    foreach ((array) $ids as $id) {
        $id = (int) $id;

        if ($id <= 0) {
            continue;
        }

        $out[] = array(
            'id'    => $id,
            'title' => (string) get_the_title($id),
            'link'  => (string) get_permalink($id),
            'date'  => (string) get_post_time('Y-m-d', false, $id),
        );

        if (count($out) >= max(1, $limit)) {
            break;
        }
    }

    return $out;
}

/* ── импорт из старой панели (полностью используется в блоке E) ── */

/**
 * Принять содержимое channels.json / stats-history.json / posts-log.json.
 * Идемпотентно: каналы ищутся по id, снимки — по паре «канал + дата»,
 * отметки — по «статья + канал + дата»; повторный прогон ничего не дублирует.
 *
 * $payload:
 *   channels      — массив каналов из channels.json;
 *   snapshots     — массив снимков из stats-history.json;
 *   marks         — массив отметок: post_id (или article_no) + channel_id + date;
 *   article_map   — соответствие «номер статьи старой панели => ID записи WP».
 *
 * @param array<string, mixed> $payload
 * @return array{channels_created: int, channels_updated: int, snapshots: int, marks: int, skipped: int}
 */
function calcdoc_social_import(array $payload): array
{
    $res = array(
        'channels_created' => 0,
        'channels_updated' => 0,
        'snapshots'        => 0,
        'marks'            => 0,
        'skipped'          => 0,
    );

    $channels = isset($payload['channels']) && is_array($payload['channels']) ? $payload['channels'] : array();
    $all      = calcdoc_social_channels();
    $byId     = array();

    foreach ($all as $i => $row) {
        $byId[(string) $row['id']] = $i;
    }

    foreach ($channels as $raw) {
        if (!is_array($raw)) {
            $res['skipped']++;
            continue;
        }

        $id    = isset($raw['id']) ? sanitize_text_field((string) $raw['id']) : '';
        $title = isset($raw['title']) ? sanitize_text_field((string) $raw['title']) : '';

        if ($id === '' || $title === '') {
            $res['skipped']++;
            continue;
        }

        $platform = isset($raw['platform']) ? calcdoc_social_platform((string) $raw['platform'])['key'] : 'other';
        $mode     = isset($raw['mode']) && (string) $raw['mode'] === 'auto' ? 'auto' : 'manual';

        if (!calcdoc_social_platform($platform)['auto']) {
            $mode = 'manual';
        }

        $row = array_merge(calcdoc_social_channel_defaults($id), array(
            'id'           => $id,
            'platform'     => $platform,
            'title'        => $title,
            'url'          => isset($raw['url']) ? esc_url_raw(trim((string) $raw['url'])) : '',
            'handle'       => isset($raw['handle']) ? sanitize_text_field((string) $raw['handle']) : '',
            'mode'         => $mode,
            'enabled'      => isset($raw['enabled']) ? (bool) $raw['enabled'] : true,
            'note'         => isset($raw['note']) ? sanitize_text_field((string) $raw['note']) : '',
            'created'      => isset($raw['created']) ? sanitize_text_field((string) $raw['created']) : '',
            'updated'      => isset($raw['updated']) ? sanitize_text_field((string) $raw['updated']) : '',
            'last_checked' => isset($raw['last_checked']) ? sanitize_text_field((string) $raw['last_checked']) : '',
            'last_ok'      => isset($raw['last_ok']) ? sanitize_text_field((string) $raw['last_ok']) : '',
            'last_error'   => isset($raw['last_error']) ? sanitize_text_field((string) $raw['last_error']) : '',
        ));

        if (isset($byId[$id])) {
            $all[$byId[$id]] = $row;
            $res['channels_updated']++;
        } else {
            $byId[$id] = count($all);
            $all[]     = $row;
            $res['channels_created']++;
        }
    }

    calcdoc_social_channels_save($all);

    $snapshots = isset($payload['snapshots']) && is_array($payload['snapshots']) ? $payload['snapshots'] : array();

    foreach ($snapshots as $raw) {
        if (!is_array($raw)) {
            $res['skipped']++;
            continue;
        }

        $cid   = isset($raw['channel_id']) ? sanitize_text_field((string) $raw['channel_id']) : '';
        $date  = isset($raw['date']) ? sanitize_text_field((string) $raw['date']) : '';
        $subs  = array_key_exists('subscribers', $raw) && $raw['subscribers'] !== null ? (int) $raw['subscribers'] : null;
        $views = array_key_exists('views', $raw) && $raw['views'] !== null ? (int) $raw['views'] : null;
        $src   = isset($raw['source']) && (string) $raw['source'] === 'api' ? 'api' : 'manual';

        if ($cid === '' || ($subs === null && $views === null)) {
            $res['skipped']++;
            continue;
        }

        if (calcdoc_social_snapshot_put($cid, $date, $subs, $views, $src)) {
            $res['snapshots']++;
        } else {
            $res['skipped']++;
        }
    }

    $marks = isset($payload['marks']) && is_array($payload['marks']) ? $payload['marks'] : array();
    $map   = isset($payload['article_map']) && is_array($payload['article_map']) ? $payload['article_map'] : array();

    foreach ($marks as $raw) {
        if (!is_array($raw)) {
            $res['skipped']++;
            continue;
        }

        $cid  = isset($raw['channel_id']) ? sanitize_text_field((string) $raw['channel_id']) : '';
        $date = isset($raw['date']) ? sanitize_text_field((string) $raw['date']) : '';
        $pid  = isset($raw['post_id']) ? (int) $raw['post_id'] : 0;
        $no   = isset($raw['article_no']) ? (int) $raw['article_no'] : 0;

        if ($pid <= 0 && $no > 0 && isset($map[$no])) {
            $pid = (int) $map[$no];
        }

        if ($pid <= 0 || $cid === '') {
            $res['skipped']++;
            continue;
        }

        if (calcdoc_social_mark_set($pid, $cid, $date, true)) {
            $res['marks']++;
        } else {
            $res['skipped']++;
        }
    }

    calcdoc_social_log('импорт: каналов +' . $res['channels_created'] . ' / обновлено '
        . $res['channels_updated'] . ', снимков ' . $res['snapshots'] . ', отметок ' . $res['marks']);

    return $res;
}

/* ── суточный cron ── */

/**
 * Суточный сбор: то же, что кнопка «Обновить цифры сейчас».
 */
function calcdoc_social_cron_run(): void
{
    calcdoc_social_collect_all();
}

add_action(CALCDOC_SOCIAL_CRON_HOOK, 'calcdoc_social_cron_run');

/**
 * Поставить событие в расписание (как calcdoc_pgen_schedule: 08:20 по сайту).
 */
function calcdoc_social_schedule(): void
{
    if (wp_next_scheduled(CALCDOC_SOCIAL_CRON_HOOK)) {
        return;
    }

    $offset   = (float) get_option('gmt_offset', 0) * HOUR_IN_SECONDS;
    $tomorrow = strtotime('tomorrow 08:20');

    wp_schedule_event((int) $tomorrow - (int) $offset, 'daily', CALCDOC_SOCIAL_CRON_HOOK);
}

add_action('init', 'calcdoc_social_schedule');

/**
 * Снять событие при деактивации плагина.
 */
function calcdoc_social_unschedule(): void
{
    wp_clear_scheduled_hook(CALCDOC_SOCIAL_CRON_HOOK);
}

