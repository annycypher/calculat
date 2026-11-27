<?php
/**
 * Фаза 3, шаг 1 (разведка): на сколько вариантов распадается оболочка.
 *
 * Тело каждой перенесённой страницы лежит целиком (_cd_body_html):
 * шапка + <main> + подвал. Чтобы тема могла держать шапку и подвал у себя,
 * нужно знать, сколько РАЗНЫХ шапок и подвалов реально есть на 116 адресах.
 *
 * Скрипт режет тело по <main> и </main>, считает уникальные варианты по md5,
 * сваливает по файлу на вариант и пишет отчёт. Ничего не меняет.
 *
 * Запуск: php _migration\_tools\shell-split.php
 */

define('WP_USE_THEMES', false);

require 'C:\Users\krs3d\Local Sites\calcdocwp\app\public\wp-load.php';

$dir = 'C:\Users\krs3d\.cline\data\workspaces\chat\calc_docs\_migration\backup\import-report-2026-10-27';
$out = $dir . '\shell-split.txt';
$var = $dir . '\shell-variants';

if (!is_dir($var)) {
    mkdir($var, 0777, true);
}

/**
 * Тело документа → шапка (до <main), открывающий тег, нутро, подвал (после </main>).
 *
 * @return array{ok: bool, pre: string, open: string, inner: string, post: string}
 */
function cd_shell_split(string $body): array
{
    $empty = array('ok' => false, 'pre' => '', 'open' => '', 'inner' => '', 'post' => '');

    $pos = strpos($body, '<main');

    if ($pos === false) {
        return $empty;
    }

    $openEnd = strpos($body, '>', $pos);

    if ($openEnd === false) {
        return $empty;
    }

    $closePos = strrpos($body, '</main>');

    if ($closePos === false || $closePos < $openEnd) {
        return $empty;
    }

    return array(
        'ok'    => true,
        'pre'   => substr($body, 0, $pos),
        'open'  => substr($body, $pos, $openEnd - $pos + 1),
        'inner' => substr($body, $openEnd + 1, $closePos - $openEnd - 1),
        'post'  => substr($body, $closePos + 7),
    );
}

/* ── Собираем перенесённые документы: записи, термины, «сырые» страницы ── */

$items = array();

foreach (array('post', 'page', 'tool', 'unit_pair', 'game', 'glossary') as $type) {
    $ids = get_posts(array(
        'post_type'      => $type,
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ));

    foreach ($ids as $id) {
        $path = (string) get_post_meta((int) $id, CALCDOC_META_LEGACY_PATH, true);

        if ($path === '') {
            continue;
        }

        $items[] = array(
            'path' => $path,
            'kind' => $type,
            'body' => calcdoc_body_html_for_post((int) $id),
        );
    }
}

$terms = get_terms(array('taxonomy' => 'tool_cat', 'hide_empty' => false));

foreach ($terms as $term) {
    if (!is_object($term)) {
        continue;
    }

    $shell = calcdoc_shell_for_term((int) $term->term_id);

    if ($shell['body'] === '') {
        continue;
    }

    $items[] = array(
        'path' => '/calculators/' . $term->slug . '/',
        'kind' => 'tool_cat',
        'body' => $shell['body'],
    );
}

$raw = get_option(CALCDOC_RAW_PAGES_OPTION);
$raw = is_array($raw) ? $raw : array();

foreach ($raw as $key => $row) {
    $items[] = array(
        'path' => 'raw:' . $key,
        'kind' => 'raw',
        'body' => (string) ($row['body'] ?? ''),
    );
}

/* ── Режем и группируем ── */

$groups = array('pre' => array(), 'post' => array(), 'open' => array());
$broken = array();
$innerSizes = array();
$footerInsideMain = array();

foreach ($items as $item) {
    $parts = cd_shell_split($item['body']);

    if (!$parts['ok']) {
        $broken[] = $item['path'] . ' (' . $item['kind'] . ', ' . strlen($item['body']) . ' B)';
        continue;
    }

    foreach (array('pre', 'post', 'open') as $slot) {
        $hash = md5($parts[$slot]);

        if (!isset($groups[$slot][$hash])) {
            $groups[$slot][$hash] = array(
                'hash'  => $hash,
                'size'  => strlen($parts[$slot]),
                'html'  => $parts[$slot],
                'paths' => array(),
            );
        }

        $groups[$slot][$hash]['paths'][] = $item['path'];
    }

    $innerSizes[] = array($item['path'], strlen($parts['inner']));

    if (strpos($parts['inner'], '<footer') !== false) {
        $footerInsideMain[] = $item['path'];
    }
}

/* ── Отчёт ── */

$lines = array();
$lines[] = 'документов: ' . count($items);
$lines[] = 'разобрано: ' . (count($items) - count($broken));
$lines[] = 'не найдено <main>: ' . count($broken);

foreach ($broken as $b) {
    $lines[] = '  ! ' . $b;
}

$titles = array(
    'pre'  => 'ШАПКА (до <main)',
    'open' => 'ОТКРЫВАЮЩИЙ <main>',
    'post' => 'ПОДВАЛ (после </main>)',
);

foreach ($titles as $slot => $title) {
    $list = $groups[$slot];
    uasort($list, static function (array $a, array $b): int {
        return count($b['paths']) <=> count($a['paths']) ?: $a['size'] <=> $b['size'];
    });

    $lines[] = '';
    $lines[] = '=== ' . $title . ': вариантов ' . count($list);

    foreach ($list as $row) {
        file_put_contents($var . '\\' . $slot . '-' . $row['hash'] . '.html', $row['html']);

        $lines[] = sprintf(
            '  %s  %6d B  stranic %3d  %s',
            $row['hash'],
            $row['size'],
            count($row['paths']),
            implode(' ', array_slice($row['paths'], 0, 2))
        );
    }
}

$lines[] = '';
$lines[] = '=== размеры нутра <main>';

usort($innerSizes, static function (array $a, array $b): int {
    return $b[1] <=> $a[1];
});

$last = $innerSizes[count($innerSizes) - 1];

$lines[] = '  максимум:  ' . $innerSizes[0][1] . ' B — ' . $innerSizes[0][0];
$lines[] = '  минимум:   ' . $last[1] . ' B — ' . $last[0];
$lines[] = '  сумма:     ' . array_sum(array_column($innerSizes, 1)) . ' B';

$lines[] = '';
$lines[] = '=== <footer> внутри <main>: ' . count($footerInsideMain);

foreach ($footerInsideMain as $p) {
    $lines[] = '  ' . $p;
}

$lines[] = '';
$lines[] = '=== ключи «сырых» страниц (опция ' . CALCDOC_RAW_PAGES_OPTION . ')';

foreach (array_keys($raw) as $key) {
    $lines[] = '  ' . $key;
}

file_put_contents($out, implode("\n", $lines) . "\n");

echo 'документов ' . count($items)
    . ', шапок ' . count($groups['pre'])
    . ', main-тегов ' . count($groups['open'])
    . ', подвалов ' . count($groups['post'])
    . ', без <main> ' . count($broken)
    . ' -> ' . $out . "\n";
