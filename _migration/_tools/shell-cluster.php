<?php
/**
 * Фаза 3, шаг 1б: сколько в оболочке РЕАЛЬНЫХ вариантов.
 *
 * По сырому md5 шапок 12, подвалов 86 — но это подозрительно много.
 * Здесь сравниваем не байты, а структуру: пробелы между тегами схлопываем,
 * а из подвала дополнительно вырезаем блок «Другие инструменты» и <script>,
 * чтобы увидеть, что остаётся общим.
 *
 * Запуск: php _migration\_tools\shell-cluster.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$out = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27\shell-cluster.txt';

/**
 * @return array{ok: bool, pre: string, inner: string, post: string}
 */
function cdc_split(string $body): array
{
    $pos = strpos($body, '<main');

    if ($pos === false) {
        return array('ok' => false, 'pre' => '', 'inner' => '', 'post' => '');
    }

    $openEnd  = strpos($body, '>', $pos);
    $closePos = strrpos($body, '</main>');

    if ($openEnd === false || $closePos === false || $closePos < $openEnd) {
        return array('ok' => false, 'pre' => '', 'inner' => '', 'post' => '');
    }

    return array(
        'ok'    => true,
        'pre'   => substr($body, 0, $pos),
        'inner' => substr($body, $openEnd + 1, $closePos - $openEnd - 1),
        'post'  => substr($body, $closePos + 7),
    );
}

function cdc_norm(string $html): string
{
    return trim((string) preg_replace('/>\s+</u', '><', $html));
}

$items = array();

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    foreach (get_posts(array('post_type' => $type, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids')) as $id) {
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($path !== '') {
            $items[] = array('path' => $path, 'body' => calcdoc_body_html_for_post((int) $id));
        }
    }
}

foreach ((array) get_option(CALCDOC_RAW_PAGES_OPTION) as $key => $row) {
    $items[] = array('path' => 'raw:' . $key, 'body' => (string) ($row['body'] ?? ''));
}

$sets = array(
    'pre'        => array(),
    'post'       => array(),
    'post_bare'  => array(),
    'cookie'     => array(),
);

foreach ($items as $item) {
    $p = cdc_split($item['body']);

    if (!$p['ok']) {
        continue;
    }

    $sets['pre'][cdc_norm($p['pre'])][] = $item['path'];
    $sets['post'][cdc_norm($p['post'])][] = $item['path'];
    $sets['cookie'][strpos($p['pre'], 'cookieBanner') !== false ? 'есть баннер cookie' : 'нет баннера'][] = $item['path'];

    $bare = (string) preg_replace('#<section class="container section" aria-label="Другие инструменты">.*?</section>#su', '', $p['post']);
    $bare = (string) preg_replace('#<script[^>]*>.*?</script>#su', '', $bare);
    $sets['post_bare'][cdc_norm($bare)][] = $item['path'];
}

$lines = array();

foreach ($sets as $name => $map) {
    $lines[] = '=== ' . $name . ': вариантов ' . count($map);

    uasort($map, static function (array $a, array $b): int {
        return count($b) <=> count($a);
    });

    $i = 0;

    foreach ($map as $html => $paths) {
        $i++;

        $lines[] = sprintf(
            '  [%d] страниц %3d, %6d B после схлопывания пробелов',
            $i,
            count($paths),
            strlen($html)
        );

        if ($i <= 4 && count($paths) === 1) {
            $lines[] = '      ' . $paths[0];
        }
    }

    $lines[] = '';
}

/* Показать, чем именно различаются шапки с баннером и без, если вариантов немного. */
$lines[] = '=== примеры различий в pre (первые 3 пары)';

$preIndex = 0;

foreach ($sets['pre'] as $html => $paths) {
    $preIndex++;

    if ($preIndex > 3) {
        break;
    }

    $lines[] = '  вариант ' . $preIndex . ': ' . count($paths) . ' стр., первая — ' . $paths[0];
}

file_put_contents($out, implode("\n", $lines) . "\n");

echo 'pre ' . count($sets['pre'])
    . ', post ' . count($sets['post'])
    . ', post_bare ' . count($sets['post_bare'])
    . ' -> ' . $out . "\n";
