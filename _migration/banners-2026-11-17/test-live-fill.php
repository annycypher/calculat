<?php
/**
 * Проверка на настоящем теле страницы: вставка идёт в сохранённый HTML,
 * а не в синтетический. Баннер живёт секунду и удаляется.
 *
 * @package calcdoc-core
 */

$GLOBALS['cd_checks'] = 0;
$GLOBALS['cd_fails']  = 0;

function cd_check(string $name, bool $ok, string $extra = ''): void
{
    $GLOBALS['cd_checks']++;

    if (!$ok) {
        $GLOBALS['cd_fails']++;
    }

    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($extra !== '' ? ' — ' . $extra : '') . "\n";
}

$page   = 85;
$body   = (string) get_post_meta($page, CALCDOC_META_BODY_HTML, true);
$before = md5($body);

cd_check('тело страницы прочитано', strlen($body) > 10000, strlen($body) . ' байт');

$id = wp_insert_post(array(
    'post_type'   => 'banner',
    'post_status' => 'publish',
    'post_title'  => 'CD-TEST-LIVE (автотест)',
), true);

if (is_wp_error($id)) {
    cd_check('тестовый баннер создан', false, $id->get_error_message());
    exit;
}

$id = (int) $id;

update_post_meta($id, '_cd_slot', 'banner-footer');
update_post_meta($id, '_cd_image', 'avto1-calc-doc-a358.jpg');
update_post_meta($id, '_cd_alt', 'автотест');
update_post_meta($id, '_cd_active', '1');
update_post_meta($id, '_cd_scope', 'ids');
update_post_meta($id, '_cd_pages', array((string) $page));

$after = calcdoc_banners_filter($body, 'post:' . $page);

cd_check('баннер вставлен в тело', strpos($after, 'data-banner="' . $id . '"') !== false);
cd_check('ровно один баннер', substr_count($after, 'class="container cd-banner') === 1);
cd_check('длина выросла', strlen($after) > strlen($body));
cd_check('маркеры на месте', substr_count($after, '<!--SLOT:') === substr_count($body, '<!--SLOT:'));
cd_check('закрывающих столько же', substr_count($after, '<!--/SLOT:') === substr_count($body, '<!--/SLOT:'));
cd_check('стили один раз', substr_count($after, 'id="cd-banner-css"') === 1);

/* Место под подвальный баннер — единственное изменённое место в теле. */
$open  = '<!--SLOT:banner-footer-->';
$close = '<!--/SLOT:banner-footer-->';
$o1    = strpos($body, $open);
$o2    = strpos($after, $open);
$c1    = strpos($body, $close);
$c2    = strpos($after, $close);

cd_check('до места баннера текст тот же', substr($after, 0, $o2) === substr($body, 0, $o1));
cd_check('после места баннера текст тот же', substr($after, $c2 + strlen($close)) === substr($body, $c1 + strlen($close)));
cd_check('в исходнике пара пустая', trim(substr($body, $o1 + strlen($open), $c1 - $o1 - strlen($open))) === '');
$inner = substr($after, $o2 + strlen($open), $c2 - $o2 - strlen($open));

cd_check('в выводе внутри пары разметка',
    strpos($inner, '<style id="cd-banner-css">') === 0 || strpos($inner, '<div class="container cd-banner') === 0,
    substr($inner, 0, 40));

wp_delete_post($id, true);
cd_check('тестовый баннер удалён', get_post($id) === null);

echo "\nchecks={$GLOBALS['cd_checks']} fails={$GLOBALS['cd_fails']}\n";
