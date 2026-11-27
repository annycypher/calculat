<?php
/* units-relink.php — дополнить блок «Смотрите также» (.seo-links) на «тонких» юнит-страницах.
 *
 * Факт 27.11.2026: блок есть на всех 50 страницах (378 ссылок, в среднем 7,6), но у 6 страниц
 * в нём 1–2 ссылки (категории с малым числом соседей: площадь, объём, часть массы).
 * Скрипт добирает в такой блок ссылки до порога (по умолчанию 3): хаб + популярные конвертеры
 * смежных категорий, без дублей и без ссылки на саму страницу.
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 units-relink.php                 — dry-run;
 *   php8.2 units-relink.php --apply         — записать в _cd_main_html и _cd_body_html;
 *   php8.2 units-relink.php --min=3         — порог;
 *   php8.2 units-relink.php --restore=/home/n/novidesiru/backups/units-relink-2026-11-27.json
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$urApply  = in_array('--apply', $argv ?? array(), true);
$urMin    = 3;
$urRest   = '';
$urBackup = '/home/n/novidesiru/backups/units-relink-2026-11-27.json';
foreach ($argv ?? array() as $urArg) {
    if (strpos($urArg, '--min=') === 0)     { $urMin = max(1, (int) substr($urArg, 6)); }
    if (strpos($urArg, '--restore=') === 0) { $urRest = substr($urArg, 10); }
}

if ($urRest !== '') {
    $urData = json_decode((string) @file_get_contents($urRest), true);
    if (!is_array($urData)) { fwrite(STDERR, "не прочитал бэкап\n"); exit(1); }
    $urN = 0;
    foreach ($urData as $urId => $urRow) {
        update_post_meta((int) $urId, '_cd_main_html', wp_slash((string) ($urRow['main'] ?? '')));
        update_post_meta((int) $urId, '_cd_body_html', wp_slash((string) ($urRow['body'] ?? '')));
        $urN++;
    }
    echo 'восстановлено записей: ' . $urN . "\n";
    exit(0);
}

/* Популярные конвертеры для «добора» (по категориям — чтобы ссылки были смежными по смыслу). */
$urPool = array(
    'area'   => array('metry-v-futy', 'futy-v-metry', 'kilometry-v-mili', 'santimetry-v-dyuymy'),
    'volume' => array('litry-v-millilitry', 'millilitry-v-litry', 'kilogrammy-v-funty', 'metry-v-futy'),
    'mass'   => array('kilogrammy-v-funty', 'grammy-v-kilogrammy', 'milligrammy-v-grammy', 'metry-v-futy'),
    'length' => array('metry-v-futy', 'futy-v-metry', 'kilometry-v-mili', 'santimetry-v-dyuymy'),
    'temp'   => array('celsiy-v-farengeyt', 'farengeyt-v-celsiy', 'metry-v-futy', 'kilogrammy-v-funty'),
);
$urFallback = array('metry-v-futy', 'kilogrammy-v-funty', 'celsiy-v-farengeyt', 'litry-v-millilitry');

$urIds = get_posts(array('post_type' => 'unit_pair', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids'));
$urBackupRows = array();
$urChanged = 0;

foreach ($urIds as $urId) {
    $urMain = (string) get_post_meta($urId, '_cd_main_html', true);
    $urBody = (string) get_post_meta($urId, '_cd_body_html', true);
    if ($urMain === '' || strpos($urMain, '<div class="seo-links">') === false) { continue; }
    if (!preg_match('~<div class="seo-links">(.*?)</div>~su', $urMain, $urM)) { continue; }

    $urInner = $urM[1];
    /* Считаем ВСЕ ссылки блока, включая хаб: иначе хаб добавлялся повторно. */
    $urHave = array();
    if (preg_match_all('~href="([^"]+)"~', $urInner, $urH)) {
        $urHave = array_map('strval', $urH[1]);
    }
    $urCount = count($urHave);
    if ($urCount >= $urMin) { continue; }

    $urSlug = (string) get_post_field('post_name', $urId);
    $urSelf = '/converters/unit-converter/' . $urSlug . '/';
    $urCat  = (string) get_post_meta($urId, '_cd_pair_category', true);
    $urHub  = '/converters/unit-converter/';

    $urAdd = array();
    if (!in_array($urHub, $urHave, true)) { $urAdd['__hub'] = $urHub; }

    foreach (array_merge($urPool[$urCat] ?? array(), $urFallback) as $urCand) {
        if ($urCount + count($urAdd) >= $urMin) { break; }
        $urLink = '/converters/unit-converter/' . $urCand . '/';
        if ($urLink === $urSelf || in_array($urLink, $urHave, true) || in_array($urLink, $urAdd, true)) { continue; }
        $urPost = get_page_by_path($urCand, OBJECT, 'unit_pair');
        if (!$urPost || $urPost->post_status !== 'publish') { continue; }
        $urAdd[$urCand] = $urLink;
    }

    if (!$urAdd) { continue; }

    /* Разметка новых ссылок: те же <a> внутри .seo-links, без новых классов. */
    $urNewLinks = '';
    foreach ($urAdd as $urSlugAdd => $urLink) {
        if ($urSlugAdd === '__hub') {
            $urLabel = 'Все конвертеры единиц';
        } else {
            $urTarget = get_page_by_path((string) $urSlugAdd, OBJECT, 'unit_pair');
            $urLabel  = $urTarget ? trim((string) preg_replace('~\s*—\s*конвертер\s*$~u', '', (string) $urTarget->post_title)) : '';
        }
        if ($urLabel === '') { continue; }
        $urNewLinks .= "\n          <a href=\"" . $urLink . "\">" . htmlspecialchars($urLabel, ENT_QUOTES, 'UTF-8') . '</a>';
    }
    if ($urNewLinks === '') { continue; }

    /* Вставка в конец блока .seo-links: main и body (страница собирается из head+body). */
    $urPatch = static function (string $html, string $add) : string {
        $pos = strpos($html, '<div class="seo-links">');
        if ($pos === false) { return $html; }
        $close = strpos($html, '</div>', $pos);
        if ($close === false) { return $html; }
        return substr($html, 0, $close) . $add . "\n        " . substr($html, $close);
    };

    $urNewMain = $urPatch($urMain, $urNewLinks);
    $urNewBody = ($urBody !== '' && strpos($urBody, '<div class="seo-links">') !== false) ? $urPatch($urBody, $urNewLinks) : $urBody;

    echo '  ' . $urSlug . ' [' . $urCat . ']: было ' . $urCount . ' → ' . ($urCount + count($urAdd))
       . ' (' . implode(', ', $urAdd) . ")\n";

    if ($urApply) {
        $urBackupRows[$urId] = array('main' => $urMain, 'body' => $urBody);
        update_post_meta($urId, '_cd_main_html', wp_slash($urNewMain));
        if ($urNewBody !== $urBody) { update_post_meta($urId, '_cd_body_html', wp_slash($urNewBody)); }
    }
    $urChanged++;
}

echo ($urApply ? 'обновлено страниц: ' : 'к обновлению страниц: ') . $urChanged . "\n";
if ($urApply && $urBackupRows) {
    @file_put_contents($urBackup, json_encode($urBackupRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    echo 'бэкап прежних мет: ' . $urBackup . "\n";
}
