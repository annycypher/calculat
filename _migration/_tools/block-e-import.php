<?php
/**
 * _migration/_tools/block-e-import.php — перенос данных соцсетей (БЛОК E)
 * из зеркала старой панели в WordPress: опции и таблицы плагина calcdoc-core.
 *
 * Запуск:
 *   _migration\_tools\wp.cmd eval-file _migration\_tools\block-e-import.php
 *
 * Что переносится (идемпотентно, повторный прогон ничего не дублирует):
 *   channels.json      → опция calcdoc_social_channels (через calcdoc_social_import);
 *   stats-history.json → таблица wp_cd_social_snapshots (пара «канал + дата»);
 *   posts-log.json     → таблица wp_cd_social_marks (статья + канал + дата);
 *   tg-allowlist.json  → опция calcdoc_tg_users;
 *   tg-state.json      → опция calcdoc_tg_state (offset только вперёд);
 *   telegram.json      → опция calcdoc_social_bot, ТОЛЬКО если токена ещё нет.
 *
 * Секреты: токен читается из файла зеркала на месте и никогда не печатается —
 * в отчёт попадает только маска. В коде скрипта токена нет.
 *
 * На проде stats-history.json и posts-log.json отсутствуют: там перенесутся
 * реестр, белый список, состояние и токен. Это норма, а не ошибка.
 *
 * Тест: block-e-test.php подключает этот файл с константой CDE_LIB_ONLY —
 * тогда выполняются только определения функций, без записи в базу.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Зеркало прода по умолчанию (папка content/social). */
if (!defined('CDE_DEFAULT_DIR')) {
    define(
        'CDE_DEFAULT_DIR',
        'C:\\Users\\krs3d\\.cline\\data\\workspaces\\chat\\calc_docs\\_migration\\backup\\prod-2026-10-27'
        . '\\public_html\\content\\social\\'
    );
}

/**
 * Прочитать JSON-файл. Нет файла или битый JSON — null (это не ошибка:
 * на проде части файлов нет).
 *
 * @return array<string, mixed>|null
 */
function cde_read_json(string $path): ?array
{
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }

    $data = json_decode((string) file_get_contents($path), true);

    return is_array($data) ? $data : null;
}

/**
 * Отметки отправок старой панели → формат calcdoc_social_import().
 *
 * Старый posts-log.json писал площадку словами, а не id канала, поэтому
 * принимаем оба варианта ключей. Номер статьи старой панели importer
 * сопоставит с ID записи WP сам (article_map / article_no).
 *
 * @param array<int, mixed> $posts
 * @return array<int, array<string, mixed>>
 */
function cde_marks(array $posts): array
{
    $out = array();

    foreach ($posts as $raw) {
        if (!is_array($raw)) {
            continue;
        }

        $cid = '';

        foreach (array('channel_id', 'channel', 'platform_id') as $key) {
            if (isset($raw[$key]) && trim((string) $raw[$key]) !== '') {
                $cid = trim((string) $raw[$key]);
                break;
            }
        }

        $date = '';

        foreach (array('date', 'sent', 'sent_at') as $key) {
            if (isset($raw[$key]) && trim((string) $raw[$key]) !== '') {
                $date = substr(trim((string) $raw[$key]), 0, 10);
                break;
            }
        }

        $mark = array('channel_id' => $cid, 'date' => $date);

        if (isset($raw['post_id']) && (int) $raw['post_id'] > 0) {
            $mark['post_id'] = (int) $raw['post_id'];
        } elseif (isset($raw['article_no']) && (int) $raw['article_no'] > 0) {
            $mark['article_no'] = (int) $raw['article_no'];
        } elseif (isset($raw['id']) && (int) $raw['id'] > 0) {
            $mark['article_no'] = (int) $raw['id'];
        }

        $out[] = $mark;
    }

    return $out;
}

/**
 * tg-allowlist.json + tg-state.json → payload для calcdoc_tg_import().
 *
 * @param array<string, mixed>|null $allow
 * @param array<string, mixed>|null $state
 * @return array{users: array<int, mixed>, state: array<string, mixed>}
 */
function cde_tg_payload(?array $allow, ?array $state): array
{
    $users = isset($allow['users']) && is_array($allow['users']) ? $allow['users'] : array();

    return array(
        'users' => $users,
        'state' => is_array($state) ? $state : array(),
    );
}

/* ── сам перенос (в тестах не выполняется) ── */

if (defined('CDE_LIB_ONLY')) {
    return;
}

$cd_dir = defined('CDE_DIR') && CDE_DIR !== '' ? (string) CDE_DIR : CDE_DEFAULT_DIR;

if (substr($cd_dir, -1) !== '\\' && substr($cd_dir, -1) !== '/') {
    $cd_dir .= DIRECTORY_SEPARATOR;
}

$channels = cde_read_json($cd_dir . 'channels.json');
$history  = cde_read_json($cd_dir . 'stats-history.json');
$logs     = cde_read_json($cd_dir . 'posts-log.json');
$allow    = cde_read_json($cd_dir . 'tg-allowlist.json');
$state    = cde_read_json($cd_dir . 'tg-state.json');
$telegram = cde_read_json($cd_dir . 'telegram.json');

echo 'источник: ' . $cd_dir . PHP_EOL;

foreach (array(
    'channels.json'      => $channels,
    'stats-history.json' => $history,
    'posts-log.json'     => $logs,
    'tg-allowlist.json'  => $allow,
    'tg-state.json'      => $state,
    'telegram.json'      => $telegram,
) as $name => $data) {
    echo '  ' . $name . ': ' . ($data === null ? 'нет файла' : 'есть') . PHP_EOL;
}

$payload = array(
    'channels'    => isset($channels['channels']) && is_array($channels['channels']) ? $channels['channels'] : array(),
    'snapshots'   => isset($history['snapshots']) && is_array($history['snapshots']) ? $history['snapshots'] : array(),
    'marks'       => cde_marks(isset($logs['posts']) && is_array($logs['posts']) ? $logs['posts'] : array()),
    'article_map' => array(),
);

$res = calcdoc_social_import($payload);

echo 'реестр/история/отметки: ' . json_encode($res, JSON_UNESCAPED_UNICODE) . PHP_EOL;

$tg = calcdoc_tg_import(cde_tg_payload($allow, $state));

echo 'бот (белый список и состояние): ' . json_encode($tg, JSON_UNESCAPED_UNICODE) . PHP_EOL;

$token = isset($telegram['token']) ? trim((string) $telegram['token']) : '';
$name  = isset($telegram['bot_username']) ? trim((string) $telegram['bot_username']) : '';

if ($token === '') {
    echo 'токен: в зеркале не найден — остаётся как в опции (' . calcdoc_social_token_mask(calcdoc_social_token()) . ')' . PHP_EOL;
} elseif (calcdoc_social_token() !== '') {
    echo 'токен: в опции уже задан (' . calcdoc_social_token_mask(calcdoc_social_token())
        . ') — файл зеркала его не перезаписывает' . PHP_EOL;
} else {
    $saved = calcdoc_social_bot_save($token, $name);
    echo 'токен: ' . ($saved['ok'] ? 'перенесён (' . calcdoc_social_token_mask($token) . ')' : 'ОШИБКА: ' . $saved['error']) . PHP_EOL;
}

$all = calcdoc_social_channels();

echo 'в реестре теперь: ' . count($all) . ' каналов, включённых с ссылкой — '
    . count(calcdoc_social_widget_channels()) . PHP_EOL;

foreach (calcdoc_social_widget_channels() as $c) {
    echo '  виджет: ' . $c['platform'] . ' · ' . $c['name'] . ' · ' . $c['url'] . PHP_EOL;
}

echo 'белый список бота: ' . count(calcdoc_tg_users()) . ' человек, offset '
    . calcdoc_tg_state()['offset'] . ', приём сообщений '
    . (calcdoc_tg_enabled() ? 'ВКЛЮЧЁН' : 'выключен') . PHP_EOL;
