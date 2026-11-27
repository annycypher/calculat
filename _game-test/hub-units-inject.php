<?php
/* hub-units-inject.php — блок-список всех опубликованных конвертеров на странице-архиве
   `/converters/unit-converter/` (WP page id 567) + правка даты в JSON-LD head.

   Источник данных: опубликованные записи `unit_pair` (меты `_cd_pair_*`), т.е. WP — единственный источник.
   Блок обёрнут маркерами <!-- cd-hub-units:start --> … <!-- cd-hub-units:end --> — повторный запуск
   заменяет его, а не дублирует. Вёрстка — только существующие классы темы (`prose`, `eyebrow`, `chips`, `chip`).

   Запуск (на проде, из /tmp):
     php8.2 hub-units-inject.php                       — dry-run: фрагмент и что изменится;
     php8.2 hub-units-inject.php --apply               — записать в страницу 567 (+ дата в head);
     php8.2 hub-units-inject.php --apply --skip-date   — только список;
     php8.2 hub-units-inject.php --apply --skip-list   — только дата.
*/

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

const HUB_PAGE_ID   = 567;
const HUB_DATE_FROM = '2026-09-24';
const HUB_DATE_TO   = '2026-10-27';

$hbApply    = in_array('--apply', $argv ?? array(), true);
$hbSkipDate = in_array('--skip-date', $argv ?? array(), true);
$hbSkipList = in_array('--skip-list', $argv ?? array(), true);

/* Порядок и подписи категорий — как в тексте страницы «Список единиц измерения». */
$hbCats = array(
    'length' => array('Длина', '📏'),
    'mass'   => array('Масса', '⚖️'),
    'temp'   => array('Температура', '🌡️'),
    'area'   => array('Площадь', '📐'),
    'volume' => array('Объём', '🧪'),
    'speed'  => array('Скорость', '🚗'),
    'time'   => array('Время', '⏱️'),
);

/* 1. Собираем опубликованные пары из WP. */
$hbPosts = get_posts(array(
    'post_type'      => 'unit_pair',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'orderby'        => 'title',
    'order'          => 'ASC',
));

$hbByCat = array();
foreach ($hbPosts as $hbP) {
    $hbCat  = (string)get_post_meta($hbP->ID, '_cd_pair_category', true);
    $hbPath = (string)wp_parse_url((string)get_permalink($hbP), PHP_URL_PATH);
    $hbName = trim((string)preg_replace('~\s*—\s*конвертер\s*$~u', '', (string)$hbP->post_title));
    if ($hbPath === '' || $hbName === '') { continue; }
    $hbByCat[$hbCat][] = array('path' => $hbPath, 'name' => $hbName);
}

/* 2. Фрагмент. */
$hbTotal = count($hbPosts);
$hbHtml  = "<!-- cd-hub-units:start -->\n";
$hbHtml .= '<span class="eyebrow">Все конвертеры</span>' . "\n";
$hbHtml .= '<h2>Конвертеры единиц измерения: ' . $hbTotal . " направлений</h2>\n";
$hbHtml .= "<p>Ниже — все направления пересчёта, открытые на сайте. Каждая страница считает в браузере, "
         . "показывает формулу перевода и таблицу типовых значений: удобно, когда нужен не только ответ, "
         . "но и проверка расчёта.</p>\n";

$hbOrder = array_keys($hbCats);
foreach ($hbOrder as $hbKey) {
    if (empty($hbByCat[$hbKey])) { continue; }
    $hbRows = $hbByCat[$hbKey];
    usort($hbRows, static function (array $a, array $b): int {
        return strcmp(mb_strtolower($a['name'], 'UTF-8'), mb_strtolower($b['name'], 'UTF-8'));
    });
    $hbHtml .= '<h3>' . $hbCats[$hbKey][0] . ' — ' . count($hbRows) . "</h3>\n";
    $hbHtml .= "<div class=\"chips\">\n";
    foreach ($hbRows as $hbRow) {
        $hbHtml .= '  <a class="chip" href="' . htmlspecialchars($hbRow['path'], ENT_QUOTES, 'UTF-8') . '">'
                 . '<span>' . $hbCats[$hbKey][1] . '</span>'
                 . htmlspecialchars($hbRow['name'], ENT_QUOTES, 'UTF-8') . "</a>\n";
    }
    $hbHtml .= "</div>\n";
    unset($hbByCat[$hbKey]);
}
/* Категории вне списка подписей — не теряем, выводим как есть. */
foreach ($hbByCat as $hbKey => $hbRows) {
    $hbHtml .= '<h3>' . htmlspecialchars((string)$hbKey, ENT_QUOTES, 'UTF-8') . ' — ' . count($hbRows) . "</h3>\n<div class=\"chips\">\n";
    foreach ($hbRows as $hbRow) {
        $hbHtml .= '  <a class="chip" href="' . htmlspecialchars($hbRow['path'], ENT_QUOTES, 'UTF-8') . '"><span>•</span>'
                 . htmlspecialchars($hbRow['name'], ENT_QUOTES, 'UTF-8') . "</a>\n";
    }
    $hbHtml .= "</div>\n";
}
$hbHtml .= '<!-- cd-hub-units:end -->';

$hbMain = (string)get_post_meta(HUB_PAGE_ID, '_cd_main_html', true);
$hbBody = (string)get_post_meta(HUB_PAGE_ID, '_cd_body_html', true);
$hbHead = (string)get_post_meta(HUB_PAGE_ID, '_cd_head_html', true);

if ($hbMain === '' || $hbBody === '') {
    fwrite(STDERR, 'нет _cd_main_html/_cd_body_html у страницы ' . HUB_PAGE_ID . "\n");
    exit(1);
}

/* Вставка/замена блока в произвольном куске разметки (main и body хранят копии одного и того же). */
$hbInsert = static function (string $html, string $frag): array {
    if (strpos($html, '<!-- cd-hub-units:start -->') !== false) {
        $new = (string)preg_replace_callback(
            '~<!-- cd-hub-units:start -->.*?<!-- cd-hub-units:end -->~su',
            static function () use ($frag): string { return $frag; },
            $html,
            1
        );
        return array($new, 'блок заменён');
    }
    if (strpos($html, '<!--/EDIT:seo-->') !== false) {
        return array(str_replace('<!--/EDIT:seo-->', "<!--/EDIT:seo-->\n\n" . $frag, $html), 'вставлен после EDIT:seo');
    }
    if (strpos($html, '<!--EDIT:faq-->') !== false) {
        return array(str_replace('<!--EDIT:faq-->', $frag . "\n\n<!--EDIT:faq-->", $html), 'вставлен перед EDIT:faq');
    }
    return array($html . "\n" . $frag, 'вставлен в конец');
};

list($hbMainNew, $hbMainHow) = $hbInsert($hbMain, $hbHtml);
list($hbBodyNew, $hbBodyHow) = $hbInsert($hbBody, $hbHtml);

echo 'страниц в списке: ' . $hbTotal . "\n";
echo 'main: ' . strlen($hbMain) . ' → ' . strlen($hbMainNew) . ' Б (' . $hbMainHow . ")\n";
echo 'body: ' . strlen($hbBody) . ' → ' . strlen($hbBodyNew) . ' Б (' . $hbBodyHow . ")\n";

$hbDateHits = substr_count($hbHead, '"dateModified": "' . HUB_DATE_FROM . '"');
echo 'dateModified ' . HUB_DATE_FROM . ' в head: ' . $hbDateHits . "\n";

if ($hbApply && !$hbSkipList) {
    update_post_meta(HUB_PAGE_ID, '_cd_main_html', wp_slash($hbMainNew));
    update_post_meta(HUB_PAGE_ID, '_cd_body_html', wp_slash($hbBodyNew));
    echo "список записан в _cd_main_html и _cd_body_html\n";
}
if ($hbApply && !$hbSkipDate) {
    if ($hbDateHits > 0) {
        $hbHeadNew = str_replace('"dateModified": "' . HUB_DATE_FROM . '"', '"dateModified": "' . HUB_DATE_TO . '"', $hbHead);
        update_post_meta(HUB_PAGE_ID, '_cd_head_html', wp_slash($hbHeadNew));
        echo 'дата в head: ' . HUB_DATE_FROM . ' → ' . HUB_DATE_TO . ' (замен: ' . $hbDateHits . ")\n";
    } else {
        echo 'дата ' . HUB_DATE_FROM . " не найдена — head не менялся\n";
    }
}

if (!$hbApply) {
    echo "--- фрагмент (dry-run) ---\n" . $hbHtml . "\n";
}
