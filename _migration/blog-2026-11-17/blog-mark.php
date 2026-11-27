<?php
/**
 * Переход /blog/ на динамический список карточек.
 *
 * 1) снимает копию обоих мета-полей страницы «Блог» в ~/backups/blog-2026-11-17/;
 * 2) складывает существующие карточки в опцию calcdoc_blog_cards (порядок сохраняется);
 * 3) заменяет блок карточек в теле на маркер <!--ARTICLE-LIST-->.
 *
 * Запуск: wp eval-file blog-mark.php            — с изменениями
 *         wp eval-file blog-mark.php dry        — только показать, что будет
 */
$pid  = 8;
$args = isset($args) && is_array($args) ? $args : array();
$dry  = in_array('dry', $args, true);
$dir  = '/home/n/novidesiru/backups/blog-2026-11-17';
$keys = array('_cd_body_html', '_cd_main_html');
$re   = '#<a class="card" href="/blog/([a-z0-9-]+)/">.*?</a>#s';

/**
 * Вынуть карточки: список slug-ов и HTML каждой (в порядке появления).
 *
 * @return array{order: string[], cards: array<string, string>, spans: array<int, array{0:int,1:int}>}
 */
$extract = static function (string $html) use ($re): array {
    preg_match_all($re, $html, $m, PREG_OFFSET_CAPTURE);

    $order = array();
    $cards = array();
    $spans = array();

    foreach ($m[0] as $i => $row) {
        $slug          = (string) $m[1][$i][0];
        $order[]       = $slug;
        $cards[$slug]  = trim((string) $row[0]);
        $spans[]       = array((int) $row[1], (int) $row[1] + strlen((string) $row[0]));
    }

    return array('order' => $order, 'cards' => $cards, 'spans' => $spans);
};

$found = array();

foreach ($keys as $key) {
    $found[$key] = (string) get_post_meta($pid, $key, true);
}

$body = $found['_cd_body_html'] !== '' ? $found['_cd_body_html'] : $found['_cd_main_html'];
$data = $extract($body);

echo 'карточек в теле: ' . count($data['order']) . PHP_EOL;

if (count($data['order']) !== 22) {
    echo 'ОСТАНОВ: ожидалось 22 карточки, найдено ' . count($data['order']) . PHP_EOL;
    return;
}

foreach ($keys as $key) {
    $one = $extract($found[$key]);
    $same = $one['cards'] === $data['cards'] && $one['order'] === $data['order'];
    echo $key . ': карточек ' . count($one['order']) . ', совпадает с телом: ' . ($same ? 'да' : 'НЕТ') . PHP_EOL;

    if (!$same) {
        echo 'ОСТАНОВ: поля расходятся, руками не правлю.' . PHP_EOL;
        return;
    }
}

if (!$dry) {
    if (!is_dir($dir) && !wp_mkdir_p($dir)) {
        echo 'ОСТАНОВ: не смог создать каталог бэкапа ' . $dir . PHP_EOL;
        return;
    }

    foreach ($keys as $key) {
        $file = $dir . '/' . $key . '.bak';
        file_put_contents($file, $found[$key]);
        echo 'бэкап: ' . $file . ' (' . filesize($file) . ' байт)' . PHP_EOL;
    }

    update_option(CALCDOC_BLOG_CARDS_OPTION, array(
        'order' => $data['order'],
        'cards' => $data['cards'],
    ), false);

    $saved = get_option(CALCDOC_BLOG_CARDS_OPTION);
    echo 'опция calcdoc_blog_cards: порядок ' . count((array) $saved['order'])
        . ', карточек ' . count((array) $saved['cards']) . PHP_EOL;
}

foreach ($keys as $key) {
    $html = $found[$key];
    $one  = $extract($html);

    $first = $one['spans'][0][0];
    $start = $first;

    while ($start > 0 && $html[$start - 1] === ' ') {
        $start--;
    }

    $indent = substr($html, $start, $first - $start);
    $end    = $one['spans'][count($one['spans']) - 1][1];
    $new    = substr($html, 0, $start) . $indent . CALCDOC_BLOG_MARKER . substr($html, $end);

    echo $key . ': было ' . strlen($html) . ' байт, станет ' . strlen($new)
        . ', маркеров ' . substr_count($new, CALCDOC_BLOG_MARKER)
        . ', карточек осталось ' . count($extract($new)['order']) . PHP_EOL;

    if ($dry) {
        echo '  вокруг маркера: ' . json_encode(substr($new, max(0, $start - 40), 100), JSON_UNESCAPED_UNICODE) . PHP_EOL;
        continue;
    }

    update_post_meta($pid, $key, wp_slash($new));
    $check = (string) get_post_meta($pid, $key, true);
    echo '  записано ' . strlen($check) . ' байт, маркеров ' . substr_count($check, CALCDOC_BLOG_MARKER) . PHP_EOL;
}

if (!$dry) {
    clean_post_cache($pid);
    echo 'готово' . PHP_EOL;
}
