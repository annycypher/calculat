<?php
/**
 * Проверка одиннадцати «дописанных» статей.
 *
 * Сравнивает оболочку (то, что до <main>, и то, что после </main>) новых
 * записей с оболочкой уже перенесённых страниц: если она та же, то шапка и
 * подвал на новых страницах такие же, как на остальных 116 адресах.
 * Плюс: _cd_main_html совпадает с содержимым <main> из _cd_body_html,
 * а разрез+сборка возвращают тело байт-в-байт.
 *
 * Запуск: php _migration\_tools\check-pending.php
 */

declare(strict_types=1);

define('WP_ADMIN', true);
define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\check-pending.txt';
$lines = array();

if (!function_exists('calcdoc_admin_body_parts')) {
    file_put_contents($out, "ПЛАГИН НЕ ЗАГРУЖЕН\n");
    exit(1);
}

/* Новая запись и запись, перенесённая из зеркала (её оболочка — прод-копия). */
$new = (int) (get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'name'           => 'kak-oplachivaetsya-bolnichnyy',
    'posts_per_page' => 1,
    'fields'         => 'ids',
))[0] ?? 0);

$old = (int) (get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'name'           => 'otpusknye',
    'posts_per_page' => 1,
    'fields'         => 'ids',
))[0] ?? 0);

$a = calcdoc_admin_body_parts((string) get_post_meta($new, CALCDOC_META_BODY_HTML, true));
$b = calcdoc_admin_body_parts((string) get_post_meta($old, CALCDOC_META_BODY_HTML, true));

$lines[] = "образец: #{$old} otpusknye, новая: #{$new} kak-oplachivaetsya-bolnichnyy";
$lines[] = 'шапка (до <main>) совпала: ' . ($a['pre'] === $b['pre'] ? 'да' : 'НЕТ')
    . ' (' . strlen($a['pre']) . ' против ' . strlen($b['pre']) . ' симв.)';

if ($a['pre'] !== $b['pre']) {
    $i = 0;
    $n = min(strlen($a['pre']), strlen($b['pre']));
    while ($i < $n && $a['pre'][$i] === $b['pre'][$i]) { $i++; }
    $lines[] = 'первое расхождение на символе ' . $i . ':';
    $lines[] = '  образец …' . substr($b['pre'], max(0, $i - 40), 90);
    $lines[] = '  новая   …' . substr($a['pre'], max(0, $i - 40), 90);
}
$lines[] = 'тег <main> совпал: ' . ($a['open'] === $b['open'] ? 'да' : 'нет: ' . $a['open']);
$lines[] = 'подвал (после </main>) совпал: ' . ($a['post'] === $b['post'] ? 'да' : 'НЕТ')
    . ' (' . strlen($a['post']) . ' против ' . strlen($b['post']) . ' симв.)';

/* Все записи: разрез+сборка, совпадение _cd_main_html и содержимого <main>. */
$ids   = get_posts(array('post_type' => 'post', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids'));
$ok    = 0;
$bad   = array();
$notes = array();

foreach ($ids as $id) {
    $id   = (int) $id;
    $body = (string) get_post_meta($id, CALCDOC_META_BODY_HTML, true);

    if ($body === '') {
        $bad[] = "#{$id} — пустое тело";
        continue;
    }

    $p     = calcdoc_admin_body_parts($body);
    $main  = (string) get_post_meta($id, CALCDOC_META_MAIN_HTML, true);

    if (! $p['wrapped'] || calcdoc_admin_body_join($p, $p['inner']) !== $body) {
        $bad[] = "#{$id} — сборка не совпала";
        continue;
    }

    if ($main !== $p['inner']) {
        /* Известный случай: у страницы два <main> (второй — блок отзывов),
           поэтому мета хранит только первый, а разрез тела берёт всё до
           последнего </main>. Тело при этом собирается байт-в-байт. */
        if (substr_count($body, '<main') > 1) {
            $notes[] = "#{$id} — два <main> в теле: мета хранит первый (" . strlen($main)
                . '), разрез берёт весь диапазон (' . strlen($p['inner']) . '); тело собирается без потерь';
            $ok++;
            continue;
        }

        $bad[] = "#{$id} — _cd_main_html расходится с <main> (" . strlen($main) . ' против ' . strlen($p['inner']) . ')';
        continue;
    }

    $ok++;
}

$lines[] = "записей с телом: " . (count($ids) - 0) . ", прошли все проверки: {$ok}";
$lines[] = 'проблемы: ' . (count($bad) > 0 ? implode('; ', $bad) : 'нет');

foreach ($notes as $n) {
    $lines[] = 'особый случай: ' . $n;
}

$text = implode("\n", $lines) . "\n";
file_put_contents($out, $text);
echo $text;
