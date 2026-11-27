<?php
/* article-head-build.php — собрать `_cd_head_html` для статьи по образцу готовой статьи.
 *
 * Зачем: статьи, у которых мета `_cd_head_html` пустая (551-черновик, 479-опубликованная),
 * выходят на сайте без canonical/JSON-LD/og и с общим описанием сайта вместо своего.
 * Скрипт берёт head статьи-образца (по умолчанию 36) и подставляет: title, description,
 * canonical/og:url, og:image, даты в JSON-LD.
 *
 * Запуск (на проде, из /tmp):
 *   php8.2 article-head-build.php --id=551                 — dry-run: что получится (без записи);
 *   php8.2 article-head-build.php --id=551 --apply         — записать в мету;
 *   php8.2 article-head-build.php --id=479 --apply --date=2026-11-26
 *
 * После записи — снять кэш страницы (если есть) и проверить живой URL.
 */

declare(strict_types=1);

require '/home/n/novidesiru/public_html/wp-load.php';

$ahId = 0; $ahDonor = 36; $ahApply = false; $ahDate = '';
foreach ($argv ?? array() as $ahArg) {
    if (strpos($ahArg, '--id=') === 0)    { $ahId = (int) substr($ahArg, 5); }
    if (strpos($ahArg, '--donor=') === 0) { $ahDonor = (int) substr($ahArg, 8); }
    if (strpos($ahArg, '--date=') === 0)  { $ahDate = (string) substr($ahArg, 7); }
    if ($ahArg === '--apply')             { $ahApply = true; }
}
if ($ahId <= 0) { fwrite(STDERR, "нужен --id=<ID статьи>\n"); exit(1); }

$ahPost  = get_post($ahId);
$ahDon   = get_post($ahDonor);
if (!$ahPost || !$ahDon) { fwrite(STDERR, "нет записи (id или donor)\n"); exit(1); }

$ahHead = (string) get_post_meta($ahDonor, '_cd_head_html', true);
if ($ahHead === '') { fwrite(STDERR, "у образца " . $ahDonor . " нет _cd_head_html\n"); exit(1); }

$ahTitle = (string) get_post_meta($ahId, '_cd_seo_title', true);
$ahDesc  = (string) get_post_meta($ahId, '_cd_seo_description', true);
/* URL строим по слагу: у черновика get_permalink() отдаёт ?p=ID и canonical не заменится. */
$ahUrl   = home_url('/blog/' . (string) $ahPost->post_name . '/');
$ahImg   = (string) get_post_meta($ahId, '_cd_og_image', true);
if ($ahTitle === '') { $ahTitle = (string) $ahPost->post_title; }
if ($ahDate === '')  { $ahDate = ($ahPost->post_status === 'publish') ? substr((string) $ahPost->post_date, 0, 10) : date('Y-m-d'); }

$ahDTitle = (string) get_post_meta($ahDonor, '_cd_seo_title', true);
$ahDDesc  = (string) get_post_meta($ahDonor, '_cd_seo_description', true);
$ahDUrl   = home_url('/blog/' . (string) $ahDon->post_name . '/');
$ahDImg   = (string) get_post_meta($ahDonor, '_cd_og_image', true);
if ($ahDTitle === '') { $ahDTitle = (string) $ahDon->post_title; }

/* Даты образца берём из его JSON-LD. */
$ahDDates = array();
if (preg_match_all('~"date(Published|Modified)":"([0-9T:\-+Z]+)"~', $ahHead, $ahM, PREG_SET_ORDER)) {
    foreach ($ahM as $ahOne) { $ahDDates[$ahOne[1]] = $ahOne[2]; }
}

$ahNew = $ahHead;

/* Структурная замена: правим содержимое конкретных тегов и полей JSON-LD,
   а не общие строки (в head образца описание длиннее меты — хвост оставался). */
$ahAttr = static function (string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); };
$ahJson = static function (string $v): string {
    return trim((string) wp_json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '"');
};
$ahIso  = $ahDate . 'T09:00:00+03:00';

$ahRules = array(
    '~<title>.*?</title>~su'                                   => '<title>' . $ahAttr($ahTitle) . '</title>',
    '~<meta name="description" content="[^"]*"~'               => '<meta name="description" content="' . $ahAttr($ahDesc) . '"',
    '~<link rel="canonical" href="[^"]*"~'                     => '<link rel="canonical" href="' . $ahAttr($ahUrl) . '"',
    '~<meta property="og:title" content="[^"]*"~'              => '<meta property="og:title" content="' . $ahAttr($ahTitle) . '"',
    '~<meta property="og:description" content="[^"]*"~'        => '<meta property="og:description" content="' . $ahAttr($ahDesc) . '"',
    '~<meta property="og:url" content="[^"]*"~'                => '<meta property="og:url" content="' . $ahAttr($ahUrl) . '"',
    '~<meta property="og:image:alt" content="[^"]*"~'          => '<meta property="og:image:alt" content="' . $ahAttr($ahTitle) . '"',
    '~<meta name="twitter:title" content="[^"]*"~'             => '<meta name="twitter:title" content="' . $ahAttr($ahTitle) . '"',
    '~<meta name="twitter:description" content="[^"]*"~'       => '<meta name="twitter:description" content="' . $ahAttr($ahDesc) . '"',
    '~<meta name="twitter:url" content="[^"]*"~'               => '<meta name="twitter:url" content="' . $ahAttr($ahUrl) . '"',
    '~"headline"\s*:\s*"[^"]*"~'                               => '"headline":"' . $ahJson($ahTitle) . '"',
    '~"description"\s*:\s*"[^"]*"~'                            => '"description":"' . $ahJson($ahDesc) . '"',
    '~"datePublished"\s*:\s*"[^"]*"~'                          => '"datePublished":"' . $ahIso . '"',
    '~"dateModified"\s*:\s*"[^"]*"~'                           => '"dateModified":"' . $ahIso . '"',
);
foreach ($ahRules as $ahPattern => $ahTo) {
    $ahNew = (string) preg_replace($ahPattern, str_replace(array('\\', '$'), array('\\\\', '\\$'), $ahTo), $ahNew);
}
if ($ahDImg !== '' && $ahImg !== '') {
    $ahNew = str_replace($ahDImg, $ahImg, $ahNew);
}
/* Остатки ссылок на образец (url/mainEntityOfPage) — меняем по строке URL. */
$ahNew = str_replace($ahDUrl, $ahUrl, $ahNew);
/* Хлебные крошки в JSON-LD содержат полный post_title образца, а не seo_title. */
if ((string) $ahDon->post_title !== (string) $ahPost->post_title) {
    $ahNew = str_replace((string) $ahDon->post_title, (string) $ahPost->post_title, $ahNew);
}

/* Проверки результата. */
$ahChecks = array(
    'длина'          => strlen($ahNew),
    'title есть'     => (strpos($ahNew, $ahTitle) !== false),
    'desc есть'      => ($ahDesc === '' || strpos($ahNew, $ahDesc) !== false),
    'canonical наш'  => (strpos($ahNew, $ahUrl) !== false),
    'следы образца'  => (strpos($ahNew, $ahDUrl) !== false || strpos($ahNew, $ahDTitle) !== false || ($ahDDesc !== '' && strpos($ahNew, $ahDDesc) !== false)),
    'json-блоков'    => preg_match_all('~application/ld\+json~', $ahNew),
);
$ahJsonOk = true;
if (preg_match_all('~<script type="application/ld\+json">(.*?)</script>~su', $ahNew, $ahJM)) {
    foreach ($ahJM[1] as $ahJ) { if (json_decode(trim($ahJ), true) === null) { $ahJsonOk = false; } }
}

echo 'статья: ' . $ahId . ' (' . $ahPost->post_name . '), образец: ' . $ahDonor . ', дата: ' . $ahDate . "\n";
echo 'head было: ' . strlen((string) get_post_meta($ahId, '_cd_head_html', true)) . " Б, станет: " . strlen($ahNew) . " Б\n";
echo 'проверки: ' . json_encode($ahChecks, JSON_UNESCAPED_UNICODE) . ', JSON-LD валиден: ' . ($ahJsonOk ? 'да' : 'НЕТ') . "\n";

if (in_array('--dump', $argv ?? array(), true)) {
    file_put_contents('/tmp/head-' . $ahId . '.html', $ahNew);
    echo 'дамп: /tmp/head-' . $ahId . ".html\n";
}

if ($ahApply) {
    update_post_meta($ahId, '_cd_head_html', wp_slash($ahNew));
    echo "записано в _cd_head_html\n";
} else {
    echo "dry-run: ничего не записано (добавьте --apply)\n";
}
