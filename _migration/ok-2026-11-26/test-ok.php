<?php
/**
 * Проверка площадки «Одноклассники» в разделе «Соцсети» (отчёт 97).
 *
 * wp eval-file test-ok.php
 *
 * @package calcdoc-core
 */

$GLOBALS['cd_test'] = array('ok' => 0, 'fail' => 0);

function cd_t(string $name, bool $cond, string $extra = ''): void
{
    if ($cond) {
        $GLOBALS['cd_test']['ok']++;
        echo "PASS {$name}\n";

        return;
    }

    $GLOBALS['cd_test']['fail']++;
    echo "FAIL {$name} {$extra}\n";
}

function cd_render(callable $fn): string
{
    ob_start();
    $fn();

    return (string) ob_get_clean();
}

wp_set_current_user(1);

$group = 'https://ok.ru/group/70000061728552';
$all   = calcdoc_social_platforms();

/* 1. Реестр площадок. */
cd_t('platform ok in registry', isset($all['ok']));
cd_t('ok title', (string) ($all['ok']['title'] ?? '') === 'Одноклассники', (string) ($all['ok']['title'] ?? '-'));
cd_t('ok color', (string) ($all['ok']['color'] ?? '') === '#ee8208', (string) ($all['ok']['color'] ?? '-'));
cd_t('ok short', (string) ($all['ok']['short'] ?? '') === 'ОК', (string) ($all['ok']['short'] ?? '-'));
cd_t('ok is manual only', ($all['ok']['auto'] ?? true) === false);
cd_t('ok has hint', (string) ($all['ok']['hint'] ?? '') !== '');
cd_t('platform lookup ok', (string) calcdoc_social_platform('ok')['key'] === 'ok');
cd_t('unknown platform still other', (string) calcdoc_social_platform('odnoklassniki')['key'] === 'other');
cd_t('telegram still auto', (bool) $all['telegram']['auto'] === true);

/* 2. Иконка панели. */
$icon = calcdoc_social_icon('ok');

cd_t('icon uses ok color', strpos($icon, '#ee8208') !== false);
cd_t('icon shows monogram', strpos($icon, 'ОК') !== false);
cd_t('icon size 34', strpos($icon, 'width="34"') !== false && strpos($icon, 'height="34"') !== false);

/* 3. Канал в реестре. */
$found = array();

foreach (calcdoc_social_channels() as $c) {
    if ((string) $c['platform'] === 'ok') {
        $found[] = $c;
    }
}

cd_t('one ok channel', count($found) === 1, 'n=' . count($found));

$ch = $found[0] ?? calcdoc_social_channel_defaults('нет');

cd_t('ok channel url', (string) $ch['url'] === $group, (string) $ch['url']);
cd_t('ok channel mode manual', (string) $ch['mode'] === 'manual', (string) $ch['mode']);
cd_t('ok channel enabled', !empty($ch['enabled']));
cd_t('ok channel id prefix', strpos((string) $ch['id'], 'ch-ok-') === 0, (string) $ch['id']);
cd_t('ok channel has no error', (string) $ch['last_error'] === '', (string) $ch['last_error']);

/* 4. Виджет на сайте. */
$inWidget = 0;

foreach (calcdoc_social_widget_channels() as $row) {
    if ((string) $row['platform'] === 'ok' && (string) $row['url'] === $group) {
        $inWidget++;
    }
}

cd_t('widget has ok channel', $inWidget === 1, 'n=' . $inWidget);

$widgetTitles = array();

foreach (calcdoc_social_widget_channels() as $row) {
    $widgetTitles[] = (string) $row['name'];
}

cd_t('widget names ok platform', in_array('Одноклассники', $widgetTitles, true), implode(',', $widgetTitles));

/* 5. Экран «Соцсети». inc/admin.php подключается только в админке — в CLI грузим сами. */
if (!function_exists('calcdoc_screen_social')) {
    require_once CALCDOC_CORE_DIR . '/inc/admin.php';
}

$_GET     = array('page' => 'calcdoc-social');
$_REQUEST = $_GET;
$html     = cd_render(static function (): void {
    calcdoc_screen_social();
});

cd_t('screen lists platform option', substr_count($html, 'Одноклассники') >= 2,
    'n=' . substr_count($html, 'Одноклассники'));
cd_t('screen shows ok channel title', strpos($html, (string) $ch['title']) !== false);
cd_t('screen shows manual badge', strpos($html, 'РУЧНОЙ') !== false);
cd_t('screen has ok group link', strpos($html, $group) !== false);
cd_t('screen no php errors', strpos($html, 'Fatal error') === false
    && strpos($html, 'Warning:') === false && strpos($html, 'Notice:') === false);

/* 6. Режим «авто» для ОК не включается (проверка на временном канале). */
$before = count(calcdoc_social_channels());
$tmp    = calcdoc_social_channel_save(array(
    'create'   => 1,
    'platform' => 'ok',
    'title'    => 'Тест ОК 97 временный',
    'url'      => $group,
    'mode'     => 'auto',
    'enabled'  => 1,
    'note'     => 'temp',
));
$tid    = (string) ($tmp['id'] ?? '');

cd_t('temp channel created', !empty($tmp['ok']) && $tid !== '', $tid . ' / ' . (string) ($tmp['error'] ?? ''));

$tch = $tid !== '' ? calcdoc_social_channel($tid) : null;

cd_t('auto forced to manual', is_array($tch) && (string) $tch['mode'] === 'manual',
    is_array($tch) ? (string) $tch['mode'] : 'нет канала');

if ($tid !== '') {
    $del = calcdoc_social_channel_delete($tid);
    cd_t('temp channel removed', !empty($del['ok']), (string) ($del['error'] ?? ''));
    cd_t('temp channel gone', calcdoc_social_channel($tid) === null);
}

cd_t('channel count back', count(calcdoc_social_channels()) === $before,
    'was ' . $before . ', now ' . count(calcdoc_social_channels()));

echo "\nOK: {$GLOBALS['cd_test']['ok']}, FAIL: {$GLOBALS['cd_test']['fail']}\n";
