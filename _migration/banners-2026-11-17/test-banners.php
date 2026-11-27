<?php
/**
 * Автотест баннеров: подбор по слоту, датам и охвату, вставка в пустые пары.
 *
 * Запуск: wp eval-file test-banners.php
 * Живые страницы не меняются: тестовый баннер нацелен на несуществующую
 * запись 999999, а вставка проверяется с синтетическим контекстом.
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

cd_check('функции загружены', function_exists('calcdoc_banners_filter') && function_exists('calcdoc_banner_slots'));

$slots = calcdoc_banner_slots();
cd_check('четыре баннерных места', count($slots) === 4 && isset($slots['banner-top'], $slots['banner-footer']));

/* ── контекст страницы ── */

$tool = calcdoc_banner_context('post:85');
cd_check('контекст инструмента', $tool['id'] === 85 && $tool['type'] === 'tool', $tool['path']);
cd_check('контекст главной', calcdoc_banner_context('raw:home')['path'] === '/');

/* ── охват ── */

$base = array('scope' => '', 'types' => array(), 'pages' => array());
cd_check('без охвата не показывается', !calcdoc_banner_scope_matches($base, $tool));

$by_path = array('scope' => '', 'types' => array(), 'pages' => array('/calculators/finance/dosrochnoe'));
cd_check('старый список адресов работает', calcdoc_banner_scope_matches($by_path, $tool));
cd_check('чужой адрес не подходит', !calcdoc_banner_scope_matches($by_path, calcdoc_banner_context('post:74')));

$all = array('scope' => 'all', 'types' => array(), 'pages' => array());
cd_check('«все страницы»', calcdoc_banner_scope_matches($all, $tool));

$types = array('scope' => 'types', 'types' => array('tool'), 'pages' => array());
cd_check('тип «инструменты» подходит', calcdoc_banner_scope_matches($types, $tool));
cd_check('тип «инструменты» не для главной', !calcdoc_banner_scope_matches($types, calcdoc_banner_context('raw:home')));

$raw = array('scope' => 'types', 'types' => array('raw:home'), 'pages' => array());
cd_check('тип «главная»', calcdoc_banner_scope_matches($raw, calcdoc_banner_context('raw:home')));

$ids = array('scope' => 'ids', 'types' => array(), 'pages' => array('85'));
cd_check('выбранная запись', calcdoc_banner_scope_matches($ids, $tool));
cd_check('другая запись', !calcdoc_banner_scope_matches($ids, calcdoc_banner_context('post:74')));

/* ── даты и включение ── */

$today = (string) current_time('Y-m-d');

$banner = array(
    'active' => true, 'status' => 'publish', 'slot' => 'banner-top',
    'date_from' => '', 'date_to' => '', 'scope' => 'all', 'types' => array(), 'pages' => array(),
);

cd_check('активный баннер подходит', calcdoc_banner_matches($banner, $tool, $today));

$off = $banner;
$off['active'] = false;
cd_check('выключенный не показывается', !calcdoc_banner_matches($off, $tool, $today));

$draft = $banner;
$draft['status'] = 'draft';
cd_check('черновик не показывается', !calcdoc_banner_matches($draft, $tool, $today));

$past = $banner;
$past['date_to'] = '2026-01-01';
cd_check('истёкший период', !calcdoc_banner_matches($past, $tool, $today));

$future = $banner;
$future['date_from'] = '2027-01-01';
cd_check('будущий период', !calcdoc_banner_matches($future, $tool, $today));

$ad = $banner;
$ad['slot'] = 'ads-top';
cd_check('слот рекламы не занят баннером', !calcdoc_banner_matches($ad, $tool, $today));

/* ── картинка и разметка ── */

cd_check('имя файла → media/uploads', calcdoc_banner_image_url('x.webp') === '/media/uploads/x.webp');
cd_check('путь не дублируется', calcdoc_banner_image_url('/media/uploads/x.webp') === '/media/uploads/x.webp');
cd_check('внешний адрес не меняется',
    calcdoc_banner_image_url('https://cdn.example/x.webp') === 'https://cdn.example/x.webp');

$markup = calcdoc_banner_html(array(
    'id' => 1, 'slot' => 'banner-top', 'image' => 'qr-generator-banner.webp', 'url' => '',
    'alt' => 'подпись', 'width' => 1440, 'height' => 720,
));

cd_check('в разметке есть картинка', strpos($markup, '<img src="/media/uploads/qr-generator-banner.webp"') !== false);
cd_check('размеры в разметке', strpos($markup, 'width="1440" height="720"') !== false);
cd_check('верхний без ленивой загрузки', strpos($markup, 'loading="lazy"') === false);
cd_check('класс контейнера', strpos($markup, 'class="container cd-banner cd-banner--banner-top"') !== false);

$mid = calcdoc_banner_html(array(
    'id' => 1, 'slot' => 'banner-mid', 'image' => 'x.webp', 'url' => 'https://calc-doc.ru/about/',
    'alt' => '', 'width' => 0, 'height' => 0,
));
cd_check('средний с ленивой загрузкой', strpos($mid, 'loading="lazy"') !== false);
cd_check('внутренняя ссылка без target', strpos($mid, 'target="_blank"') === false);

$out = calcdoc_banner_html(array(
    'id' => 1, 'slot' => 'banner-footer', 'image' => 'x.webp', 'url' => 'https://example.org/',
    'alt' => '', 'width' => 0, 'height' => 0,
));
cd_check('внешняя ссылка в новой вкладке', strpos($out, 'target="_blank"') !== false);
cd_check('метка рекламы', strpos($out, 'rel="nofollow sponsored noopener"') !== false);

/* ── вставка в пары ── */

$test_id = wp_insert_post(array(
    'post_type'   => 'banner',
    'post_status' => 'publish',
    'post_title'  => 'CD-TEST-BANNER (автотест)',
), true);

if (is_wp_error($test_id)) {
    cd_check('тестовый баннер создан', false, $test_id->get_error_message());
} else {
    $test_id = (int) $test_id;

    update_post_meta($test_id, '_cd_slot', 'banner-top');
    update_post_meta($test_id, '_cd_image', 'qr-generator-banner.webp');
    update_post_meta($test_id, '_cd_alt', 'автотест');
    update_post_meta($test_id, '_cd_url', '');
    update_post_meta($test_id, '_cd_active', '1');
    update_post_meta($test_id, '_cd_weight', 5);
    update_post_meta($test_id, '_cd_scope', 'ids');
    update_post_meta($test_id, '_cd_pages', array('999999'));
    update_post_meta($test_id, CALCDOC_BANNER_META_W, 1440);
    update_post_meta($test_id, CALCDOC_BANNER_META_H, 720);

    $fake = array('key' => 'post:999999', 'id' => 999999, 'type' => 'banner', 'path' => '/__test/');

    $empty = "<main>\n<!--SLOT:banner-top-->\n    <!--/SLOT:banner-top-->\n</main>";
    $done  = calcdoc_banners_fill($empty, $fake);

    cd_check('пустая пара заполнена', strpos($done, 'data-banner="' . $test_id . '"') !== false);
    cd_check('маркеры остались', substr_count($done, '<!--SLOT:banner-top-->') === 1
        && substr_count($done, '<!--/SLOT:banner-top-->') === 1);
    cd_check('стили один раз', substr_count($done, 'id="cd-banner-css"') === 1);

    $again = calcdoc_banners_fill($done, $fake);
    cd_check('повторный прогон ничего не дублирует', substr_count($again, 'data-banner="' . $test_id . '"') === 1);
    cd_check('второй баннер без повторных стилей', substr_count($again, 'id="cd-banner-css"') === 1);

    $other = calcdoc_banners_fill($empty, calcdoc_banner_context('post:85'));
    cd_check('чужая страница не тронута', $other === $empty);

    $manual = '<!--SLOT:banner-top--><img src="/media/uploads/qr-generator-banner.webp"><!--/SLOT:banner-top-->';
    cd_check('ручная вставка не перезаписана', calcdoc_banners_fill($manual, $fake) === $manual);

    $ads = '<!--SLOT:ads-top--><!--/SLOT:ads-top-->';
    cd_check('слот рекламы не заполняется', calcdoc_banners_fill($ads, $fake) === $ads);

    $lone = '<!--SLOT:banner-top--> без пары';
    cd_check('одиночный маркер не ломается', calcdoc_banners_fill($lone, $fake) === $lone);

    cd_check('фильтр не трогает несуществующую запись', calcdoc_banners_filter($empty, 'post:999999') === $empty);
    cd_check('фильтр идёт тем же путём, что fill',
        calcdoc_banners_filter($empty, 'post:85') === calcdoc_banners_fill($empty, calcdoc_banner_context('post:85')));

    $pick = calcdoc_banner_pick('banner-top', $fake);
    cd_check('подбор вернул баннер', is_array($pick) && (int) $pick['id'] === $test_id);

    $wrong = calcdoc_banner_pick('banner-footer', $fake);
    cd_check('другой слот пуст', $wrong === null);

    wp_delete_post($test_id, true);
    cd_check('тестовый баннер удалён', get_post($test_id) === null);
}

/* ── старые баннеры ── */

$old = calcdoc_banner_data(206);
cd_check('старый баннер читается', $old['slot'] === 'banner-top' && $old['image'] !== '');
cd_check('старый баннер без охвата не показывается',
    !calcdoc_banner_matches($old, calcdoc_banner_context('raw:home'), $today));
cd_check('текст «где показывается»', calcdoc_banner_scope_text($old) === 'Не выбрано — баннер не показывается');

echo "\nchecks={$GLOBALS['cd_checks']} fails={$GLOBALS['cd_fails']}\n";
