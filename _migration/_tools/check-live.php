<?php
/**
 * Проверка «как отдаётся страница»: сравнивает живой HTML с тем, что лежит в базе.
 *
 * Сохранённую страницу (live-36.html) снимает команда до этого скрипта:
 * запись временно публикуется, страница скачивается, запись возвращается в черновик.
 * Здесь проверяем: тело из _cd_body_html попало на страницу байт-в-байт, а шапка
 * и подвал такие же, как у перенесённых из зеркала страниц.
 *
 * Запуск: php _migration\_tools\check-live.php <файл.html>
 */

declare(strict_types=1);

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$file = (string) ($argv[1] ?? '');
$out  = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\check-live.txt';
$lines = array();

if (!is_file($file)) {
    file_put_contents($out, "нет файла: {$file}\n");
    exit(1);
}

$html = (string) file_get_contents($file);

$new_id = (int) (get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'name'           => 'kompensaciya-otpuska-pri-uvolnenii',
    'posts_per_page' => 1,
    'fields'         => 'ids',
))[0] ?? 0);

$ref_id = (int) (get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'any',
    'name'           => 'otpusknye',
    'posts_per_page' => 1,
    'fields'         => 'ids',
))[0] ?? 0);

$body = (string) get_post_meta($new_id, CALCDOC_META_BODY_HTML, true);
$ref  = (string) get_post_meta($ref_id, CALCDOC_META_BODY_HTML, true);

$pos      = strpos($body, '<main');
$pre      = $pos === false ? '' : substr($body, 0, $pos);
$main_end = strrpos($body, '</main>');
$post_tail = $main_end === false ? '' : substr($body, $main_end + 7);

$lines[] = 'файл: ' . basename($file) . ', ' . strlen($html) . ' байт';
$lines[] = 'запись: #' . $new_id . ', тело из базы: ' . strlen($body) . ' байт';
$lines[] = 'тело с сервера найдено в базе целиком: ' . (strpos($html, $body) !== false ? 'да' : 'НЕТ');
$lines[] = 'шапка (до <main>) на странице такая же, как в базе: ' . ($pre !== '' && strpos($html, $pre) !== false ? 'да' : 'НЕТ');
$lines[] = 'подвал (после </main>) на странице такой же: ' . ($post_tail !== '' && strpos($html, $post_tail) !== false ? 'да' : 'НЕТ');

$ref_pos  = strpos($ref, '<main');
$ref_pre  = $ref_pos === false ? '' : substr($ref, 0, $ref_pos);
$lines[] = 'шапка совпадает с шапкой перенесённой страницы #' . $ref_id . ': ' . ($ref_pre !== '' && $ref_pre === $pre ? 'да' : 'НЕТ');

$lines[] = 'на странице один <main>: ' . (substr_count($html, '<main') === 1 ? 'да' : 'нет (' . substr_count($html, '<main') . ')');
$lines[] = 'плашки предпросмотра нет: ' . (strpos($html, 'Черновик — предпросмотр') === false ? 'да' : 'НЕТ');
$lines[] = 'заголовок H1 на месте: ' . (substr_count($html, '<h1>') === 1 ? 'да' : 'нет (' . substr_count($html, '<h1>') . ')');

/* Запись должна остаться черновиком: скрипт только читает базу. */
$lines[] = 'статус записи сейчас: ' . (string) get_post_status($new_id);

$text = implode("\n", $lines) . "\n";
file_put_contents($out, $text);
echo $text;
